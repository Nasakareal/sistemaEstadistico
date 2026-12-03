<?php

namespace App\Services\Waze;

use App\Support\SpatialCellKey;

final class WazeFeedIncidentNormalizer
{
    /**
     * Normalize alert and jam collections from a Waze feed into one contract.
     */
    public function extract(array $payload): array
    {
        $incidents = [];

        foreach ($this->collection($payload['alerts'] ?? []) as $item) {
            $normalized = $this->normalizeAlert($item);

            if ($normalized !== null) {
                $incidents[] = $normalized;
            }
        }

        foreach ($this->collection($payload['jams'] ?? []) as $item) {
            $normalized = $this->normalizeJam($item);

            if ($normalized !== null) {
                $incidents[] = $normalized;
            }
        }

        return $incidents;
    }

    private function normalizeAlert(array $item): ?array
    {
        $uuid = $this->stringValue($item['uuid'] ?? null);

        if ($uuid === null) {
            return null;
        }

        [$lat, $lng] = $this->coordinates($item);

        return [
            'source' => 'alert',
            'uuid' => $uuid,
            'waze_id' => $this->stringValue($item['id'] ?? null),
            'type' => $this->stringValue($item['type'] ?? null),
            'subtype' => $this->stringValue($item['subtype'] ?? null),
            'country' => $this->stringValue($item['country'] ?? null),
            'city' => $this->stringValue($item['city'] ?? null),
            'street' => $this->stringValue($item['street'] ?? null),
            'lat' => $lat,
            'lng' => $lng,
            'pub_millis' => $this->millis($item),
            'raw' => $item,
        ];
    }

    private function normalizeJam(array $item): ?array
    {
        [$lat, $lng] = $this->coordinates($item);

        // A jam without a valid position cannot contribute to a spatial risk cell.
        if (SpatialCellKey::fromCoordinates($lat, $lng) === null) {
            return null;
        }

        $wazeId = $this->stringValue($item['uuid'] ?? ($item['id'] ?? null));
        $pubMillis = $this->millis($item);
        $street = $this->stringValue($item['street'] ?? null);
        $level = isset($item['level']) && is_numeric($item['level'])
            ? max(0, min(5, (int) $item['level']))
            : null;

        $identity = $wazeId !== null
            ? 'waze-id:' . $wazeId
            : json_encode([
                'lat' => round((float) $lat, 7),
                'lng' => round((float) $lng, 7),
                'street' => $street,
                'pub_millis' => $pubMillis,
                'length' => $item['length'] ?? null,
            ], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        return [
            'source' => 'jam',
            // The database column is UUID-sized; hash Waze's numeric/string jam id
            // into a deterministic 36-character identifier.
            'uuid' => 'jam-' . substr(hash('sha256', (string) $identity), 0, 32),
            'waze_id' => $wazeId,
            'type' => 'JAM',
            'subtype' => $level === null ? 'JAM' : 'JAM_LEVEL_' . $level,
            'country' => $this->stringValue($item['country'] ?? null),
            'city' => $this->stringValue($item['city'] ?? null),
            'street' => $street,
            'lat' => (float) $lat,
            'lng' => (float) $lng,
            'pub_millis' => $pubMillis,
            'raw' => $item,
        ];
    }

    private function coordinates(array $item): array
    {
        $location = isset($item['location']) && is_array($item['location'])
            ? $item['location']
            : [];

        $lat = $location['y'] ?? ($location['lat'] ?? null);
        $lng = $location['x'] ?? ($location['lng'] ?? ($location['lon'] ?? null));

        if (SpatialCellKey::fromCoordinates($lat, $lng) !== null) {
            return [(float) $lat, (float) $lng];
        }

        $points = [];

        foreach ($this->collection($item['line'] ?? []) as $point) {
            $pointLat = $point['y'] ?? ($point['lat'] ?? null);
            $pointLng = $point['x'] ?? ($point['lng'] ?? ($point['lon'] ?? null));

            if (SpatialCellKey::fromCoordinates($pointLat, $pointLng) !== null) {
                $points[] = [(float) $pointLat, (float) $pointLng];
            }
        }

        if ($points === []) {
            return [null, null];
        }

        // Keep the representative point on the reported road geometry.
        return $points[(int) floor((count($points) - 1) / 2)];
    }

    private function millis(array $item): ?int
    {
        $value = $item['pubMillis'] ?? ($item['updateMillis'] ?? null);

        if (!is_numeric($value) || (float) $value < 0) {
            return null;
        }

        return (int) $value;
    }

    private function stringValue($value): ?string
    {
        if (!is_scalar($value)) {
            return null;
        }

        $value = trim((string) $value);

        return $value === '' ? null : $value;
    }

    private function collection($value): array
    {
        if (!is_array($value)) {
            return [];
        }

        return array_values(array_filter($value, 'is_array'));
    }
}
