<?php

namespace App\Services\Risk;

use Carbon\Carbon;

class CrashRiskScoringService
{
    private const DEFAULT_PRIOR_DAYS = 28.0;
    private const DEFAULT_RECENT_PRIOR_DAYS = 14.0;
    private const DEFAULT_WAZE_HALF_LIFE_MINUTES = 45.0;

    /**
     * Construye un indice operativo explicable. No representa una probabilidad.
     *
     * @param array $cell Senales historicas y en vivo de una celda.
     * @param array $context Contexto del corte de prediccion y de las celdas vecinas.
     */
    public function score(array $cell, array $context = []): array
    {
        $historyDays = max(1.0, (float) ($context['history_days'] ?? 1));
        $recentCoverage = max(0.0, (float) ($context['recent_coverage_days'] ?? min(30, $historyDays)));
        $previousCoverage = max(0.0, (float) ($context['previous_coverage_days'] ?? 0));
        $horizonHours = max(1, min(12, (int) ($context['horizon_hours'] ?? 3)));
        $priorDailyRate = $this->clamp((float) ($context['prior_daily_rate'] ?? 0.01), 0.0001, 5.0);
        $historySourceAgeDays = max(0.0, (float) ($context['history_source_age_days'] ?? 0));
        $historyRecencyFreshness = exp(-log(2.0) * ($historySourceAgeDays / 30.0));

        $hist = max(0, (int) ($cell['hechos_hist'] ?? 0));
        $recent = max(0, (int) ($cell['hechos_30d'] ?? 0));
        $previous = max(0, (int) ($cell['hechos_prev_30d'] ?? 0));
        $patternHits = max(0, (int) ($cell['hechos_horizonte'] ?? 0));

        $longRate = $this->smoothedRate(
            $hist,
            $historyDays,
            $priorDailyRate,
            (float) ($context['prior_strength_days'] ?? self::DEFAULT_PRIOR_DAYS)
        );
        $historyScale = max(0.015, $priorDailyRate * 2.5);
        $historyScore = $this->saturatingContribution($longRate, $historyScale, 32.0);

        $recentRate = $this->smoothedRate(
            $recent,
            max(1.0, $recentCoverage),
            $priorDailyRate,
            (float) ($context['recent_prior_strength_days'] ?? self::DEFAULT_RECENT_PRIOR_DAYS)
        );
        $recentScore = $recentCoverage > 0
            ? $this->saturatingContribution($recentRate, max(0.02, $priorDailyRate * 3.0), 14.0)
                * min(1.0, $recentCoverage / 30.0)
                * $historyRecencyFreshness
            : 0.0;

        $minimumTrendCoverage = (float) ($context['minimum_trend_coverage_days'] ?? 24);
        $trendAvailable = $recentCoverage >= $minimumTrendCoverage
            && $previousCoverage >= $minimumTrendCoverage;
        $trendPct = null;
        $trendScore = 0.0;

        if ($trendAvailable) {
            $recentObservedRate = $recent / max(1.0, $recentCoverage);
            $previousObservedRate = $previous / max(1.0, $previousCoverage);
            $trendPct = (($recentObservedRate - $previousObservedRate)
                / max($priorDailyRate, $previousObservedRate, 0.0001)) * 100;
            $positiveTrend = max(0.0, $trendPct / 100.0);
            $trendScore = 10.0
                * (1.0 - exp(-min(4.0, $positiveTrend)))
                * $historyRecencyFreshness;
        }

        $targetSlots = max(1, (int) ($context['target_slot_count'] ?? $horizonHours));
        $patternOpportunities = max(
            1.0,
            (float) ($context['pattern_opportunities'] ?? (($historyDays / 7.0) * $targetSlots))
        );
        $priorHourlyRate = max(0.00001, $priorDailyRate / 24.0);
        $patternRate = $this->smoothedRate($patternHits, $patternOpportunities, $priorHourlyRate, 8.0);
        $patternScore = $this->saturatingContribution(
            $patternRate,
            max(0.001, $priorHourlyRate * 3.0),
            14.0
        );

        $neighbors = is_array($context['neighbors'] ?? null) ? $context['neighbors'] : [];
        $neighborRates = [];
        foreach (array_slice($neighbors, 0, 8) as $neighbor) {
            if (!is_array($neighbor)) {
                continue;
            }

            if (isset($neighbor['smoothed_daily_rate'])) {
                $neighborRates[] = max(0.0, (float) $neighbor['smoothed_daily_rate']);
                continue;
            }

            $neighborRates[] = $this->smoothedRate(
                max(0, (int) ($neighbor['hechos_hist'] ?? 0)),
                max(1.0, (float) ($neighbor['history_days'] ?? $historyDays)),
                $priorDailyRate,
                self::DEFAULT_PRIOR_DAYS
            );
        }
        $neighborCoverage = min(1.0, count($neighborRates) / 8.0);
        $neighborRate = count($neighborRates) > 0
            ? array_sum($neighborRates) / count($neighborRates)
            : 0.0;
        $neighborScore = $neighborCoverage * $this->saturatingContribution(
            $neighborRate,
            max(0.02, $priorDailyRate * 4.0),
            12.0
        );

        $waze = $this->wazeSignals($cell, $context);
        $wazeScore = 12.0 * (1.0 - exp(-($waze['congestion_weight'] / 2.0)));

        $severityPoints =
            (max(0, (int) ($cell['fallecidos'] ?? 0)) * 4.0)
            + (max(0, (int) ($cell['lesionados_graves'] ?? 0)) * 3.0)
            + (max(0, (int) ($cell['hospitalizados'] ?? 0)) * 1.5)
            + (max(0, (int) ($cell['victimas_vulnerables'] ?? 0)) * 1.2);
        $severityRate = $severityPoints / max(12.0, $hist + 12.0);
        $severityScore = $this->saturatingContribution($severityRate, 0.35, 6.0);

        $contributions = [
            $this->contribution('historial', 'Tasa historica suavizada', $historyScore, 32.0, [
                'rate_per_day' => round($longRate, 5),
                'events' => $hist,
                'coverage_days' => (int) round($historyDays),
            ]),
            $this->contribution('recencia', 'Actividad reciente suavizada', $recentScore, 14.0, [
                'rate_per_day' => round($recentRate, 5),
                'events' => $recent,
                'coverage_days' => (int) round($recentCoverage),
                'source_age_days' => (int) round($historySourceAgeDays),
                'freshness' => round($historyRecencyFreshness, 3),
            ]),
            $this->contribution('tendencia', 'Tendencia comparable', $trendScore, 10.0, [
                'available' => $trendAvailable,
                'trend_pct' => $trendPct !== null ? round($trendPct, 1) : null,
                'freshness' => round($historyRecencyFreshness, 3),
            ]),
            $this->contribution('horario', 'Patron futuro dia-hora', $patternScore, 14.0, [
                'events' => $patternHits,
                'target_slots' => $targetSlots,
                'opportunities' => round($patternOpportunities, 1),
            ]),
            $this->contribution('vecindad', 'Contexto de ocho vecinos', $neighborScore, 12.0, [
                'neighbors_available' => count($neighborRates),
                'coverage' => round($neighborCoverage, 3),
                'mean_rate_per_day' => round($neighborRate, 5),
            ]),
            $this->contribution('waze', 'Congestion Waze con decaimiento', $wazeScore, 12.0, [
                'fresh_jams' => $waze['fresh_jams'],
                'weight' => round($waze['congestion_weight'], 4),
                'freshest_age_minutes' => $waze['freshest_age_minutes'],
            ]),
            $this->contribution('severidad', 'Severidad historica de victimas', $severityScore, 6.0, [
                'fallecidos' => max(0, (int) ($cell['fallecidos'] ?? 0)),
                'graves' => max(0, (int) ($cell['lesionados_graves'] ?? 0)),
                'hospitalizados' => max(0, (int) ($cell['hospitalizados'] ?? 0)),
                'vulnerables' => max(0, (int) ($cell['victimas_vulnerables'] ?? 0)),
            ]),
        ];

        $score = $this->clamp(array_sum(array_column($contributions, 'value')), 0.0, 100.0);
        $level = $this->levelForScore($score);
        $evidence = $this->evidence($cell, $context, $hist, $historyDays, $waze);
        $uncertainty = $this->uncertainty($score, $evidence['score']);

        return array_merge($cell, [
            'score' => round($score, 1),
            'score_kind' => 'indice_operativo_0_100',
            'is_probability' => false,
            'nivel' => $level['key'],
            'nivel_label' => $level['label'],
            'color' => $level['color'],
            'accion' => $level['accion'],
            'confidence' => (int) round($evidence['score']),
            'evidence_score' => (int) round($evidence['score']),
            'evidence_label' => $evidence['label'],
            'evidence' => $evidence,
            'uncertainty' => $uncertainty,
            'trend_pct' => $trendPct !== null ? round($trendPct, 1) : null,
            'trend_available' => $trendAvailable,
            'incidente_live' => $waze['live_accidents'] > 0,
            'incident_action' => $waze['live_accidents'] > 0
                ? 'Validar y atender el incidente Waze por separado del pronostico.'
                : null,
            'live_accidents' => $waze['live_accidents'],
            'congestion_weight' => round($waze['congestion_weight'], 4),
            'contributions' => $contributions,
            'explanations' => $this->explanations(
                $contributions,
                $trendAvailable,
                $waze,
                $evidence,
                $hist
            ),
            'signals' => [
                'historial' => round($historyScore, 1),
                'recencia' => round($recentScore, 1),
                'tendencia' => round($trendScore, 1),
                'horario' => round($patternScore, 1),
                'vecindad' => round($neighborScore, 1),
                'waze' => round($wazeScore, 1),
                'matches' => 0.0,
                'severidad' => round($severityScore, 1),
            ],
            'data_quality' => [
                'history_coverage_days' => (int) round($historyDays),
                'history_source_age_days' => (int) round($historySourceAgeDays),
                'history_recency_freshness' => round($historyRecencyFreshness, 3),
                'recent_coverage_days' => (int) round($recentCoverage),
                'previous_coverage_days' => (int) round($previousCoverage),
                'trend_comparable' => $trendAvailable,
                'geo_quality_ratio' => $evidence['geo_quality_ratio'],
                'neighbors_available' => count($neighborRates),
                'waze_freshness' => $waze['freshness'],
            ],
        ]);
    }

