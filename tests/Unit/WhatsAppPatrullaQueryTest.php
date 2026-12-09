<?php

namespace Tests\Unit;

use App\Http\Controllers\Api\WhatsAppWebhookController;
use App\Models\Patrulla;
use App\Models\User;
use App\Services\WhatsApp\WhatsAppMenuService;
use App\Services\WhatsApp\WhatsAppQueryService;
use App\Services\WhatsApp\WhatsAppRenderService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class WhatsAppPatrullaQueryTest extends TestCase
{
    use DatabaseTransactions;

    public function test_numero_economico_abreviado_respeta_scope_de_unidad(): void
    {
        Patrulla::query()->create($this->datosPatrulla(1, '26-981234', 'SIN-981234'));
        Patrulla::query()->create($this->datosPatrulla(2, '17-981234', 'DEL-981234'));

        $packet = $this->service()->executeWithParam(
            $this->usuario(1),
            $this->contextoUnidad(1, 'siniestros'),
            'siniestros',
            'expediente_patrulla',
            'patrulla',
            '981234'
        );

        $this->assertStringContainsString('EXPEDIENTE DE PATRULLA', $packet['text']);
        $this->assertStringContainsString('26-981234', $packet['text']);
        $this->assertStringContainsString('SIN-981234', $packet['text']);
        $this->assertStringNotContainsString('17-981234', $packet['text']);
        $this->assertStringNotContainsString('DEL-981234', $packet['text']);

        $packetConEspacios = $this->service()->executeWithParam(
            $this->usuario(1),
            $this->contextoUnidad(1, 'siniestros'),
            'siniestros',
            'expediente_patrulla',
            'patrulla',
            '26 981234'
        );

        $this->assertStringContainsString('26-981234', $packetConEspacios['text']);

        $packetDirecto = $this->service()->executePatrullaDirecta(
            $this->usuario(1),
            $this->contextoUnidad(1, 'siniestros'),
            '981234'
        );

        $this->assertNotNull($packetDirecto);
        $this->assertStringContainsString('26-981234', $packetDirecto['text']);
    }

    public function test_seguridad_vial_puede_ver_coincidencias_de_todas_las_unidades(): void
    {
        Patrulla::query()->create($this->datosPatrulla(1, '26-982345', 'SIN-982345'));
        Patrulla::query()->create($this->datosPatrulla(2, '17-982345', 'DEL-982345'));

        $packet = $this->service()->executeOpenAI(
            $this->usuario(3),
            [
                'acceso_total' => false,
                'modules' => ['coordinacion'],
                'default_module' => 'coordinacion',
                'unidad_id' => 3,
            ],
            [
                'accion' => 'detalle_patrulla',
                'unidad_id' => null,
                'patrulla' => '982345',
                'filtros' => [],
            ]
        );

        $this->assertStringContainsString('Coincidencias de patrullas', $packet['text']);
        $this->assertStringContainsString('26-982345', $packet['text']);
        $this->assertStringContainsString('17-982345', $packet['text']);
    }

    public function test_busca_por_placas_sin_importar_guiones_ni_mayusculas(): void
    {
        Patrulla::query()->create($this->datosPatrulla(1, '26-983456', 'ABC-98-765'));

        $packet = $this->service()->executeWithParam(
            $this->usuario(1),
            $this->contextoUnidad(1, 'siniestros'),
            'siniestros',
            'expediente_patrulla',
            'patrulla',
            'abc 98 765'
        );

        $this->assertStringContainsString('26-983456', $packet['text']);
        $this->assertStringContainsString('ABC-98-765', $packet['text']);
    }

    public function test_detecta_identificadores_directos_sin_confundir_folios(): void
    {
        $reflection = new \ReflectionClass(WhatsAppWebhookController::class);
        $controller = $reflection->newInstanceWithoutConstructor();
        $method = $reflection->getMethod('shouldAttemptDirectPatrulla');

        $this->assertTrue($method->invoke($controller, '3343', []));
        $this->assertTrue($method->invoke($controller, '263343', []));
        $this->assertTrue($method->invoke($controller, '26 3343', []));
        $this->assertTrue($method->invoke($controller, '26/3343', []));
        $this->assertTrue($method->invoke($controller, 'ABC123A', []));
        $this->assertFalse($method->invoke($controller, '123', []));
        $this->assertFalse($method->invoke($controller, 'hola', []));
        $this->assertFalse($method->invoke($controller, '3343', ['step' => 'await_param']));
    }

    private function service(): WhatsAppQueryService
    {
        return new WhatsAppQueryService(
            new WhatsAppRenderService(),
            new WhatsAppMenuService()
        );
    }

    private function usuario(int $unidadId): User
    {
        $user = new User(['name' => 'Consulta WhatsApp', 'unidad_id' => $unidadId]);
        $user->id = 9000 + $unidadId;

        return $user;
    }

    private function contextoUnidad(int $unidadId, string $module): array
    {
        return [
            'acceso_total' => false,
            'modules' => [$module],
            'default_module' => $module,
            'unidad_id' => $unidadId,
        ];
    }

    private function datosPatrulla(int $unidadId, string $economico, string $placas): array
    {
        return [
            'unidad_id' => $unidadId,
            'numero_economico' => $economico,
            'placas' => $placas,
            'activa' => true,
            'tipo' => 'PATRULLA',
            'marca' => 'PRUEBA',
            'linea' => 'WHATSAPP',
            'modelo' => 2042,
            'color' => 'AZUL',
        ];
    }
}
