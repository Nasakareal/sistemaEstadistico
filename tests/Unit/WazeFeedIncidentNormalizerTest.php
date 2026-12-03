<?php

namespace Tests\Unit;

use App\Services\Waze\WazeFeedIncidentNormalizer;
use PHPUnit\Framework\TestCase;

class WazeFeedIncidentNormalizerTest extends TestCase
{
    public function test_extrae_alertas_y_jams_en_un_solo_contrato(): void
    {
        $normalizer = new WazeFeedIncidentNormalizer();
        $result = $normalizer->extract([
            'alerts' => [[
                'uuid' => 'alert-1',
                'id' => '101',
                'type' => 'ACCIDENT',
                'pubMillis' => 1700000000000,
                'location' => ['y' => 19.7, 'x' => -101.2],
            ]],
            'jams' => [[
                'uuid' => 'jam-source-1',
                'level' => 4,
                'updateMillis' => 1700000001000,
                'street' => 'Av. Camelinas',
                'line' => [
                    ['y' => 19.700, 'x' => -101.200],
                    ['y' => 19.701, 'x' => -101.201],
                    ['y' => 19.702, 'x' => -101.202],
                ],
            ]],
        ]);

        $this->assertCount(2, $result);
        $this->assertSame('alert', $result[0]['source']);
        $this->assertSame('ACCIDENT', $result[0]['type']);
        $this->assertSame('jam', $result[1]['source']);
        $this->assertSame('JAM', $result[1]['type']);
        $this->assertSame('JAM_LEVEL_4', $result[1]['subtype']);
        $this->assertSame(19.701, $result[1]['lat']);
        $this->assertSame(-101.201, $result[1]['lng']);
        $this->assertSame(36, strlen($result[1]['uuid']));
        $this->assertSame($result[1]['uuid'], $normalizer->extract(['jams' => [[
            'uuid' => 'jam-source-1',
            'level' => 4,
            'updateMillis' => 1700000001000,
            'street' => 'Av. Camelinas',
            'line' => [['y' => 19.701, 'x' => -101.201]],
        ]]])[0]['uuid']);
    }

    public function test_omite_jams_sin_geometria_y_colecciones_malformadas(): void
    {
        $normalizer = new WazeFeedIncidentNormalizer();

        $this->assertSame([], $normalizer->extract([
            'alerts' => 'invalid',
            'jams' => [['uuid' => 'jam-without-location']],
        ]));
    }
}
