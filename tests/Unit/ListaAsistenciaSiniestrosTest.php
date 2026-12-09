<?php

namespace Tests\Unit;

use App\Models\Personal;
use App\Models\Turno;
use App\Services\EstadoFuerzaService;
use App\Services\Siniestros\ListaAsistenciaService;
use App\Services\TurnoService;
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

    public function test_incluye_turno_subdirector_y_personal_sin_turno_pero_excluye_turno_administrativo(): void
    {
        $service = new ListaAsistenciaService(new TurnoService(), new EstadoFuerzaService());
        $method = (new ReflectionClass($service))->getMethod('debeAparecerEnOperativo');
        $method->setAccessible(true);
        $fecha = Carbon::parse('2026-12-09', 'America/Mexico_City');

        $this->assertTrue($method->invoke($service, $this->personalConTurno('SUBDIRECTOR', 'SIEMPRE'), $fecha, 2));
        $this->assertFalse($method->invoke($service, $this->personalConTurno('ADMINISTRATIVO L-V', 'LUN_VIE'), $fecha, 2));
        $this->assertTrue($method->invoke($service, $this->personalSinTurno(), $fecha, 2));
    }

    public function test_comandante_se_ordena_antes_que_el_resto_del_personal(): void
    {
        $service = new ListaAsistenciaService(new TurnoService(), new EstadoFuerzaService());
        $method = (new ReflectionClass($service))->getMethod('claveOrdenFila');
        $method->setAccessible(true);

        $comandante = $method->invoke($service, [
            'servicio' => 'COMANDANTE DE TURNO',
            'orden_nombre' => 'MORALES PEREZ JORGE',
        ]);
        $primerApellido = $method->invoke($service, [
            'servicio' => 'DE RECORRIDO',
            'orden_nombre' => 'ABADO HERNANDEZ ALONSO',
        ]);

        $this->assertLessThan(0, strnatcasecmp($comandante, $primerApellido));
    }

    public function test_no_incluye_el_turno_24x24_que_esta_franco(): void
    {
        $service = new ListaAsistenciaService(new TurnoService(), new EstadoFuerzaService());
        $method = (new ReflectionClass($service))->getMethod('debeAparecerEnOperativo');
        $method->setAccessible(true);
        $fecha = Carbon::parse('2026-12-09', 'America/Mexico_City');
        $personal = $this->personalConTurno('A', '24X24', 1);

        $this->assertFalse($method->invoke($service, $personal, $fecha, 2));
    }

    public function test_el_subdirector_firmante_no_aparece_como_renglon_de_asistencia(): void
    {
        $service = new ListaAsistenciaService(new TurnoService(), new EstadoFuerzaService());
        $method = (new ReflectionClass($service))->getMethod('debeAparecerEnOperativo');
        $method->setAccessible(true);
        $fecha = Carbon::parse('2026-12-09', 'America/Mexico_City');
        $subdirector = $this->personalConTurno('SUBDIRECTOR', 'SIEMPRE');
        $subdirector->setAttribute('puesto', 'SUBDIRECTOR');

        $this->assertFalse($method->invoke($service, $subdirector, $fecha, 2));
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

    private function personalConTurno(string $nombre, string $tipo, int $turnoId = 10): Personal
    {
        $personal = new Personal([
            'turno_id' => $turnoId,
            'estatus' => 'ACTIVO',
        ]);
        $personal->setRelation('turno', new Turno([
            'nombre' => $nombre,
            'slug' => str_replace(' ', '-', strtolower($nombre)),
            'tipo_rol' => $tipo,
        ]));

        return $personal;
    }

    private function personalSinTurno(): Personal
    {
        $personal = new Personal(['estatus' => 'ACTIVO']);
        $personal->setRelation('turno', null);

        return $personal;
    }
}
