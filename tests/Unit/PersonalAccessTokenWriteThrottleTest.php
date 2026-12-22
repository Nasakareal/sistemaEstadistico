<?php

namespace Tests\Unit;

use App\Models\PersonalAccessToken;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class PersonalAccessTokenWriteThrottleTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Schema::create('personal_access_tokens', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('tokenable_id');
            $table->string('tokenable_type');
            $table->string('name');
            $table->string('token')->unique();
            $table->text('abilities')->nullable();
            $table->dateTime('last_used_at')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->boolean('is_permanent')->default(false);
            $table->timestamps();
        });
        config(['sanctum.last_used_write_interval_minutes' => 5]);
    }

    public function test_dos_solicitudes_concurrentes_solo_persisten_la_primera(): void
    {
        Carbon::setTestNow('2026-12-21 10:00:00');
        $id = DB::table('personal_access_tokens')->insertGetId([
            'tokenable_id' => 1,
            'tokenable_type' => 'App\\Models\\User',
            'name' => 'mobile',
            'token' => str_repeat('a', 64),
            'abilities' => '["*"]',
            'last_used_at' => '2026-12-21 09:00:00',
            'created_at' => now(),
            'updated_at' => '2026-12-21 09:00:00',
        ]);

        $requestA = PersonalAccessToken::findOrFail($id);
        $requestB = PersonalAccessToken::findOrFail($id);

        $requestA->forceFill(['last_used_at' => now()])->save();
        Carbon::setTestNow('2026-12-21 10:00:01');
        $requestB->forceFill(['last_used_at' => now()])->save();

        $this->assertSame(
            '2026-12-21 10:00:00',
            DB::table('personal_access_tokens')->where('id', $id)->value('last_used_at')
        );

        Carbon::setTestNow('2026-12-21 10:05:01');
        PersonalAccessToken::findOrFail($id)->forceFill(['last_used_at' => now()])->save();
        $this->assertSame(
            '2026-12-21 10:05:01',
            DB::table('personal_access_tokens')->where('id', $id)->value('last_used_at')
        );

        Carbon::setTestNow();
    }

    public function test_prune_es_dry_run_y_excluye_integraciones_permanentes(): void
    {
        foreach ([false, true] as $permanent) {
            DB::table('personal_access_tokens')->insert([
                'tokenable_id' => 1,
                'tokenable_type' => 'App\\Models\\User',
                'name' => $permanent ? 'institutional' : 'mobile',
                'token' => hash('sha256', (string) $permanent),
                'abilities' => '["*"]',
                'last_used_at' => now()->subDays(100),
                'is_permanent' => $permanent,
                'created_at' => now()->subDays(100),
                'updated_at' => now()->subDays(100),
            ]);
        }

        $this->artisan('security:prune-inactive-tokens --days=60')
            ->expectsOutput('Tokens inactivos por mas de 60 dias: 1')
            ->expectsOutput('Integraciones permanentes excluidas: 1')
            ->assertExitCode(0);

        $this->assertSame(2, DB::table('personal_access_tokens')->count());
    }
}
