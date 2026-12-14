<?php

namespace App\Console\Commands;

use App\Models\Actividad;
use App\Models\ActividadFoto;
use App\Services\Fotos\ActividadFotoBlobStorage;
use App\Services\Fotos\ActividadFotoPipelineLock;
use App\Services\Fotos\ActividadFotoResourceGuard;
use App\Services\Fotos\ActividadFotoRunMetrics;
use Illuminate\Console\Command;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use ZipArchive;

class MigrarFotosActividadesBlob extends Command
{
    protected $signature = 'actividades:fotos-migrar-blob
        {--dry-run : Solo reporta; no sube, no repara metadata y no actualiza MySQL}
        {--limit= : Maximo total de originales y miniaturas a procesar}
        {--max-seconds= : Tiempo maximo de trabajo}
        {--memory-mb= : Memoria maxima aproximada}
        {--mostrar=30 : Maximo de rutas a mostrar}
        {--sin-zips : No intenta recuperar originales desde ZIPs archivados}
        {--sin-lock : Uso interno del orquestador que ya posee el candado compartido}';

    protected $description = 'Migra incrementalmente fotos de actividades a Azure y verifica tamaño/SHA-256.';

    private int $mostradas = 0;
    private int $mostrar = 30;

    public function handle(ActividadFotoBlobStorage $storage, ActividadFotoPipelineLock $pipelineLock): int
    {
        @set_time_limit(0);

        if ((bool) $this->option('sin-lock')) {
            return $this->executeMigration($storage);
        }

        $lock = $pipelineLock->acquire();
        if ($lock === null) {
            $this->warn('Pipeline de fotos ocupado; no se inició otra migración.');
            return self::FAILURE;
        }

        try {
            return $this->executeMigration($storage);
        } finally {
            $lock->release();
        }
    }

