<?php

namespace App\Services\Fotos;

use App\Models\Actividad;
use App\Models\ActividadFoto;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;

class ActividadFotoPrincipalService
{
    public const MIRROR_FIELDS = [
        'foto_path', 'foto_blob_path', 'foto_nombre_original', 'foto_hash',
        'foto_thumbnail_path', 'foto_thumbnail_blob_path', 'foto_blob_copiada_at',
        'foto_archivo_zip_path', 'foto_archivada_at', 'foto_eliminada_at',
        'foto_blob_estado', 'foto_blob_sha256', 'foto_blob_size',
        'foto_blob_verificada_at', 'foto_blob_intentos', 'foto_blob_reintentar_at',
        'foto_blob_ultimo_error', 'foto_local_estado', 'foto_local_eliminada_at',
        'foto_thumbnail_blob_estado', 'foto_thumbnail_blob_sha256',
        'foto_thumbnail_blob_size', 'foto_thumbnail_blob_verificada_at',
        'foto_thumbnail_blob_intentos', 'foto_thumbnail_blob_reintentar_at',
        'foto_thumbnail_blob_ultimo_error', 'foto_thumbnail_local_estado',
        'foto_thumbnail_local_eliminada_at', 'foto_zip_local_estado',
        'foto_zip_local_eliminada_at',
    ];

    public function principal(Actividad $actividad, bool $allowLegacyFallback = true): ?ActividadFoto
    {
        if ($allowLegacyFallback
            && (string) config('actividad_fotos.consolidation.read_mode', 'hybrid') === 'legacy'
            && $this->legacyHasReference($actividad)) {
            return $this->legacyAsPhoto($actividad);
        }
        $photos = $this->loadedPhotos($actividad);
        if ($photos !== null) {
            $principal = $this->selectFrom($photos);
        } else {
            $query = $actividad->fotosTodas();
            if (Schema::hasColumn('actividad_fotos', 'es_principal')) {
                $query->orderByDesc('es_principal');
            }
            $principal = $query
                ->orderByRaw('CASE WHEN foto_eliminada_at IS NULL AND foto_archivada_at IS NULL THEN 0 WHEN foto_eliminada_at IS NULL THEN 1 ELSE 2 END')
                ->orderBy('orden')->orderBy('id')->first();
        }

        if ($principal || !$allowLegacyFallback || !$this->legacyHasReference($actividad)) {
            return $principal;
        }

        return $this->legacyAsPhoto($actividad);
    }

    public function selectFrom(Collection $photos): ?ActividadFoto
    {
        return $photos->sortBy(function (ActividadFoto $photo): string {
            $state = $photo->foto_eliminada_at ? 2 : ($photo->foto_archivada_at ? 1 : 0);
            return sprintf('%d-%d-%010d-%020d', $photo->es_principal ? 0 : 1, $state, (int) $photo->orden, (int) $photo->id);
        })->first();
    }

    public function syncLegacyMirror(Actividad $actividad, ?ActividadFoto $principal = null, bool $force = false): bool
    {
        if (!$force && !(bool) config('actividad_fotos.consolidation.dual_write_enabled', true)) {
            return false;
        }

        $principal = $principal ?: $this->principal($actividad, false);
        $values = [];
        foreach (self::MIRROR_FIELDS as $field) {
            $values[$field] = $principal ? $principal->getAttribute($field) : null;
        }
        $actividad->fill($values);
        if (!$actividad->isDirty(array_keys($values))) {
            return false;
        }
        return $actividad->save();
    }

    public function ensurePrincipal(Actividad $actividad): ?ActividadFoto
    {
        if (!Schema::hasColumn('actividad_fotos', 'es_principal')) {
            return $actividad->fotosTodas()->whereNull('foto_eliminada_at')
                ->orderBy('orden')->orderBy('id')->first();
        }
        $current = $actividad->fotosTodas()->where('es_principal', true)->whereNull('foto_eliminada_at')->first();
        if ($current) {
            return $current;
        }
        $target = $actividad->fotosTodas()
            ->whereNull('foto_eliminada_at')
            ->orderByRaw('CASE WHEN foto_archivada_at IS NULL THEN 0 ELSE 1 END')
            ->orderBy('orden')->orderBy('id')->first();
        if (!$target) {
            return null;
        }
        $actividad->fotosTodas()->where('es_principal', true)
            ->update(['es_principal' => false, 'principal_actividad_id' => null]);
        $target->forceFill([
            'es_principal' => true,
            'principal_actividad_id' => $actividad->id,
        ])->save();
        return $target;
    }

    public function legacyProjection(Actividad $actividad): array
    {
        $photo = $this->principal(
            $actividad,
            (string) config('actividad_fotos.consolidation.read_mode', 'hybrid') !== 'canonical'
        );
        $values = [];
        foreach (self::MIRROR_FIELDS as $field) {
            $values[$field] = $photo ? $photo->getAttribute($field) : null;
        }
        return $values;
    }

    public function legacyHasReference(Actividad $actividad): bool
    {
        foreach (['foto_path', 'foto_blob_path', 'foto_thumbnail_path', 'foto_thumbnail_blob_path', 'foto_archivo_zip_path', 'foto_hash'] as $field) {
            if (trim((string) $actividad->getAttribute($field)) !== '') {
                return true;
            }
        }
        return false;
    }

    private function loadedPhotos(Actividad $actividad): ?Collection
    {
        if ($actividad->relationLoaded('fotosTodas')) {
            return $actividad->getRelation('fotosTodas');
        }
        if ($actividad->relationLoaded('fotos')) {
            return $actividad->getRelation('fotos');
        }
        return null;
    }

    private function legacyAsPhoto(Actividad $actividad): ActividadFoto
    {
        $photo = new ActividadFoto();
        $photo->id = null;
        $photo->actividad_id = $actividad->id;
        $photo->orden = 0;
        foreach (self::MIRROR_FIELDS as $field) {
            $photo->setAttribute($field, $actividad->getAttribute($field));
        }
        $photo->setRelation('actividad', $actividad);
        return $photo;
    }
}
