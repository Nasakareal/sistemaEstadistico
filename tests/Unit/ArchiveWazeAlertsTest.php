<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class ArchiveWazeAlertsTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('waze_alerts', function (Blueprint $table) {
            $table->id();
            $table->dateTime('published_at')->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->json('raw')->nullable();
            $table->timestamps();
        });
        Schema::create('waze_alert_archives', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('waze_alert_id')->unique();
            $table->binary('raw_gzip');
            $table->unsignedInteger('raw_bytes');
            $table->dateTime('archived_at');
        });

        DB::table('waze_alerts')->insert([
            'published_at' => now()->subDays(100),
            'last_seen_at' => now()->subDays(100),
            'raw' => json_encode(['uuid' => 'old-alert', 'street' => 'Avenida Morelos']),
            'created_at' => now()->subDays(100),
            'updated_at' => now()->subDays(100),
        ]);
    }

    public function test_archivado_es_dry_run_por_defecto_y_es_reversible(): void
    {
        $this->artisan('waze:archive-alerts --days=90')->assertExitCode(0);
        $this->assertNotNull(DB::table('waze_alerts')->value('raw'));
        $this->assertSame(0, DB::table('waze_alert_archives')->count());

        $this->artisan('waze:archive-alerts --days=90 --execute')->assertExitCode(0);
        $this->assertNull(DB::table('waze_alerts')->value('raw'));
        $this->assertSame(1, DB::table('waze_alert_archives')->count());

        $this->artisan('waze:archive-alerts --restore --execute')->assertExitCode(0);
        $this->assertStringContainsString('old-alert', DB::table('waze_alerts')->value('raw'));
        $this->assertSame(0, DB::table('waze_alert_archives')->count());
    }
}