    private function executeMigration(ActividadFotoBlobStorage $storage): int
    {
        if (!$this->pipelineColumnsReady()) {
            $this->error('Faltan columnas del pipeline incremental. Ejecuta primero las migraciones aditivas.');
            return self::FAILURE;
        }
        if (!$storage->usesAzure()) {
            $this->error('Azure fotos no está activo; no se realizó ningún cambio.');
            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $configuredLimit = (int) config('actividad_fotos.pipeline.limit', 500);
        $limit = max(1, (int) ($this->option('limit') ?? $configuredLimit));
        $maxSeconds = max(1, (int) ($this->option('max-seconds') ?: config('actividad_fotos.pipeline.max_seconds', 600)));
        $memoryMb = max(16, (int) ($this->option('memory-mb') ?: config('actividad_fotos.pipeline.memory_mb', 256)));
        $this->mostrar = max(0, (int) $this->option('mostrar'));
        $guard = new ActividadFotoResourceGuard($maxSeconds, $memoryMb);
        $metrics = new ActividadFotoRunMetrics();
        $storage->resetMetrics();

        $queues = [
            [ActividadFoto::class, 'original'],
            [ActividadFoto::class, 'thumbnail'],
        ];
        if ((bool) config('actividad_fotos.consolidation.legacy_pipeline_enabled', true)) {
            $queues[] = [Actividad::class, 'original'];
            $queues[] = [Actividad::class, 'thumbnail'];
        }
        $base = intdiv($limit, count($queues));
        $remainder = $limit % count($queues);
        $errors = 0;

        foreach ($queues as $index => [$modelClass, $kind]) {
            if ($guard->shouldStop()) {
                $metrics->set('resource_limit_reached', true);
                break;
            }
            $slot = $base + ($index < $remainder ? 1 : 0);
            if ($slot <= 0) {
                continue;
            }
            $errors += $this->processQueue(
                $modelClass,
                $kind,
                $slot,
                $storage,
                $guard,
                $metrics,
                $dryRun,
                !(bool) $this->option('sin-zips')
            );
        }

        $result = $metrics->finish($this->getName(), $storage->metrics());
        $this->line('METRICAS_JSON=' . json_encode($result, JSON_UNESCAPED_SLASHES));
        $this->info(sprintf(
            'Procesadas: %d; verificadas: %d; subidas: %d; escrituras MySQL: %d; errores: %d.',
            $result['processed'] ?? 0,
            $result['verified'] ?? 0,
            $result['uploaded'] ?? 0,
            $result['mysql_writes'] ?? 0,
            $errors
        ));
        if ($dryRun) {
            $this->warn('Dry-run: no se subieron archivos, no se reparó metadata y no se escribió en MySQL.');
        }

        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function processQueue(
        string $modelClass,
        string $kind,
        int $limit,
        ActividadFotoBlobStorage $storage,
        ActividadFotoResourceGuard $guard,
        ActividadFotoRunMetrics $metrics,
        bool $dryRun,
        bool $includeZips
    ): int {
        $prefix = $kind === 'thumbnail' ? 'foto_thumbnail' : 'foto';
        $pathColumn = $prefix . '_path';
        $blobColumn = $prefix . '_blob_path';
        $stateColumn = $prefix . '_blob_estado';
        $retryColumn = $prefix . '_blob_reintentar_at';
        $query = $modelClass::query()
            ->whereNotNull($pathColumn)
            ->where($pathColumn, '<>', '')
            ->where(function ($q) use ($stateColumn, $blobColumn) {
                $q->whereIn($stateColumn, ['pending', 'retry'])
                    ->orWhereNull($blobColumn)
                    ->orWhere($blobColumn, '');
            })
            ->where(function ($q) use ($retryColumn) {
                $q->whereNull($retryColumn)->orWhere($retryColumn, '<=', now());
            })
            ->orderBy('id')
            ->limit($limit);

        if ($modelClass === ActividadFoto::class) {
            $query->whereNull('foto_eliminada_at')->with('actividad');
        } else {
            $query->whereNull('foto_eliminada_at');
        }

        $rows = $query->get();
        $metrics->increment('selected', $rows->count());
        $errors = 0;
        foreach ($rows as $row) {
            if ($guard->shouldStop()) {
                $metrics->set('resource_limit_reached', true);
                break;
            }
            $metrics->increment('processed');
            try {
                $this->processOne($row, $kind, $storage, $metrics, $dryRun, $includeZips);
            } catch (\Throwable $e) {
                $errors++;
                $metrics->increment('errors');
                $this->recordFailure($row, $prefix, $e, $metrics, $dryRun);
                $this->error(class_basename($row) . " #{$row->id} ({$kind}): " . $e->getMessage());
            }
        }
        unset($rows);
        return $errors;
    }

    private function processOne(
        Model $row,
        string $kind,
        ActividadFotoBlobStorage $storage,
        ActividadFotoRunMetrics $metrics,
        bool $dryRun,
        bool $includeZips
    ): void {
        $prefix = $kind === 'thumbnail' ? 'foto_thumbnail' : 'foto';
        $localPath = $storage->normalizeLocalPath((string) $row->{$prefix . '_path'});
        $activity = $row instanceof ActividadFoto ? $row->actividad : $row;
        if (!$activity) {
            throw new \RuntimeException('No tiene actividad relacionada.');
        }

        $blobPath = $storage->normalizeBlobPath((string) $row->{$prefix . '_blob_path'});
        if ($blobPath === '') {
            $blobPath = $storage->makeBlobPath(
                $activity,
                $row instanceof ActividadFoto ? $row : null,
                $localPath,
                $kind
            );
        }

        $source = $this->prepareSource($row, $activity, $kind, $localPath, $storage, $includeZips);
        $sha256 = $source['sha256'] ?? strtolower((string) $row->{$prefix . '_blob_sha256'});
        $size = isset($source['size']) ? (int) $source['size'] : (int) $row->{$prefix . '_blob_size'};

        if ($sha256 === '' || $size <= 0) {
            $this->closeSource($source);
            throw new \RuntimeException('No existe una fuente local/ZIP ni una huella previa para verificar el Blob.');
        }

        try {
            $verification = $storage->verifyIntegrity($blobPath, $sha256, $size, !$dryRun);
            if (!$verification['ok'] && ($verification['reason'] ?? '') !== 'missing') {
                throw new \RuntimeException('Blob existente no íntegro: ' . ($verification['reason'] ?? 'desconocido'));
            }

            if (!$verification['ok']) {
                if (!$source) {
                    throw new \RuntimeException('El Blob no existe y no hay fuente recuperable.');
                }
                if ($dryRun) {
                    $metrics->increment('would_upload');
                    $this->showPath('Subiría', $localPath, $blobPath);
                    return;
                }

                $integrity = ['sha256' => $sha256, 'md5' => $source['md5'], 'size' => $size];
                if (($source['type'] ?? '') === 'local') {
                    $storage->putPublicFile($localPath, $blobPath, $integrity);
                } else {
                    rewind($source['stream']);
                    $storage->putStream($blobPath, $source['stream'], $storage->mimeTypeForPath($source['entry']), $integrity);
                }
                $metrics->increment('uploaded');
                $verification = $storage->verifyIntegrity($blobPath, $sha256, $size, true);
                if (!$verification['ok']) {
                    throw new \RuntimeException('La verificación posterior a la subida falló: ' . ($verification['reason'] ?? 'desconocido'));
                }
            } else {
                $metrics->increment('already_valid');
            }

            $metrics->increment('verified');
            if (!$dryRun) {
                $this->markVerified($row, $activity, $prefix, $blobPath, $sha256, $size, $metrics);
            }
        } finally {
            $this->closeSource($source);
        }
    }

    private function prepareSource(
        Model $row,
        Actividad $activity,
        string $kind,
        string $localPath,
        ActividadFotoBlobStorage $storage,
        bool $includeZips
    ): array {
        $disk = Storage::disk('public');
        if ($localPath !== '' && $disk->exists($localPath)) {
            $absolute = $disk->path($localPath);
            return [
                'type' => 'local',
                'sha256' => hash_file('sha256', $absolute),
                'md5' => hash_file('md5', $absolute),
                'size' => (int) filesize($absolute),
            ];
        }

        if ($kind !== 'original' || !$includeZips || empty($row->foto_archivo_zip_path) || !class_exists(ZipArchive::class)) {
            return [];
        }
        $zipPath = $storage->normalizeLocalPath((string) $row->foto_archivo_zip_path);
        if ($zipPath === '' || !$disk->exists($zipPath)) {
            return [];
        }

        $zip = new ZipArchive();
        if ($zip->open($disk->path($zipPath)) !== true) {
            return [];
        }
        try {
            $entry = $this->findZipEntry($zip, $activity, $row instanceof ActividadFoto ? $row : null);
            if ($entry === null) {
                return [];
            }
            $zipStream = $zip->getStream($entry);
            if ($zipStream === false) {
                return [];
            }
            $temp = tmpfile();
            if ($temp === false) {
                fclose($zipStream);
                throw new \RuntimeException('No se pudo crear archivo temporal para el ZIP.');
            }
            stream_copy_to_stream($zipStream, $temp);
            fclose($zipStream);
            $stat = fstat($temp);
            rewind($temp);
            $sha256 = hash('sha256', stream_get_contents($temp));
            rewind($temp);
            $md5 = hash('md5', stream_get_contents($temp));
            rewind($temp);
            return [
                'type' => 'zip', 'stream' => $temp, 'entry' => $entry,
                'sha256' => $sha256, 'md5' => $md5, 'size' => (int) ($stat['size'] ?? 0),
            ];
        } finally {
            $zip->close();
        }
    }

    private function findZipEntry(ZipArchive $zip, Actividad $activity, ?ActividadFoto $photo): ?string
    {
        $prefix = 'actividad_' . $activity->id . '/' . ($photo ? 'foto_' . $photo->id . '_' : 'principal_');
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $name = $zip->getNameIndex($i);
            if ($name && strpos($name, $prefix) === 0) {
                return $name;
            }
        }
        return null;
    }

    private function closeSource(array $source): void
    {
        if (isset($source['stream']) && is_resource($source['stream'])) {
            fclose($source['stream']);
        }
    }

    private function markVerified(
        Model $row,
        Actividad $activity,
        string $prefix,
        string $blobPath,
        string $sha256,
        int $size,
        ActividadFotoRunMetrics $metrics
    ): void {
        $committed = DB::transaction(function () use ($row, $activity, $prefix, $blobPath, $sha256, $size, $metrics) {
            // El orden padre -> hija coincide con captura, edición y consolidación.
            $lockedActivity = Actividad::query()->lockForUpdate()->find($activity->id);
            if (!$lockedActivity) return false;
            $current = $row instanceof ActividadFoto
                ? ActividadFoto::query()->lockForUpdate()->find($row->id)
                : $lockedActivity;
            if (!$current || ($current instanceof ActividadFoto && $current->foto_eliminada_at)) return false;

            $pathColumn = $prefix . '_path';
            $blobColumn = $prefix . '_blob_path';
            if ((string) $current->{$pathColumn} !== (string) $row->{$pathColumn}) return false;
            $currentBlob = trim((string) $current->{$blobColumn});
            if ($currentBlob !== '' && $currentBlob !== $blobPath) return false;

            $now = now(config('app.timezone', 'America/Mexico_City'));
            $current->forceFill([
                $blobColumn => $blobPath,
                $prefix . '_blob_estado' => 'verified',
                $prefix . '_blob_sha256' => $sha256,
                $prefix . '_blob_size' => $size,
                $prefix . '_blob_verificada_at' => $now,
                $prefix . '_blob_reintentar_at' => null,
                $prefix . '_blob_ultimo_error' => null,
                $prefix . '_blob_intentos' => (int) $current->{$prefix . '_blob_intentos'} + 1,
            ]);
            if ($prefix === 'foto' && empty($current->foto_blob_copiada_at)) {
                $current->foto_blob_copiada_at = $now;
            }
            if ($current->isDirty()) {
                $current->save();
                $metrics->increment('mysql_writes');
            }

            if ($current instanceof ActividadFoto
                && (bool) config('actividad_fotos.consolidation.dual_write_enabled', true)
                && (string) $lockedActivity->{$pathColumn} === (string) $current->{$pathColumn}) {
                foreach ([
                    'blob_path' => $blobPath, 'blob_estado' => 'verified', 'blob_sha256' => $sha256,
                    'blob_size' => $size, 'blob_verificada_at' => $now, 'blob_reintentar_at' => null,
                    'blob_ultimo_error' => null,
                ] as $suffix => $value) {
                    $lockedActivity->{$prefix . '_' . $suffix} = $value;
                }
                if ($prefix === 'foto' && empty($lockedActivity->foto_blob_copiada_at)) {
                    $lockedActivity->foto_blob_copiada_at = $now;
                }
                if ($lockedActivity->isDirty()) {
                    $lockedActivity->save();
                    $metrics->increment('mysql_writes');
                }
            }
            return true;
        }, 3);
        if (!$committed) $metrics->increment('stale_conflicts');
    }

    private function recordFailure(Model $row, string $prefix, \Throwable $error, ActividadFotoRunMetrics $metrics, bool $dryRun): void
    {
        if ($dryRun) {
            return;
        }
        $written = DB::transaction(function () use ($row, $prefix, $error, $metrics) {
            $activityId = $row instanceof ActividadFoto ? $row->actividad_id : $row->id;
            if (!Actividad::query()->lockForUpdate()->find($activityId)) return false;
            $current = $row instanceof ActividadFoto
                ? ActividadFoto::query()->lockForUpdate()->find($row->id)
                : Actividad::query()->find($row->id);
            if (!$current || ($current instanceof ActividadFoto && $current->foto_eliminada_at)
                || (string) $current->{$prefix . '_path'} !== (string) $row->{$prefix . '_path'}) return false;
            $attempts = (int) $current->{$prefix . '_blob_intentos'} + 1;
            $base = max(1, (int) config('actividad_fotos.pipeline.backoff_base_minutes', 15));
            $max = max($base, (int) config('actividad_fotos.pipeline.backoff_max_minutes', 1440));
            $minutes = min($max, $base * (2 ** min(10, max(0, $attempts - 1))));
            $current->forceFill([
                $prefix . '_blob_estado' => 'retry',
                $prefix . '_blob_intentos' => $attempts,
                $prefix . '_blob_reintentar_at' => now()->addMinutes($minutes),
                $prefix . '_blob_ultimo_error' => Str::limit($error->getMessage(), 4000, ''),
            ])->save();
            $metrics->increment('mysql_writes');
            return true;
        }, 3);
        if (!$written) $metrics->increment('stale_conflicts');
    }

    private function showPath(string $label, string $source, string $target): void
    {
        if ($this->mostradas++ < $this->mostrar) {
            $this->line("{$label}: {$source} -> fotos/{$target}");
        }
    }

    private function pipelineColumnsReady(): bool
    {
        $tables = ['actividad_fotos'];
        if ((bool) config('actividad_fotos.consolidation.legacy_pipeline_enabled', true)) {
            $tables[] = 'actividades';
        }
        foreach ($tables as $table) {
            foreach (['foto_blob_estado', 'foto_blob_sha256', 'foto_blob_verificada_at',
                         'foto_thumbnail_blob_estado', 'foto_thumbnail_blob_sha256',
                         'foto_thumbnail_blob_verificada_at'] as $column) {
                if (!Schema::hasColumn($table, $column)) {
                    return false;
                }
            }
        }
        return true;
    }
}