    public function levelForScore(float $score): array
    {
        if ($score >= 75) {
            return [
                'key' => 'critico',
                'label' => 'Critico',
                'color' => '#ff3b30',
                'accion' => 'Validar y priorizar despliegue',
            ];
        }

        if ($score >= 55) {
            return [
                'key' => 'alto',
                'label' => 'Alto',
                'color' => '#ff9f0a',
                'accion' => 'Patrullaje preventivo',
            ];
        }

        if ($score >= 30) {
            return [
                'key' => 'vigilancia',
                'label' => 'Vigilancia',
                'color' => '#00d4ff',
                'accion' => 'Monitoreo activo',
            ];
        }

        return [
            'key' => 'latente',
            'label' => 'Latente',
            'color' => '#34d399',
            'accion' => 'Observacion',
        ];
    }

    private function smoothedRate(float $events, float $exposure, float $priorRate, float $priorStrength): float
    {
        $priorStrength = max(0.0, $priorStrength);

        return ($events + ($priorRate * $priorStrength))
            / max(0.0001, $exposure + $priorStrength);
    }

    private function saturatingContribution(float $signal, float $scale, float $maximum): float
    {
        return $maximum * (1.0 - exp(-max(0.0, $signal) / max(0.00001, $scale)));
    }

    private function wazeSignals(array $cell, array $context): array
    {
        $events = is_array($cell['waze_events'] ?? null) ? $cell['waze_events'] : [];
        $now = $this->toCarbon($context['now'] ?? null) ?: Carbon::now('America/Mexico_City');
        $halfLife = max(5.0, (float) ($context['waze_half_life_minutes'] ?? self::DEFAULT_WAZE_HALF_LIFE_MINUTES));
        $liveMinutes = max(5, (int) ($context['live_incident_minutes'] ?? 90));

        // El controlador puede entregar agregados para no materializar miles de
        // observaciones. Las pruebas y otros consumidores también pueden enviar
        // la lista cruda en waze_events; ambos contratos son compatibles.
        $weight = max(0.0, (float) ($cell['waze_congestion_weight'] ?? 0));
        $freshJams = max(0, (int) ($cell['waze_fresh_jams'] ?? 0));
        $liveAccidents = max(0, (int) ($cell['waze_live_accidents'] ?? 0));
        $freshestAge = isset($cell['waze_freshest_age_minutes'])
            ? max(0, (int) $cell['waze_freshest_age_minutes'])
            : null;

        foreach ($events as $event) {
            if (!is_array($event)) {
                continue;
            }

            $publishedAt = $this->toCarbon($event['published_at'] ?? null);
            if (!$publishedAt || $publishedAt->gt($now)) {
                continue;
            }

            $ageMinutes = max(0, $publishedAt->diffInMinutes($now));
            $freshestAge = $freshestAge === null ? $ageMinutes : min($freshestAge, $ageMinutes);
            $type = strtoupper(trim((string) ($event['type'] ?? '')));
            $subtype = strtoupper(trim((string) ($event['subtype'] ?? '')));
            $haystack = $type . ' ' . $subtype;

            if (strpos($haystack, 'ACCIDENT') !== false || strpos($haystack, 'CRASH') !== false) {
                if ($ageMinutes <= $liveMinutes) {
                    $liveAccidents++;
                }
                // Un accidente ya reportado es una incidencia operativa, no evidencia de otro choque futuro.
                continue;
            }

            if ($type !== 'JAM' && strpos($subtype, 'JAM') === false) {
                continue;
            }

            $decay = exp(-log(2.0) * ($ageMinutes / $halfLife));
            $weight += $decay;
            if ($ageMinutes <= ($halfLife * 2.0)) {
                $freshJams++;
            }
        }

        $sourceAge = isset($context['waze_source_age_minutes'])
            ? max(0.0, (float) $context['waze_source_age_minutes'])
            : ($freshestAge !== null ? (float) $freshestAge : null);
        $freshness = $sourceAge === null
            ? 0.25
            : exp(-log(2.0) * ($sourceAge / max(15.0, $halfLife * 2.0)));

        return [
            'congestion_weight' => $weight,
            'fresh_jams' => $freshJams,
            'live_accidents' => $liveAccidents,
            'freshest_age_minutes' => $freshestAge,
            'freshness' => round($this->clamp($freshness, 0.0, 1.0), 3),
        ];
    }

