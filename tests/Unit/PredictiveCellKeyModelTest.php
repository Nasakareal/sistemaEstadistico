<?php

namespace Tests\Unit;

use App\Models\Hechos;
use App\Models\WazeAlert;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PredictiveCellKeyModelTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'predictive_cell_testing');
        config()->set('database.connections.predictive_cell_testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        DB::purge('predictive_cell_testing');
        DB::setDefaultConnection('predictive_cell_testing');

        Schema::create('hechos', function (Blueprint $table) {
            $table->id();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('cell_key', 32)->nullable();
            $table->timestamps();
        });

        Schema::create('waze_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('cell_key', 32)->nullable();
            $table->timestamps();
        });
    }

    public function test_hecho_calcula_y_actualiza_cell_key_al_guardar(): void
    {
        $hecho = Hechos::query()->create([
            'lat' => 19.7032,
            // El mutador historico normaliza la longitud al hemisferio oeste.
            'lng' => 101.1857,
        ]);

        $this->assertSame('19.703,-101.186', $hecho->cell_key);

        $hecho->update(['lat' => 19.7106, 'lng' => -101.1914]);

        $this->assertSame('19.711,-101.191', $hecho->fresh()->cell_key);
    }

    public function test_alerta_waze_calcula_y_limpia_cell_key_segun_coordenadas(): void
    {
        $alert = WazeAlert::query()->create([
            'uuid' => 'cell-key-waze',
            'lat' => 19.7004,
            'lng' => -101.2004,
        ]);

        $this->assertSame('19.700,-101.200', $alert->cell_key);

        $alert->update(['lat' => null]);

        $this->assertNull($alert->fresh()->cell_key);
    }
}
