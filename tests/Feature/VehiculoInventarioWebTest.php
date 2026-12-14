<?php

namespace Tests\Feature;

use App\Models\Hechos;
use App\Models\User;
use App\Models\Vehiculo;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class VehiculoInventarioWebTest extends TestCase
{
    use DatabaseTransactions;

    protected function setUp(): void
    {
        parent::setUp();

        $this->baseUrl = 'http://localhost';
        config()->set('app.url', 'http://localhost');
        URL::forceRootUrl('http://localhost');
    }

    public function test_editor_can_upload_replace_and_delete_vehicle_inventory_from_web(): void
    {
        Storage::fake('public');

        [$user, $hecho, $vehiculo] = $this->escenario();

        $this->actingAs($user)
            ->get(route('vehiculos.inventario_grua', [$hecho, $vehiculo]))
            ->assertOk()
            ->assertSee('Este vehículo no tiene inventario todavía.')
            ->assertSee('Número de inventario');

        $this->actingAs($user)
            ->post(route('vehiculos.inventario_grua.update', [$hecho, $vehiculo]), [
                'numero_inventario_grua' => 'inv-á-42',
                'foto_inventario_grua' => UploadedFile::fake()->image('inventario.jpg'),
            ])
            ->assertRedirect(route('vehiculos.inventario_grua', [$hecho, $vehiculo]));

        $vehiculo->refresh();
        $fotoOriginal = $vehiculo->foto_inventario_grua;

        $this->assertSame('INV-A-42', $vehiculo->numero_inventario_grua);
        $this->assertNotNull($vehiculo->fecha_inventario_grua);
        Storage::disk('public')->assertExists($fotoOriginal);

        $this->actingAs($user)
            ->post(route('vehiculos.inventario_grua.update', [$hecho, $vehiculo]), [
                'numero_inventario_grua' => 'inv-b-99',
                'foto_inventario_grua' => UploadedFile::fake()->image('reemplazo.webp'),
            ])
            ->assertRedirect(route('vehiculos.inventario_grua', [$hecho, $vehiculo]));

        $vehiculo->refresh();

        $this->assertSame('INV-B-99', $vehiculo->numero_inventario_grua);
        $this->assertNotSame($fotoOriginal, $vehiculo->foto_inventario_grua);
        Storage::disk('public')->assertMissing($fotoOriginal);
        Storage::disk('public')->assertExists($vehiculo->foto_inventario_grua);

        foreach (['inventario.jpeg', 'inventario.png', 'inventario.gif', 'inventario.bmp'] as $archivo) {
            $fotoAnterior = $vehiculo->foto_inventario_grua;

            $this->actingAs($user)
                ->post(route('vehiculos.inventario_grua.update', [$hecho, $vehiculo]), [
                    'numero_inventario_grua' => 'INV-FORMATOS',
                    'foto_inventario_grua' => UploadedFile::fake()->image($archivo),
                ])
                ->assertRedirect(route('vehiculos.inventario_grua', [$hecho, $vehiculo]));

            $vehiculo->refresh();
            $this->assertNotSame($fotoAnterior, $vehiculo->foto_inventario_grua);
            Storage::disk('public')->assertMissing($fotoAnterior);
            Storage::disk('public')->assertExists($vehiculo->foto_inventario_grua);
        }

        $fotoReemplazo = $vehiculo->foto_inventario_grua;

        $this->actingAs($user)
            ->delete(route('vehiculos.inventario_grua.destroy', [$hecho, $vehiculo]))
            ->assertRedirect(route('vehiculos.inventario_grua', [$hecho, $vehiculo]));

        $vehiculo->refresh();

        $this->assertNull($vehiculo->numero_inventario_grua);
        $this->assertNull($vehiculo->foto_inventario_grua);
        $this->assertNull($vehiculo->fecha_inventario_grua);
        Storage::disk('public')->assertMissing($fotoReemplazo);
    }

    public function test_inventory_route_rejects_vehicle_from_another_incident(): void
    {
        [$user, $hecho] = $this->escenario();
        [, , $vehiculoAjeno] = $this->escenario();

        $this->actingAs($user)
            ->get(route('vehiculos.inventario_grua', [$hecho, $vehiculoAjeno]))
            ->assertNotFound();
    }

    public function test_new_inventory_can_be_saved_without_a_photo(): void
    {
        Storage::fake('public');

        [$user, $hecho, $vehiculo] = $this->escenario();

        $this->actingAs($user)
            ->post(route('vehiculos.inventario_grua.update', [$hecho, $vehiculo]), [
                'numero_inventario_grua' => 'INV-SIN-FOTO',
            ])
            ->assertRedirect(route('vehiculos.inventario_grua', [$hecho, $vehiculo]))
            ->assertSessionHasNoErrors();

        $vehiculo->refresh();

        $this->assertSame('INV-SIN-FOTO', $vehiculo->numero_inventario_grua);
        $this->assertNull($vehiculo->foto_inventario_grua);
        $this->assertNotNull($vehiculo->fecha_inventario_grua);
    }

    public function test_existing_inventory_can_update_its_number_without_replacing_the_photo(): void
    {
        Storage::fake('public');

        [$user, $hecho, $vehiculo] = $this->escenario();
        $path = 'hechos/pruebas/inventario-existente.jpg';
        Storage::disk('public')->put($path, 'foto');
        $vehiculo->update([
            'numero_inventario_grua' => 'INV-ANTERIOR',
            'foto_inventario_grua' => $path,
            'fecha_inventario_grua' => now()->subDay(),
        ]);

        $this->actingAs($user)
            ->post(route('vehiculos.inventario_grua.update', [$hecho, $vehiculo]), [
                'numero_inventario_grua' => 'INV-ACTUALIZADO',
            ])
            ->assertRedirect(route('vehiculos.inventario_grua', [$hecho, $vehiculo]));

        $vehiculo->refresh();

        $this->assertSame('INV-ACTUALIZADO', $vehiculo->numero_inventario_grua);
        $this->assertSame($path, $vehiculo->foto_inventario_grua);
        Storage::disk('public')->assertExists($path);
    }

    private function escenario(): array
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $user = User::factory()->create(['estado' => 'Activo']);

        foreach (['ver hechos', 'ver vehiculos', 'editar vehiculos'] as $nombre) {
            $user->givePermissionTo(Permission::firstOrCreate([
                'name' => $nombre,
                'guard_name' => 'web',
            ]));
        }

        $hechoId = DB::table('hechos')->insertGetId([
            'folio_c5i' => 'TEST-' . strtoupper(uniqid()),
            'perito' => 'PERITO DE PRUEBA',
            'autorizacion_practico' => 'AUTORIZADO',
            'unidad' => 'PRUEBAS',
            'hora' => '12:00:00',
            'fecha' => now()->toDateString(),
            'sector' => 'CENTRO',
            'calle' => 'CALLE DE PRUEBA',
            'colonia' => 'CENTRO',
            'entre_calles' => 'A Y B',
            'municipio' => 'MORELIA',
            'tipo_hecho' => 'Otro',
            'superficie_via' => 'ASFALTO',
            'tiempo' => 'Día',
            'clima' => 'Bueno',
            'condiciones' => 'Bueno',
            'control_transito' => 'NINGUNO',
            'causas' => 'PRUEBA',
            'colision_camino' => 'PRUEBA',
            'situacion' => 'Resuelto',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        $hecho = Hechos::findOrFail($hechoId);
        $vehiculo = Vehiculo::create([
            'marca' => 'NISSAN',
            'modelo' => '2024',
            'tipo' => 'Sedán',
            'linea' => 'VERSA',
            'color' => 'BLANCO',
            'placas' => 'ABC123A',
            'estado_placas' => 'MICHOACAN',
            'serie' => strtoupper(substr(uniqid('SERIE'), 0, 17)),
            'capacidad_personas' => 5,
            'tipo_servicio' => 'PARTICULAR',
            'tarjeta_circulacion_nombre' => 'CONDUCTOR',
        ]);

        $hecho->vehiculos()->attach($vehiculo->id);

        return [$user, $hecho, $vehiculo];
    }
}
