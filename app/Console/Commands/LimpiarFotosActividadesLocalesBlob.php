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
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;
use ZipArchive;

class LimpiarFotosActividadesLocalesBlob extends Command
{
    protected $signature = 'actividades:fotos-limpiar-locales-blob
        {--force : Solicita eliminación; requiere además ACTIVIDAD_FOTOS_CLEANUP_ENABLED=true}
        {--limit= : Maximo total de rutas de originales y miniaturas}
        {--max-seconds= : Tiempo maximo de trabajo}
        {--memory-mb= : Memoria maxima aproximada}
        {--limpiar-zips : Procesa ZIPs archivados íntegramente respaldados}
        {--limpiar-cache-pdf : Elimina sólo cache PDF más antiguo que el TTL configurado}
        {--mostrar=30 : Maximo de rutas a mostrar}
        {--sin-lock : Uso interno del orquestador que ya posee el candado compartido}';

    protected $description = 'Limpia incrementalmente archivos locales sólo tras verificar todas sus referencias.';

    private array $processedPaths = [];
    private int $shown = 0;
    private int $showLimit = 30;

    public function handle(ActividadFotoBlobStorage $storage, ActividadFotoPipelineLock $pipelineLock): int
    {
        @set_time_limit(0);
        if ((bool) $this->option('sin-lock')) {
            return $this->executeCleanup($storage);
        }
        $lock = $pipelineLock->acquire();
        if ($lock === null) {
            $this->warn('Pipeline de fotos ocupado; no se inició otra limpieza.');
            return self::FAILURE;
        }
        try {
            return $this->executeCleanup($storage);
        } finally {
            $lock->release();
        }
    }

    private function executeCleanup(ActividadFotoBlobStorage $storage): int
    {
        if (!$this->pipelineColumnsReady()) {
            $this->error('Faltan columnas del pipeline incremental.');
            return self::FAILURE;
        }
        if (!$storage->usesAzure()) {
            $this->error('Azure fotos no está activo; no se realizó ningún cambio.');
            return self::FAILURE;
        }

        $requestedForce = (bool) $this->option('force');
        $force = $requestedForce && (bool) config('actividad_fotos.cleanup.enabled', false);
        if ($requestedForce && !$force) {
            $this->warn('Eliminación bloqueada: ACTIVIDAD_FOTOS_CLEANUP_ENABLED debe ser true además de --force.');
        }

        $limit = max(1, (int) ($this->option('limit') ?? config('actividad_fotos.cleanup.limit', 500)));
        $maxSeconds = max(1, (int) ($this->option('max-seconds') ?: config('actividad_fotos.pipeline.max_seconds', 600)));
        $memoryMb = max(16, (int) ($this->option('memory-mb') ?: config('actividad_fotos.pipeline.memory_mb', 256)));
        $this->showLimit = max(0, (int) $this->option('mostrar'));
        $guard = new ActividadFotoResourceGuard($maxSeconds, $memoryMb);
        $metrics = new ActividadFotoRunMetrics();
        $storage->resetMetrics();
        $errors = 0;

        $queues = [
            [ActividadFoto::class, 'original'], [ActividadFoto::class, 'thumbnail'],
        ];
        if ((bool) config('actividad_fotos.consolidation.legacy_pipeline_enabled', true)) {
            $queues[] = [Actividad::class, 'original'];
            $queues[] = [Actividad::class, 'thumbnail'];
        }
        $base = intdiv($limit, count($queues));
        $remainder = $limit % count($queues);
        foreach ($queues as $index => [$modelClass, $kind]) {
            if ($guard->shouldStop()) {
                $metrics->set('resource_limit_reached', true);
                break;
            }
            $slot = $base + ($index < $remainder ? 1 : 0);
            if ($slot > 0) {
                $errors += $this->processFileQueue($modelClass, $kind, $slot, $storage, $guard, $metrics, $force);
            }
        }

        if ((bool) $this->option('limpiar-zips') && !$guard->shouldStop()) {
            $errors += $this->processZipQueue($storage, $guard, $metrics, $force);
        }
        if ((bool) $this->option('limpiar-cache-pdf') && !$guard->shouldStop()) {
            $errors += $this->processPdfCache($guard, $metrics, $force);
        }

        $result = $metrics->finish($this->getName(), $storage->metrics());
        $this->line('METRICAS_JSON=' . json_encode($result, JSON_UNESCAPED_SLASHES));
        $this->info(sprintf(
            'Rutas revisadas: %d; seguras: %d; borradas: %d; bloqueadas: %d; errores: %d.',
            $result['processed'] ?? 0,
            $result['safe'] ?? 0,
            $result['deleted'] ?? 0,
            $result['unsafe'] ?? 0,
            $errors
        ));
        if (!$force) {
            $this->warn('Modo reporte: no se eliminó ni se actualizó ningún archivo o registro.');
        }
        return $errors === 0 ? self::SUCCESS : self::FAILURE;
    }

