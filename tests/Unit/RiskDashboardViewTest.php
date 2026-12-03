<?php

namespace Tests\Unit;

use Tests\TestCase;

class RiskDashboardViewTest extends TestCase
{
    public function test_vista_explica_el_indice_y_evitar_carreras_de_red(): void
    {
        $html = view('waze.riesgo.index', [
            'fechaInicio' => '2026-06-01',
            'fechaFin' => '2026-12-01',
            'fechaMin' => '2025-01-01',
            'fechaMax' => '2026-12-01',
            'diasDisponibles' => 700,
            'hechosConCoordenada' => 1200,
            'wazeRecientes' => 80,
        ])->render();

        $this->assertStringContainsString('Radar operativo de riesgo vial', $html);
        $this->assertStringContainsString('Indice maximo', $html);
        $this->assertStringContainsString('role="status" aria-live="polite"', $html);
        $this->assertStringContainsString('Calidad y frescura de datos', $html);
        $this->assertStringContainsString("url.searchParams.set('incluir_hechos'", $html);
        $this->assertStringContainsString("url.searchParams.set('incluir_waze'", $html);
        $this->assertStringContainsString("url.searchParams.set('incluir_matches'", $html);
        $this->assertStringContainsString('activeRequest.abort()', $html);
        $this->assertStringContainsString('signal: controller.signal', $html);
        $this->assertStringContainsString('L.rectangle(bounds', $html);
        $this->assertStringNotContainsString('radiusForScore', $html);

        $loadStart = strpos($html, 'async function cargar');
        $loadEnd = strpos($html, 'function setPreset', $loadStart);
        $loadFunction = substr($html, $loadStart, $loadEnd - $loadStart);
        $this->assertGreaterThan(
            strpos($loadFunction, 'const json = await response.json()'),
            strpos($loadFunction, 'clearLayers();'),
            'Las capas solo deben limpiarse despues de recibir una respuesta valida.'
        );
    }
}
