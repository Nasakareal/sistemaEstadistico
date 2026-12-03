<?php

namespace Tests\Unit;

use App\Support\SpatialCellKey;
use PHPUnit\Framework\TestCase;

class SpatialCellKeyTest extends TestCase
{
    public function test_construye_clave_canonica_con_tres_decimales(): void
    {
        $this->assertSame('19.703,-101.186', SpatialCellKey::fromCoordinates(19.7032, -101.1857));
        $this->assertSame('19.700,-101.200', SpatialCellKey::fromCoordinates(' 19.7 ', '-101.2'));
        $this->assertSame('0.000,0.000', SpatialCellKey::fromCoordinates(-0.0001, 0.0001));
    }

    public function test_rechaza_coordenadas_incompletas_o_fuera_de_rango(): void
    {
        $this->assertNull(SpatialCellKey::fromCoordinates(null, -101));
        $this->assertNull(SpatialCellKey::fromCoordinates('', -101));
        $this->assertNull(SpatialCellKey::fromCoordinates('n/a', -101));
        $this->assertNull(SpatialCellKey::fromCoordinates(91, -101));
        $this->assertNull(SpatialCellKey::fromCoordinates(19, -181));
        $this->assertNull(SpatialCellKey::fromCoordinates(0, -101));
        $this->assertNull(SpatialCellKey::fromCoordinates(19, 0));
    }
}