    private function processFileQueue(
        string $modelClass,
        string $kind,
        int $limit,
        ActividadFotoBlobStorage $storage,
        ActividadFotoResourceGuard $guard,
        ActividadFotoRunMetrics $metrics,
        bool $force
    ): int {
        $prefix = $kind === 'thumbnail' ? 'foto_thumbnail' : 'foto';
        $localState = $kind === 'thumbnail' ? 'foto_thumbnail_local_estado' : 'foto_local_estado';
        $query = $modelClass::query()
            ->where($prefix . '_blob_estado', 'verified')
            ->where($localState, 'pending')
            ->whereNotNull($prefix . '_path')
            ->where($prefix . '_path', '<>', '')
            ->orderBy('id')
            ->limit($limit);
        if ($modelClass === ActividadFoto::class) {
            $query->whereNull('foto_eliminada_at');
        }

        $errors = 0;
        foreach ($query->get() as $row) {
            if ($guard->shouldStop()) {
                $metrics->set('resource_limit_reached', true);
                break;
            }
            $path = $storage->normalizeLocalPath((string) $row->{$prefix . '_path'});
            if ($path === '' || isset($this->processedPaths[$kind . '|' . $path])) {
                continue;
            }
            $this->processedPaths[$kind . '|' . $path] = true;
            $metrics->increment('processed');
            try {
                $this->processSharedPath($path, $kind, $storage, $metrics, $force);
            } catch (\Throwable $e) {
                $errors++;
                $metrics->increment('errors');
                $this->error("{$path}: {$e->getMessage()}");
            }
        }
        return $errors;
    }

    private function processSharedPath(
        string $path,
        string $kind,
        ActividadFotoBlobStorage $storage,
        ActividadFotoRunMetrics $metrics,
        bool $force
    ): void {
        $disk = Storage::disk('public');
        $refs = $this->referencesForLocalPath($path, $kind);
        if ($refs->isEmpty()) {
            $metrics->increment('unsafe');
            return;
        }

        if (!$disk->exists($path)) {
            $metrics->increment('already_absent');
            if ($force) {
                $this->markLocalState($path, $kind, 'absent');
                $metrics->increment('mysql_writes', 2);
            }
            return;
        }

        $absolute = $disk->path($path);
        $sha256 = hash_file('sha256', $absolute);
        $size = (int) filesize($absolute);
        if (!$this->allReferencesValid($refs, $kind, $sha256, $size, $storage, $force)) {
            $metrics->increment('unsafe');
            $this->show('Bloqueada', $path);
            return;
        }

        $metrics->increment('safe');
        $metrics->increment('bytes_reclaimable', $size);
        $this->show($force ? 'Borrando' : 'Borraría', $path);
        if (!$force) {
            return;
        }
        if (!$disk->delete($path)) {
            throw new \RuntimeException('No se pudo eliminar el archivo local.');
        }
        $this->markLocalState($path, $kind, 'deleted');
        $metrics->increment('deleted');
        $metrics->increment('bytes_deleted', $size);
        $metrics->increment('mysql_writes', 2);
    }

    private function referencesForLocalPath(string $path, string $kind): Collection
    {
        $prefix = $kind === 'thumbnail' ? 'foto_thumbnail' : 'foto';
        $columns = ['id', $prefix . '_blob_path', $prefix . '_blob_estado', $prefix . '_blob_sha256', $prefix . '_blob_size'];
        $refs = ActividadFoto::query()->where($prefix . '_path', $path)->get($columns)
            ->map(fn ($row) => ['type' => 'photo', 'row' => $row]);
        if ((bool) config('actividad_fotos.consolidation.legacy_pipeline_enabled', true)) {
            $refs = $refs->concat(Actividad::query()->where($prefix . '_path', $path)->get($columns)
                ->map(fn ($row) => ['type' => 'activity', 'row' => $row]));
        }
        return $refs;
    }

