<?php

namespace Tests\Unit;

use App\Http\Controllers\DepositosVehicularesReporteController;
use Illuminate\Http\Request;
use ReflectionMethod;
use ReflectionProperty;
use Tests\TestCase;

class DepositosVehicularesReporteFilterTest extends TestCase
{
    public function test_hour_limits_are_applied_to_the_edges_of_a_multi_day_period(): void
    {
        $query = $this->baseQuery([
            'desde' => '2026-10-31',
            'hasta' => '2026-11-30',
            'hora_desde' => '18:00',
            'hora_hasta' => '18:00',
        ]);

        $this->assertSame([
            '2026-10-31 18:00:00',
            '2026-11-30 18:00:00',
        ], $query->getBindings());

        $sql = strtolower($query->toSql());
        $this->assertStringContainsString('coalesce(h.created_at, a.created_at, v.fecha_inventario_grua)', $sql);
        $this->assertStringNotContainsString('h.fecha', $sql);
    }

    public function test_report_joins_vehicles_from_hechos_and_actividades(): void
    {
        $sql = strtolower($this->baseQuery([])->toSql());

        $this->assertStringContainsString('hecho_vehiculo', $sql);
        $this->assertStringContainsString('actividad_vehiculo', $sql);
    }

    public function test_detail_exposes_the_source_record_ids(): void
    {
        $controller = $this->controller();
        $method = new ReflectionMethod($controller, 'detalle');
        $method->setAccessible(true);
        $sql = strtolower($method->invoke($controller, Request::create('/'))->toSql());

        $this->assertStringContainsString('`h`.`id` as `hecho_id`', $sql);
        $this->assertStringContainsString('`a`.`id` as `actividad_id`', $sql);
    }

    private function baseQuery(array $filters)
    {
        $controller = $this->controller();

        $method = new ReflectionMethod($controller, 'base');
        $method->setAccessible(true);

        return $method->invoke($controller, Request::create('/', 'GET', $filters));
    }

    private function controller(): DepositosVehicularesReporteController
    {
        $controller = new DepositosVehicularesReporteController();
        $columns = new ReflectionProperty($controller, 'columnas');
        $columns->setAccessible(true);
        $columns->setValue($controller, [
            'actividades.fecha' => true,
            'actividades.hora' => true,
            'actividades.unidad_org_id' => true,
            'actividades.municipio' => true,
            'actividades.ubicacion' => false,
            'actividades.lugar' => true,
        ]);

        return $controller;
    }
}
