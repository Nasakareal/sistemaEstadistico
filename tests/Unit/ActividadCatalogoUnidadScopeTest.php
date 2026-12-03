<?php

namespace Tests\Unit;

use App\Models\ActividadCategoria;
use App\Models\ActividadSubcategoria;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ActividadCatalogoUnidadScopeTest extends TestCase
{
    private string $conexionOriginal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->conexionOriginal = (string) config('database.default');
        config()->set('database.default', 'sqlite');
        config()->set('database.connections.sqlite.database', ':memory:');
        DB::purge('sqlite');
        DB::reconnect('sqlite');

        Schema::create('actividad_categorias', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('unidad_id')->nullable();
            $table->string('nombre');
            $table->string('slug');
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });

        Schema::create('actividad_subcategorias', function (Blueprint $table): void {
            $table->id();
            $table->unsignedBigInteger('actividad_categoria_id');
            $table->unsignedBigInteger('unidad_id')->nullable();
            $table->string('nombre');
            $table->string('slug');
            $table->boolean('activo')->default(true);
            $table->timestamps();
        });
    }

    protected function tearDown(): void
    {
        DB::disconnect('sqlite');
        config()->set('database.default', $this->conexionOriginal);
        parent::tearDown();
    }

    public function test_unidad_dos_solo_ve_catalogos_globales_y_propios(): void
    {
        $global = ActividadCategoria::query()->create([
            'nombre' => 'GLOBAL', 'slug' => 'global', 'activo' => true,
        ]);
        $unidadDos = ActividadCategoria::query()->create([
            'unidad_id' => 2, 'nombre' => 'UNIDAD 2', 'slug' => 'unidad-2', 'activo' => true,
        ]);
        ActividadCategoria::query()->create([
            'unidad_id' => 5, 'nombre' => 'UNIDAD 5', 'slug' => 'unidad-5', 'activo' => true,
        ]);

        ActividadSubcategoria::query()->create([
            'actividad_categoria_id' => $global->id,
            'nombre' => 'GLOBAL', 'slug' => 'global', 'activo' => true,
        ]);
        ActividadSubcategoria::query()->create([
            'actividad_categoria_id' => $unidadDos->id, 'unidad_id' => 2,
            'nombre' => 'UNIDAD 2', 'slug' => 'unidad-2', 'activo' => true,
        ]);
        ActividadSubcategoria::query()->create([
            'actividad_categoria_id' => $global->id, 'unidad_id' => 5,
            'nombre' => 'UNIDAD 5', 'slug' => 'unidad-5', 'activo' => true,
        ]);

        $usuario = $this->usuario(2);

        $this->assertSame(
            ['GLOBAL', 'UNIDAD 2'],
            ActividadCategoria::query()->visiblesPara($usuario)->orderBy('nombre')->pluck('nombre')->all()
        );
        $this->assertSame(
            ['GLOBAL', 'UNIDAD 2'],
            ActividadSubcategoria::query()->visiblesPara($usuario)->orderBy('nombre')->pluck('nombre')->all()
        );
    }

    public function test_otra_unidad_no_ve_catalogos_de_unidad_dos_y_superadmin_si(): void
    {
        $categoria = new ActividadCategoria(['unidad_id' => 2]);
        $subcategoria = new ActividadSubcategoria(['unidad_id' => 2]);

        $this->assertFalse($categoria->esVisiblePara($this->usuario(1)));
        $this->assertFalse($subcategoria->esVisiblePara($this->usuario(1)));
        $this->assertTrue($categoria->esVisiblePara($this->usuario(2)));
        $this->assertTrue($subcategoria->esVisiblePara($this->usuario(2)));
        $this->assertTrue($categoria->esVisiblePara($this->usuario(1, true)));
        $this->assertTrue($subcategoria->esVisiblePara($this->usuario(1, true)));
    }

    private function usuario(int $unidadId, bool $superadmin = false): object
    {
        return new class($unidadId, $superadmin) {
            public int $unidad_id;
            private bool $superadmin;

            public function __construct(int $unidadId, bool $superadmin)
            {
                $this->unidad_id = $unidadId;
                $this->superadmin = $superadmin;
            }

            public function isSuperadmin(): bool
            {
                return $this->superadmin;
            }
        };
    }
}
