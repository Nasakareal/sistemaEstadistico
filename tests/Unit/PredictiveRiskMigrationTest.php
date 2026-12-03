<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PredictiveRiskMigrationTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config()->set('database.default', 'predictive_migration_testing');
        config()->set('database.connections.predictive_migration_testing', [
            'driver' => 'sqlite',
            'database' => ':memory:',
            'prefix' => '',
            'foreign_key_constraints' => true,
        ]);
        DB::purge('predictive_migration_testing');
        DB::setDefaultConnection('predictive_migration_testing');

        foreach (['hechos', 'waze_alerts'] as $tableName) {
            Schema::create($tableName, function (Blueprint $table) use ($tableName) {
                $table->id();
                $table->decimal('lat', 10, 7)->nullable();
                $table->decimal('lng', 10, 7)->nullable();
                $table->string('cell_key', 32)->nullable();
                if ($tableName === 'waze_alerts') {
                    $table->dateTime('published_at')->nullable();
                }
            });
        }

        Schema::create('risk_zones', function (Blueprint $table) {
            $table->id();
            $table->string('cell_key', 32);
            $table->unsignedSmallInteger('window_min');
            $table->string('corredor', 64)->nullable();
        });
    }

    public function test_repara_claves_y_deduplica_zonas_de_forma_idempotente(): void
    {
        DB::table('hechos')->insert([
            ['lat' => 19.7032, 'lng' => -101.1857, 'cell_key' => null],
            ['lat' => 95, 'lng' => -101.2, 'cell_key' => 'invalida'],
            ['lat' => 0, 'lng' => 0, 'cell_key' => 'relleno'],
        ]);
        DB::table('waze_alerts')->insert([
            ['lat' => 19.7, 'lng' => -101.2, 'cell_key' => 'vieja', 'published_at' => '2026-12-02 12:00:00'],
        ]);
        DB::table('risk_zones')->insert([
            ['cell_key' => '19.703,-101.186', 'window_min' => 60, 'corredor' => null],
            ['cell_key' => '19.703,-101.186', 'window_min' => 60, 'corredor' => null],
        ]);

        $migration = require database_path('migrations/2026_12_02_235000_repair_predictive_risk_pipeline.php');
        $migration->up();
        $migration->up();

        $this->assertSame('19.703,-101.186', DB::table('hechos')->where('id', 1)->value('cell_key'));
        $this->assertNull(DB::table('hechos')->where('id', 2)->value('cell_key'));
        $this->assertNull(DB::table('hechos')->where('id', 3)->value('cell_key'));
        $this->assertSame('19.700,-101.200', DB::table('waze_alerts')->where('id', 1)->value('cell_key'));
        $this->assertSame('2026-12-02 12:00:00', DB::table('waze_alerts')->where('id', 1)->value('last_seen_at'));
        $this->assertSame(1, DB::table('risk_zones')->count());
        $this->assertSame('', DB::table('risk_zones')->value('corredor'));
        $this->assertSame(2, DB::table('risk_zones')->value('id'));
    }
}
