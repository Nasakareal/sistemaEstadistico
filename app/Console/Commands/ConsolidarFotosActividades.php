<?php

namespace App\Console\Commands;

use App\Models\Actividad;
use App\Models\ActividadFoto;
use App\Models\ActividadFotoConsolidacion;
use App\Services\Fotos\ActividadFotoPipelineLock;
use App\Services\Fotos\ActividadFotoPrincipalService;
use App\Services\Fotos\ActividadFotoResourceGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class ConsolidarFotosActividades extends Command
{
    protected $signature = 'actividades:fotos-consolidar
        {--execute : Aplica cambios; sin esta opción sólo clasifica}
        {--limit= : Máximo de actividades}
        {--after-id=0 : Reanuda después de este id}
        {--max-seconds=300 : Tiempo máximo}
        {--memory-mb=128 : Memoria máxima aproximada}
        {--activity-id= : Procesa exclusivamente una actividad}
        {--principal-photo-id= : Resolución manual: elige una hija existente}
        {--import-legacy : Resolución manual: importa la referencia legacy divergente}
        {--recheck-resolved-unique : Pasa a revisión explícita vinculaciones unique_match anteriores a evidencia v2}
        {--json : Emite resumen JSON}
        {--sin-lock : Uso interno/pruebas}';

    protected $description = 'Consolida referencias legacy en actividad_fotos de forma idempotente y auditable.';

    private array $metrics = [
        'scanned' => 0, 'legacy_only' => 0, 'unique_match' => 0,
        'multiple_match' => 0, 'divergent' => 0, 'inserted' => 0,
        'linked' => 0, 'manual' => 0, 'review_required' => 0, 'skipped' => 0, 'errors' => 0,
    ];

    private int $lastProcessedId = 0;

    public function handle(ActividadFotoPipelineLock $pipelineLock, ActividadFotoPrincipalService $principals): int
    {
        $this->metrics = [
            'scanned' => 0, 'legacy_only' => 0, 'unique_match' => 0,
            'multiple_match' => 0, 'divergent' => 0, 'inserted' => 0,
            'linked' => 0, 'manual' => 0, 'review_required' => 0,
            'skipped' => 0, 'errors' => 0,
        ];
        $this->lastProcessedId = 0;

        if (!$this->schemaReady()) {
            $this->error('Ejecuta primero las migraciones de consolidación.');
            return self::FAILURE;
        }

        $lock = null;
        if (!$this->option('sin-lock')) {
            $lock = $pipelineLock->acquire();
            if ($lock === null) {
                $this->error('Pipeline de fotografías ocupado.');
                return self::FAILURE;
            }
        }

        try {
            $query = Actividad::query()
                ->where('id', '>', (int) $this->option('after-id'))
                ->where(function ($q) {
                    foreach (['foto_path', 'foto_blob_path', 'foto_thumbnail_path', 'foto_thumbnail_blob_path', 'foto_archivo_zip_path', 'foto_hash'] as $field) {
                        $q->orWhereNotNull($field);
                    }
                })
                ->orderBy('id');

            if ($id = (int) $this->option('activity-id')) {
                $query->whereKey($id);
            } elseif ($this->option('recheck-resolved-unique')) {
                $query->whereExists(function ($sub) {
                    $sub->selectRaw('1')->from('actividad_foto_consolidaciones as afc')
                        ->whereColumn('afc.actividad_id', 'actividades.id')
                        ->where('afc.estado', 'resolved')
                        ->where('afc.clasificacion', 'unique_match');
                });
            } else {
                // Los casos manual_required siguen siendo trabajo pendiente y
                // deben reevaluarse si una captura concurrente elimina la
                // ambigüedad. Sólo se omiten resoluciones todavía vigentes.
                $query->whereNotExists(function ($sub) {
                    $sub->selectRaw('1')->from('actividad_foto_consolidaciones as afc')
                        ->whereColumn('afc.actividad_id', 'actividades.id')
                        ->where('afc.estado', 'resolved')
                        ->whereColumn('afc.updated_at', '>=', 'actividades.updated_at');
                });
            }

            $limit = max(1, (int) ($this->option('limit') ?: config('actividad_fotos.consolidation.limit', 500)));
            $guard = new ActividadFotoResourceGuard((int) $this->option('max-seconds'), (int) $this->option('memory-mb'));
            foreach ($query->limit($limit)->pluck('id') as $activityId) {
                if ($guard->shouldStop()) break;
                $this->lastProcessedId = (int) $activityId;
                try {
                    $this->process((int) $activityId, $principals);
                } catch (\Throwable $e) {
                    $this->metrics['errors']++;
                    $this->error("Actividad {$activityId}: {$e->getMessage()}");
                    if ($this->option('execute')) {
                        $this->recordFailure((int) $activityId, $e);
                    }
                }
            }

            $summary = array_merge($this->metrics, ['last_id' => $this->lastProcessedId()]);
            $this->line($this->option('json') ? json_encode($summary, JSON_UNESCAPED_SLASHES) : 'Métricas: ' . json_encode($summary));
            return $this->metrics['errors'] === 0 ? self::SUCCESS : self::FAILURE;
        } finally {
            if ($lock) {
                $lock->release();
            }
        }
    }

    private function process(int $activityId, ActividadFotoPrincipalService $principals): void
    {
        $this->metrics['scanned']++;
        $execute = (bool) $this->option('execute');
        $manualPhotoId = (int) $this->option('principal-photo-id');
        $importLegacy = (bool) $this->option('import-legacy');

        DB::transaction(function () use ($activityId, $principals, $execute, $manualPhotoId, $importLegacy) {
            $activity = Actividad::query()->lockForUpdate()->findOrFail($activityId);
            $photos = ActividadFoto::query()->where('actividad_id', $activityId)->lockForUpdate()->orderBy('orden')->orderBy('id')->get();
            $fingerprint = $this->fingerprint($activity);
            $legacyIdentity = $this->identitySnapshot($activity);
            $previousAudit = ActividadFotoConsolidacion::query()->where('actividad_id', $activityId)->lockForUpdate()->first();

            if ($this->option('recheck-resolved-unique')) {
                $detail = (array) optional($previousAudit)->detalle;
                if (!$previousAudit || $previousAudit->estado !== 'resolved' || $previousAudit->clasificacion !== 'unique_match'
                    || (int) ($detail['evidence_version'] ?? 0) >= 2) {
                    $this->metrics['skipped']++;
                    return;
                }
                $this->metrics['review_required']++;
                if ($execute) {
                    $this->markLegacyUniqueForExplicitReview($previousAudit);
                }
                return;
            }

            $previousDetail = (array) optional($previousAudit)->detalle;
            if ($previousAudit && $previousAudit->estado === 'manual_required'
                && !empty($previousDetail['requires_explicit_resolution'])
                && !$manualPhotoId && !$importLegacy) {
                $this->metrics['review_required']++;
                return;
            }

            $evidence = $photos->mapWithKeys(fn (ActividadFoto $photo) => [
                $photo->id => $this->compareEvidence($activity, $photo),
            ]);
            $matches = $photos->filter(fn (ActividadFoto $photo) => ($evidence[$photo->id]['status'] ?? '') === 'match')->values();

            if ($manualPhotoId || $importLegacy) {
                if (!$execute || !(int) $this->option('activity-id')) {
                    throw new \RuntimeException('La resolución manual requiere --execute y --activity-id.');
                }
                if ($importLegacy) {
                    if (!empty($previousDetail['requires_explicit_resolution'])) {
                        throw new \RuntimeException('La referencia legacy original ya fue sobrescrita; use --principal-photo-id, no --import-legacy.');
                    }
                    $previous = ActividadFotoConsolidacion::query()
                        ->where('actividad_id', $activity->id)
                        ->where('estado', 'resolved')
                        ->where('origen_fingerprint', $fingerprint)
                        ->first();
                    $target = $previous
                        ? $photos->firstWhere('id', (int) $previous->actividad_foto_id)
                        : null;
                    $target = $target ?: $this->insertLegacy($activity, $photos);
                } else {
                    $target = $photos->firstWhere('id', $manualPhotoId);
                }
                if (!$target) {
                    throw new \RuntimeException('La fotografía elegida no pertenece a la actividad.');
                }
                if ($target->foto_eliminada_at) {
                    throw new \RuntimeException('Una fotografía eliminada no puede convertirse en principal.');
                }
                $this->setPrincipal($activity, $target, $principals);
                $this->audit($activity, 'manual', 'resolved', $target, $fingerprint, ['selected_by_option' => true]);
                $this->metrics['manual']++;
                return;
            }

            if ($photos->isEmpty()) {
                $classification = 'legacy_only';
                $this->metrics[$classification]++;
                if ($execute) {
                    $target = $this->insertLegacy($activity, $photos);
                    if (!$target->foto_eliminada_at) {
                        $this->setPrincipal($activity, $target, $principals);
                    }
                    $this->audit($activity, $classification, 'resolved', $target, $fingerprint, [
                        'evidence_version' => 2,
                        'legacy_identity' => $legacyIdentity,
                        'inactive_legacy' => (bool) $target->foto_eliminada_at,
                    ]);
                    $this->metrics['inserted']++;
                }
                return;
            }

            if ($matches->count() === 1) {
                $classification = 'unique_match';
                $this->metrics[$classification]++;
                if ($execute) {
                    $target = $matches->first();
                    $this->setPrincipal($activity, $target, $principals);
                    $this->audit($activity, $classification, 'resolved', $target, $fingerprint, [
                        'evidence_version' => 2,
                        'legacy_identity' => $legacyIdentity,
                        'match_evidence' => $evidence[$target->id],
                    ]);
                    $this->metrics['linked']++;
                }
                return;
            }

            $classification = $matches->count() > 1 ? 'multiple_match' : 'divergent';
            $this->metrics[$classification]++;
            if ($execute) {
                $this->audit($activity, $classification, 'manual_required', null, $fingerprint, [
                    'candidate_photo_ids' => $matches->pluck('id')->all(),
                    'auxiliary_photo_ids' => $evidence->filter(fn ($item) => ($item['status'] ?? '') === 'auxiliary')->keys()->values()->all(),
                    'contradictory_photo_ids' => $evidence->filter(fn ($item) => ($item['status'] ?? '') === 'contradictory')->keys()->values()->all(),
                    'evidence_version' => 2,
                    'legacy_identity' => $legacyIdentity,
                    'evidence' => $evidence->all(),
                    'all_photo_ids' => $photos->pluck('id')->all(),
                ]);
            }
        }, 3);
    }

    private function insertLegacy(Actividad $activity, $photos): ActividadFoto
    {
        $values = ['actividad_id' => $activity->id, 'orden' => 0, 'created_by' => $activity->created_by, 'updated_by' => $activity->updated_by ?: $activity->created_by];
        foreach (ActividadFotoPrincipalService::MIRROR_FIELDS as $field) {
            $values[$field] = $activity->getAttribute($field);
        }
        // La definición histórica de actividad_fotos exige string. Una foto
        // archivada/blob-only usa cadena vacía sin inventar una ruta local.
        $values['foto_path'] = trim((string) ($values['foto_path'] ?? ''));
        // El destino Blob se reutiliza literalmente: no se hace HEAD, GET ni PUT.
        $values['es_principal'] = false;
        $values['principal_actividad_id'] = null;
        return ActividadFoto::query()->create($values);
    }

    private function setPrincipal(Actividad $activity, ActividadFoto $target, ActividadFotoPrincipalService $principals): void
    {
        $otherPrincipals = ActividadFoto::query()->where('actividad_id', $activity->id)->where('id', '<>', $target->id)
            ->where(function ($q) { $q->where('es_principal', true)->orWhereNotNull('principal_actividad_id'); });
        if ($otherPrincipals->exists()) {
            $otherPrincipals->update(['es_principal' => false, 'principal_actividad_id' => null]);
        }
        if (!$target->es_principal || (int) $target->principal_actividad_id !== (int) $activity->id) {
            $target->forceFill(['es_principal' => true, 'principal_actividad_id' => $activity->id])->save();
        }
        $principals->syncLegacyMirror($activity, $target);
    }

    private function compareEvidence(Actividad $activity, ActividadFoto $photo): array
    {
        if ($photo->foto_eliminada_at) {
            return ['status' => 'ineligible', 'reason' => 'deleted'];
        }
        if ($photo->foto_archivada_at && !$activity->foto_archivada_at) {
            return ['status' => 'ineligible', 'reason' => 'archived_state_conflict'];
        }

        $matched = [];
        $contradictions = [];
        $hashLeft = $this->identityValue('foto_hash', $activity->foto_hash);
        $hashRight = $this->identityValue('foto_hash', $photo->foto_hash);
        $hashComparable = $hashLeft !== '' && $hashRight !== '';

        foreach (['foto_path', 'foto_blob_path'] as $field) {
            $left = $this->identityValue($field, $activity->getAttribute($field));
            $right = $this->identityValue($field, $photo->getAttribute($field));
            if ($left === '' || $right === '') continue;
            if (hash_equals($left, $right)) {
                $matched[] = $field;
            } else {
                $contradictions[] = $field;
            }
        }

        $auxiliary = [];
        foreach (['foto_thumbnail_path', 'foto_thumbnail_blob_path'] as $field) {
            $left = $this->identityValue($field, $activity->getAttribute($field));
            $right = $this->identityValue($field, $photo->getAttribute($field));
            if ($left !== '' && $right !== '' && hash_equals($left, $right)) $auxiliary[] = $field;
        }

        if ($hashComparable) {
            if (!hash_equals($hashLeft, $hashRight)) {
                return ['status' => 'contradictory', 'matched' => $matched, 'contradictions' => array_merge(['foto_hash'], $contradictions), 'auxiliary' => $auxiliary];
            }
            // SHA-256 idéntico identifica el mismo contenido aunque la ruta
            // haya cambiado; las diferencias de ruta quedan auditadas.
            return ['status' => 'match', 'matched' => array_merge(['foto_hash'], $matched), 'contradictions' => [], 'path_disagreements' => $contradictions, 'auxiliary' => $auxiliary];
        }

        if ($contradictions) {
            return ['status' => 'contradictory', 'matched' => $matched, 'contradictions' => $contradictions, 'auxiliary' => $auxiliary];
        }
        if ($matched) {
            return ['status' => 'match', 'matched' => $matched, 'contradictions' => [], 'auxiliary' => $auxiliary];
        }
        if ($auxiliary) {
            return ['status' => 'auxiliary', 'matched' => [], 'contradictions' => [], 'auxiliary' => $auxiliary];
        }
        return ['status' => 'none', 'matched' => [], 'contradictions' => [], 'auxiliary' => []];
    }

    private function identitySnapshot(Actividad $activity): array
    {
        $values = [];
        foreach (['foto_hash', 'foto_path', 'foto_blob_path', 'foto_thumbnail_path', 'foto_thumbnail_blob_path', 'foto_archivada_at', 'foto_eliminada_at'] as $field) {
            $value = $activity->getAttribute($field);
            $values[$field] = $value instanceof \DateTimeInterface ? $value->format(DATE_ATOM) : $value;
        }
        return $values;
    }

    private function identityValue(string $field, $value): string
    {
        $value = trim((string) $value);
        if ($field === 'foto_hash') return strtolower($value);
        return ltrim(str_replace('\\', '/', $value), '/');
    }

    private function markLegacyUniqueForExplicitReview(ActividadFotoConsolidacion $audit): void
    {
        $originalFingerprint = (string) $audit->origen_fingerprint;
        $audit->forceFill([
            'clasificacion' => 'unique_match_review',
            'estado' => 'manual_required',
            'intentos' => ((int) $audit->intentos) + 1,
            'ultimo_error' => null,
            'detalle' => [
                'evidence_version' => 1,
                'requires_explicit_resolution' => true,
                'reason' => 'legacy_reference_was_overwritten_before_evidence_v2',
                'previous_photo_id' => $audit->actividad_foto_id,
                'original_fingerprint' => $originalFingerprint,
            ],
            'resuelto_at' => null,
        ])->save();
    }

    private function fingerprint(Actividad $activity): string
    {
        $values = [];
        foreach (ActividadFotoPrincipalService::MIRROR_FIELDS as $field) {
            $value = $activity->getAttribute($field);
            $values[$field] = $value instanceof \DateTimeInterface ? $value->format(DATE_ATOM) : $value;
        }
        return hash('sha256', json_encode($values, JSON_UNESCAPED_SLASHES));
    }

    private function audit(Actividad $activity, string $classification, string $state, ?ActividadFoto $photo, string $fingerprint, array $detail = []): void
    {
        $audit = ActividadFotoConsolidacion::query()->firstOrNew(['actividad_id' => $activity->id]);
        $detail = $detail ?: null;
        if ($audit->exists
            && (string) $audit->clasificacion === $classification
            && (string) $audit->estado === $state
            && (string) $audit->origen_fingerprint === $fingerprint
            && (int) $audit->actividad_foto_id === (int) optional($photo)->id
            && json_encode($audit->detalle) === json_encode($detail)
            && $audit->ultimo_error === null) {
            return;
        }
        $audit->fill([
            'actividad_foto_id' => optional($photo)->id,
            'clasificacion' => $classification,
            'estado' => $state,
            'origen_fingerprint' => $fingerprint,
            'intentos' => ((int) $audit->intentos) + 1,
            'ultimo_error' => null,
            'detalle' => $detail,
            'resuelto_at' => $state === 'resolved' ? now() : null,
        ])->save();
    }

    private function recordFailure(int $activityId, \Throwable $e): void
    {
        $activity = Actividad::query()->find($activityId);
        if (!$activity) return;
        $audit = ActividadFotoConsolidacion::query()->firstOrNew(['actividad_id' => $activityId]);
        if ($audit->exists && $audit->estado === 'manual_required'
            && !empty(((array) $audit->detalle)['requires_explicit_resolution'])) {
            return;
        }
        $audit->fill([
            'clasificacion' => 'error', 'estado' => 'retry',
            'origen_fingerprint' => $this->fingerprint($activity),
            'intentos' => ((int) $audit->intentos) + 1,
            'ultimo_error' => substr($e->getMessage(), 0, 2000),
            'detalle' => null,
        ])->save();
    }

    private function lastProcessedId(): int
    {
        return $this->lastProcessedId;
    }

    private function schemaReady(): bool
    {
        return Schema::hasTable('actividad_foto_consolidaciones')
            && Schema::hasColumn('actividad_fotos', 'es_principal')
            && Schema::hasColumn('actividad_fotos', 'principal_actividad_id');
    }
}