    private function evidence(
        array $cell,
        array $context,
        int $hist,
        float $historyDays,
        array $waze
    ): array {
        $coverageFactor = min(1.0, $historyDays / 180.0);
        $sampleFactor = 1.0 - exp(-($hist / 18.0));
        $geoQuality = $this->clamp((float) ($cell['geo_quality_ratio'] ?? 0.5), 0.0, 1.0);
        $patternFactor = min(1.0, $historyDays / 84.0);
        $historyFreshness = exp(-log(2.0) * (max(0.0, (float) ($context['history_source_age_days'] ?? 0)) / 60.0));
        $sourceFreshness = $this->clamp(
            (float) ($context['waze_source_freshness'] ?? $waze['freshness']),
            0.0,
            1.0
        );

        $score = 100.0 * (
            (0.25 * $coverageFactor)
            + (0.25 * $sampleFactor)
            + (0.15 * $geoQuality)
            + (0.10 * $patternFactor)
            + (0.10 * $sourceFreshness)
            + (0.15 * $historyFreshness)
        );
        $score = $this->clamp($score, 0.0, 100.0);

        return [
            'score' => round($score, 1),
            'label' => $score >= 75 ? 'solida' : ($score >= 45 ? 'moderada' : 'limitada'),
            'sample_size' => $hist,
            'coverage_days' => (int) round($historyDays),
            'history_source_age_days' => (int) round(max(0.0, (float) ($context['history_source_age_days'] ?? 0))),
            'history_freshness' => round($historyFreshness, 3),
            'geo_quality_ratio' => round($geoQuality, 3),
            'waze_freshness' => round($sourceFreshness, 3),
        ];
    }

