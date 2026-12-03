<?php

namespace App\Support;

final class SpatialCellKey
{
    public const PRECISION = 3;

    /**
     * Build the canonical risk-grid key used by hechos and Waze observations.
     *
     * @param mixed $lat
     * @param mixed $lng
     */
    public static function fromCoordinates($lat, $lng): ?string
    {
        $latitude = self::coordinate($lat, -90.0, 90.0);
        $longitude = self::coordinate($lng, -180.0, 180.0);

        if ($latitude === null || $longitude === null) {
            return null;
        }

        // En la cobertura operativa de Michoacan, un cero en cualquiera de los
        // ejes es un valor de relleno y nunca una ubicacion valida.
        if ($latitude == 0.0 || $longitude == 0.0) {
            return null;
        }

        return self::format($latitude) . ',' . self::format($longitude);
    }

    /**
     * @param mixed $value
     */
    private static function coordinate($value, float $minimum, float $maximum): ?float
    {
        if (is_string($value)) {
            $value = trim($value);
        }

        if ($value === '' || !is_numeric($value)) {
            return null;
        }

        $coordinate = (float) $value;

        if (!is_finite($coordinate) || $coordinate < $minimum || $coordinate > $maximum) {
            return null;
        }

        return $coordinate;
    }

    private static function format(float $coordinate): string
    {
        $rounded = round($coordinate, self::PRECISION);

        // Avoid two textual keys for the same zero-valued coordinate.
        if ($rounded == 0.0) {
            $rounded = 0.0;
        }

        return number_format($rounded, self::PRECISION, '.', '');
    }
}