    private function allReferencesValid(
        Collection $refs,
        string $kind,
        string $sha256,
        int $size,
        ActividadFotoBlobStorage $storage,
        bool $repairMetadata
    ): bool {
        $prefix = $kind === 'thumbnail' ? 'foto_thumbnail' : 'foto';
        foreach ($refs as $ref) {
            $row = $ref['row'];
            if ($row->{$prefix . '_blob_estado'} !== 'verified'
                || !hash_equals($sha256, strtolower((string) $row->{$prefix . '_blob_sha256'}))
                || (int) $row->{$prefix . '_blob_size'} !== $size
                || empty($row->{$prefix . '_blob_path'})) {
                return false;
            }
            $verification = $storage->verifyIntegrity(
                (string) $row->{$prefix . '_blob_path'},
                $sha256,
                $size,
                $repairMetadata
            );
            if (!$verification['ok']) {
                return false;
            }
        }
        return true;
    }

    private function markLocalState(string $path, string $kind, string $state): void
    {
        $prefix = $kind === 'thumbnail' ? 'foto_thumbnail' : 'foto';
        $stateColumn = $kind === 'thumbnail' ? 'foto_thumbnail_local_estado' : 'foto_local_estado';
        $deletedAt = $kind === 'thumbnail' ? 'foto_thumbnail_local_eliminada_at' : 'foto_local_eliminada_at';
        $values = [$stateColumn => $state, $deletedAt => now()];
        ActividadFoto::query()->where($prefix . '_path', $path)->update($values);
        if ((bool) config('actividad_fotos.consolidation.legacy_pipeline_enabled', true)) {
            Actividad::query()->where($prefix . '_path', $path)->update($values);
        }
    }

    private function processZipQueue(
        ActividadFotoBlobStorage $storage,
        ActividadFotoResourceGuard $guard,
        ActividadFotoRunMetrics $metrics,
        bool $force
    ): int {
        $limit = max(1, (int) config('actividad_fotos.cleanup.zip_limit', 25));
        $paths = ActividadFoto::query()
            ->where('foto_zip_local_estado', 'pending')
            ->whereNotNull('foto_archivo_zip_path')
            ->select('foto_archivo_zip_path')->groupBy('foto_archivo_zip_path')->limit($limit)->pluck('foto_archivo_zip_path');
        if ((bool) config('actividad_fotos.consolidation.legacy_pipeline_enabled', true)) {
            $paths = $paths->concat(Actividad::query()
                ->where('foto_zip_local_estado', 'pending')->whereNotNull('foto_archivo_zip_path')
                ->select('foto_archivo_zip_path')->groupBy('foto_archivo_zip_path')->limit($limit)->pluck('foto_archivo_zip_path'));
        }
        $paths = $paths->unique()->take($limit);
        $errors = 0;
        foreach ($paths as $rawPath) {
            if ($guard->shouldStop()) {
                $metrics->set('resource_limit_reached', true);
                break;
            }
            try {
                $this->processZip((string) $rawPath, $storage, $metrics, $force);
            } catch (\Throwable $e) {
                $errors++;
                $metrics->increment('errors');
                $this->error("ZIP {$rawPath}: {$e->getMessage()}");
            }
        }
        return $errors;
    }

