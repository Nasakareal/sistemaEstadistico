<?php

namespace Tests\Unit;

use App\Services\OpenAIService;
use Carbon\Carbon;
use PHPUnit\Framework\TestCase;

class OpenAIServiceTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    public function test_interpreta_expediente_personal_localmente(): void
    {
        $service = new OpenAIService();

        $resultado = $service->interpretar('Dame el expediente del elemento Juan Pérez');

        $this->assertSame('detalle_personal', $resultado['accion']);
        $this->assertSame('Juan Pérez', $resultado['persona']);
    }

    public function test_interpreta_expediente_sin_de_localmente(): void
    {
        $service = new OpenAIService();

        $resultado = $service->interpretar('Expediente Juan Pérez');

        $this->assertSame('detalle_personal', $resultado['accion']);
        $this->assertSame('Juan Pérez', $resultado['persona']);
    }

    public function test_interpreta_expediente_de_patrulla_por_economico_abreviado(): void
    {
        $resultado = (new OpenAIService())->interpretar('Dame toda la información de la patrulla 3343');

        $this->assertSame('detalle_patrulla', $resultado['accion']);
        $this->assertSame('3343', $resultado['patrulla']);
    }

    public function test_interpreta_consulta_de_unidad_de_patrulla(): void
    {
        $resultado = (new OpenAIService())->interpretar('¿A qué unidad pertenece la 26-3343?');

        $this->assertSame('detalle_patrulla', $resultado['accion']);
        $this->assertSame('26-3343', $resultado['patrulla']);
    }

    public function test_interpreta_formas_comunes_de_solicitar_una_patrulla(): void
    {
        $casos = [
            'Dame los datos de la patrulla 26 3343' => '26 3343',
            'Consulta el económico 26/3343' => '26/3343',
            'Busca las placas ABC 123 A' => 'ABC 123 A',
            'Información de la unidad móvil 26.3343' => '26.3343',
            '¿De qué agrupamiento es la 3343?' => '3343',
            'Revisa la radio patrulla 26 - 3343 por favor' => '26 - 3343',
            'Ficha del eco. 3343' => '3343',
            'Checa la patruya 26 3343' => '26 3343',
            'Dame la unidad 26_3343' => '26_3343',
        ];

        $service = new OpenAIService();

        foreach ($casos as $mensaje => $esperado) {
            $resultado = $service->interpretar($mensaje);

            $this->assertSame('detalle_patrulla', $resultado['accion'], $mensaje);
            $this->assertSame($esperado, $resultado['patrulla'], $mensaje);
        }
    }

    public function test_interpreta_tarjeta_de_elemento_localmente(): void
    {
        $service = new OpenAIService();

        $resultado = $service->interpretar('Mándame la tarjeta del elemento Juan Pérez');

        $this->assertSame('detalle_personal', $resultado['accion']);
        $this->assertSame('Juan Pérez', $resultado['persona']);
    }

    public function test_interpreta_top_de_elementos_por_puestas_localmente(): void
    {
        Carbon::setTestNow('2026-07-27 10:30:00');

        $service = new OpenAIService();

        $resultado = $service->interpretar('Dame el top de elementos con más puestas a disposición este mes');

        $this->assertSame('top_puestas_elementos', $resultado['accion']);
        $this->assertSame('2026-07-01', $resultado['filtros']['fecha_inicio']);
        $this->assertSame('2026-07-31', $resultado['filtros']['fecha_fin']);
    }

    public function test_interpreta_tarjeta_de_una_posicion_del_top_localmente(): void
    {
        $service = new OpenAIService();

        $resultado = $service->interpretar('Mándame la tarjeta del segundo lugar del top de puestas');

        $this->assertSame('tarjeta_top_puestas', $resultado['accion']);
        $this->assertSame(2, $resultado['posicion']);
    }

    public function test_interpreta_rendimiento_de_carreteras_localmente(): void
    {
        Carbon::setTestNow('2026-10-07 10:30:00');
        $resultado = (new OpenAIService())->interpretar('Muéstrame el rendimiento operativo de carreteras este mes');

        $this->assertSame('rendimiento_carreteras', $resultado['accion']);
        $this->assertSame(4, $resultado['unidad_id']);
        $this->assertSame('2026-10-01', $resultado['filtros']['fecha_inicio']);
    }

    public function test_interpreta_incapacidades_de_carreteras_localmente(): void
    {
        $resultado = (new OpenAIService())->interpretar('Consulta las incapacidades de carreteras');

        $this->assertSame('incapacidades_carreteras', $resultado['accion']);
        $this->assertSame(4, $resultado['unidad_id']);
    }

    public function test_interpreta_detalle_de_puesta_localmente(): void
    {
        $resultado = (new OpenAIService())->interpretar('Dame el detalle de la puesta 125 de carreteras');

        $this->assertSame('detalle_puesta_disposicion', $resultado['accion']);
        $this->assertSame(125, $resultado['id']);
        $this->assertSame(4, $resultado['unidad_id']);
    }

    public function test_interpreta_lesionados_como_estadistica_rapida(): void
    {
        Carbon::setTestNow('2026-04-23 10:30:00');

        $service = new OpenAIService();

        $resultado = $service->interpretar('¿Cuántos lesionados hubo hoy?');

        $this->assertSame('estadistica_lesionados', $resultado['accion']);
        $this->assertSame('2026-04-23', $resultado['filtros']['fecha']);
    }

    public function test_interpreta_motocicletas_como_estadistica_rapida(): void
    {
        Carbon::setTestNow('2026-04-23 10:30:00');

        $service = new OpenAIService();

        $resultado = $service->interpretar('Necesito la estadística de motocicletas este mes');

        $this->assertSame('estadistica_motocicletas', $resultado['accion']);
        $this->assertSame('2026-04-01', $resultado['filtros']['fecha_inicio']);
        $this->assertSame('2026-04-30', $resultado['filtros']['fecha_fin']);
    }

    public function test_interpreta_busqueda_de_hechos_por_marca_sin_openai(): void
    {
        Carbon::setTestNow('2026-04-23 10:30:00');

        $service = new OpenAIService();

        $resultado = $service->interpretar('Busca hechos por marca Nissan hoy');

        $this->assertSame('buscar_hechos', $resultado['accion']);
        $this->assertSame('2026-04-23', $resultado['filtros']['fecha']);
        $this->assertSame('Nissan', $resultado['filtros']['marca']);
        $this->assertSame('Nissan', $resultado['filtros']['busqueda']);
    }

    public function test_interpreta_conteo_de_hechos_por_vehiculo_sin_openai(): void
    {
        Carbon::setTestNow('2026-04-23 10:30:00');

        $service = new OpenAIService();

        $resultado = $service->interpretar('Cuántos hechos con Toyota rojo hubo este mes');

        $this->assertSame('contar_hechos', $resultado['accion']);
        $this->assertSame('2026-04-01', $resultado['filtros']['fecha_inicio']);
        $this->assertSame('2026-04-30', $resultado['filtros']['fecha_fin']);
        $this->assertSame('rojo', $resultado['filtros']['color']);
        $this->assertSame('Toyota rojo', $resultado['filtros']['busqueda']);
    }
}
