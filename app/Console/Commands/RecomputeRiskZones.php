<?php

namespace App\Console\Commands;

use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class RecomputeRiskZones extends Command
{
    protected $signature = 'riesgo:recompute {--windows=30,60,120}';
    protected $description = 'Genera matches HECHOS vs WAZE (por cell_key) y recalcula zonas de riesgo';

    public function handle(): int
    {
        $lock = Cache::lock('command:riesgo:recompute', 290);

        if (!$lock->get()) {
            $this->warn('Ya existe una recomputacion de riesgo en curso.');
            return 0;
        }

        $now = Carbon::now('America/Mexico_City');
        $windows = collect(explode(',', (string) $this->option('windows')))
            ->map(fn ($value) => (int) trim($value))
            ->filter(fn ($value) => $value > 0)
            ->unique()
            ->values();

        if ($windows->isEmpty()) {
            $windows = collect([30, 60, 120]);
        }

        try {
            $this->info('1) Generando matches...');
            $this->buildMatches($now);

            $this->info('2) Recalculando zonas de riesgo...');
            foreach ($windows as $window) {
                $this->recomputeZones($now, $window);
            }

            $this->info('OK: riesgo recalculado.');
            return 0;
        } catch (\Throwable $exception) {
            Log::error('riesgo:recompute failed', ['error' => $exception->getMessage()]);
            $this->error('Error: '.$exception->getMessage());
            return 1;
        } finally {
            $this->dropTemporaryTables();
            $lock->release();
        }
    }

    private function buildMatches(Carbon $now): void
    {
        DB::statement('DROP TEMPORARY TABLE IF EXISTS tmp_waze_hecho_matches');
        DB::statement(<<<'SQL'
CREATE TEMPORARY TABLE tmp_waze_hecho_matches AS
WITH recent_hechos AS (
    SELECT id, cell_key, fecha, hora, TIMESTAMP(fecha, hora) AS hecho_at, calle_norm
    FROM hechos
    WHERE cell_key IS NOT NULL AND cell_key <> ''
      AND fecha IS NOT NULL AND hora IS NOT NULL
      AND TIMESTAMP(fecha, hora) BETWEEN ? AND ?
),
accidents AS (
    SELECT h.id AS hecho_id, w.id, w.published_at, w.street_norm,
           ROW_NUMBER() OVER (PARTITION BY h.id ORDER BY w.published_at DESC, w.id DESC) AS position
    FROM recent_hechos h
    JOIN waze_alerts w ON w.cell_key = h.cell_key AND w.type = 'ACCIDENT'
     AND w.published_at BETWEEN h.hecho_at - INTERVAL 90 MINUTE AND h.hecho_at
),
jams AS (
    SELECT h.id AS hecho_id, w.id, w.published_at, w.street_norm,
           ROW_NUMBER() OVER (PARTITION BY h.id ORDER BY w.published_at, w.id) AS position
    FROM recent_hechos h
    JOIN waze_alerts w ON w.cell_key = h.cell_key AND w.type = 'JAM'
     AND w.published_at BETWEEN h.hecho_at AND h.hecho_at + INTERVAL 180 MINUTE
)
SELECT h.id AS hecho_id, a.id AS waze_accident_id, j.id AS waze_first_jam_id,
       h.cell_key, h.fecha, h.hora, h.hecho_at,
       a.published_at AS waze_accident_at, j.published_at AS waze_first_jam_at,
       TIMESTAMPDIFF(MINUTE, a.published_at, h.hecho_at) AS min_accident_to_hecho,
       TIMESTAMPDIFF(MINUTE, h.hecho_at, j.published_at) AS min_hecho_to_jam,
       h.calle_norm, COALESCE(a.street_norm, j.street_norm) AS street_norm
FROM recent_hechos h
LEFT JOIN accidents a ON a.hecho_id = h.id AND a.position = 1
LEFT JOIN jams j ON j.hecho_id = h.id AND j.position = 1
WHERE a.id IS NOT NULL OR j.id IS NOT NULL
SQL, [
            $now->copy()->subHours(72)->toDateTimeString(),
            $now->toDateTimeString(),
        ]);
        DB::statement('ALTER TABLE tmp_waze_hecho_matches ADD PRIMARY KEY (hecho_id, cell_key)');

        DB::affectingStatement(<<<'SQL'
UPDATE waze_hecho_matches current
JOIN tmp_waze_hecho_matches candidate
  ON candidate.hecho_id = current.hecho_id AND candidate.cell_key = current.cell_key
SET current.waze_accident_id = candidate.waze_accident_id,
    current.waze_first_jam_id = candidate.waze_first_jam_id,
    current.waze_accident_at = candidate.waze_accident_at,
    current.waze_first_jam_at = candidate.waze_first_jam_at,
    current.min_accident_to_hecho = candidate.min_accident_to_hecho,
    current.min_hecho_to_jam = candidate.min_hecho_to_jam,
    current.calle_norm = candidate.calle_norm,
    current.street_norm = candidate.street_norm,
    current.updated_at = NOW()
WHERE NOT (current.waze_accident_id <=> candidate.waze_accident_id
    AND current.waze_first_jam_id <=> candidate.waze_first_jam_id
    AND current.waze_accident_at <=> candidate.waze_accident_at
    AND current.waze_first_jam_at <=> candidate.waze_first_jam_at
    AND current.min_accident_to_hecho <=> candidate.min_accident_to_hecho
    AND current.min_hecho_to_jam <=> candidate.min_hecho_to_jam
    AND current.calle_norm <=> candidate.calle_norm
    AND current.street_norm <=> candidate.street_norm)
SQL);

        DB::affectingStatement(<<<'SQL'
INSERT INTO waze_hecho_matches (
    hecho_id, waze_accident_id, waze_first_jam_id, cell_key, fecha, hora,
    hecho_at, waze_accident_at, waze_first_jam_at, min_accident_to_hecho,
    min_hecho_to_jam, calle_norm, street_norm, created_at, updated_at
)
SELECT c.hecho_id, c.waze_accident_id, c.waze_first_jam_id, c.cell_key,
       c.fecha, c.hora, c.hecho_at, c.waze_accident_at, c.waze_first_jam_at,
       c.min_accident_to_hecho, c.min_hecho_to_jam, c.calle_norm, c.street_norm,
       NOW(), NOW()
FROM tmp_waze_hecho_matches c
LEFT JOIN waze_hecho_matches current
  ON current.hecho_id = c.hecho_id AND current.cell_key = c.cell_key
WHERE current.id IS NULL
SQL);
    }

    private function recomputeZones(Carbon $now, int $windowMin): void
    {
        $observedAt = Schema::hasColumn('waze_alerts', 'last_seen_at')
            ? 'COALESCE(last_seen_at, published_at)'
            : 'published_at';

        DB::statement('DROP TEMPORARY TABLE IF EXISTS tmp_risk_zone_candidates');
        DB::statement("CREATE TEMPORARY TABLE tmp_risk_zone_candidates AS
            SELECT h.cell_key, COUNT(h.id) AS hechos_hist, jams.jams_window,
                   LEAST(100, ROUND((35 * (1 - EXP(-COUNT(h.id) / 20)))
                     + (65 * (1 - EXP(-jams.jams_window / 2))), 2)) AS score
            FROM (
                SELECT cell_key, COUNT(*) AS jams_window
                FROM waze_alerts
                WHERE type = 'JAM' AND cell_key IS NOT NULL AND cell_key <> ''
                  AND {$observedAt} >= ?
                GROUP BY cell_key
            ) jams
            JOIN hechos h ON h.cell_key = jams.cell_key
             AND h.fecha BETWEEN ? AND ?
            GROUP BY h.cell_key, jams.jams_window", [
            $now->copy()->subMinutes($windowMin)->toDateTimeString(),
            $now->copy()->subDays(729)->toDateString(),
            $now->toDateString(),
        ]);
        DB::statement('ALTER TABLE tmp_risk_zone_candidates ADD PRIMARY KEY (cell_key)');

        DB::affectingStatement(<<<'SQL'
UPDATE risk_zones current
JOIN tmp_risk_zone_candidates c ON c.cell_key = current.cell_key
SET current.hechos_hist = c.hechos_hist, current.jams_window = c.jams_window,
    current.score = c.score, current.calculated_at = ?, current.updated_at = NOW()
WHERE current.window_min = ? AND current.corredor = ''
  AND (current.hechos_hist <> c.hechos_hist OR current.jams_window <> c.jams_window
       OR current.score <> c.score)
SQL, [$now->toDateTimeString(), $windowMin]);

        DB::affectingStatement(<<<'SQL'
INSERT INTO risk_zones (cell_key, corredor, window_min, hechos_hist, jams_window,
                        score, calculated_at, created_at, updated_at)
SELECT c.cell_key, '', ?, c.hechos_hist, c.jams_window, c.score, ?, NOW(), NOW()
FROM tmp_risk_zone_candidates c
LEFT JOIN risk_zones current ON current.cell_key = c.cell_key
 AND current.window_min = ? AND current.corredor = ''
WHERE current.id IS NULL
SQL, [$windowMin, $now->toDateTimeString(), $windowMin]);

        DB::affectingStatement(<<<'SQL'
DELETE current FROM risk_zones current
LEFT JOIN tmp_risk_zone_candidates c ON c.cell_key = current.cell_key
WHERE current.window_min = ? AND current.corredor = '' AND c.cell_key IS NULL
SQL, [$windowMin]);
    }

    private function dropTemporaryTables(): void
    {
        try {
            DB::statement('DROP TEMPORARY TABLE IF EXISTS tmp_waze_hecho_matches');
            DB::statement('DROP TEMPORARY TABLE IF EXISTS tmp_risk_zone_candidates');
        } catch (\Throwable $exception) {
            Log::warning('No fue posible limpiar tablas temporales de riesgo', [
                'error' => $exception->getMessage(),
            ]);
        }
    }
}
