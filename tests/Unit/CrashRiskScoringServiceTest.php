<?php

namespace Tests\Unit;

use App\Services\Risk\CrashRiskScoringService;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class CrashRiskScoringServiceTest extends TestCase
{
    private CrashRiskScoringService $service;
    private Carbon $now;

    protected function setUp(): void
    {
        parent::setUp();
        $this->service = new CrashRiskScoringService();
        $this->now = Carbon::create(2026, 12, 2, 12, 0, 0, 'America/Mexico_City');
    }

    public function test_indice_esta_acotado_y_no_se_presenta_como_probabilidad(): void
    {
        $result = $this->service->score([
            'hechos_hist' => 100000,
            'hechos_30d' => 10000,
            'hechos_prev_30d' => 1,
            'hechos_horizonte' => 10000,
            'fallecidos' => 100,
            'lesionados_graves' => 100,
            'hospitalizados' => 100,
            'victimas_vulnerables' => 100,
            'geo_quality_ratio' => 1,
            'waze_events' => array_fill(0, 100, [
                'type' => 'JAM',
                'published_at' => $this->now->copy()->subMinute(),
            ]),
        ], $this->context([
            'neighbors' => array_fill(0, 8, ['hechos_hist' => 1000, 'history_days' => 180]),
        ]));

        $this->assertGreaterThanOrEqual(0, $result['score']);
        $this->assertLessThanOrEqual(100, $result['score']);
        $this->assertSame('indice_operativo_0_100', $result['score_kind']);
        $this->assertFalse($result['is_probability']);
        $this->assertContains($result['nivel'], ['latente', 'vigilancia', 'alto', 'critico']);
        $this->assertNotEmpty($result['contributions']);
        $this->assertNotEmpty($result['explanations']);
    }

    public function test_indice_es_monotono_ante_mas_evidencia_de_riesgo(): void
    {
        $low = $this->service->score($this->baseCell(), $this->context());
        $high = $this->service->score(array_merge($this->baseCell(), [
            'hechos_hist' => 30,
            'hechos_30d' => 10,
            'hechos_prev_30d' => 2,
            'hechos_horizonte' => 8,
            'fallecidos' => 1,
            'lesionados_graves' => 3,
            'hospitalizados' => 4,
            'victimas_vulnerables' => 4,
            'waze_events' => [[
                'type' => 'JAM',
                'published_at' => $this->now->copy()->subMinutes(5),
            ]],
        ]), $this->context([
            'neighbors' => array_fill(0, 8, ['hechos_hist' => 20, 'history_days' => 180]),
        ]));

        $this->assertGreaterThan($low['score'], $high['score']);
    }

    public function test_suavizado_reduce_extremos_de_muestras_pequenas(): void
    {
        $small = $this->service->score(array_merge($this->baseCell(), [
            'hechos_hist' => 10,
        ]), $this->context(['history_days' => 10]));
        $large = $this->service->score(array_merge($this->baseCell(), [
            'hechos_hist' => 100,
        ]), $this->context(['history_days' => 100]));

        $smallRate = $this->contribution($small, 'historial')['detail']['rate_per_day'];
        $largeRate = $this->contribution($large, 'historial')['detail']['rate_per_day'];

        $this->assertLessThan($largeRate, $smallRate);
        $this->assertLessThan(1.0, $smallRate);
        $this->assertGreaterThan(0.7, $largeRate);
    }

    public function test_no_inventa_tendencia_sin_cobertura_previa_comparable(): void
    {
        $result = $this->service->score(array_merge($this->baseCell(), [
            'hechos_30d' => 20,
            'hechos_prev_30d' => 0,
        ]), $this->context([
            'recent_coverage_days' => 30,
            'previous_coverage_days' => 8,
        ]));

        $this->assertFalse($result['trend_available']);
        $this->assertNull($result['trend_pct']);
        $this->assertSame(0.0, $result['signals']['tendencia']);
        $this->assertStringContainsString(
            'Tendencia omitida',
            implode(' ', $result['explanations'])
        );
    }

    public function test_congestion_waze_pierde_peso_al_envejecer(): void
    {
        $fresh = $this->service->score(array_merge($this->baseCell(), [
            'waze_events' => [[
                'type' => 'JAM',
                'published_at' => $this->now->copy()->subMinutes(5),
            ]],
        ]), $this->context());
        $stale = $this->service->score(array_merge($this->baseCell(), [
            'waze_events' => [[
                'type' => 'JAM',
                'published_at' => $this->now->copy()->subHours(10),
            ]],
        ]), $this->context());

        $this->assertGreaterThan($stale['signals']['waze'], $fresh['signals']['waze']);
        $this->assertLessThan(0.1, $stale['signals']['waze']);
    }

    public function test_accidente_en_vivo_se_marca_pero_no_eleva_el_pronostico(): void
    {
        $base = $this->service->score($this->baseCell(), $this->context());
        $withAccident = $this->service->score(array_merge($this->baseCell(), [
            'waze_events' => [[
                'type' => 'ACCIDENT',
                'published_at' => $this->now->copy()->subMinutes(10),
            ]],
        ]), $this->context());

        $this->assertSame($base['score'], $withAccident['score']);
        $this->assertTrue($withAccident['incidente_live']);
        $this->assertSame(1, $withAccident['live_accidents']);
        $this->assertSame(0.0, $withAccident['signals']['waze']);
    }

    public function test_mayor_evidencia_estrecha_la_incertidumbre(): void
    {
        $weak = $this->service->score(array_merge($this->baseCell(), [
            'hechos_hist' => 1,
            'geo_quality_ratio' => 0.2,
        ]), $this->context([
            'history_days' => 10,
            'waze_source_freshness' => 0,
        ]));
        $strong = $this->service->score(array_merge($this->baseCell(), [
            'hechos_hist' => 80,
            'geo_quality_ratio' => 1,
        ]), $this->context([
            'history_days' => 365,
            'waze_source_freshness' => 1,
        ]));

        $weakWidth = $weak['uncertainty']['high'] - $weak['uncertainty']['low'];
        $strongWidth = $strong['uncertainty']['high'] - $strong['uncertainty']['low'];

        $this->assertGreaterThan($weak['confidence'], $strong['confidence']);
        $this->assertLessThan($weakWidth, $strongWidth);
        $this->assertSame('limitada', $weak['evidence']['label']);
        $this->assertSame('solida', $strong['evidence']['label']);
    }

    public function test_ocho_vecinos_aportan_contexto_sin_rebasar_su_tope(): void
    {
        $isolated = $this->service->score($this->baseCell(), $this->context());
        $surrounded = $this->service->score($this->baseCell(), $this->context([
            'neighbors' => array_fill(0, 8, ['hechos_hist' => 50, 'history_days' => 180]),
        ]));
        $neighborContribution = $this->contribution($surrounded, 'vecindad');

        $this->assertGreaterThan($isolated['score'], $surrounded['score']);
        $this->assertGreaterThan(0, $neighborContribution['value']);
        $this->assertLessThanOrEqual($neighborContribution['max'], $neighborContribution['value']);
        $this->assertSame(8, $surrounded['data_quality']['neighbors_available']);
    }

    public function test_fuente_historica_obsoleta_atenua_recencia_tendencia_y_evidencia(): void
    {
        $cell = array_merge($this->baseCell(), [
            'hechos_hist' => 30,
            'hechos_30d' => 12,
            'hechos_prev_30d' => 2,
        ]);
        $fresh = $this->service->score($cell, $this->context(['history_source_age_days' => 0]));
        $stale = $this->service->score($cell, $this->context(['history_source_age_days' => 120]));

        $this->assertGreaterThan($stale['signals']['recencia'], $fresh['signals']['recencia']);
        $this->assertGreaterThan($stale['signals']['tendencia'], $fresh['signals']['tendencia']);
        $this->assertGreaterThan($stale['evidence_score'], $fresh['evidence_score']);
        $this->assertSame(120, $stale['data_quality']['history_source_age_days']);
        $this->assertStringContainsString('Historial desactualizado', implode(' ', $stale['explanations']));
    }

    private function baseCell(): array
    {
        return [
            'hechos_hist' => 0,
            'hechos_30d' => 0,
            'hechos_prev_30d' => 0,
            'hechos_horizonte' => 0,
            'fallecidos' => 0,
            'lesionados_graves' => 0,
            'hospitalizados' => 0,
            'victimas_vulnerables' => 0,
            'geo_quality_ratio' => 0.8,
            'waze_events' => [],
        ];
    }

    private function context(array $overrides = []): array
    {
        return array_merge([
            'now' => $this->now,
            'history_days' => 180,
            'recent_coverage_days' => 30,
            'previous_coverage_days' => 30,
            'horizon_hours' => 3,
            'target_slot_count' => 3,
            'prior_daily_rate' => 0.01,
            'waze_half_life_minutes' => 45,
            'waze_source_freshness' => 1,
            'neighbors' => [],
        ], $overrides);
    }

    private function contribution(array $result, string $key): array
    {
        foreach ($result['contributions'] as $contribution) {
            if ($contribution['key'] === $key) {
                return $contribution;
            }
        }

        $this->fail("No se encontro la contribucion {$key}.");
    }
}
