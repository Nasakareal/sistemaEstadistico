<?php

namespace Tests\Unit;

use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;
use Carbon\Carbon;
use Tests\TestCase;

class FetchWazeAlertsJamPersistenceTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        config([
            'database.default' => 'predictive_jam_test',
            'database.connections.predictive_jam_test' => [
                'driver' => 'sqlite',
                'database' => ':memory:',
                'prefix' => '',
                'foreign_key_constraints' => true,
            ],
            'services.waze.feed_url' => 'https://waze.test/feed.json',
        ]);

        DB::purge('predictive_jam_test');
        DB::setDefaultConnection('predictive_jam_test');

        Schema::create('waze_alerts', function (Blueprint $table) {
            $table->id();
            $table->string('uuid')->unique();
            $table->string('waze_id')->nullable();
            $table->string('type')->nullable();
            $table->string('subtype')->nullable();
            $table->string('country')->nullable();
            $table->string('city')->nullable();
            $table->string('street')->nullable();
            $table->string('street_norm')->nullable();
            $table->decimal('lat', 10, 7)->nullable();
            $table->decimal('lng', 10, 7)->nullable();
            $table->string('cell_key', 32)->nullable();
            $table->unsignedBigInteger('pub_millis')->nullable();
            $table->dateTime('published_at')->nullable();
            $table->dateTime('last_seen_at')->nullable();
            $table->boolean('notified')->default(false);
            $table->json('raw')->nullable();
            $table->timestamps();
        });
    }

    public function test_un_jam_activo_se_refresca_sin_duplicarse(): void
    {
        Http::fakeSequence()
            ->push($this->feed(1796277600000, 'Avenida Inicial', 3), 200)
            ->push($this->feed(1796277900000, 'Avenida Actualizada', 4), 200);

        $this->artisan('waze:fetch-alerts')->assertExitCode(0);
        $firstPublishedAt = DB::table('waze_alerts')->value('published_at');
        $this->artisan('waze:fetch-alerts')->assertExitCode(0);

        $this->assertSame(1, DB::table('waze_alerts')->count());
        $jam = DB::table('waze_alerts')->first();

        $this->assertSame('JAM', $jam->type);
        $this->assertSame('JAM_LEVEL_4', $jam->subtype);
        $this->assertSame('Avenida Actualizada', $jam->street);
        $this->assertSame(1796277900000, (int) $jam->pub_millis);
        $this->assertSame('19.700,-101.200', $jam->cell_key);
        $this->assertNotNull($jam->last_seen_at);
        $this->assertSame($firstPublishedAt, $jam->published_at);
        $this->assertNotNull(Cache::get('waze:feed:last_success_at'));
    }

    public function test_el_mismo_feed_no_reescribe_la_alerta(): void
    {
        Carbon::setTestNow('2026-12-21 10:00:00');
        Http::fake([
            '*' => Http::response($this->feed(1796277600000, 'Avenida Estable', 3), 200),
        ]);

        $this->artisan('waze:fetch-alerts')->assertExitCode(0);
        $before = DB::table('waze_alerts')->first();

        Carbon::setTestNow('2026-12-21 10:01:00');
        $this->artisan('waze:fetch-alerts')->assertExitCode(0);
        $after = DB::table('waze_alerts')->first();

        $this->assertSame($before->updated_at, $after->updated_at);
        $this->assertSame($before->last_seen_at, $after->last_seen_at);
        $this->assertSame($before->raw, $after->raw);

        Carbon::setTestNow();
    }

    private function feed(int $updateMillis, string $street, int $level): array
    {
        return [
            'alerts' => [],
            'jams' => [[
                'id' => 'jam-persistente-1',
                'updateMillis' => $updateMillis,
                'street' => $street,
                'city' => 'Morelia',
                'country' => 'MX',
                'level' => $level,
                'location' => ['y' => 19.7, 'x' => -101.2],
            ]],
        ];
    }
}
