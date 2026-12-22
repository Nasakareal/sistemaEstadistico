<?php

namespace App\Console\Commands;

use App\Models\PersonalAccessToken;
use Illuminate\Console\Command;

class PruneInactiveExternalTokens extends Command
{
    protected $signature = 'security:prune-inactive-tokens
        {--days= : Dias de inactividad}
        {--batch=500 : Registros por lote}
        {--execute : Autoriza la revocacion}
        {--dry-run : Conservado por compatibilidad; es el modo predeterminado}';

    protected $description = 'Reporta o revoca tokens de Sanctum inactivos, excluyendo integraciones permanentes';

    public function handle(): int
    {
        $days = (int) ($this->option('days') ?: config('sanctum.inactive_days', 60));
        $batch = max(1, min(5000, (int) $this->option('batch')));

        if ($days < 30) {
            $this->error('El periodo minimo permitido es de 30 dias.');
            return 1;
        }

        $cutoff = now()->subDays($days);
        $baseQuery = PersonalAccessToken::query()
            ->where('is_permanent', false)
            ->where(function ($query) use ($cutoff) {
                $query->where('last_used_at', '<', $cutoff)
                    ->orWhere(function ($query) use ($cutoff) {
                        $query->whereNull('last_used_at')
                            ->where('created_at', '<', $cutoff);
                    });
            });

        $total = (clone $baseQuery)->count();
        $permanent = PersonalAccessToken::query()->where('is_permanent', true)->count();

        $this->info("Tokens inactivos por mas de {$days} dias: {$total}");
        $this->info("Integraciones permanentes excluidas: {$permanent}");

        if (!$this->option('execute') || $this->option('dry-run')) {
            $this->info('No se elimino ningun token. Use --execute sin --dry-run para autorizarlo.');
            return 0;
        }

        $deleted = 0;
        do {
            $ids = (clone $baseQuery)->orderBy('id')->limit($batch)->pluck('id');
            $count = $ids->isEmpty()
                ? 0
                : PersonalAccessToken::query()->whereIn('id', $ids)->delete();
            $deleted += $count;
        } while ($count === $batch);

        $this->info("Tokens revocados: {$deleted}");

        return 0;
    }
}
