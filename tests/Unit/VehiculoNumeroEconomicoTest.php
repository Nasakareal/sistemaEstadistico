<?php

namespace Tests\Unit;

use App\Http\Controllers\Api\VehiculoController;
use App\Models\Vehiculo;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use ReflectionMethod;
use Tests\TestCase;

class VehiculoNumeroEconomicoTest extends TestCase
{
    public function test_numero_economico_is_normalized_and_included_in_vehicle_payloads(): void
    {
        $controller = new VehiculoController();
        $input = $this->validVehicleInput([
            'numero_economico' => ' unidad a-2 ',
        ]);
        $request = Request::create('/', 'POST', $input);

        $validate = new ReflectionMethod($controller, 'validateRequest');
        $validate->setAccessible(true);
        $validated = $validate->invoke($controller, $request);

        $normalize = new ReflectionMethod($controller, 'normalize');
        $normalize->setAccessible(true);
        $normalized = $normalize->invoke($controller, $request, $validated);

        $this->assertSame('UNIDAD A-2', $normalized['numero_economico']);

        foreach (['onlyVehiculoForCreate', 'onlyVehiculoForUpdate'] as $methodName) {
            $method = new ReflectionMethod($controller, $methodName);
            $method->setAccessible(true);
            $payload = $method->invoke($controller, $normalized);

            $this->assertSame('UNIDAD A-2', $payload['numero_economico']);
        }
    }

    public function test_numero_economico_rejects_values_longer_than_fifty_characters(): void
    {
        $controller = new VehiculoController();
        $request = Request::create('/', 'POST', $this->validVehicleInput([
            'numero_economico' => str_repeat('X', 51),
        ]));

        $validate = new ReflectionMethod($controller, 'validateRequest');
        $validate->setAccessible(true);

        $this->expectException(ValidationException::class);
        $validate->invoke($controller, $request);
    }

    public function test_numero_economico_is_mass_assignable(): void
    {
        $vehiculo = new Vehiculo();
        $vehiculo->fill(['numero_economico' => '04-151']);

        $this->assertSame('04-151', $vehiculo->numero_economico);
    }

    private function validVehicleInput(array $overrides = []): array
    {
        return array_merge([
            'marca' => 'NISSAN',
            'modelo' => '2024',
            'tipo' => 'SEDAN',
            'linea' => 'VERSA',
            'color' => 'BLANCO',
            'placas' => null,
            'estado_placas' => null,
            'serie' => null,
            'capacidad_personas' => 5,
            'tipo_servicio' => 'PARTICULAR',
            'monto_danos' => 0,
            'partes_danadas' => 'NINGUNA',
        ], $overrides);
    }
}
