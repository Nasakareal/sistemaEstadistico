<?php

namespace Tests\Unit;

use App\Http\Controllers\RadarRiesgoController;
use Tests\TestCase;

class PredictiveRiskRoutingTest extends TestCase
{
    public function test_vista_y_api_exigen_autenticacion_y_permiso_de_mapa(): void
    {
        foreach (['waze.riesgo.index', 'waze.riesgo.data'] as $name) {
            $route = app('router')->getRoutes()->getByName($name);

            $this->assertNotNull($route);
            $this->assertContains('auth', $route->middleware());
            $this->assertContains('can:ver mapa', $route->middleware());
        }
    }

    public function test_radar_legado_redirige_a_la_unica_experiencia_operativa(): void
    {
        $response = (new RadarRiesgoController())->index();

        $this->assertSame(route('waze.riesgo.index'), $response->getTargetUrl());

        $settings = file_get_contents(resource_path('views/admin/settings/index.blade.php'));
        $this->assertStringContainsString("route('waze.riesgo.index')", $settings);
    }
}
