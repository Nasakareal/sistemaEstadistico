<?php

namespace App\Console\Commands;

use App\Helpers\StreetNormalizer;
use App\Models\DeviceToken;
use App\Models\WazeAlert;
use App\Services\PushService;
use App\Services\Waze\WazeAlertDeduplicationService;
use App\Services\Waze\WazeFeedIncidentNormalizer;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class FetchWazeAlerts extends Command
{
    protected $signature = 'waze:fetch-alerts';
    protected $description = 'Lee el feed JSON de Waze y manda push cuando hay alertas relevantes nuevas';

    public function handle()
    {
        $feedUrl = config('services.waze.feed_url');

        if (!$feedUrl) {
            $this->error('Falta configurar services.waze.feed_url');
            return 1;
        }

        try {
            $res = Http::withOptions([
                    'decode_content' => false,
                ])
                ->timeout(20)
                ->withHeaders([
                    'User-Agent' => 'Mozilla/5.0',
                    'Accept' => 'application/json,text/plain,*/*',
                ])
                ->get($feedUrl);

            if (!$res->ok()) {
                Log::warning('Waze feed no OK', ['status' => $res->status()]);
                $this->error('Waze feed no OK: ' . $res->status());
                return 1;
            }

            $body = $res->body();
            $data = json_decode($body, true);

            if (!is_array($data)) {
                Log::error('Waze feed: JSON inválido', ['sample' => substr($body, 0, 200)]);
                $this->error('Waze feed: JSON inválido');
                return 1;
            }

            $incidents = app(WazeFeedIncidentNormalizer::class)->extract($data);
            $incidents = array_values(array_filter($incidents, function (array $item): bool {
                return !empty($item['uuid'])
                    && $this->isRelevantAlert($item['type'] ?? null, $item['subtype'] ?? null);
            }));

            $existingByUuid = collect();
            foreach (array_chunk(array_values(array_unique(array_column($incidents, 'uuid'))), 1000) as $uuids) {
                $existingByUuid = $existingByUuid->merge(
                    WazeAlert::query()->whereIn('uuid', $uuids)->get()->keyBy('uuid')
                );
            }

            $savedTotal = 0;
            $notifiedTotal = 0;
            $observedAt = Carbon::now('America/Mexico_City');
            $supportsLastSeen = Schema::hasColumn('waze_alerts', 'last_seen_at');
            $supportsDuplicateOf = Schema::hasColumn('waze_alerts', 'duplicate_of_id');

            foreach ($incidents as $item) {
                $uuid = $item['uuid'] ?? null;
                $type = $item['type'] ?? null;
                $subtype = $item['subtype'] ?? null;

                $lat = $item['lat'] ?? null;
                $lng = $item['lng'] ?? null;

                $pubMillis = $item['pub_millis'] ?? null;
                $publishedAt = null;

                if (is_numeric($pubMillis)) {
                    try {
                        $publishedAt = Carbon::createFromTimestampMs((int) $pubMillis, 'UTC')
                            ->setTimezone('America/Mexico_City');
                    } catch (\Throwable $e) {
                        Log::warning('Waze feed: fecha inválida omitida', [
                            'uuid' => $uuid,
                            'pub_millis' => $pubMillis,
                        ]);
                    }
                }

                // El arreglo top-level `jams` representa el estado vigente del
                // feed. Si el proveedor omite updateMillis, usamos el instante
                // de recepcion para que la observacion no quede inutilizable.
                if ($publishedAt === null && ($item['source'] ?? null) === 'jam') {
                    $publishedAt = Carbon::now('America/Mexico_City');
                }

                $street = $item['street'] ?? null;

                $attributes = [
                    'waze_id' => $item['waze_id'] ?? null,
                    'type' => $type,
                    'subtype' => $subtype,
                    'country' => $item['country'] ?? null,
                    'city' => $item['city'] ?? null,
                    'street' => $street,
                    'street_norm' => StreetNormalizer::normalize($street),
                    'lat' => is_numeric($lat) ? (float) $lat : null,
                    'lng' => is_numeric($lng) ? (float) $lng : null,
                    'pub_millis' => is_numeric($pubMillis) ? (int) $pubMillis : null,
                    'published_at' => $publishedAt,
                    'raw' => $item['raw'] ?? $item,
                ];
                $existing = $existingByUuid->get($uuid);
                if ($existing !== null) {
                    if (($item['source'] ?? null) === 'jam') {
                        if ($existing->published_at !== null) {
                            $attributes['published_at'] = $existing->published_at;
                        }
                        $existing->fill($attributes);
                    } else {
                        $raw = $item['raw'] ?? $item;
                        if ($existing->raw !== $raw) {
                            $existing->raw = $raw;
                        }
                    }

                    if ($supportsLastSeen && $this->shouldRefreshLastSeen($existing, $observedAt)) {
                        $existing->last_seen_at = $observedAt;
                    }

                    if ($existing->isDirty()) {
                        $existing->save();
                    }
                    continue;
                }

                if ($supportsLastSeen) {
                    $attributes['last_seen_at'] = $observedAt;
                }

                $duplicate = null;
                if (!$this->isJam($type, $subtype)
                    && is_numeric($lat)
                    && is_numeric($lng)
                    && $publishedAt !== null) {
                    $duplicate = app(WazeAlertDeduplicationService::class)->findEquivalent(
                        $type,
                        $subtype,
                        (float) $lat,
                        (float) $lng,
                        $publishedAt
                    );
                }

                if ($supportsDuplicateOf && $duplicate !== null) {
                    $attributes['duplicate_of_id'] = $duplicate->id;
                }

                $wazeAlert = WazeAlert::create(array_merge($attributes, [
                    'uuid' => $uuid,
                    'notified' => false,
                ]));
                $existingByUuid->put($uuid, $wazeAlert);

                $savedTotal++;

                if ($duplicate !== null) {
                    Log::info('Waze alert grouped with a recent nearby event', [
                        'waze_uuid' => $wazeAlert->uuid,
                        'type' => $wazeAlert->type,
                        'subtype' => $wazeAlert->subtype,
                        'radius_km' => config('services.waze.dedup_radius_km', 2),
                        'window_minutes' => config('services.waze.dedup_window_minutes', 120),
                    ]);
                    continue;
                }

                // Jams feed the risk pipeline but must not generate crash pushes.
                if ($this->isJam($type, $subtype)) {
                    continue;
                }

                $sent = $this->notifyRelevantTokens($wazeAlert);
                $wazeAlert->update(['notified' => $sent]);

                if ($sent) {
                    $notifiedTotal++;
                }
            }

            Cache::forever('waze:feed:last_success_at', $observedAt->toIso8601String());

            $this->info("OK. Eventos Waze nuevos guardados: {$savedTotal}. Alertas notificadas: {$notifiedTotal}");
            return 0;

        } catch (\Throwable $e) {
            Log::error('Error leyendo Waze feed', [
                'error' => $e->getMessage(),
                'trace' => substr((string) $e->getTraceAsString(), 0, 1200),
            ]);
            $this->error('Error: ' . $e->getMessage());
            return 1;
        }
    }

    private function isRelevantAlert($type, $subtype): bool
    {
        return $this->isAccident($type, $subtype)
            || $this->isRoadClosed($type, $subtype)
            || $this->isJam($type, $subtype);
    }

    private function shouldRefreshLastSeen(WazeAlert $alert, Carbon $observedAt): bool
    {
        if ($alert->last_seen_at === null) {
            return true;
        }

        $minutes = max(1, (int) config('services.waze.last_seen_write_interval_minutes', 5));

        return $alert->last_seen_at->lte($observedAt->copy()->subMinutes($minutes));
    }

    private function isJam($type, $subtype): bool
    {
        return strtoupper(trim((string) $type)) === 'JAM';
    }

    private function isAccident($type, $subtype): bool
    {
        $type = strtoupper((string) $type);
        $subtype = strtoupper((string) $subtype);

        if ($type === 'ACCIDENT') {
            return true;
        }

        $hay = $type . ' ' . $subtype;

        if (strpos($hay, 'ACCIDENT') !== false) {
            return true;
        }

        if (strpos($hay, 'CRASH') !== false) {
            return true;
        }

        return false;
    }

    private function isRoadClosed($type, $subtype): bool
    {
        $type = strtoupper((string) $type);
        $subtype = strtoupper((string) $subtype);

        if ($type === 'ROAD_CLOSED') {
            return true;
        }

        $hay = $type . ' ' . $subtype;

        if (strpos($hay, 'ROAD_CLOSED') !== false) {
            return true;
        }

        if (strpos($hay, 'CLOSED') !== false) {
            return true;
        }

        if (strpos($hay, 'BLOCK') !== false) {
            return true;
        }

        if (strpos($hay, 'CLOSURE') !== false) {
            return true;
        }

        return false;
    }

    private function isInsideMorelia(WazeAlert $wazeAlert): bool
    {
        $city = mb_strtoupper(trim((string) $wazeAlert->city));
        return $city === 'MORELIA';
    }

    private function getTokensByUserId(int $userId): array
    {
        $query = DeviceToken::query()
            ->join('users', 'users.id', '=', 'device_tokens.user_id')
            ->where('users.id', $userId)
            ->where('users.receive_waze_alerts', true)
            ->whereNotNull('device_tokens.token')
            ->where('device_tokens.token', '!=', '');

        $this->excludeVialidadesUrbanasNoWazeUsers($query);

        return $query
            ->pluck('device_tokens.token')
            ->unique()
            ->values()
            ->toArray();
    }

    private function getTokensByUnidadId(int $unidadId, array $excludeUserIds = []): array
    {
        $query = DeviceToken::query()
            ->join('users', 'users.id', '=', 'device_tokens.user_id')
            ->whereNotNull('device_tokens.token')
            ->where('device_tokens.token', '!=', '')
            ->where('users.unidad_id', $unidadId)
            ->where('users.receive_waze_alerts', true);

        $this->excludeVialidadesUrbanasNoWazeUsers($query);

        return $query->when(!empty($excludeUserIds), function ($q) use ($excludeUserIds) {
                $q->whereNotIn('users.id', $excludeUserIds);
            })
            ->pluck('device_tokens.token')
            ->unique()
            ->values()
            ->toArray();
    }

    private function getGeneralTokensExceptUnidad(array $excludeUnidadIds = [], array $excludeUserIds = []): array
    {
        $query = DeviceToken::query()
            ->join('users', 'users.id', '=', 'device_tokens.user_id')
            ->whereNotNull('device_tokens.token')
            ->where('device_tokens.token', '!=', '')
            ->where('users.receive_waze_alerts', true);

        $this->excludeVialidadesUrbanasNoWazeUsers($query);

        return $query->when(!empty($excludeUnidadIds), function ($q) use ($excludeUnidadIds) {
                $q->where(function ($sub) use ($excludeUnidadIds) {
                    $sub->whereNull('users.unidad_id')
                        ->orWhereNotIn('users.unidad_id', $excludeUnidadIds);
                });
            })
            ->when(!empty($excludeUserIds), function ($q) use ($excludeUserIds) {
                $q->whereNotIn('users.id', $excludeUserIds);
            })
            ->pluck('device_tokens.token')
            ->unique()
            ->values()
            ->toArray();
    }

    private function getNearbyTokens(WazeAlert $wazeAlert): array
    {
        if (!is_numeric($wazeAlert->lat) || !is_numeric($wazeAlert->lng)) {
            return [];
        }

        $lat = (float) $wazeAlert->lat;
        $lng = (float) $wazeAlert->lng;
        $radiusKm = $this->wazeNotifyRadiusKm();
        $maxAgeMinutes = $this->wazeLocationMaxAgeMinutes();

        $distanceSql = '(6371.0088 * 2 * ASIN(LEAST(1, SQRT('
            . 'POWER(SIN(RADIANS(user_locations.lat - ?) / 2), 2) + '
            . 'COS(RADIANS(?)) * COS(RADIANS(user_locations.lat)) * '
            . 'POWER(SIN(RADIANS(user_locations.lng - ?) / 2), 2)'
            . '))))';

        $query = DeviceToken::query()
            ->join('users', 'users.id', '=', 'device_tokens.user_id')
            ->join('user_locations', 'user_locations.user_id', '=', 'users.id')
            ->whereNotNull('device_tokens.token')
            ->where('device_tokens.token', '!=', '')
            ->where('users.receive_waze_alerts', true);

        $this->excludeVialidadesUrbanasNoWazeUsers($query);

        return $query->where('users.compartir_ubicacion', 1)
            ->whereNotNull('user_locations.lat')
            ->whereNotNull('user_locations.lng')
            ->where('user_locations.captured_at', '>=', Carbon::now('America/Mexico_City')->subMinutes($maxAgeMinutes))
            ->select('device_tokens.token')
            ->selectRaw($distanceSql . ' AS distance_km', [$lat, $lat, $lng])
            ->whereRaw($distanceSql . ' <= ?', [$lat, $lat, $lng, $radiusKm])
            ->orderBy('distance_km')
            ->get()
            ->pluck('token')
            ->unique()
            ->values()
            ->toArray();
    }

    private function excludeVialidadesUrbanasNoWazeUsers($query): void
    {
        $query->where(function ($users) {
            $users->whereNull('users.unidad_id')
                ->orWhere('users.unidad_id', '!=', 5);
        });
    }

    private function wazeNotifyRadiusKm(): float
    {
        return max(1, (float) config('services.waze.notify_radius_km', 75));
    }

    private function wazeLocationMaxAgeMinutes(): int
    {
        return max(1, (int) config('services.waze.notify_location_max_age_minutes', 720));
    }

    private function notifyRelevantTokens(WazeAlert $wazeAlert): bool
    {
        $lat = $wazeAlert->lat;
        $lng = $wazeAlert->lng;

        $mapsUrl = '';
        if ($lat !== null && $lng !== null) {
            $mapsUrl = 'https://www.google.com/maps/search/?api=1&query=' . $lat . ',' . $lng;
        }

        $basePlace = $wazeAlert->street ?: ($wazeAlert->city ?: 'zona sin calle');

        $isAccident = $this->isAccident($wazeAlert->type, $wazeAlert->subtype);
        $isRoadClosed = $this->isRoadClosed($wazeAlert->type, $wazeAlert->subtype);

        if ($isAccident) {
            $title = 'Waze: Choque reportado';
            $body  = 'Choque en ' . $basePlace;
            $payloadType = 'WAZE_ACCIDENT';
        } elseif ($isRoadClosed) {
            $title = 'Waze: Cierre reportado';
            $body  = 'Cierre en ' . $basePlace;
            $payloadType = 'WAZE_ROAD_CLOSED';
        } else {
            return false;
        }

        $payload = [
            'type'      => $payloadType,
            'waze_uuid' => (string) $wazeAlert->uuid,
            'lat'       => $lat !== null ? (string) $lat : '',
            'lng'       => $lng !== null ? (string) $lng : '',
            'maps_url'  => $mapsUrl,
        ];

        $tokensAdmin = $this->getTokensByUserId(1);

        $tokensGeneral = $this->getGeneralTokensExceptUnidad([1, 4, 5], [1]);

        $tokensCarreteras = $this->getTokensByUnidadId(4, [1]);

        $tokensSiniestros = [];
        if ($isAccident && $this->isInsideMorelia($wazeAlert)) {
            $tokensSiniestros = $this->getTokensByUnidadId(1, [1]);
        }

        $tokensVialidadesUrbanas = [];

        $tokensNearby = $this->getNearbyTokens($wazeAlert);

        $tokens = collect(array_merge(
            $tokensAdmin,
            $tokensGeneral,
            $tokensCarreteras,
            $tokensSiniestros,
            $tokensVialidadesUrbanas,
            $tokensNearby
        ))
            ->filter()
            ->unique()
            ->values()
            ->toArray();

        Log::info('Waze notify tokens', [
            'waze_uuid' => $wazeAlert->uuid,
            'type' => $wazeAlert->type,
            'subtype' => $wazeAlert->subtype,
            'city' => $wazeAlert->city,
            'street' => $wazeAlert->street,
            'lat' => $lat,
            'lng' => $lng,
            'radius_km' => $this->wazeNotifyRadiusKm(),
            'location_max_age_minutes' => $this->wazeLocationMaxAgeMinutes(),
            'admin_tokens' => count($tokensAdmin),
            'general_tokens' => count($tokensGeneral),
            'carreteras_tokens' => count($tokensCarreteras),
            'siniestros_tokens' => count($tokensSiniestros),
            'vialidades_urbanas_tokens' => count($tokensVialidadesUrbanas),
            'nearby_tokens' => count($tokensNearby),
            'tokens_total' => count($tokens),
        ]);

        if (count($tokens) === 0) {
            Log::warning('Waze notify: no device tokens found for this alert', [
                'waze_uuid' => $wazeAlert->uuid,
                'type' => $wazeAlert->type,
                'subtype' => $wazeAlert->subtype,
                'city' => $wazeAlert->city,
                'street' => $wazeAlert->street,
                'lat' => $lat,
                'lng' => $lng,
                'radius_km' => $this->wazeNotifyRadiusKm(),
                'location_max_age_minutes' => $this->wazeLocationMaxAgeMinutes(),
            ]);
            return false;
        }

        return app(PushService::class)->sendToTokens($tokens, $title, $body, $payload);
    }
}
