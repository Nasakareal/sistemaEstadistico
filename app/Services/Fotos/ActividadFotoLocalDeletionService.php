<?php

namespace App\Services\Fotos;

use App\Models\Actividad;
use App\Models\ActividadFoto;
use Illuminate\Support\Facades\Storage;

class ActividadFotoLocalDeletionService
{
    public function deletePhoto(ActividadFoto $photo): array
    {
        $deleted = $shared = $missing = 0;
        foreach ([
            ['column' => 'foto_path', 'path' => $photo->foto_path],
            ['column' => 'foto_thumbnail_path', 'path' => $photo->foto_thumbnail_path],
        ] as $item) {
            $path = trim((string) $item['path']);
            if ($path === '') continue;
            $otherChild = ActividadFoto::query()->where($item['column'], $path)
                ->where('id', '<>', $photo->id)->exists();
            $otherParent = Actividad::query()->where($item['column'], $path)
                ->where('id', '<>', $photo->actividad_id)->exists();
            if ($otherChild || $otherParent) {
                $shared++;
            } elseif (!Storage::disk('public')->exists($path)) {
                $missing++;
            } elseif (Storage::disk('public')->delete($path)) {
                $deleted++;
            }
        }
        return compact('deleted', 'shared', 'missing');
    }

    /**
     * Elimina sólo archivos de la actividad solicitada y sólo cuando ninguna
     * otra actividad los referencia. Nunca elimina blobs ni hace limpieza
     * retrospectiva.
     */
    public function deleteForActivity(Actividad $actividad): array
    {
        $actividad->loadMissing('fotosTodas');
        $paths = collect();
        foreach ($actividad->fotosTodas as $photo) {
            $paths->push(['kind' => 'original', 'path' => $photo->foto_path]);
            $paths->push(['kind' => 'thumbnail', 'path' => $photo->foto_thumbnail_path]);
        }
        $paths->push(['kind' => 'original', 'path' => $actividad->foto_path]);
        $paths->push(['kind' => 'thumbnail', 'path' => $actividad->foto_thumbnail_path]);

        $deleted = $shared = $missing = 0;
        foreach ($paths->filter(fn ($item) => trim((string) $item['path']) !== '')
            ->unique(fn ($item) => $item['kind'] . ':' . $item['path']) as $item) {
            $column = $item['kind'] === 'thumbnail' ? 'foto_thumbnail_path' : 'foto_path';
            $path = (string) $item['path'];
            $otherChild = ActividadFoto::query()->where($column, $path)
                ->where('actividad_id', '<>', $actividad->id)->exists();
            $otherParent = Actividad::query()->where($column, $path)
                ->where('id', '<>', $actividad->id)->exists();
            if ($otherChild || $otherParent) {
                $shared++;
                continue;
            }
            if (!Storage::disk('public')->exists($path)) {
                $missing++;
                continue;
            }
            if (Storage::disk('public')->delete($path)) {
                $deleted++;
            }
        }
        return compact('deleted', 'shared', 'missing');
    }
}
