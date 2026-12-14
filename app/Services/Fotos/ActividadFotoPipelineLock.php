<?php

namespace App\Services\Fotos;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

class ActividadFotoPipelineLock
{
    public const KEY = 'actividades:fotos:blob-pipeline';

    public function acquire(): ?Lock
    {
        $seconds = max(60, (int) config('actividad_fotos.pipeline.lock_seconds', 1800));
        $store = trim((string) config('actividad_fotos.pipeline.cache_store', ''));
        $lock = $store !== ''
            ? Cache::store($store)->lock(self::KEY, $seconds)
            : Cache::lock(self::KEY, $seconds);

        return $lock->get() ? $lock : null;
    }
}