    private function uncertainty(float $score, float $evidenceScore): array
    {
        $halfWidth = 6.0 + ((1.0 - ($evidenceScore / 100.0)) * 34.0);
        $label = $evidenceScore >= 75 ? 'baja' : ($evidenceScore >= 45 ? 'moderada' : 'alta');

        return [
            'low' => round($this->clamp($score - $halfWidth, 0.0, 100.0), 1),
            'high' => round($this->clamp($score + $halfWidth, 0.0, 100.0), 1),
            'label' => $label,
        ];
    }

    private function contribution(string $key, string $label, float $value, float $maximum, array $detail): array
    {
        return [
            'key' => $key,
            'label' => $label,
            'value' => round($this->clamp($value, 0.0, $maximum), 1),
            'max' => $maximum,
            'detail' => $detail,
        ];
    }

    private function explanations(
        array $contributions,
        bool $trendAvailable,
        array $waze,
        array $evidence,
        int $hist
    ): array {
        usort($contributions, function (array $left, array $right): int {
            return $right['value'] <=> $left['value'];
        });

        $messages = [];
        foreach (array_slice($contributions, 0, 3) as $contribution) {
            if ($contribution['value'] <= 0) {
                continue;
            }
            $messages[] = $contribution['label'] . ': +' . number_format($contribution['value'], 1) . ' puntos.';
        }

        if (!$trendAvailable) {
            $messages[] = 'Tendencia omitida: el periodo anterior no tiene cobertura comparable.';
        }
        if ($waze['live_accidents'] > 0) {
            $messages[] = 'Hay un accidente Waze en vivo; se muestra como incidente y no eleva el pronostico.';
        }
        if ($hist < 5) {
            $messages[] = 'Muestra local pequena: la tasa fue suavizada hacia la tasa general.';
        }
        if (($evidence['history_source_age_days'] ?? 0) > 7) {
            $messages[] = 'Historial desactualizado: recencia y tendencia fueron atenuadas por antiguedad de la fuente.';
        }
        if ($evidence['label'] === 'limitada') {
            $messages[] = 'Evidencia limitada: interprete el indice junto con su intervalo de incertidumbre.';
        }

        return array_values(array_unique($messages));
    }

    private function toCarbon($value): ?Carbon
    {
        if ($value instanceof Carbon) {
            return $value->copy();
        }
        if ($value instanceof \DateTimeInterface) {
            return Carbon::instance($value);
        }
        if ($value === null || $value === '') {
            return null;
        }

        try {
            return Carbon::parse($value);
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function clamp(float $value, float $minimum, float $maximum): float
    {
        return max($minimum, min($maximum, $value));
    }
}
