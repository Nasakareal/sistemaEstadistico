<?php

namespace Tests\Unit;

use App\Services\Siniestros\ListaAsistenciaService;
use Carbon\Carbon;
use ReflectionClass;
use Tests\TestCase;

class ListaAsistenciaSiniestrosTest extends TestCase
{
    public function test_construye_el_periodo_incluso_al_cambiar_de_mes_y_anio(): void
    {
        $service = $this->serviceWithoutConstructor();
        $method = (new ReflectionClass($service))->getMethod('periodoTexto');
        $method->setAccessible(true);

        $this->assertSame(
            'DEL 31 DE DICIEMBRE DE 2026 AL 01 DE ENERO DE 2027',
            $method->invoke($service, Carbon::create(2026, 12, 31, 0, 0, 0, 'America/Mexico_City'))
        );
    }

    public function test_usa_un_archivo_estable_por_fecha_para_que_regenerar_lo_sustituya(): void
    {
        $service = $this->serviceWithoutConstructor();

        $this->assertSame(
            'cortes/listas_asistencia_siniestros/lista_asistencia_2026-12-09.pdf',
            $service->rutaRelativa('2026-12-09')
        );
    }

    public function test_programacion_rutas_y_plantilla_de_regeneracion_estan_conectadas(): void
    {
        $kernel = $this->source('app/Console/Kernel.php');
        $routes = $this->source('routes/web.php');
        $screen = $this->source('resources/views/admin/settings/estadisticas_siniestros/lista_asistencia/index.blade.php');

        $this->assertStringContainsString("siniestros:generar-lista-asistencia", $kernel);
        $this->assertStringContainsString("hora_lista_asistencia_siniestros", $kernel);
        $this->assertStringContainsString("/lista-asistencia/regenerar", $routes);
        $this->assertStringContainsString("lista_asistencia.regenerar", $screen);
        $this->assertStringContainsString("10:00 p. m.", $screen);
    }

    private function serviceWithoutConstructor(): ListaAsistenciaService
    {
        return (new ReflectionClass(ListaAsistenciaService::class))->newInstanceWithoutConstructor();
    }

    private function source(string $path): string
    {
        $fullPath = dirname(__DIR__, 2) . DIRECTORY_SEPARATOR . str_replace('/', DIRECTORY_SEPARATOR, $path);

        $this->assertFileExists($fullPath);

        return (string) file_get_contents($fullPath);
    }
}
