<?php

namespace App\Console\Commands;

use App\Models\Actividad;
use App\Models\ActividadFoto;
use App\Services\Fotos\ActividadFotoPipelineLock;
use App\Services\Fotos\ActividadFotoPrincipalService;
use App\Services\Fotos\ActividadFotoResourceGuard;
use Illuminate\Console\Command;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class SincronizarFotosActividadesLegacy extends Command
{
    protected $signature = 'actividades:fotos-sincronizar-legacy
        {--execute : Escribe los espejos legacy; sin esta opción sólo reporta}
        {--limit=500 : Máximo de actividades}
        {--after-id=0 : Reanuda después de este id de actividad}
        {--since= : Sólo actividades o fotos modificadas desde ISO-8601}
        {--max-seconds=300 : Tiempo máximo}
        {--memory-mb=128 : Memoria máxima aproximada}
        {--sin-lock : Uso interno/pruebas}';

    protected $description = 'Reconstruye de forma incremental los espejos legacy antes de una reversión.';

    public function handle(ActividadFotoPipelineLock $locks, ActividadFotoPrincipalService $principals): int
    {
        if (!Schema::hasColumn('actividad_fotos', 'es_principal')) {
            $this->error('Falta la migración de consolidación.');
            return self::FAILURE;
        }

        try {
            $since = $this->option('since') ? Carbon::parse((string) $this->option('since')) : null;
        } catch (\Throwable $e) {
            $this->error('--since no es una fecha ISO-8601 válida.');
            return self::FAILURE;
        }

        $lock = null;
        if (!$this->option('sin-lock')) {
            $lock = $locks->acquire();
            if ($lock === null) {
                $this->warn('Pipeline de fotografías ocupado.');
                return self::SUCCESS;
            }
        }

        $guard = new ActividadFotoResourceGuard((int) $this->option('max-seconds'), (int) $this->option('memory-mb'));
        $lastId = $scanned = $wouldWrite = $written = 0;
        try {
            $query = Actividad::query()
                ->where('id', '>', (int) $this->option('after-id'))
                ->whereExists(function ($q) {
                    $q->selectRaw('1')->from('actividad_fotos as af')
                        ->whereColumn('af.actividad_id', 'actividades.id')
                        ->where('af.es_principal', 1)
                        ->whereNull('af.foto_eliminada_at');
                });
            if ($since) {
                $query->where(function ($q) use ($since) {
                    $q->where('actividades.updated_at', '>=', $since)
                        ->orWhereExists(function ($photos) use ($since) {
                            $photos->selectRaw('1')->from('actividad_fotos as af_changed')
                                ->whereColumn('af_changed.actividad_id', 'actividades.id')
                                ->where('af_changed.updated_at', '>=', $since);
                        });
                });
            }

            foreach ($query->orderBy('id')->limit(max(1, (int) $this->option('limit')))->pluck('id') as $id) {
                if ($guard->shouldStop()) break;
                $lastId = (int) $id;
                $scanned++;
                DB::transaction(function () use ($id, $principals, &$wouldWrite, &$written) {
                    $activity = Actividad::query()->lockForUpdate()->findOrFail($id);
                    $photos = ActividadFoto::query()->where('actividad_id', $id)
                        ->lockForUpdate()->orderBy('orden')->orderBy('id')->get();
                    $activity->setRelation('fotosTodas', $photos);
                    $principal = $principals->principal($activity, false);
                    if (!$principal) return;

                    $projection = [];
                    foreach (ActividadFotoPrincipalService::MIRROR_FIELDS as $field) {
                        $projection[$field] = $principal->getAttribute($field);
                    }
                    $dirty = collect($projection)->contains(function ($value, $field) use ($activity) {
                        $current = $activity->getAttribute($field);
                        if ($current instanceof \DateTimeInterface) $current = $current->format('Y-m-d H:i:s');
                        if ($value instanceof \DateTimeInterface) $value = $value->format('Y-m-d H:i:s');
                        return $current != $value;
                    });
                    if (!$dirty) return;
                    $wouldWrite++;
                    if ($this->option('execute') && $principals->syncLegacyMirror($activity, $principal, true)) {
                        $written++;
                    }
                }, 3);
            }
        } finally {
            if ($lock) $lock->release();
        }

        $this->line(json_encode(compact('scanned', 'wouldWrite', 'written', 'lastId'), JSON_UNESCAPED_SLASHES));
        return self::SUCCESS;
    }
}
