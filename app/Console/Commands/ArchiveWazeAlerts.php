<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ArchiveWazeAlerts extends Command
{
    protected $signature = 'waze:archive-alerts
        {--days= : Antiguedad minima}
        {--batch= : Registros por lote}
        {--execute : Autoriza cambios}
        {--restore : Restaura payloads archivados}';

    protected $description = 'Comprime o restaura el JSON raw de alertas Waze antiguas sin eliminar eventos';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: config('services.waze.archive_after_days', 90));
        $batch = (int) ($this->option('batch') ?: config('services.waze.archive_batch_size', 500));
        $batch = max(1, min(5000, $batch));

        if ($days < 30) {
            $this->error('La antiguedad minima es de 30 dias.');
            return 1;
        }

        if ($this->option('restore')) {
            return $this->restore($batch);
        }

        $query = DB::table('waze_alerts')
            ->whereNotNull('raw')
            ->whereRaw('COALESCE(last_seen_at, published_at, created_at) < ?', [now()->subDays($days)])
            ->whereNotExists(function ($query) {
                $query->selectRaw('1')->from('waze_alert_archives')
                    ->whereColumn('waze_alert_archives.waze_alert_id', 'waze_alerts.id');
            });
        $total = (clone $query)->count();
        $this->info("Payloads Waze candidatos para archivar: {$total}");

        if (!$this->option('execute')) {
            $this->info('Dry-run: no se modifico ningun registro. Use --execute para autorizar.');
            return 0;
        }

        $processed = 0;
        do {
            $rows = (clone $query)->orderBy('id')->limit($batch)->get(['id', 'raw']);
            foreach ($rows as $row) {
                DB::transaction(function () use ($row, &$processed) {
                    $raw = is_string($row->raw) ? $row->raw : json_encode($row->raw);
                    $compressed = gzencode((string) $raw, 6);
                    if ($compressed === false) {
                        throw new \RuntimeException("No fue posible comprimir la alerta {$row->id}");
                    }

                    $inserted = DB::table('waze_alert_archives')->insertOrIgnore([
                        'waze_alert_id' => $row->id,
                        'raw_gzip' => $compressed,
                        'raw_bytes' => strlen((string) $raw),
                        'archived_at' => now(),
                    ]);
                    if ($inserted === 1) {
                        DB::table('waze_alerts')->where('id', $row->id)->whereNotNull('raw')->update(['raw' => null]);
                        $processed++;
                    }
                });
            }
        } while ($rows->count() === $batch);

        $this->info("Payloads comprimidos: {$processed}");
        return 0;
    }

    private function restore(int $batch): int
    {
        $query = DB::table('waze_alert_archives as archive')
            ->join('waze_alerts as alert', 'alert.id', '=', 'archive.waze_alert_id')
            ->whereNull('alert.raw');
        $total = (clone $query)->count();
        $this->info("Payloads Waze candidatos para restaurar: {$total}");

        if (!$this->option('execute')) {
            $this->info('Dry-run: no se modifico ningun registro.');
            return 0;
        }

        $processed = 0;
        do {
            $rows = (clone $query)->orderBy('archive.id')->limit($batch)
                ->get(['archive.id as archive_id', 'alert.id as alert_id', 'archive.raw_gzip']);
            foreach ($rows as $row) {
                DB::transaction(function () use ($row, &$processed) {
                    $raw = gzdecode($row->raw_gzip);
                    if ($raw === false) {
                        throw new \RuntimeException("Archivo Waze corrupto {$row->archive_id}");
                    }
                    DB::table('waze_alerts')->where('id', $row->alert_id)->update(['raw' => $raw]);
                    DB::table('waze_alert_archives')->where('id', $row->archive_id)->delete();
                    $processed++;
                });
            }
        } while ($rows->count() === $batch);

        $this->info("Payloads restaurados: {$processed}");
        return 0;
    }
}
