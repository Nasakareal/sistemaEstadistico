<?php

namespace App\Http\Controllers;

use App\Models\Actividad;
use App\Models\ActividadFoto;
use App\Services\Fotos\ActividadFotoBlobStorage;
use App\Services\Fotos\ActividadFotoPrincipalService;

class ActividadFotoArchivoController extends Controller
{
    private ActividadFotoBlobStorage $storage;
    private ActividadFotoPrincipalService $principals;

    public function __construct(ActividadFotoBlobStorage $storage, ActividadFotoPrincipalService $principals)
    {
        $this->storage = $storage;
        $this->principals = $principals;
    }

    public function show(ActividadFoto $foto, string $tipo = 'original')
    {
        [$blobPath, $localPath] = $this->pathsForFoto($foto, $tipo);

        return $this->storage->response($blobPath, $localPath, $foto->foto_nombre_original ?: basename((string) $localPath));
    }

    public function principal(Actividad $actividad, string $tipo = 'original')
    {
        $actividad->loadMissing('fotosTodas');
        $foto = $this->principals->principal($actividad, true);
        abort_unless($foto, 404);
        [$blobPath, $localPath] = $this->pathsForFoto($foto, $tipo);

        return $this->storage->response($blobPath, $localPath, $foto->foto_nombre_original ?: basename((string) $localPath));
    }

    private function pathsForFoto(ActividadFoto $foto, string $tipo): array
    {
        $tipo = $tipo === 'thumbnail' ? 'thumbnail' : 'original';

        if ($tipo === 'thumbnail') {
            return [
                $foto->foto_thumbnail_blob_path ?: $foto->foto_blob_path,
                $foto->foto_thumbnail_path ?: $foto->foto_path,
            ];
        }

        return [
            $foto->foto_blob_path ?: $foto->foto_thumbnail_blob_path,
            $foto->foto_path ?: $foto->foto_thumbnail_path,
        ];
    }

}
