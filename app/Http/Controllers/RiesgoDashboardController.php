<?php

namespace App\Http\Controllers;

use App\Services\Risk\CrashRiskScoringService;
use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class RiesgoDashboardController extends Controller
{
    private const TZ = 'America/Mexico_City';
    private const MAX_HISTORY_DAYS = 3650;
    private const MAX_HISTORY_CELLS_PAYLOAD = 600;
    private const MAX_WAZE_POINTS_PAYLOAD = 600;
    private const MAX_MATCHES_PAYLOAD = 150;

    private CrashRiskScoringService $scoring;
    private ?bool $wazeLastSeenSupported = null;

    public function __construct(CrashRiskScoringService $scoring)
    {
        $this->scoring = $scoring;
    }

    public function index()
    {
        [$fechaInicio, $fechaFin, $fechaMin, $fechaMax, $diasDisponibles] = $this->defaultDateRange();

        return view('waze.riesgo.index', [
            'fechaInicio' => $fechaInicio,
            'fechaFin' => $fechaFin,
            'fechaMin' => $fechaMin,
            'fechaMax' => $fechaMax,
            'diasDisponibles' => $diasDisponibles,
            'hechosConCoordenada' => $this->validGeoHechosQuery()->count(),
            'wazeRecientes' => $this->validWazeQuery()
                ->whereRaw($this->wazeObservedAtSql() . ' >= ?', [
                    Carbon::now(self::TZ)->subHours(72)->toDateTimeString(),
                ])
                ->count(),
        ]);
    }

    public function data(Request $request)
    {
        $precision = (int) $request->query('precision', 3);
        if (!in_array($precision, [2, 3, 4], true)) {
            $precision = 3;
        }

        [$defaultDesde, $defaultHasta] = $this->defaultDateRange();
        $desdeDate = $this->parseDate((string) $request->query('desde', $defaultDesde));
        $hastaDate = $this->parseDate((string) $request->query('hasta', $defaultHasta));

        if ($desdeDate === null || $hastaDate === null) {
            return response()->json(['error' => 'Las fechas deben usar el formato AAAA-MM-DD.'], 422);
        }

        if ($desdeDate > $hastaDate) {
            [$desdeDate, $hastaDate] = [$hastaDate, $desdeDate];
        }

        $historyDays = Carbon::parse($desdeDate, self::TZ)
            ->diffInDays(Carbon::parse($hastaDate, self::TZ)) + 1;

        if ($historyDays > self::MAX_HISTORY_DAYS) {
            return response()->json([
                'error' => 'El periodo historico no puede exceder ' . self::MAX_HISTORY_DAYS . ' dias.',
            ], 422);
        }

        $ventana = $this->clampInt($request->query('ventana', 60), 15, 240, 60);
        $wazeHoras = $this->clampInt($request->query('waze_horas', 24), 1, 168, 24);
        $horizonte = $this->clampInt($request->query('horizonte', 3), 1, 12, 3);
        $limite = $this->clampInt($request->query('limite', 50), 20, 200, 50);
        $incluirHechos = $this->boolQuery($request, 'incluir_hechos', false);
        $incluirWaze = $this->boolQuery($request, 'incluir_waze', true);
        $incluirMatches = $this->boolQuery($request, 'incluir_matches', false);

        $now = Carbon::now(self::TZ);
        $cacheKey = 'riesgo-dashboard:v2:' . sha1(json_encode([
            $desdeDate,
            $hastaDate,
            $precision,
            $ventana,
            $wazeHoras,
            $horizonte,
            $limite,
            $incluirHechos,
            $incluirWaze,
            $incluirMatches,
            $now->format('YmdHi'),
        ]));
        $cached = Cache::get($cacheKey);
        if (is_array($cached)) {
            return response()->json($cached);
        }

        $desdeDT = Carbon::parse($desdeDate, self::TZ)->startOfDay()->toDateTimeString();
        $hastaDT = Carbon::parse($hastaDate, self::TZ)->endOfDay()->toDateTimeString();
        $wazeDesde = $now->copy()->subHours($wazeHoras)->toDateTimeString();
        $wazeVentanaDesde = $now->copy()->subMinutes($ventana)->toDateTimeString();
        $recentCoverage = min(30, $historyDays);
        $previousCoverage = min(30, max(0, $historyDays - $recentCoverage));
        $recentSince = Carbon::parse($hastaDate, self::TZ)
            ->subDays(max(0, $recentCoverage - 1))
            ->toDateString();
        $previousUntil = Carbon::parse($recentSince, self::TZ)->subDay()->toDateString();
        $previousSince = $previousCoverage > 0
            ? Carbon::parse($previousUntil, self::TZ)->subDays($previousCoverage - 1)->toDateString()
            : $recentSince;
        $futureSlots = $this->futureSlots($now, $horizonte);

        $hechosCells = $this->historicalCells(
            $precision,
            $desdeDate,
            $hastaDate,
            $recentSince,
            $previousSince,
            $previousUntil,
            $futureSlots
        );
        $severityByCell = $this->severityByCell($precision, $desdeDate, $hastaDate);
        $wazeAgg = $this->wazeAggregates(
            $precision,
            $wazeDesde,
            $wazeVentanaDesde,
            $now,
            $ventana
        );

        $wazeLastAt = $this->validWazeQuery()
            ->whereRaw($this->wazeObservedAtSql() . ' <= ?', [$now->toDateTimeString()])
            ->selectRaw('MAX(' . $this->wazeObservedAtSql() . ') AS last_at')
            ->value('last_at');
        $wazeFeedLastAt = Cache::get('waze:feed:last_success_at');
        $wazeHealthAt = $this->parsePastDateTime($wazeFeedLastAt, $now)
            ?: $this->parsePastDateTime($wazeLastAt, $now);
        $wazeSourceAge = $wazeHealthAt
            ? $wazeHealthAt->diffInMinutes($now)
            : null;
        $historyLastDate = $hechosCells->max('fecha_max');
        $historySourceAgeDays = $historyLastDate
            ? $this->sourceAgeDays((string) $historyLastDate, $now)
            : null;

        $wazePoints = collect();
        if ($incluirWaze) {
            $wazePointsQuery = $this->validWazeQuery()
                ->select('id', 'lat', 'lng', 'type', 'subtype', 'street', 'street_norm', 'published_at');
            if ($this->hasWazeLastSeenColumn()) {
                $wazePointsQuery->addSelect('last_seen_at');
            }
            $wazePoints = $wazePointsQuery
                ->selectRaw($this->wazeObservedAtSql() . ' AS observed_at')
                ->whereRaw($this->wazeObservedAtSql() . ' BETWEEN ? AND ?', [
                    $wazeDesde,
                    $now->toDateTimeString(),
                ])
                ->orderByRaw($this->wazeObservedAtSql() . ' DESC')
                ->limit(self::MAX_WAZE_POINTS_PAYLOAD)
                ->get();
        }

        [$matchesAgg, $matches] = $this->matches(
            $precision,
            $desdeDT,
            $hastaDT,
            $incluirMatches
        );

        $cells = $this->mergeCells($hechosCells, $severityByCell, $wazeAgg, $matchesAgg);
        $priorDailyRate = $this->priorDailyRate($hechosCells, $historyDays);
        $neighborMap = $this->neighborMap($cells, $precision, $historyDays);

        $riesgo = collect($cells)
            ->map(function (array $cell) use (
                $now,
                $historyDays,
                $recentCoverage,
                $previousCoverage,
                $horizonte,
                $futureSlots,
                $priorDailyRate,
                $neighborMap,
                $wazeSourceAge,
                $historySourceAgeDays
            ) {
                $context = [
                    'now' => $now,
                    'history_days' => $historyDays,
                    'recent_coverage_days' => $recentCoverage,
                    'previous_coverage_days' => $previousCoverage,
                    'horizon_hours' => $horizonte,
                    'target_slot_count' => count($futureSlots),
                    'pattern_opportunities' => max(1.0, ($historyDays / 7.0) * count($futureSlots)),
                    'prior_daily_rate' => $priorDailyRate,
                    'neighbors' => $neighborMap[$cell['cell']] ?? [],
                    'waze_source_age_minutes' => $wazeSourceAge,
                    'history_source_age_days' => $historySourceAgeDays ?? 3650,
                ];

                $scored = $this->scoring->score($cell, $context);
                $scored['evidence_label'] = $scored['evidence']['label'] ?? 'limitada';
                $scored['location_label'] = $this->locationLabel($scored);

                return $scored;
            })
            ->filter(function (array $cell) {
                return (int) ($cell['hechos_hist'] ?? 0) > 0
                    || (int) ($cell['waze_total'] ?? 0) > 0
                    || (int) ($cell['matches'] ?? 0) > 0;
            })
            ->sortByDesc('score')
            ->take($limite)
            ->values();

        $porHora = $this->porHora($desdeDate, $hastaDate);
        $rankingTipo = $this->ranking($desdeDate, $hastaDate, 'tipo_hecho', 8);
        $rankingMunicipio = $this->ranking($desdeDate, $hastaDate, 'municipio', 8);
        $quality = $this->dataQuality(
            $desdeDate,
            $hastaDate,
            $historyDays,
            $precision,
            $previousCoverage,
            $historyLastDate,
            $historySourceAgeDays,
            $wazeLastAt,
            $wazeFeedLastAt,
            $wazeSourceAge,
            $wazeHoras
        );

        $topRiesgo = $riesgo->first();
        $zonasAltas = $riesgo
            ->filter(fn (array $cell) => in_array($cell['nivel'], ['critico', 'alto'], true))
            ->count();
        $wazeTotals = $this->wazeTotals($wazeAgg);

        $kpis = [
            'hechos' => (int) $hechosCells->sum('hechos_hist'),
            'jams' => $wazeTotals['jams'],
            'accidents' => $wazeTotals['accidents'],
            'waze_total' => $wazeTotals['total'],
            'matches' => (int) $matchesAgg->sum(fn ($row) => (int) $row->matches),
            'top' => $topRiesgo ? (float) $topRiesgo['score'] : 0,
            'top_nivel' => $topRiesgo['nivel_label'] ?? 'Sin senal',
            'zonas_altas' => $zonasAltas,
            'celdas' => $riesgo->count(),
            'horizonte' => $horizonte,
            'ventana' => $ventana,
            'waze_horas' => $wazeHoras,
            'fecha_min' => $desdeDate,
            'fecha_max' => $hastaDate,
            'hora_base' => $now->format('H:00'),
            'evidencia_media' => $riesgo->count() > 0
                ? round((float) $riesgo->avg('confidence'), 1)
                : 0,
            'incidentes_live' => $riesgo->where('incidente_live', true)->count(),
        ];

        $payload = [
            'model' => $this->modelMetadata($now, $horizonte),
            'data_quality' => $quality,
            'kpis' => $kpis,
            'summary' => [
                'por_hora' => $porHora,
                'ranking_tipo' => $rankingTipo,
                'ranking_municipio' => $rankingMunicipio,
                'top_zonas' => $riesgo->take(12)->values(),
                'bandas' => $riesgo->groupBy('nivel')->map->count(),
            ],
            'hechos_cells' => $incluirHechos
                ? $hechosCells
                    ->sortByDesc('hechos_hist')
                    ->take(self::MAX_HISTORY_CELLS_PAYLOAD)
                    ->map(fn ($row) => [
                        'cell' => (string) $row->cell,
                        'lat' => (float) $row->lat,
                        'lng' => (float) $row->lng,
                        'total' => (int) $row->hechos_hist,
                        'hechos_hist' => (int) $row->hechos_hist,
                        'hechos_30d' => (int) $row->hechos_30d,
                        'hechos_horizonte' => (int) $row->hechos_horizonte,
                        'location_label' => $this->locationLabel((array) $row),
                    ])
                    ->values()
                : [],
            'waze_points' => $wazePoints,
            'matches' => $matches,
            'riesgo_cells' => $riesgo,
            'filters' => [
                'desde' => $desdeDate,
                'hasta' => $hastaDate,
                'precision' => $precision,
                'ventana' => $ventana,
                'waze_horas' => $wazeHoras,
                'horizonte' => $horizonte,
                'limite' => $limite,
                'incluir_hechos' => $incluirHechos,
                'incluir_waze' => $incluirWaze,
                'incluir_matches' => $incluirMatches,
            ],
        ];

        Cache::put($cacheKey, $payload, 70);

        return response()->json($payload);
    }

    private function historicalCells(
        int $precision,
        string $desdeDate,
        string $hastaDate,
        string $recentSince,
        string $previousSince,
        string $previousUntil,
        array $futureSlots
    ): Collection {
        $slotSql = collect($futureSlots)
            ->map(fn () => '(DAYOFWEEK(fecha) = ? AND HOUR(hora) = ?)')
            ->implode(' OR ');
        $slotBindings = [];
        foreach ($futureSlots as $slot) {
            $slotBindings[] = $slot['mysql_day'];
            $slotBindings[] = $slot['hour'];
        }

        $sql = "
            CONCAT(ROUND(lat, ?), ',', ROUND(lng, ?)) AS cell,
            ROUND(AVG(lat), 7) AS lat,
            ROUND(AVG(lng), 7) AS lng,
            COUNT(*) AS hechos_hist,
            SUM(CASE WHEN fecha BETWEEN ? AND ? THEN 1 ELSE 0 END) AS hechos_30d,
            SUM(CASE WHEN fecha BETWEEN ? AND ? THEN 1 ELSE 0 END) AS hechos_prev_30d,
            SUM(CASE WHEN ({$slotSql}) THEN 1 ELSE 0 END) AS hechos_horizonte,
            SUM(CASE WHEN COALESCE(es_relevante, 0) = 1 THEN 1 ELSE 0 END) AS relevantes,
            SUM(CASE WHEN calidad_geo IS NOT NULL AND TRIM(calidad_geo) <> '' THEN 1 ELSE 0 END) AS geo_quality_known,
            SUBSTRING_INDEX(GROUP_CONCAT(NULLIF(TRIM(calle), '') ORDER BY fecha DESC, hora DESC SEPARATOR '||'), '||', 1) AS calle,
            SUBSTRING_INDEX(GROUP_CONCAT(NULLIF(TRIM(colonia), '') ORDER BY fecha DESC, hora DESC SEPARATOR '||'), '||', 1) AS colonia,
            SUBSTRING_INDEX(GROUP_CONCAT(NULLIF(TRIM(municipio), '') ORDER BY fecha DESC, hora DESC SEPARATOR '||'), '||', 1) AS municipio,
            MIN(fecha) AS fecha_min,
            MAX(fecha) AS fecha_max
        ";
        $bindings = array_merge([
            $precision,
            $precision,
            $recentSince,
            $hastaDate,
            $previousSince,
            $previousUntil,
        ], $slotBindings);

        return $this->validGeoHechosQuery()
            ->selectRaw($sql, $bindings)
            ->whereBetween('fecha', [$desdeDate, $hastaDate])
            ->groupBy('cell')
            ->get();
    }

    private function severityByCell(int $precision, string $desdeDate, string $hastaDate): Collection
    {
        return DB::table('lesionados as l')
            ->join('hechos as h', 'h.id', '=', 'l.hecho_id')
            ->selectRaw("
                CONCAT(ROUND(h.lat, ?), ',', ROUND(h.lng, ?)) AS cell,
                SUM(CASE WHEN UPPER(COALESCE(l.tipo_lesion, '')) = 'FALLECIDO' THEN 1 ELSE 0 END) AS fallecidos,
                SUM(CASE WHEN UPPER(COALESCE(l.tipo_lesion, '')) = 'GRAVE' THEN 1 ELSE 0 END) AS lesionados_graves,
                SUM(CASE WHEN COALESCE(l.hospitalizado, 0) = 1 THEN 1 ELSE 0 END) AS hospitalizados,
                SUM(CASE WHEN UPPER(COALESCE(l.tipo_victima, '')) IN ('PEATON', 'PEATÓN', 'MOTOCICLISTA', 'CICLISTA') THEN 1 ELSE 0 END) AS victimas_vulnerables
            ", [$precision, $precision])
            ->whereNotNull('h.lat')
            ->whereNotNull('h.lng')
            ->whereBetween('h.lat', [-90, 90])
            ->whereBetween('h.lng', [-180, 180])
            ->where('h.lat', '<>', 0)
            ->where('h.lng', '<>', 0)
            ->whereBetween('h.fecha', [$desdeDate, $hastaDate])
            ->groupBy('cell')
            ->get()
            ->keyBy('cell');
    }

    private function wazeAggregates(
        int $precision,
        string $wazeDesde,
        string $wazeVentanaDesde,
        Carbon $now,
        int $ventana
    ): Collection {
        $halfLife = max(15.0, $ventana * 0.75);
        $freshJamSince = $now->copy()->subMinutes((int) ceil($halfLife * 2))->toDateTimeString();
        $liveAccidentSince = $now->copy()->subMinutes(90)->toDateTimeString();
        $observedAtSql = $this->wazeObservedAtSql();

        return $this->validWazeQuery()
            ->selectRaw("
                CONCAT(ROUND(lat, {$precision}), ',', ROUND(lng, {$precision})) AS cell,
                ROUND(AVG(lat), 7) AS lat,
                ROUND(AVG(lng), 7) AS lng,
                COUNT(*) AS waze_total,
                SUM(CASE WHEN UPPER(type) = 'JAM' THEN 1 ELSE 0 END) AS jams_now,
                SUM(CASE WHEN UPPER(type) = 'ACCIDENT' THEN 1 ELSE 0 END) AS accidents_now,
                SUM(CASE WHEN {$observedAtSql} >= ? THEN 1 ELSE 0 END) AS waze_window,
                SUM(CASE WHEN UPPER(type) = 'JAM' THEN EXP(-LOG(2) * GREATEST(0, TIMESTAMPDIFF(MINUTE, {$observedAtSql}, ?)) / ?) ELSE 0 END) AS waze_congestion_weight,
                SUM(CASE WHEN UPPER(type) = 'JAM' AND {$observedAtSql} >= ? THEN 1 ELSE 0 END) AS waze_fresh_jams,
                SUM(CASE WHEN UPPER(type) = 'ACCIDENT' AND {$observedAtSql} >= ? THEN 1 ELSE 0 END) AS waze_live_accidents,
                MIN(GREATEST(0, TIMESTAMPDIFF(MINUTE, {$observedAtSql}, ?))) AS waze_freshest_age_minutes,
                MAX({$observedAtSql}) AS last_waze_at
            ", [
                $wazeVentanaDesde,
                $now->toDateTimeString(),
                $halfLife,
                $freshJamSince,
                $liveAccidentSince,
                $now->toDateTimeString(),
            ])
            ->whereRaw($observedAtSql . ' BETWEEN ? AND ?', [
                $wazeDesde,
                $now->toDateTimeString(),
            ])
            ->groupBy('cell')
            ->get()
            ->keyBy('cell');
    }

    private function matches(int $precision, string $desdeDT, string $hastaDT, bool $include): array
    {
        if (!$include) {
            return [collect(), collect()];
        }

        $cellExpression = "CONCAT(ROUND(SUBSTRING_INDEX(cell_key, ',', 1) + 0.0, {$precision}), ',', ROUND(SUBSTRING_INDEX(cell_key, ',', -1) + 0.0, {$precision}))";
        $aggregate = DB::table('waze_hecho_matches')
            ->selectRaw("
                {$cellExpression} AS cell,
                COUNT(*) AS matches,
                ROUND(AVG(min_accident_to_hecho), 1) AS avg_accident_lead,
                ROUND(AVG(min_hecho_to_jam), 1) AS avg_jam_lag,
                MAX(hecho_at) AS last_match_at
            ")
            ->whereBetween('hecho_at', [$desdeDT, $hastaDT])
            ->groupBy('cell')
            ->get()
            ->keyBy('cell');

        $points = DB::table('waze_hecho_matches')
            ->selectRaw("
                {$cellExpression} AS cell,
                ROUND(SUBSTRING_INDEX(cell_key, ',', 1) + 0.0, {$precision}) AS lat,
                ROUND(SUBSTRING_INDEX(cell_key, ',', -1) + 0.0, {$precision}) AS lng,
                hecho_id,
                waze_accident_at,
                waze_first_jam_at,
                min_accident_to_hecho,
                min_hecho_to_jam
            ")
            ->whereBetween('hecho_at', [$desdeDT, $hastaDT])
            ->orderByDesc('hecho_at')
            ->limit(self::MAX_MATCHES_PAYLOAD)
            ->get();

        return [$aggregate, $points];
    }

    private function mergeCells(
        Collection $hechosCells,
        Collection $severityByCell,
        Collection $wazeAgg,
        Collection $matchesAgg
    ): array {
        $cells = [];

        foreach ($hechosCells as $row) {
            $cell = array_merge($this->emptyCell((string) $row->cell, (float) $row->lat, (float) $row->lng), [
                'hechos_hist' => (int) $row->hechos_hist,
                'hechos_30d' => (int) $row->hechos_30d,
                'hechos_prev_30d' => (int) $row->hechos_prev_30d,
                'hechos_horizonte' => (int) $row->hechos_horizonte,
                'relevantes' => (int) $row->relevantes,
                'geo_quality_ratio' => (int) $row->hechos_hist > 0
                    ? min(1, (int) $row->geo_quality_known / (int) $row->hechos_hist)
                    : 0,
                'calle' => $row->calle,
                'colonia' => $row->colonia,
                'municipio' => $row->municipio,
                'fecha_min' => $row->fecha_min,
                'fecha_max' => $row->fecha_max,
            ]);
            $cells[(string) $row->cell] = $cell;
        }

        foreach ($severityByCell as $cellKey => $row) {
            if (!isset($cells[$cellKey])) {
                continue;
            }
            $cells[$cellKey]['fallecidos'] = (int) $row->fallecidos;
            $cells[$cellKey]['lesionados_graves'] = (int) $row->lesionados_graves;
            $cells[$cellKey]['hospitalizados'] = (int) $row->hospitalizados;
            $cells[$cellKey]['victimas_vulnerables'] = (int) $row->victimas_vulnerables;
        }

        foreach ($wazeAgg as $cellKey => $row) {
            if (!isset($cells[$cellKey])) {
                $cells[$cellKey] = $this->emptyCell((string) $cellKey, (float) $row->lat, (float) $row->lng);
            }
            $cells[$cellKey]['jams_now'] = (int) $row->jams_now;
            $cells[$cellKey]['accidents_now'] = (int) $row->accidents_now;
            $cells[$cellKey]['waze_total'] = (int) $row->waze_total;
            $cells[$cellKey]['waze_window'] = (int) $row->waze_window;
            $cells[$cellKey]['waze_congestion_weight'] = (float) $row->waze_congestion_weight;
            $cells[$cellKey]['waze_fresh_jams'] = (int) $row->waze_fresh_jams;
            $cells[$cellKey]['waze_live_accidents'] = (int) $row->waze_live_accidents;
            $cells[$cellKey]['waze_freshest_age_minutes'] = $row->waze_freshest_age_minutes !== null
                ? (int) $row->waze_freshest_age_minutes
                : null;
            $cells[$cellKey]['last_waze_at'] = $row->last_waze_at;
        }

        foreach ($matchesAgg as $cellKey => $row) {
            if (!isset($cells[$cellKey])) {
                [$lat, $lng] = $this->latLngFromCell((string) $cellKey);
                if (!$this->validCoordinates($lat, $lng)) {
                    continue;
                }
                $cells[$cellKey] = $this->emptyCell((string) $cellKey, $lat, $lng);
            }
            $cells[$cellKey]['matches'] = (int) $row->matches;
            $cells[$cellKey]['avg_accident_lead'] = $row->avg_accident_lead !== null
                ? (float) $row->avg_accident_lead
                : null;
            $cells[$cellKey]['avg_jam_lag'] = $row->avg_jam_lag !== null
                ? (float) $row->avg_jam_lag
                : null;
            $cells[$cellKey]['last_match_at'] = $row->last_match_at;
        }

        return $cells;
    }

    private function emptyCell(string $cell, float $lat, float $lng): array
    {
        return [
            'cell' => $cell,
            'lat' => $lat,
            'lng' => $lng,
            'hechos_hist' => 0,
            'hechos_30d' => 0,
            'hechos_prev_30d' => 0,
            'hechos_horizonte' => 0,
            'relevantes' => 0,
            'geo_quality_ratio' => 0,
            'calle' => null,
            'colonia' => null,
            'municipio' => null,
            'fecha_min' => null,
            'fecha_max' => null,
            'fallecidos' => 0,
            'lesionados_graves' => 0,
            'hospitalizados' => 0,
            'victimas_vulnerables' => 0,
            'jams_now' => 0,
            'accidents_now' => 0,
            'waze_total' => 0,
            'waze_window' => 0,
            'waze_congestion_weight' => 0.0,
            'waze_fresh_jams' => 0,
            'waze_live_accidents' => 0,
            'waze_freshest_age_minutes' => null,
            'last_waze_at' => null,
            'matches' => 0,
            'avg_accident_lead' => null,
            'avg_jam_lag' => null,
            'last_match_at' => null,
        ];
    }

    private function neighborMap(array $cells, int $precision, int $historyDays): array
    {
        $scale = 10 ** $precision;
        $byGrid = [];
        foreach ($cells as $cell) {
            $x = (int) round(((float) $cell['lat']) * $scale);
            $y = (int) round(((float) $cell['lng']) * $scale);
            $byGrid[$x . ':' . $y] = $cell;
        }

        $map = [];
        foreach ($cells as $cell) {
            $x = (int) round(((float) $cell['lat']) * $scale);
            $y = (int) round(((float) $cell['lng']) * $scale);
            $neighbors = [];
            for ($dx = -1; $dx <= 1; $dx++) {
                for ($dy = -1; $dy <= 1; $dy++) {
                    if ($dx === 0 && $dy === 0) {
                        continue;
                    }
                    $neighbor = $byGrid[($x + $dx) . ':' . ($y + $dy)] ?? null;
                    if ($neighbor !== null) {
                        $neighbors[] = [
                            'hechos_hist' => (int) ($neighbor['hechos_hist'] ?? 0),
                            'history_days' => $historyDays,
                        ];
                    }
                }
            }
            $map[$cell['cell']] = $neighbors;
        }

        return $map;
    }

    private function priorDailyRate(Collection $hechosCells, int $historyDays): float
    {
        $activeCells = max(1, $hechosCells->count());
        $rate = ((float) $hechosCells->sum('hechos_hist')) / max(1, $historyDays) / $activeCells;

        return max(0.0001, min(5.0, $rate));
    }

    private function wazeTotals(Collection $wazeAgg): array
    {
        return [
            'total' => (int) $wazeAgg->sum(fn ($row) => (int) $row->waze_total),
            'jams' => (int) $wazeAgg->sum(fn ($row) => (int) $row->jams_now),
            'accidents' => (int) $wazeAgg->sum(fn ($row) => (int) $row->accidents_now),
        ];
    }

    private function dataQuality(
        string $desdeDate,
        string $hastaDate,
        int $historyDays,
        int $precision,
        int $previousCoverage,
        $historyLastDate,
        ?int $historySourceAgeDays,
        $wazeLastAt,
        $wazeFeedLastAt,
        ?int $wazeSourceAge,
        int $wazeHoras
    ): array {
        $history = DB::table('hechos')
            ->whereBetween('fecha', [$desdeDate, $hastaDate])
            ->selectRaw("
                COUNT(*) AS total,
                SUM(CASE WHEN lat IS NOT NULL AND lng IS NOT NULL
                    AND lat BETWEEN -90 AND 90 AND lng BETWEEN -180 AND 180
                    AND lat <> 0 AND lng <> 0 THEN 1 ELSE 0 END) AS geocoded
            ")
            ->first();

        $total = (int) ($history->total ?? 0);
        $geocoded = (int) ($history->geocoded ?? 0);
        $coverage = $total > 0 ? round(($geocoded / $total) * 100, 1) : 0.0;
        $wazeStatus = $wazeSourceAge === null
            ? 'sin_datos'
            : ($wazeSourceAge <= 10 ? 'operativo' : ($wazeSourceAge <= ($wazeHoras * 60) ? 'rezagado' : 'obsoleto'));
        $warnings = [];

        if ($total === 0) {
            $warnings[] = 'No hay hechos en el periodo seleccionado.';
        } elseif ($coverage < 80) {
            $warnings[] = 'La cobertura georreferenciada es menor a 80%; el mapa puede omitir zonas.';
        }
        if ($previousCoverage < 24) {
            $warnings[] = 'El periodo no cubre una ventana previa comparable; la tendencia fue omitida.';
        }
        if ($historySourceAgeDays === null) {
            $warnings[] = 'No existe un hecho georreferenciado con fecha valida en el periodo.';
        } elseif ($historySourceAgeDays > 7) {
            $warnings[] = 'El ultimo hecho georreferenciado tiene ' . $historySourceAgeDays
                . ' dias; recencia y tendencia se atenuaron automaticamente.';
        }
        if ($wazeSourceAge === null) {
            $warnings[] = 'No existe una observacion Waze con fecha valida.';
        } elseif ($wazeSourceAge > 10) {
            $warnings[] = 'La fuente Waze no esta fresca; su peso se reduce automaticamente.';
        }
        if ($precision === 4 && $historyDays < 180) {
            $warnings[] = 'La resolucion Calle con poca historia genera celdas de muestra pequena.';
        }

        return [
            'history_total' => $total,
            'history_geocoded' => $geocoded,
            'history_coverage_pct' => $coverage,
            'history_days' => $historyDays,
            'history_last_date' => $historyLastDate,
            'history_age_days' => $historySourceAgeDays,
            'history_status' => $historySourceAgeDays === null
                ? 'sin_datos'
                : ($historySourceAgeDays <= 2 ? 'operativo' : ($historySourceAgeDays <= 7 ? 'rezagado' : 'obsoleto')),
            'waze_last_at' => $wazeLastAt,
            'waze_feed_last_success_at' => $wazeFeedLastAt,
            'waze_age_minutes' => $wazeSourceAge,
            'waze_status' => $wazeStatus,
            'warnings' => $warnings,
        ];
    }

    private function modelMetadata(Carbon $now, int $horizonte): array
    {
        return [
            'name' => 'Indice Operativo de Riesgo Vial',
            'version' => '2.1-eb-spatial-freshness',
            'kind' => 'indice_relativo_no_calibrado',
            'generated_at' => $now->toIso8601String(),
            'horizon_hours' => $horizonte,
            'calibrated_probability' => false,
            'methodology' => [
                'Tasas por dia suavizadas hacia la tasa general para reducir extremos de muestras pequenas.',
                'Patron historico del dia y la hora del horizonte seleccionado.',
                'Contexto de las ocho celdas vecinas y severidad real de victimas.',
                'Congestion Waze anterior al corte con decaimiento temporal; accidentes ya reportados se separan.',
                'Recencia y tendencia pierden peso cuando el ultimo hecho disponible esta desactualizado.',
            ],
            'limitations' => [
                'El indice ordena prioridades relativas; no es una probabilidad calibrada de choque.',
                'El rango mostrado expresa sensibilidad a la evidencia disponible; no es un intervalo de confianza estadistico.',
                'No hay una medida de exposicion vehicular o aforo por celda, por lo que no estima riesgo por viaje.',
                'La resolucion usa una rejilla geografica aproximada y debe validarse en campo.',
            ],
        ];
    }

    private function defaultDateRange(): array
    {
        $fechaMin = $this->validGeoHechosQuery()->min('fecha');
        $fechaMax = $this->validGeoHechosQuery()->max('fecha');
        $hasta = $fechaMax ? Carbon::parse($fechaMax, self::TZ) : Carbon::now(self::TZ);
        $desde = $hasta->copy()->subDays(179);

        if ($fechaMin) {
            $min = Carbon::parse($fechaMin, self::TZ);
            if ($min->gt($desde)) {
                $desde = $min;
            }
        }

        $diasDisponibles = $fechaMin && $fechaMax
            ? Carbon::parse($fechaMin, self::TZ)->diffInDays(Carbon::parse($fechaMax, self::TZ)) + 1
            : 0;

        return [
            $desde->toDateString(),
            $hasta->toDateString(),
            $fechaMin,
            $fechaMax,
            $diasDisponibles,
        ];
    }

    private function validGeoHechosQuery(): Builder
    {
        return DB::table('hechos')
            ->whereNotNull('lat')
            ->whereNotNull('lng')
            ->whereBetween('lat', [-90, 90])
            ->whereBetween('lng', [-180, 180])
            ->where('lat', '<>', 0)
            ->where('lng', '<>', 0);
    }

    private function validWazeQuery(): Builder
    {
        return DB::table('waze_alerts')
            ->whereNotNull('lat')
            ->whereNotNull('lng')
            ->whereNotNull('published_at')
            ->whereBetween('lat', [-90, 90])
            ->whereBetween('lng', [-180, 180])
            ->where('lat', '<>', 0)
            ->where('lng', '<>', 0);
    }

    private function hasWazeLastSeenColumn(): bool
    {
        if ($this->wazeLastSeenSupported === null) {
            $this->wazeLastSeenSupported = Schema::hasColumn('waze_alerts', 'last_seen_at');
        }

        return $this->wazeLastSeenSupported;
    }

    private function wazeObservedAtSql(): string
    {
        return $this->hasWazeLastSeenColumn()
            ? 'COALESCE(last_seen_at, published_at)'
            : 'published_at';
    }

    private function futureSlots(Carbon $now, int $horizonte): array
    {
        $slots = [];
        for ($offset = 0; $offset < $horizonte; $offset++) {
            $slot = $now->copy()->addHours($offset);
            $slots[] = [
                'mysql_day' => $slot->dayOfWeek + 1,
                'hour' => $slot->hour,
            ];
        }

        return $slots;
    }

    private function sourceAgeDays(string $date, Carbon $now): int
    {
        $latest = Carbon::parse($date, self::TZ)->endOfDay();

        return $latest->gte($now) ? 0 : $latest->diffInDays($now);
    }

    private function parsePastDateTime($value, Carbon $now): ?Carbon
    {
        if ($value === null || $value === '') {
            return null;
        }

        try {
            $parsed = Carbon::parse($value, self::TZ);

            return $parsed->lte($now) ? $parsed : $now->copy();
        } catch (\Throwable $e) {
            return null;
        }
    }

    private function parseDate(string $value): ?string
    {
        $date = \DateTimeImmutable::createFromFormat('!Y-m-d', $value, new \DateTimeZone(self::TZ));
        $errors = \DateTimeImmutable::getLastErrors();
        if (!$date || ($errors !== false && ($errors['warning_count'] > 0 || $errors['error_count'] > 0))) {
            return null;
        }

        return $date->format('Y-m-d') === $value ? $value : null;
    }

    private function boolQuery(Request $request, string $key, bool $default): bool
    {
        if (!$request->query->has($key)) {
            return $default;
        }

        return filter_var($request->query($key), FILTER_VALIDATE_BOOLEAN);
    }

    private function clampInt($value, int $min, int $max, int $default): int
    {
        if (!is_numeric($value)) {
            return $default;
        }

        return max($min, min($max, (int) $value));
    }

    private function latLngFromCell(string $cell): array
    {
        $parts = array_map('trim', explode(',', $cell));
        if (count($parts) !== 2 || !is_numeric($parts[0]) || !is_numeric($parts[1])) {
            return [0.0, 0.0];
        }

        return [(float) $parts[0], (float) $parts[1]];
    }

    private function validCoordinates(float $lat, float $lng): bool
    {
        return $lat >= -90 && $lat <= 90
            && $lng >= -180 && $lng <= 180
            && $lat != 0.0
            && $lng != 0.0;
    }

    private function locationLabel(array $cell): string
    {
        $parts = array_values(array_filter([
            trim((string) ($cell['calle'] ?? '')),
            trim((string) ($cell['colonia'] ?? '')),
            trim((string) ($cell['municipio'] ?? '')),
        ]));

        return $parts !== []
            ? implode(' · ', array_values(array_unique($parts)))
            : number_format((float) ($cell['lat'] ?? 0), 5) . ', '
                . number_format((float) ($cell['lng'] ?? 0), 5);
    }

    private function porHora(string $desdeDate, string $hastaDate): array
    {
        $rows = $this->validGeoHechosQuery()
            ->selectRaw("LPAD(HOUR(hora), 2, '0') AS hora, COUNT(*) AS total")
            ->whereBetween('fecha', [$desdeDate, $hastaDate])
            ->whereNotNull('hora')
            ->groupByRaw("LPAD(HOUR(hora), 2, '0')")
            ->orderBy('hora')
            ->get()
            ->keyBy('hora');

        return collect(range(0, 23))
            ->map(function (int $hour) use ($rows) {
                $key = sprintf('%02d', $hour);

                return [
                    'label' => $key . ':00',
                    'total' => isset($rows[$key]) ? (int) $rows[$key]->total : 0,
                ];
            })
            ->values()
            ->all();
    }

    private function ranking(string $desdeDate, string $hastaDate, string $column, int $limit): array
    {
        if (!in_array($column, ['tipo_hecho', 'municipio'], true)) {
            return [];
        }

        return $this->validGeoHechosQuery()
            ->select($column, DB::raw('COUNT(*) AS total'))
            ->whereNotNull($column)
            ->where($column, '<>', '')
            ->whereBetween('fecha', [$desdeDate, $hastaDate])
            ->groupBy($column)
            ->orderByDesc('total')
            ->limit($limit)
            ->get()
            ->map(fn ($row) => [
                'label' => trim((string) $row->{$column}),
                'total' => (int) $row->total,
            ])
            ->values()
            ->all();
    }
}
