<?php

namespace App\Models;

use App\Support\SpatialCellKey;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Schema;

class WazeAlert extends Model
{
    private static array $cellKeyColumnCache = [];

    protected $table = 'waze_alerts';

    protected $fillable = [
        'uuid',
        'duplicate_of_id',
        'waze_id',
        'type',
        'subtype',
        'country',
        'city',
        'street',
        'street_norm',
        'lat',
        'lng',
        'cell_key',
        'pub_millis',
        'published_at',
        'last_seen_at',
        'notified',
        'raw',
    ];

    protected $casts = [
        'raw' => 'array',
        'published_at' => 'datetime',
        'last_seen_at' => 'datetime',
        'notified' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::saving(function (WazeAlert $alert): void {
            if (!self::hasCellKeyColumn($alert)) {
                return;
            }
            $alert->cell_key = SpatialCellKey::fromCoordinates($alert->lat, $alert->lng);
        });
    }

    private static function hasCellKeyColumn(WazeAlert $alert): bool
    {
        $connection = $alert->getConnectionName() ?: (string) config('database.default');
        $key = $connection . ':' . $alert->getTable();

        if (!array_key_exists($key, self::$cellKeyColumnCache)) {
            self::$cellKeyColumnCache[$key] = Schema::connection($connection)
                ->hasColumn($alert->getTable(), 'cell_key');
        }

        return self::$cellKeyColumnCache[$key];
    }
}