    private function processZip(string $rawPath, ActividadFotoBlobStorage $storage, ActividadFotoRunMetrics $metrics, bool $force): void
    {
        $disk = Storage::disk('public');
        $path = $storage->normalizeLocalPath($rawPath);
        $metrics->increment('zips_processed');
        if (!$disk->exists($path)) {
            if ($force) {
                $this->markZipState($rawPath, 'absent');
                $metrics->increment('mysql_writes', 2);
            }
            return;
        }
        if (!class_exists(ZipArchive::class)) {
            throw new \RuntimeException('ZipArchive no está disponible.');
        }

        $photoRefs = ActividadFoto::query()->with('actividad')
            ->where('foto_archivo_zip_path', $rawPath)->whereNotNull('foto_path')->get();
        $activityRefs = (bool) config('actividad_fotos.consolidation.legacy_pipeline_enabled', true)
            ? Actividad::query()->where('foto_archivo_zip_path', $rawPath)->whereNotNull('foto_path')->get()
            : collect();
        if ($photoRefs->isEmpty() && $activityRefs->isEmpty()) {
            $metrics->increment('unsafe');
            return;
        }

        $zip = new ZipArchive();
        if ($zip->open($disk->path($path)) !== true) {
            throw new \RuntimeException('No se pudo abrir.');
        }
        try {
            foreach ($photoRefs->concat($activityRefs) as $ref) {
                $activity = $ref instanceof ActividadFoto ? $ref->actividad : $ref;
                if (!$activity || $ref->foto_blob_estado !== 'verified' || empty($ref->foto_blob_sha256)
                    || empty($ref->foto_blob_path) || (int) $ref->foto_blob_size <= 0) {
                    $metrics->increment('unsafe');
                    return;
                }
                $entry = $this->findZipEntry($zip, $activity, $ref instanceof ActividadFoto ? $ref : null);
                if ($entry === null) {
                    $metrics->increment('unsafe');
                    return;
                }
                $stream = $zip->getStream($entry);
                if ($stream === false) {
                    $metrics->increment('unsafe');
                    return;
                }
                $context = hash_init('sha256');
                $size = 0;
                while (!feof($stream)) {
                    $chunk = fread($stream, 1024 * 1024);
                    if ($chunk === false) {
                        fclose($stream);
                        throw new \RuntimeException('No se pudo leer una entrada.');
                    }
                    $size += strlen($chunk);
                    hash_update($context, $chunk);
                }
                fclose($stream);
                $sha256 = hash_final($context);
                if (!hash_equals(strtolower((string) $ref->foto_blob_sha256), $sha256)
                    || (int) $ref->foto_blob_size !== $size
                    || !$storage->verifyIntegrity((string) $ref->foto_blob_path, $sha256, $size, $force)['ok']) {
                    $metrics->increment('unsafe');
                    return;
                }
            }
        } finally {
            $zip->close();
        }

        $bytes = (int) $disk->size($path);
        $metrics->increment('safe');
        $metrics->increment('bytes_reclaimable', $bytes);
        $this->show($force ? 'Borrando ZIP' : 'Borraría ZIP', $path);
        if ($force) {
            if (!$disk->delete($path)) {
                throw new \RuntimeException('No se pudo eliminar.');
            }
            $this->markZipState($rawPath, 'deleted');
            $metrics->increment('zips_deleted');
            $metrics->increment('bytes_deleted', $bytes);
            $metrics->increment('mysql_writes', 2);
        }
    }

    private function markZipState(string $rawPath, string $state): void
    {
        $values = ['foto_zip_local_estado' => $state, 'foto_zip_local_eliminada_at' => now()];
        ActividadFoto::query()->where('foto_archivo_zip_path', $rawPath)->update($values);
        if ((bool) config('actividad_fotos.consolidation.legacy_pipeline_enabled', true)) {
            Actividad::query()->where('foto_archivo_zip_path', $rawPath)->update($values);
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

    private function processPdfCache(ActividadFotoResourceGuard $guard, ActividadFotoRunMetrics $metrics, bool $force): int
    {
        $disk = Storage::disk('public');
        $directory = 'actividades/pdf_cache';
        if (!$disk->exists($directory)) {
            return 0;
        }
        $ttl = max(1, (int) config('actividad_fotos.cleanup.pdf_cache_ttl_hours', 48));
        $limit = max(1, (int) config('actividad_fotos.cleanup.pdf_cache_limit', 500));
        $cutoff = now()->subHours($ttl)->timestamp;
        $processed = 0;
        foreach ($disk->allFiles($directory) as $path) {
            if ($processed >= $limit || $guard->shouldStop()) {
                break;
            }
            if ($disk->lastModified($path) > $cutoff) {
                continue;
            }
            $processed++;
            $bytes = (int) $disk->size($path);
            $metrics->increment('pdf_cache_expired');
            $metrics->increment('bytes_reclaimable', $bytes);
            $this->show($force ? 'Borrando cache PDF vencida' : 'Borraría cache PDF vencida', $path);
            if ($force && $disk->delete($path)) {
                $metrics->increment('pdf_cache_deleted');
                $metrics->increment('bytes_deleted', $bytes);
            }
        }
        return 0;
    }

    private function show(string $label, string $path): void
    {
        if ($this->shown++ < $this->showLimit) {
            $this->line("{$label}: {$path}");
        }
    }

    private function pipelineColumnsReady(): bool
    {
        $tables = ['actividad_fotos'];
        if ((bool) config('actividad_fotos.consolidation.legacy_pipeline_enabled', true)) {
            $tables[] = 'actividades';
        }
        foreach ($tables as $table) {
            foreach (['foto_blob_estado', 'foto_blob_sha256', 'foto_local_estado',
                         'foto_thumbnail_blob_estado', 'foto_thumbnail_blob_sha256',
                         'foto_thumbnail_local_estado', 'foto_zip_local_estado'] as $column) {
                if (!Schema::hasColumn($table, $column)) {
                    return false;
                }
            }
        }
        return true;
    }
}
