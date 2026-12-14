<?php

namespace App\Services\Fotos;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class ActividadFotoRunMetrics
{
    private string $runId;
    private float $startedAt;
    private array $counters = [];

    public function __construct()
    {
        $this->runId = (string) Str::uuid();
        $this->startedAt = microtime(true);
    }

    public function increment(string $key, int $amount = 1): void
    {
        $this->counters[$key] = ($this->counters[$key] ?? 0) + $amount;
    }

    public function set(string $key, $value): void
    {
        $this->counters[$key] = $value;
    }

    public function finish(string $command, array $azure = []): array
    {
        $result = array_merge([
            'run_id' => $this->runId,
            'command' => $command,
            'duration_ms' => (int) round((microtime(true) - $this->startedAt) * 1000),
            'peak_memory_bytes' => memory_get_peak_usage(true),
        ], $this->counters, $azure);

        Log::info('actividad_fotos_pipeline_metrics', $result);

        return $result;
    }
}
