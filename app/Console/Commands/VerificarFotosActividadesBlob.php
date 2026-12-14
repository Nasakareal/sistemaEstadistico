<?php

namespace App\Console\Commands;

use App\Models\ActividadFoto;
use App\Services\Fotos\ActividadFotoBlobStorage;
use App\Services\Fotos\ActividadFotoPipelineLock;
use App\Services\Fotos\ActividadFotoResourceGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class VerificarFotosActividadesBlob extends Command
{
    private int $staleConflicts = 0;

    protected $signature = 'actividades:fotos-verificar-blob
        {--limit= : Máximo de referencias}
        {--max-operations= : Presupuesto total HEAD/GET/metadata PUT}
        {--max-download-bytes= : Presupuesto de descarga}
        {--max-seconds=300 : Tiempo máximo}
        {--memory-mb=128 : Memoria máxima aproximada}
        {--include-existence-checked : Continúa con referencias que ya tienen HEAD exitoso}
        {--repair-metadata : Escribe SHA-256 como metadata sólo después de verificar}
        {--dry-run : Consulta como máximo el presupuesto, sin escribir MySQL ni metadata}
        {--sin-lock : Uso interno/pruebas}';

    protected $description = 'Verifica gradualmente existencia e integridad de blobs canónicos con presupuestos estrictos.';

    public function handle(ActividadFotoBlobStorage $storage, ActividadFotoPipelineLock $pipelineLock): int
    {
        if (!(bool) config('actividad_fotos.verification.enabled', false) && !$this->option('dry-run')) {
            $this->warn('Verificación deshabilitada: ACTIVIDAD_FOTOS_VERIFICATION_ENABLED=false.');
            return self::SUCCESS;
        }

        $lock = null;
        if (!$this->option('sin-lock')) {
            $lock = $pipelineLock->acquire();
            if ($lock === null) {
                $this->warn('Pipeline ocupado; verificación omitida.');
                return self::SUCCESS;
            }
        }

        try {
            $storage->resetMetrics();
            $limit = max(1, (int) ($this->option('limit') ?: config('actividad_fotos.verification.limit', 100)));
            $maxOps = max(1, (int) ($this->option('max-operations') ?: config('actividad_fotos.verification.max_operations', 100)));
            $maxBytes = max(0, (int) ($this->option('max-download-bytes') ?? config('actividad_fotos.verification.max_download_bytes', 104857600)));
            $states = $this->option('include-existence-checked')
                ? ['referenced', 'exists', 'retry']
                : ['referenced', 'retry'];
            $repair = (bool) $this->option('repair-metadata') && (bool) config('actividad_fotos.verification.repair_metadata', false) && !$this->option('dry-run');
            $processed = $verified = $exists = $missing = $errors = 0;
            $guard = new ActividadFotoResourceGuard((int) $this->option('max-seconds'), (int) $this->option('memory-mb'));

            foreach (['original', 'thumbnail'] as $kind) {
                if ($processed >= $limit || $this->operations($storage) >= $maxOps || $guard->shouldStop()) break;
                $prefix = $kind === 'thumbnail' ? 'foto_thumbnail' : 'foto';
                $remaining = $limit - $processed;
                $rows = ActividadFoto::query()
                    ->whereNotNull($prefix . '_blob_path')->where($prefix . '_blob_path', '<>', '')
                    ->whereIn($prefix . '_blob_estado', $states)
                    ->where(function ($query) use ($prefix) {
                        $query->where($prefix . '_blob_estado', '<>', 'retry')
                            ->orWhereNull($prefix . '_blob_reintentar_at')
                            ->orWhere($prefix . '_blob_reintentar_at', '<=', now());
                    })
                    ->orderBy('id')->limit($remaining)->get();

                foreach ($rows as $row) {
                    if ($processed >= $limit || $this->operations($storage) >= $maxOps || $guard->shouldStop()) break 2;
                    $processed++;
                    try {
                        $properties = $storage->inspect($row->{$prefix . '_blob_path'});
                        if ($properties === null) {
                            $missing++;
                            $this->persist($row, $prefix, 'missing', null, null, 'Blob no encontrado.');
                            continue;
                        }

                        [$sha, $size] = $this->expectedIntegrity($row, $prefix, $properties, $storage);
                        $metadataSha = strtolower((string) ($properties['sha256'] ?? ''));
                        if ($sha !== '' && $metadataSha !== '' && hash_equals($sha, $metadataSha) && $size === (int) $properties['size']) {
                            $verified++;
                            $this->persist($row, $prefix, 'verified', $sha, $size);
                            continue;
                        }

                        $downloaded = (int) ($storage->metrics()['azure_bytes_downloaded'] ?? 0);
                        $needsOps = $repair ? 2 : 1; // GET y opcional metadata PUT.
                        if ($sha === '' || $this->operations($storage) + $needsOps > $maxOps
                            || $downloaded + (int) $properties['size'] > $maxBytes) {
                            $exists++;
                            $this->persist($row, $prefix, 'exists', null, (int) $properties['size']);
                            continue;
                        }

                        $result = $storage->verifyIntegrity((string) $row->{$prefix . '_blob_path'}, $sha, $size, $repair);
                        if ($result['ok']) {
                            $verified++;
                            $this->persist($row, $prefix, 'verified', $sha, $size);
                        } else {
                            $errors++;
                            $this->persist($row, $prefix, 'invalid', $sha, $size, (string) ($result['reason'] ?? 'Fallo de integridad.'));
                        }
                    } catch (\Throwable $e) {
                        $errors++;
                        $this->persist($row, $prefix, 'retry', null, null, $e->getMessage());
                    }
                }
            }

            $staleConflicts = $this->staleConflicts;
            $metrics = array_merge(compact('processed', 'verified', 'exists', 'missing', 'errors', 'staleConflicts'), $storage->metrics());
            $this->line(json_encode($metrics, JSON_UNESCAPED_SLASHES));
            return $errors === 0 ? self::SUCCESS : self::FAILURE;
        } finally {
            if ($lock) $lock->release();
        }
    }

    private function expectedIntegrity(ActividadFoto $row, string $prefix, array $properties, ActividadFotoBlobStorage $storage): array
    {
        $sha = strtolower(trim((string) $row->{$prefix . '_blob_sha256'}));
        if ($sha === '' && $prefix === 'foto' && preg_match('/^[a-f0-9]{64}$/i', (string) $row->foto_hash)) {
            $sha = strtolower((string) $row->foto_hash);
        }
        $size = (int) $row->{$prefix . '_blob_size'};
        $local = $storage->normalizeLocalPath((string) $row->{$prefix . '_path'});
        if ($local !== '' && Storage::disk('public')->exists($local)) {
            $absolute = Storage::disk('public')->path($local);
            $sha = hash_file('sha256', $absolute) ?: $sha;
            $size = (int) filesize($absolute);
        }
        if ($size <= 0) $size = (int) $properties['size'];
        return [$sha, $size];
    }

    private function persist(ActividadFoto $row, string $prefix, string $state, ?string $sha, ?int $size, ?string $error = null): void
    {
        if ($this->option('dry-run')) return;
        $written = DB::transaction(function () use ($row, $prefix, $state, $sha, $size, $error) {
            if (!\App\Models\Actividad::query()->lockForUpdate()->find($row->actividad_id)) return false;
            $current = ActividadFoto::query()->lockForUpdate()->find($row->id);
            if (!$current || $current->foto_eliminada_at
                || (string) $current->{$prefix . '_path'} !== (string) $row->{$prefix . '_path'}
                || (string) $current->{$prefix . '_blob_path'} !== (string) $row->{$prefix . '_blob_path'}) return false;
            $values = [
                $prefix . '_blob_estado' => $state,
                $prefix . '_blob_ultimo_error' => $error,
                $prefix . '_blob_intentos' => ((int) $current->{$prefix . '_blob_intentos'}) + 1,
            ];
            if ($state === 'retry') {
                $attempts = (int) $values[$prefix . '_blob_intentos'];
                $base = max(1, (int) config('actividad_fotos.pipeline.backoff_base_minutes', 15));
                $max = max($base, (int) config('actividad_fotos.pipeline.backoff_max_minutes', 1440));
                $values[$prefix . '_blob_reintentar_at'] = now()->addMinutes(
                    min($max, $base * (2 ** min(10, max(0, $attempts - 1))))
                );
            } else {
                $values[$prefix . '_blob_reintentar_at'] = null;
            }
            if ($sha !== null) $values[$prefix . '_blob_sha256'] = $sha;
            if ($size !== null) $values[$prefix . '_blob_size'] = $size;
            if ($state === 'verified') $values[$prefix . '_blob_verificada_at'] = now();
            $current->forceFill($values)->save();
            return true;
        }, 3);
        if (!$written) $this->staleConflicts++;
    }

    private function operations(ActividadFotoBlobStorage $storage): int
    {
        $m = $storage->metrics();
        return (int) ($m['azure_head'] ?? 0) + (int) ($m['azure_get'] ?? 0)
            + (int) ($m['azure_put'] ?? 0) + (int) ($m['azure_metadata_put'] ?? 0);
    }
}
