<?php

namespace App\Services\Fotos;

class ActividadFotoResourceGuard
{
    private float $startedAt;
    private int $maxSeconds;
    private int $maxMemoryBytes;

    public function __construct(?int $maxSeconds = null, ?int $memoryMb = null)
    {
        $this->startedAt = microtime(true);
        $this->maxSeconds = max(1, $maxSeconds ?? (int) config('actividad_fotos.pipeline.max_seconds', 600));
        $this->maxMemoryBytes = max(16, $memoryMb ?? (int) config('actividad_fotos.pipeline.memory_mb', 256)) * 1024 * 1024;
    }

    public function shouldStop(): bool
    {
        return (microtime(true) - $this->startedAt) >= $this->maxSeconds
            || memory_get_usage(true) >= $this->maxMemoryBytes;
    }
}
