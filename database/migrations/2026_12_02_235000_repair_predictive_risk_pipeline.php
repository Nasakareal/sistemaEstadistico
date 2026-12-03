<?php

use Illuminate\Database\Migrations\Migration;
use App\Support\SpatialCellKey;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        $this->ensureWazeLastSeenColumn();
        $this->backfillCellKeys('hechos');
        $this->backfillCellKeys('waze_alerts');

        if (!Schema::hasTable('risk_zones') || !Schema::hasColumn('risk_zones', 'corredor')) {
            return;
        }

        // MySQL considera distintos varios NULL dentro de un UNIQUE. Primero
        // conservamos la fila mas reciente de cada clave logica y despues
        // convertimos NULL a la cadena canonica usada por el upsert.
        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("
                DELETE older
                FROM risk_zones older
                INNER JOIN risk_zones newer
                    ON newer.cell_key = older.cell_key
                    AND newer.window_min = older.window_min
                    AND COALESCE(newer.corredor, '') = COALESCE(older.corredor, '')
                    AND newer.id > older.id
            ");
        } else {
            $seen = [];
            $deleteIds = [];
            foreach (DB::table('risk_zones')->orderByDesc('id')->get() as $row) {
                $key = $row->cell_key . '|' . $row->window_min . '|' . ($row->corredor ?? '');
                if (isset($seen[$key])) {
                    $deleteIds[] = $row->id;
                } else {
                    $seen[$key] = true;
                }
            }
            foreach (array_chunk($deleteIds, 500) as $ids) {
                DB::table('risk_zones')->whereIn('id', $ids)->delete();
            }
        }

        DB::table('risk_zones')->whereNull('corredor')->update(['corredor' => '']);

        if (DB::connection()->getDriverName() === 'mysql') {
            DB::statement("ALTER TABLE risk_zones MODIFY corredor VARCHAR(64) NOT NULL DEFAULT ''");
        }
    }

    public function down(): void
    {
        // Los cell_key reparados son datos validos y no se destruyen al revertir.
        if (Schema::hasTable('risk_zones')
            && Schema::hasColumn('risk_zones', 'corredor')
            && DB::connection()->getDriverName() === 'mysql') {
            DB::statement('ALTER TABLE risk_zones MODIFY corredor VARCHAR(64) NULL DEFAULT NULL');
        }

        if (Schema::hasTable('waze_alerts') && Schema::hasColumn('waze_alerts', 'last_seen_at')) {
            Schema::table('waze_alerts', function (Blueprint $table) {
                $table->dropIndex('waze_last_seen_idx');
                $table->dropColumn('last_seen_at');
            });
        }
    }

    private function ensureWazeLastSeenColumn(): void
    {
        if (!Schema::hasTable('waze_alerts')) {
            return;
        }

        if (!Schema::hasColumn('waze_alerts', 'last_seen_at')) {
            Schema::table('waze_alerts', function (Blueprint $table) {
                $table->timestamp('last_seen_at')->nullable();
                $table->index('last_seen_at', 'waze_last_seen_idx');
            });
        }

        if (Schema::hasColumn('waze_alerts', 'published_at')) {
            DB::table('waze_alerts')
                ->whereNull('last_seen_at')
                ->whereNotNull('published_at')
                ->update(['last_seen_at' => DB::raw('published_at')]);
        }
    }

    private function backfillCellKeys(string $table): void
    {
        if (!Schema::hasTable($table)
            || !Schema::hasColumn($table, 'cell_key')
            || !Schema::hasColumn($table, 'lat')
            || !Schema::hasColumn($table, 'lng')) {
            return;
        }

        DB::table($table)
            ->where(function ($query) {
                $query->whereNull('lat')
                    ->orWhereNull('lng')
                    ->orWhere('lat', '<', -90)
                    ->orWhere('lat', '>', 90)
                    ->orWhere('lng', '<', -180)
                    ->orWhere('lng', '>', 180)
                    ->orWhere('lat', '=', 0)
                    ->orWhere('lng', '=', 0);
            })
            ->update(['cell_key' => null]);

        if (DB::connection()->getDriverName() === 'mysql') {
            // CAST a DECIMAL conserva los tres ceros significativos y deja el
            // mismo formato que SpatialCellKey::fromCoordinates().
            DB::statement("
                UPDATE {$table}
                SET cell_key = CONCAT(
                    CAST(ROUND(lat, 3) AS DECIMAL(10,3)),
                    ',',
                    CAST(ROUND(lng, 3) AS DECIMAL(10,3))
                )
                WHERE lat IS NOT NULL
                  AND lng IS NOT NULL
                  AND lat BETWEEN -90 AND 90
                  AND lng BETWEEN -180 AND 180
                  AND lat <> 0
                  AND lng <> 0
            ");
            return;
        }

        DB::table($table)
            ->select('id', 'lat', 'lng')
            ->whereNotNull('lat')
            ->whereNotNull('lng')
            ->where('lat', '<>', 0)
            ->where('lng', '<>', 0)
            ->orderBy('id')
            ->chunkById(500, function ($rows) use ($table) {
                foreach ($rows as $row) {
                    DB::table($table)->where('id', $row->id)->update([
                        'cell_key' => SpatialCellKey::fromCoordinates($row->lat, $row->lng),
                    ]);
                }
            });
    }
};
