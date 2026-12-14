<?php

namespace App\Http\Controllers;

use App\Models\Unidad;
use Carbon\Carbon;
use Carbon\CarbonPeriod;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use App\Models\PuestaDisposicion;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class EstadisticasCarreterasController extends Controller
{
    private array $tableExistsCache = [];
    private array $columnExistsCache = [];

    public function __construct()
    {
        $this->middleware(['auth', 'can:ver estadisticas carreteras', 'unidad:carreteras']);
    }

    public function index(Request $request)
    {
        $unitId = $this->carreterasUnitId();
        $puedeFiltrarUnidades = $this->canFilterUnits($request->user());

        $unidades = DB::table('unidades')
            ->when($this->hasColumn('unidades', 'activa'), fn ($q) => $q->where('activa', 1))
            ->when(!$puedeFiltrarUnidades, fn ($q) => $q->where('id', $unitId))
            ->where('id', '<>', 3)
            ->orderBy('nombre')
            ->get(['id', 'nombre', 'slug']);

        $categorias = DB::table('actividad_categorias')
            ->where('activo', 1)
            ->when(!$puedeFiltrarUnidades, function ($q) use ($unitId) {
                $q->where(fn ($scope) => $scope->whereNull('unidad_id')->orWhere('unidad_id', $unitId));
            })
            ->orderBy('nombre')
            ->get(['id', 'unidad_id', 'nombre']);

        $subcategorias = DB::table('actividad_subcategorias')
            ->where('activo', 1)
            ->when(!$puedeFiltrarUnidades, function ($q) use ($unitId) {
                $q->where(fn ($scope) => $scope->whereNull('unidad_id')->orWhere('unidad_id', $unitId));
            })
            ->orderBy('nombre')
            ->get(['id', 'actividad_categoria_id', 'unidad_id', 'nombre']);

        $destacamentoColumns = ['id', 'nombre'];
        foreach (['unidad_id', 'delegacion_id'] as $column) {
            if ($this->hasColumn('destacamentos', $column)) {
                $destacamentoColumns[] = $column;
            }
        }

        $destacamentos = DB::table('destacamentos')
            ->where('activo', true)
            ->when(
                !$puedeFiltrarUnidades && $this->hasColumn('destacamentos', 'unidad_id'),
                fn ($q) => $q->where('unidad_id', $unitId)
            )
            ->orderBy('nombre')
            ->get($destacamentoColumns);

        return view('estadisticas_carreteras.index', [
            'carreterasUnitId' => $unitId,
            'puedeFiltrarUnidades' => $puedeFiltrarUnidades,
            'unidadesFiltro' => $unidades,
            'delegaciones' => DB::table('delegaciones')
                ->where('activa', 1)
                ->orderBy('nombre')
                ->get(['id', 'nombre']),
            'destacamentos' => $destacamentos,
            'categorias' => $categorias,
            'subcategorias' => $subcategorias,
            'articulos' => $this->hasTable('licencia_punto_infracciones')
                ? DB::table('licencia_punto_infracciones')->whereNotNull('articulo')->where('articulo', '<>', '')
                    ->distinct()->orderBy('articulo')->pluck('articulo')
                : collect(),
            'municipios' => DB::table('actividades')
                ->whereNotNull('municipio')->where('municipio', '<>', '')
                ->when(!$puedeFiltrarUnidades, fn ($q) => $q->where('unidad_org_id', $unitId))
                ->distinct()->orderBy('municipio')->pluck('municipio'),
        ]);
    }

    public function concentrado(Request $request)
    {
        $this->applyDefaultReportDates($request);
        $q = $this->basePuestasQuery($request)
            ->leftJoin('destacamentos', 'destacamentos.id', '=', 'puestas_disposicion.destacamento_id');
        $this->applyCarreterasUnitFilter($q);
        $this->applyReportDetachmentFilter($q, $request);

        $rows = $q->selectRaw("COALESCE(destacamentos.nombre, 'SIN DESTACAMENTO') as destacamento")
            ->selectRaw('COUNT(puestas_disposicion.id) as puestas')
            ->selectRaw('SUM(COALESCE(puestas_disposicion.numero_aseguramientos, 0)) as aseguramientos')
            ->selectRaw('SUM(COALESCE(puestas_disposicion.numero_faltas_administrativas, 0)) as faltas')
            ->selectRaw('SUM(COALESCE(puestas_disposicion.numero_detenidos, 0)) as delitos')
            ->selectRaw("SUM(CASE WHEN UPPER(TRIM(COALESCE(puestas_disposicion.sexo_resumen, ''))) IN ('H', 'HOMBRE', 'MASCULINO') THEN COALESCE(puestas_disposicion.numero_faltas_administrativas, 0) + COALESCE(puestas_disposicion.numero_detenidos, 0) ELSE 0 END) as hombres")
            ->selectRaw("SUM(CASE WHEN UPPER(TRIM(COALESCE(puestas_disposicion.sexo_resumen, ''))) IN ('M', 'MUJER', 'F', 'FEMENINO') THEN COALESCE(puestas_disposicion.numero_faltas_administrativas, 0) + COALESCE(puestas_disposicion.numero_detenidos, 0) ELSE 0 END) as mujeres")
            ->groupBy('destacamentos.id', 'destacamentos.nombre')
            ->orderByDesc('puestas')
            ->orderBy('destacamento')
            ->get()
            ->map(function ($row) {
                $row->puestas = (int) $row->puestas;
                $row->aseguramientos = (int) $row->aseguramientos;
                $row->faltas = (int) $row->faltas;
                $row->delitos = (int) $row->delitos;
                $row->detenciones = $row->faltas + $row->delitos;
                $row->hombres = (int) $row->hombres;
                $row->mujeres = (int) $row->mujeres;
                $row->no_especificado = max(0, $row->detenciones - $row->hombres - $row->mujeres);
                return $row;
            });

        $totales = [
            'puestas' => (int) $rows->sum('puestas'),
            'aseguramientos' => (int) $rows->sum('aseguramientos'),
            'faltas' => (int) $rows->sum('faltas'),
            'delitos' => (int) $rows->sum('delitos'),
            'detenciones' => (int) $rows->sum('detenciones'),
            'hombres' => (int) $rows->sum('hombres'),
            'mujeres' => (int) $rows->sum('mujeres'),
            'no_especificado' => (int) $rows->sum('no_especificado'),
        ];

        return view('estadisticas_carreteras.concentrado', [
            'filas' => $rows,
            'totales' => $totales,
            'lider' => $rows->first(),
            'maxPuestas' => max(1, (int) $rows->max('puestas')),
            'destacamentos' => $this->reportDetachments($request),
            'filtros' => $this->reportFilters($request),
        ]);
    }

    public function elementos(Request $request)
    {
        $this->applyDefaultReportDates($request);
        $q = $this->basePuestasQuery($request)
            ->leftJoin('destacamentos', 'destacamentos.id', '=', 'puestas_disposicion.destacamento_id');
        $this->applyCarreterasUnitFilter($q);
        $this->applyReportDetachmentFilter($q, $request);

        $puestas = $q->select([
            'puestas_disposicion.id',
            'puestas_disposicion.destacamento_id',
            'puestas_disposicion.nombre_policia',
            'puestas_disposicion.personal_participante',
            'puestas_disposicion.motivo',
            'puestas_disposicion.descripcion_origen',
            DB::raw("COALESCE(destacamentos.nombre, 'SIN DESTACAMENTO') as destacamento"),
        ])->get();

        $totalesDestacamento = $puestas->groupBy(fn ($row) => (string) ($row->destacamento_id ?: 0))
            ->map->count();
        $personas = [];

        foreach ($puestas as $puesta) {
            $participantes = $this->splitElementNames($puesta->personal_participante);
            $participantKeys = collect($participantes)->map(fn ($name) => $this->personKey($name))->flip();
            $primeros = $this->splitElementNames($puesta->nombre_policia);
            if (count($primeros) > 1 && $participantKeys->isNotEmpty()) {
                $filtrados = collect($primeros)
                    ->reject(fn ($name) => $participantKeys->has($this->personKey($name)))
                    ->values()
                    ->all();
                if ($filtrados) $primeros = $filtrados;
            }

            $primaryKeys = collect($primeros)->map(fn ($name) => $this->personKey($name))->flip();
            foreach ($primeros as $name) {
                $this->addElementParticipation($personas, $puesta, $name, 'primer_respondiente');
            }
            foreach ($participantes as $name) {
                if (!$primaryKeys->has($this->personKey($name))) {
                    $this->addElementParticipation($personas, $puesta, $name, 'participante');
                }
            }
        }

        $search = $this->normalizePersonName($request->query('q', ''));
        $ranking = collect($personas)
            ->map(function ($row) use ($totalesDestacamento) {
                $row['primer_respondiente'] = count($row['primer_ids']);
                $row['participaciones'] = count($row['participacion_ids']);
                $row['total'] = count($row['puesta_ids']);
                $row['total_destacamento'] = (int) ($totalesDestacamento[(string) $row['destacamento_id']] ?? 0);
                arsort($row['motivos']);
                $row['motivos_relevantes'] = collect($row['motivos'])->take(3)->keys()->implode(' · ');
                unset($row['primer_ids'], $row['participacion_ids'], $row['puesta_ids'], $row['motivos']);
                return $row;
            })
            ->when($search !== '', fn ($items) => $items->filter(fn ($row) => str_contains($this->normalizePersonName($row['nombre']), $search)))
            ->sort(function ($a, $b) {
                if ($a['total'] !== $b['total']) return $b['total'] <=> $a['total'];
                if ($a['primer_respondiente'] !== $b['primer_respondiente']) return $b['primer_respondiente'] <=> $a['primer_respondiente'];
                return strcmp($a['nombre'], $b['nombre']);
            })
            ->values()
            ->map(function ($row, $index) {
                $row['posicion'] = $index + 1;
                return $row;
            });

        return view('estadisticas_carreteras.elementos', [
            'ranking' => $ranking,
            'podio' => $ranking->take(3),
            'maxTotal' => max(1, (int) $ranking->max('total')),
            'totalPuestas' => $puestas->count(),
            'destacamentos' => $this->reportDetachments($request),
            'filtros' => $this->reportFilters($request),
        ]);
    }

    public function incapacidades(Request $request)
    {
        $this->applyDefaultReportDates($request);
        $validated = $request->validate([
            'desde' => ['required', 'date'],
            'hasta' => ['required', 'date', 'after_or_equal:desde'],
            'destacamento_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $desde = Carbon::parse($validated['desde'])->startOfDay();
        $hasta = Carbon::parse($validated['hasta'])->startOfDay();
        $destacamentoId = (int) ($validated['destacamento_id'] ?? 0);
        $search = trim((string) ($validated['q'] ?? ''));
        $unitId = $this->carreterasUnitId();

        $query = DB::table('personal_incidencias')
            ->join('incidencia_tipos', 'incidencia_tipos.id', '=', 'personal_incidencias.incidencia_tipo_id')
            ->join('personals', 'personals.id', '=', 'personal_incidencias.personal_id')
            ->leftJoin('destacamentos', 'destacamentos.id', '=', 'personals.destacamento_id')
            ->where('personals.unidad_id', $unitId)
            ->whereNull('personals.deleted_at')
            ->where('personal_incidencias.activo', true)
            ->where(function ($q) {
                $q->whereRaw("UPPER(TRIM(incidencia_tipos.clave)) = 'INCAPACIDAD'")
                    ->orWhereRaw("UPPER(TRIM(incidencia_tipos.nombre)) = 'INCAPACIDAD'");
            })
            ->whereDate('personal_incidencias.fecha_inicio', '<=', $hasta->toDateString())
            ->where(function ($q) use ($desde) {
                $q->whereNull('personal_incidencias.fecha_fin')
                    ->orWhereDate('personal_incidencias.fecha_fin', '>=', $desde->toDateString());
            });

        if ($destacamentoId > 0) {
            $query->where('personals.destacamento_id', $destacamentoId);
        }

        if ($search !== '') {
            $like = "%{$search}%";
            $query->where(function ($q) use ($like) {
                $q->where('personals.nombre', 'like', $like)
                    ->orWhere('personals.ap_paterno', 'like', $like)
                    ->orWhere('personals.ap_materno', 'like', $like)
                    ->orWhere('personals.numero_empleado', 'like', $like)
                    ->orWhere('personals.numero_placa', 'like', $like);
            });
        }

        $user = $request->user();
        if ($user && !$user->hasRole('Superadmin')) {
            if ((int) ($user->unidad_id ?? 0) !== $unitId) {
                $query->whereRaw('1 = 0');
            } elseif (!is_null($user->destacamento_id)) {
                $query->where('personals.destacamento_id', (int) $user->destacamento_id);
            }
        }

        $incidencias = $query->select([
            'personal_incidencias.id',
            'personal_incidencias.personal_id',
            'personal_incidencias.fecha_inicio',
            'personal_incidencias.fecha_fin',
            'personals.nombre',
            'personals.ap_paterno',
            'personals.ap_materno',
            'personals.numero_empleado',
            'personals.numero_placa',
            'personals.estatus',
            DB::raw("COALESCE(destacamentos.nombre, 'SIN DESTACAMENTO') as destacamento"),
        ])->orderBy('personal_incidencias.fecha_inicio')->get();

        $hoy = now()->startOfDay();
        $ranking = $incidencias->groupBy('personal_id')->map(function ($periodos) use ($desde, $hasta, $hoy) {
            $personal = $periodos->first();
            $dias = 0;
            $periodoMaximo = 0;
            $sinFechaFin = 0;
            $ultimo = null;

            foreach ($periodos as $periodo) {
                $inicioReal = Carbon::parse($periodo->fecha_inicio)->startOfDay();
                $finReal = $periodo->fecha_fin
                    ? Carbon::parse($periodo->fecha_fin)->startOfDay()
                    : ($hoy->lessThan($hasta) ? $hoy->copy() : $hasta->copy());
                $inicioComputado = $inicioReal->greaterThan($desde) ? $inicioReal->copy() : $desde->copy();
                $finComputado = $finReal->lessThan($hasta) ? $finReal->copy() : $hasta->copy();
                $duracion = $finComputado->lessThan($inicioComputado)
                    ? 0
                    : $inicioComputado->diffInDays($finComputado) + 1;

                $dias += $duracion;
                $periodoMaximo = max($periodoMaximo, $duracion);
                $sinFechaFin += is_null($periodo->fecha_fin) ? 1 : 0;
                if (!$ultimo || $inicioReal->greaterThan(Carbon::parse($ultimo->fecha_inicio))) {
                    $ultimo = $periodo;
                }
            }

            $nombre = trim(implode(' ', array_filter([
                $personal->ap_paterno,
                $personal->ap_materno,
                $personal->nombre,
            ], fn ($value) => trim((string) $value) !== '')));

            return [
                'personal_id' => (int) $personal->personal_id,
                'nombre' => $nombre,
                'numero_empleado' => $personal->numero_empleado,
                'numero_placa' => $personal->numero_placa,
                'estatus' => $personal->estatus,
                'destacamento' => $personal->destacamento,
                'incapacidades' => $periodos->count(),
                'dias' => $dias,
                'promedio_dias' => $periodos->count() > 0 ? round($dias / $periodos->count(), 1) : 0,
                'periodo_maximo' => $periodoMaximo,
                'sin_fecha_fin' => $sinFechaFin,
                'ultima_inicio' => $ultimo ? Carbon::parse($ultimo->fecha_inicio) : null,
                'ultima_fin' => $ultimo && $ultimo->fecha_fin ? Carbon::parse($ultimo->fecha_fin) : null,
            ];
        })->sort(function ($a, $b) {
            if ($a['dias'] !== $b['dias']) {
                return $b['dias'] <=> $a['dias'];
            }
            if ($a['incapacidades'] !== $b['incapacidades']) {
                return $b['incapacidades'] <=> $a['incapacidades'];
            }
            return strcmp($a['nombre'], $b['nombre']);
        })->values()->map(function ($row, $index) {
            $row['posicion'] = $index + 1;
            return $row;
        });

        return view('estadisticas_carreteras.incapacidades', [
            'ranking' => $ranking,
            'maxDias' => max(1, (int) $ranking->max('dias')),
            'totales' => [
                'personal' => $ranking->count(),
                'incapacidades' => (int) $ranking->sum('incapacidades'),
                'dias' => (int) $ranking->sum('dias'),
                'sin_fecha_fin' => (int) $ranking->sum('sin_fecha_fin'),
            ],
            'destacamentos' => $this->reportDetachments($request),
            'filtros' => $this->reportFilters($request),
        ]);
    }

    public function disciplina(Request $request)
    {
        $this->applyDefaultReportDates($request);
        $validated = $request->validate([
            'desde' => ['required', 'date'],
            'hasta' => ['required', 'date', 'after_or_equal:desde'],
            'destacamento_id' => ['nullable', 'integer'],
            'q' => ['nullable', 'string', 'max:120'],
        ]);

        $desde = Carbon::parse($validated['desde'])->toDateString();
        $hasta = Carbon::parse($validated['hasta'])->toDateString();
        $destacamentoId = (int) ($validated['destacamento_id'] ?? 0);
        $search = trim((string) ($validated['q'] ?? ''));
        $unitId = $this->carreterasUnitId();
        $user = $request->user();

        $personalQuery = DB::table('personals')
            ->leftJoin('destacamentos', 'destacamentos.id', '=', 'personals.destacamento_id')
            ->where('personals.unidad_id', $unitId)
            ->whereNull('personals.deleted_at');

        if ($destacamentoId > 0) {
            $personalQuery->where('personals.destacamento_id', $destacamentoId);
        }

        if ($search !== '') {
            $like = "%{$search}%";
            $personalQuery->where(function ($query) use ($like) {
                $query->where('personals.nombre', 'like', $like)
                    ->orWhere('personals.ap_paterno', 'like', $like)
                    ->orWhere('personals.ap_materno', 'like', $like)
                    ->orWhere('personals.numero_empleado', 'like', $like)
                    ->orWhere('personals.numero_placa', 'like', $like);
            });
        }

        if ($user && !$user->hasRole('Superadmin')) {
            if ((int) ($user->unidad_id ?? 0) !== $unitId) {
                $personalQuery->whereRaw('1 = 0');
            } elseif (!is_null($user->destacamento_id)) {
                $personalQuery->where('personals.destacamento_id', (int) $user->destacamento_id);
            }
        }

        $personal = $personalQuery->select([
            'personals.id',
            'personals.nombre',
            'personals.ap_paterno',
            'personals.ap_materno',
            'personals.numero_empleado',
            'personals.numero_placa',
            'personals.estatus',
            DB::raw("COALESCE(destacamentos.nombre, 'SIN DESTACAMENTO') as destacamento"),
        ])->get();

        $personalIds = $personal->pluck('id')->map(fn ($id) => (int) $id)->all();
        $incidencias = collect();

        if ($personalIds) {
            $incidencias = DB::table('personal_incidencias')
                ->join('incidencia_tipos', 'incidencia_tipos.id', '=', 'personal_incidencias.incidencia_tipo_id')
                ->whereIn('personal_incidencias.personal_id', $personalIds)
                ->where('personal_incidencias.activo', true)
                ->whereBetween('personal_incidencias.fecha_inicio', [$desde, $hasta])
                ->where(function ($query) {
                    $query->whereRaw("UPPER(TRIM(incidencia_tipos.clave)) IN ('AMONESTACION', 'ARRESTO')")
                        ->orWhereRaw("UPPER(TRIM(incidencia_tipos.nombre)) IN ('AMONESTACION', 'AMONESTACIÓN', 'ARRESTO')");
                })
                ->select([
                    'personal_incidencias.id',
                    'personal_incidencias.personal_id',
                    'personal_incidencias.fecha_inicio',
                    'personal_incidencias.fecha_fin',
                    'personal_incidencias.folio',
                    'personal_incidencias.motivo',
                    'personal_incidencias.observaciones',
                    'personal_incidencias.documento_id',
                    'incidencia_tipos.clave as tipo_clave',
                    'incidencia_tipos.nombre as tipo_nombre',
                ])
                ->orderByDesc('personal_incidencias.fecha_inicio')
                ->orderByDesc('personal_incidencias.id')
                ->get();
        }

        $porPersonal = $incidencias->groupBy('personal_id');
        $ranking = $personal->map(function ($persona) use ($porPersonal) {
            $items = $porPersonal->get($persona->id, collect());
            $arrestos = $items->filter(fn ($item) => strtoupper(trim((string) $item->tipo_clave)) === 'ARRESTO')->count();
            $amonestaciones = $items->count() - $arrestos;
            $ultima = $items->first();

            return [
                'personal_id' => (int) $persona->id,
                'nombre' => trim(implode(' ', array_filter([
                    $persona->ap_paterno,
                    $persona->ap_materno,
                    $persona->nombre,
                ], fn ($value) => trim((string) $value) !== ''))),
                'numero_empleado' => $persona->numero_empleado,
                'numero_placa' => $persona->numero_placa,
                'estatus' => $persona->estatus,
                'destacamento' => $persona->destacamento,
                'amonestaciones' => $amonestaciones,
                'arrestos' => $arrestos,
                'total' => $items->count(),
                'ultima_fecha' => $ultima ? Carbon::parse($ultima->fecha_inicio) : null,
                'ultimo_tipo' => $ultima->tipo_nombre ?? null,
            ];
        })->sort(function ($a, $b) {
            if ($a['total'] !== $b['total']) return $b['total'] <=> $a['total'];
            if ($a['arrestos'] !== $b['arrestos']) return $b['arrestos'] <=> $a['arrestos'];
            if ($a['amonestaciones'] !== $b['amonestaciones']) return $b['amonestaciones'] <=> $a['amonestaciones'];
            return strcmp($a['nombre'], $b['nombre']);
        })->values()->map(function ($row, $index) {
            $row['posicion'] = $index + 1;
            return $row;
        });

        $nombresPersonal = $personal->mapWithKeys(function ($persona) {
            return [(int) $persona->id => trim(implode(' ', array_filter([
                $persona->ap_paterno,
                $persona->ap_materno,
                $persona->nombre,
            ], fn ($value) => trim((string) $value) !== '')))];
        });

        $recientes = $incidencias->take(50)->map(function ($incidencia) use ($nombresPersonal) {
            $incidencia->nombre_personal = $nombresPersonal->get((int) $incidencia->personal_id, 'PERSONAL NO DISPONIBLE');
            return $incidencia;
        });

        return view('estadisticas_carreteras.disciplina', [
            'ranking' => $ranking,
            'personal' => $ranking->sortBy('nombre')->values(),
            'recientes' => $recientes,
            'totales' => [
                'personal' => $ranking->count(),
                'con_incidencias' => $ranking->where('total', '>', 0)->count(),
                'amonestaciones' => (int) $ranking->sum('amonestaciones'),
                'arrestos' => (int) $ranking->sum('arrestos'),
            ],
            'destacamentos' => $this->reportDetachments($request),
            'filtros' => $this->reportFilters($request),
        ]);
    }

    public function rendimiento(Request $request)
    {
        $validated = $request->validate([
            'desde' => ['nullable', 'date_format:Y-m-d'],
            'hasta' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:desde'],
            'destacamento_id' => ['nullable', 'integer', 'min:1'],
        ]);

        $hasta = Carbon::createFromFormat('Y-m-d', $validated['hasta'] ?? now('America/Mexico_City')->toDateString())->startOfDay();
        $desde = Carbon::createFromFormat('Y-m-d', $validated['desde'] ?? $hasta->copy()->subDays(29)->toDateString())->startOfDay();
        if ($desde->diffInDays($hasta) > 730) {
            $desde = $hasta->copy()->subDays(730);
        }

        $unidadId = $this->carreterasUnitId();
        $destacamentoId = isset($validated['destacamento_id']) ? (int) $validated['destacamento_id'] : 0;
        $usuario = $request->user();

        $personalQuery = DB::table('personals')
            ->leftJoin('destacamentos', 'destacamentos.id', '=', 'personals.destacamento_id')
            ->where('personals.unidad_id', $unidadId)
            ->whereNull('personals.deleted_at')
            ->when($destacamentoId > 0, fn ($q) => $q->where('personals.destacamento_id', $destacamentoId));

        $usuariosQuery = DB::table('users')
            ->leftJoin('destacamentos', 'destacamentos.id', '=', 'users.destacamento_id')
            ->where('users.unidad_id', $unidadId)
            ->when($destacamentoId > 0, fn ($q) => $q->where('users.destacamento_id', $destacamentoId));

        $puestasQuery = DB::table('puestas_disposicion')
            ->leftJoin('destacamentos', 'destacamentos.id', '=', 'puestas_disposicion.destacamento_id')
            ->where('puestas_disposicion.unidad_id', $unidadId)
            ->whereBetween('puestas_disposicion.fecha_puesta', [$desde->toDateString(), $hasta->toDateString()])
            ->when($destacamentoId > 0, fn ($q) => $q->where('puestas_disposicion.destacamento_id', $destacamentoId));
        PuestaDisposicion::applyVisibleScope($puestasQuery);

        if ($usuario && !$usuario->hasRole('Superadmin')) {
            if ((int) ($usuario->unidad_id ?? 0) !== $unidadId) {
                $personalQuery->whereRaw('1 = 0');
                $usuariosQuery->whereRaw('1 = 0');
                $puestasQuery->whereRaw('1 = 0');
            } elseif (!is_null($usuario->destacamento_id)) {
                $personalQuery->where('personals.destacamento_id', (int) $usuario->destacamento_id);
                $usuariosQuery->where('users.destacamento_id', (int) $usuario->destacamento_id);
                $puestasQuery->where('puestas_disposicion.destacamento_id', (int) $usuario->destacamento_id);
            }
        }

        $personal = $personalQuery->select([
            'personals.id', 'personals.nombre', 'personals.ap_paterno', 'personals.ap_materno',
            'personals.numero_empleado', 'personals.numero_placa', 'personals.grado', 'personals.estatus',
            'personals.destacamento_id', DB::raw("COALESCE(destacamentos.nombre, 'SIN DESTACAMENTO') as destacamento"),
        ])->orderBy('destacamentos.nombre')->orderBy('personals.ap_paterno')->orderBy('personals.nombre')->get();

        $usuarios = $usuariosQuery->select([
            'users.id', 'users.name', 'users.estado', 'users.destacamento_id',
            DB::raw("COALESCE(destacamentos.nombre, 'SIN DESTACAMENTO') as destacamento"),
        ])->orderBy('destacamentos.nombre')->orderBy('users.name')->get();

        $puestas = $puestasQuery->select([
            'puestas_disposicion.id', 'puestas_disposicion.fecha_puesta', 'puestas_disposicion.nombre_policia',
            'puestas_disposicion.personal_participante', 'puestas_disposicion.motivo', 'puestas_disposicion.tipo_puesta',
            'puestas_disposicion.destacamento_id', 'puestas_disposicion.numero_aseguramientos',
            'puestas_disposicion.numero_faltas_administrativas', 'puestas_disposicion.numero_detenidos',
            DB::raw("COALESCE(destacamentos.nombre, 'SIN DESTACAMENTO') as destacamento"),
        ])->orderBy('puestas_disposicion.fecha_puesta')->get();

        $indices = [];
        $filas = [];
        foreach ($personal as $elemento) {
            $nombre = trim(implode(' ', array_filter([
                $elemento->ap_paterno, $elemento->ap_materno, $elemento->nombre,
            ], fn ($valor) => trim((string) $valor) !== '')));
            $llave = $this->personKey($nombre);
            if ($llave !== '') {
                $indices[$llave][] = 'p:' . (int) $elemento->id;
            }
            $filaId = 'p:' . (int) $elemento->id;
            $filas[$filaId] = (object) [
                'id' => (int) $elemento->id,
                'user_id' => null,
                'origen_identidad' => 'Expediente de personal',
                'nombre' => $nombre,
                'grado' => $elemento->grado,
                'numero_empleado' => $elemento->numero_empleado,
                'numero_placa' => $elemento->numero_placa,
                'estatus' => $elemento->estatus,
                'destacamento_id' => (int) ($elemento->destacamento_id ?? 0),
                'destacamento' => $elemento->destacamento,
                'puesta_ids' => [],
                'primer_ids' => [],
                'apoyo_ids' => [],
                'fechas' => [],
                'motivos' => [],
                'aseguramientos' => 0,
                'faltas' => 0,
                'delitos' => 0,
                'ultima_puesta' => null,
            ];
        }

        foreach ($usuarios as $cuenta) {
            $nombre = trim((string) $cuenta->name);
            $llave = $this->personKey($nombre);
            if ($llave === '' || isset($indices[$llave])) {
                continue;
            }
            $filaId = 'u:' . (int) $cuenta->id;
            $indices[$llave][] = $filaId;
            $filas[$filaId] = (object) [
                'id' => null,
                'user_id' => (int) $cuenta->id,
                'origen_identidad' => 'Cuenta institucional',
                'nombre' => $nombre,
                'grado' => null,
                'numero_empleado' => null,
                'numero_placa' => null,
                'estatus' => $cuenta->estado,
                'destacamento_id' => (int) ($cuenta->destacamento_id ?? 0),
                'destacamento' => $cuenta->destacamento,
                'puesta_ids' => [], 'primer_ids' => [], 'apoyo_ids' => [], 'fechas' => [], 'motivos' => [],
                'aseguramientos' => 0, 'faltas' => 0, 'delitos' => 0, 'ultima_puesta' => null,
            ];
        }

        // Los históricos pueden contener elementos todavía no vinculados a una cuenta
        // o expediente. Se conservan como identidades operativas para no perder su trabajo.
        foreach ($puestas as $puesta) {
            $nombres = array_merge(
                $this->splitElementNames($puesta->nombre_policia),
                $this->splitElementNames($puesta->personal_participante)
            );
            foreach ($nombres as $nombre) {
                $llave = $this->personKey($nombre);
                if ($llave === '' || isset($indices[$llave])) {
                    continue;
                }
                $filaId = 'r:' . (int) ($puesta->destacamento_id ?? 0) . ':' . sha1($llave);
                $indices[$llave][] = $filaId;
                $filas[$filaId] = (object) [
                    'id' => null,
                    'user_id' => null,
                    'origen_identidad' => 'Registro operativo pendiente de vincular',
                    'nombre' => Str::upper(trim((string) preg_replace('/\s+/', ' ', $nombre))),
                    'grado' => null,
                    'numero_empleado' => null,
                    'numero_placa' => null,
                    'estatus' => 'REGISTRO OPERATIVO',
                    'destacamento_id' => (int) ($puesta->destacamento_id ?? 0),
                    'destacamento' => $puesta->destacamento,
                    'puesta_ids' => [], 'primer_ids' => [], 'apoyo_ids' => [], 'fechas' => [], 'motivos' => [],
                    'aseguramientos' => 0, 'faltas' => 0, 'delitos' => 0, 'ultima_puesta' => null,
                ];
            }
        }

        $puestasIdentificadas = [];
        foreach ($puestas as $puesta) {
            $primeros = $this->splitElementNames($puesta->nombre_policia);
            $participantes = $this->splitElementNames($puesta->personal_participante);
            $participanteKeys = collect($participantes)->map(fn ($nombre) => $this->personKey($nombre))->flip();
            if (count($primeros) > 1 && $participanteKeys->isNotEmpty()) {
                $filtrados = collect($primeros)
                    ->reject(fn ($nombre) => $participanteKeys->has($this->personKey($nombre)))
                    ->values()->all();
                if ($filtrados) {
                    $primeros = $filtrados;
                }
            }

            $primerIds = $this->personalIdsPorNombres($primeros, $indices);
            $apoyoIds = array_values(array_diff($this->personalIdsPorNombres($participantes, $indices), $primerIds));
            $relacionados = array_values(array_unique(array_merge($primerIds, $apoyoIds)));
            if ($relacionados) {
                $puestasIdentificadas[(int) $puesta->id] = true;
            }

            foreach ($relacionados as $filaId) {
                if (!isset($filas[$filaId])) {
                    continue;
                }
                $fila = $filas[$filaId];
                $puestaId = (int) $puesta->id;
                if (isset($fila->puesta_ids[$puestaId])) {
                    continue;
                }
                $fila->puesta_ids[$puestaId] = true;
                if (in_array($filaId, $primerIds, true)) {
                    $fila->primer_ids[$puestaId] = true;
                } else {
                    $fila->apoyo_ids[$puestaId] = true;
                }
                $fecha = Carbon::parse($puesta->fecha_puesta)->toDateString();
                $fila->fechas[$fecha] = true;
                $motivo = trim((string) ($puesta->motivo ?: 'SIN MOTIVO ESPECIFICADO'));
                $fila->motivos[$motivo] = ($fila->motivos[$motivo] ?? 0) + 1;
                $fila->aseguramientos += (int) ($puesta->numero_aseguramientos ?? 0);
                $fila->faltas += (int) ($puesta->numero_faltas_administrativas ?? 0);
                $fila->delitos += (int) ($puesta->numero_detenidos ?? 0);
                if (!$fila->ultima_puesta || $fecha > $fila->ultima_puesta) {
                    $fila->ultima_puesta = $fecha;
                }
            }
        }

        $porElemento = collect($filas)->map(function ($fila) {
            $fila->total = count($fila->puesta_ids);
            $fila->primer_respondiente = count($fila->primer_ids);
            $fila->participaciones = count($fila->apoyo_ids);
            $fila->dias_activos = count($fila->fechas);
            $fila->promedio_dia = $fila->dias_activos > 0 ? round($fila->total / $fila->dias_activos, 2) : 0.0;
            $fila->ritmo_principal = $fila->dias_activos > 0 ? round($fila->primer_respondiente / $fila->dias_activos, 2) : 0.0;
            $fila->detenciones = $fila->faltas + $fila->delitos;
            $fila->amplitud = count($fila->motivos);
            arsort($fila->motivos);
            $fila->motivos_relevantes = collect($fila->motivos)->take(3)->keys()->implode(' · ');
            unset($fila->puesta_ids, $fila->primer_ids, $fila->apoyo_ids, $fila->fechas, $fila->motivos);
            return $fila;
        })->values();

        $diasPeriodo = $desde->diffInDays($hasta) + 1;
        $minimoPuestas = $diasPeriodo <= 1 ? 1 : ($diasPeriodo <= 7 ? 2 : 3);
        $minimoDias = $diasPeriodo <= 1 ? 1 : 2;
        $porElemento = $this->calificarRendimientoCarreteras($porElemento, $minimoPuestas, $minimoDias)
            ->sortBy([
                fn ($a, $b) => ($b->calificacion ?? -1) <=> ($a->calificacion ?? -1),
                fn ($a, $b) => $b->primer_respondiente <=> $a->primer_respondiente,
                fn ($a, $b) => $b->total <=> $a->total,
            ])->values();

        $porDestacamento = $puestas->groupBy(fn ($puesta) => (string) ((int) ($puesta->destacamento_id ?? 0)))
            ->map(function ($grupo) use ($porElemento) {
                $primera = $grupo->first();
                $destacamentoId = (int) ($primera->destacamento_id ?? 0);
                return (object) [
                    'id' => $destacamentoId,
                    'nombre' => $primera->destacamento,
                    'puestas' => $grupo->count(),
                    'aseguramientos' => (int) $grupo->sum(fn ($p) => (int) ($p->numero_aseguramientos ?? 0)),
                    'detenciones' => (int) $grupo->sum(fn ($p) => (int) ($p->numero_faltas_administrativas ?? 0) + (int) ($p->numero_detenidos ?? 0)),
                    'elementos_activos' => $porElemento->where('destacamento_id', $destacamentoId)->where('total', '>', 0)->count(),
                ];
            })->sortByDesc('puestas')->values();

        $diarioConteos = $puestas->countBy(fn ($puesta) => Carbon::parse($puesta->fecha_puesta)->toDateString());
        $diario = collect(CarbonPeriod::create($desde, $hasta))->map(fn ($fecha) => [
            'fecha' => $fecha->toDateString(),
            'total' => (int) ($diarioConteos[$fecha->toDateString()] ?? 0),
        ])->values();

        $motivos = $puestas->countBy(fn ($puesta) => trim((string) ($puesta->motivo ?: 'SIN MOTIVO ESPECIFICADO')))
            ->sortDesc()->take(8)->map(fn ($total, $motivo) => ['motivo' => $motivo, 'total' => $total])->values();

        $periodoAnteriorHasta = $desde->copy()->subDay();
        $periodoAnteriorDesde = $periodoAnteriorHasta->copy()->subDays($diasPeriodo - 1);
        $anteriorQuery = DB::table('puestas_disposicion')
            ->where('unidad_id', $unidadId)
            ->whereBetween('fecha_puesta', [$periodoAnteriorDesde->toDateString(), $periodoAnteriorHasta->toDateString()])
            ->when($destacamentoId > 0, fn ($q) => $q->where('destacamento_id', $destacamentoId));
        PuestaDisposicion::applyVisibleScope($anteriorQuery, 'estatus');
        if ($usuario && !$usuario->hasRole('Superadmin')) {
            if ((int) ($usuario->unidad_id ?? 0) !== $unidadId) {
                $anteriorQuery->whereRaw('1 = 0');
            } elseif (!is_null($usuario->destacamento_id)) {
                $anteriorQuery->where('destacamento_id', (int) $usuario->destacamento_id);
            }
        }
        $totalAnterior = (int) $anteriorQuery->count();
        $totalPuestas = $puestas->count();
        $lider = $porElemento->first(fn ($fila) => $fila->calificacion !== null);

        return view('estadisticas_carreteras.rendimiento', [
            'desde' => $desde->toDateString(),
            'hasta' => $hasta->toDateString(),
            'destacamentoSeleccionado' => $destacamentoId,
            'destacamentos' => $this->reportDetachments($request),
            'porElemento' => $porElemento,
            'porDestacamento' => $porDestacamento,
            'diario' => $diario,
            'motivos' => $motivos,
            'lider' => $lider,
            'minimoPuestas' => $minimoPuestas,
            'minimoDias' => $minimoDias,
            'kpis' => [
                'puestas' => $totalPuestas,
                'aseguramientos' => (int) $puestas->sum(fn ($p) => (int) ($p->numero_aseguramientos ?? 0)),
                'detenciones' => (int) $puestas->sum(fn ($p) => (int) ($p->numero_faltas_administrativas ?? 0) + (int) ($p->numero_detenidos ?? 0)),
                'elementos_activos' => $porElemento->where('total', '>', 0)->count(),
                'destacamentos_activos' => $porDestacamento->count(),
                'cobertura_identificacion' => $this->porcentajeCarreteras(count($puestasIdentificadas), $totalPuestas),
                'promedio_diario' => $diasPeriodo > 0 ? round($totalPuestas / $diasPeriodo, 1) : 0,
            ],
            'comparacion' => [
                'desde' => $periodoAnteriorDesde->toDateString(),
                'hasta' => $periodoAnteriorHasta->toDateString(),
                'total' => $totalAnterior,
                'variacion' => $this->variacionCarreteras($totalPuestas, $totalAnterior),
            ],
        ]);
    }

    public function kpis(Request $request)
    {
        return $this->cachedJson($request, 'kpis', function () use ($request) {
            $operativos = $this->baseOperativosQuery($request);
            $this->applySearchOperativos($operativos, $request);

            $puestas = $this->basePuestasQuery($request);
            $this->applySearchPuestas($puestas, $request);

            $actividades = $this->baseActividadesQuery($request);
            $this->applySearchActividades($actividades, $request);

            $totalActividades = (int) (clone $actividades)->sum('actividades.cantidad');

            $totalOperativos = (clone $operativos)->count('operativo_dispositivos.id');

            $totalPuestas = (clone $puestas)->count('puestas_disposicion.id');

            $personas = $this->basePuestasPersonasQuery($request);
            $this->applySearchPuestasPersonas($personas, $request);
            $totalPersonas = (clone $personas)->count('puestas_disposicion_personas.id');

            $vehiculos = $this->basePuestasVehiculosQuery($request);
            $this->applySearchPuestasVehiculos($vehiculos, $request);
            $totalVehiculos = (clone $vehiculos)->count('puestas_disposicion_vehiculos.id');

            $objetos = $this->basePuestasObjetosQuery($request);
            $this->applySearchPuestasObjetos($objetos, $request);
            $totalObjetos = (clone $objetos)->count('puestas_disposicion_objetos.id');

            $porTipoPuesta = (clone $puestas)
                ->selectRaw("COALESCE(NULLIF(TRIM(puestas_disposicion.tipo_puesta), ''), 'NO ESPECIFICADO') as label, COUNT(puestas_disposicion.id) as total")
                ->groupBy('label')
                ->orderByDesc('total')
                ->limit(20)
                ->get();

            $porMotivo = (clone $puestas)
                ->selectRaw("COALESCE(NULLIF(TRIM(puestas_disposicion.motivo), ''), 'NO ESPECIFICADO') as label, COUNT(puestas_disposicion.id) as total")
                ->groupBy('label')
                ->orderByDesc('total')
                ->limit(20)
                ->get();

            $porCalidadPersona = (clone $personas)
                ->selectRaw("COALESCE(NULLIF(TRIM(puestas_disposicion_personas.calidad), ''), 'NO ESPECIFICADO') as label, COUNT(puestas_disposicion_personas.id) as total")
                ->groupBy('label')
                ->orderByDesc('total')
                ->limit(20)
                ->get();

            $porTipoObjeto = (clone $objetos)
                ->selectRaw("COALESCE(NULLIF(TRIM(puestas_disposicion_objetos.tipo_objeto), ''), 'NO ESPECIFICADO') as label, COUNT(puestas_disposicion_objetos.id) as total")
                ->groupBy('label')
                ->orderByDesc('total')
                ->limit(20)
                ->get();

            $porElemento = (clone $puestas)
                ->whereNotNull('puestas_disposicion.nombre_policia')
                ->whereRaw("TRIM(puestas_disposicion.nombre_policia) <> ''")
                ->selectRaw('UPPER(TRIM(puestas_disposicion.nombre_policia)) as label, COUNT(puestas_disposicion.id) as total')
                ->groupBy('label')
                ->orderByDesc('total')
                ->orderBy('label')
                ->limit(20)
                ->get();

            return [
                'totales' => [
                    'actividades' => $totalActividades,
                    'operativos' => (int) $totalOperativos,
                    'puestas_disposicion' => (int) $totalPuestas,
                    'personas' => (int) $totalPersonas,
                    'vehiculos' => (int) $totalVehiculos,
                    'objetos' => (int) $totalObjetos,
                ],
                'top' => [
                    'tipo_puesta' => $porTipoPuesta,
                    'motivo' => $porMotivo,
                    'calidad_persona' => $porCalidadPersona,
                    'tipo_objeto' => $porTipoObjeto,
                    'elemento' => $porElemento,
                ],
            ];
        });
    }

    public function seriesActividades(Request $request)
    {
        return $this->cachedJson($request, 'seriesActividades', function () use ($request) {
            $group = $this->grouping($request);
            $q = $this->baseActividadesQuery($request);
            $this->applySearchActividades($q, $request);

            $dateExpression = $group === 'month'
                ? "DATE_FORMAT(actividades.fecha, '%Y-%m-01')"
                : 'DATE(actividades.fecha)';

            $rows = $q->selectRaw("{$dateExpression} as x, SUM(COALESCE(actividades.cantidad, 0)) as y")
                ->groupBy('x')
                ->orderBy('x')
                ->get();

            return ['group' => $group, 'series' => $rows];
        });
    }

    public function seriesOperativos(Request $request)
    {
        return $this->cachedJson($request, 'seriesOperativos', function () use ($request) {
            $group = $this->grouping($request);

            $q = $this->baseOperativosQuery($request);
            $this->applySearchOperativos($q, $request);

            if ($group === 'month') {
                $rows = $q->selectRaw("DATE_FORMAT(operativo_dispositivos.fecha, '%Y-%m-01') as x, COUNT(operativo_dispositivos.id) as y")
                    ->groupBy('x')
                    ->orderBy('x')
                    ->get();
            } else {
                $rows = $q->selectRaw("DATE(operativo_dispositivos.fecha) as x, COUNT(operativo_dispositivos.id) as y")
                    ->groupBy('x')
                    ->orderBy('x')
                    ->get();
            }

            return ['group' => $group, 'series' => $rows];
        });
    }

    public function seriesPuestasDisposicion(Request $request)
    {
        return $this->cachedJson($request, 'seriesPuestasDisposicion', function () use ($request) {
            $group = $this->grouping($request);

            $q = $this->basePuestasQuery($request);
            $this->applySearchPuestas($q, $request);

            if ($group === 'month') {
                $rows = $q->selectRaw("DATE_FORMAT(puestas_disposicion.fecha_puesta, '%Y-%m-01') as x, COUNT(puestas_disposicion.id) as y")
                    ->groupBy('x')
                    ->orderBy('x')
                    ->get();
            } else {
                $rows = $q->selectRaw("DATE(puestas_disposicion.fecha_puesta) as x, COUNT(puestas_disposicion.id) as y")
                    ->groupBy('x')
                    ->orderBy('x')
                    ->get();
            }

            return ['group' => $group, 'series' => $rows];
        });
    }

    public function actividades(Request $request)
    {
        return $this->cachedJson($request, 'actividades', function () use ($request) {
            $per = max(1, min(200, (int) $request->query('per', 25)));
            $q = $this->baseActividadesQuery($request);
            $this->applySearchActividades($q, $request);

            return $q
                ->leftJoin('actividad_categorias', 'actividad_categorias.id', '=', 'actividades.actividad_categoria_id')
                ->leftJoin('actividad_subcategorias', 'actividad_subcategorias.id', '=', 'actividades.actividad_subcategoria_id')
                ->leftJoin('destacamentos', 'destacamentos.id', '=', 'actividades.destacamento_id')
                ->select([
                    'actividades.id',
                    'actividades.fecha',
                    'actividades.hora',
                    'actividades.nombre',
                    'actividades.cantidad',
                    'actividades.motivo',
                    'actividades.estado_revision',
                    'actividad_categorias.nombre as categoria',
                    'actividad_subcategorias.nombre as subcategoria',
                    'destacamentos.nombre as destacamento',
                ])
                ->orderByDesc('actividades.fecha')
                ->orderByDesc('actividades.hora')
                ->orderByDesc('actividades.id')
                ->paginate($per)
                ->toArray();
        });
    }

    public function operativos(Request $request)
    {
        return $this->cachedJson($request, 'operativos', function () use ($request) {
            $per = (int) $request->query('per', 25);
            $per = max(1, min(200, $per));

            $q = $this->baseOperativosQuery($request);
            $this->applySearchOperativos($q, $request);

            $q->select(
                'operativo_dispositivos.id',
                'operativo_dispositivos.client_uuid',
                'operativo_dispositivos.operativo_dispositivo_catalogo_id',
                'operativo_dispositivos.tipo_reporte',
                'operativo_dispositivos.asunto',
                'operativo_dispositivos.fecha',
                'operativo_dispositivos.hora',
                'operativo_dispositivos.hora_inicio',
                'operativo_dispositivos.hora_fin',
                'operativo_dispositivos.unidad_org_id',
                'operativo_dispositivos.delegacion_id',
                'operativo_dispositivos.destacamento_id',
                'operativo_dispositivos.lugar',
                'operativo_dispositivos.carretera',
                'operativo_dispositivos.tramo',
                'operativo_dispositivos.kilometro',
                'operativo_dispositivos.descripcion',
                'operativo_dispositivos.narrativa',
                'operativo_dispositivos.acciones_realizadas',
                'operativo_dispositivos.frase_institucional',
                'operativo_dispositivos.cantidad',
                'operativo_dispositivos.vehiculos_inspeccionados',
                'operativo_dispositivos.personas_inspeccionadas',
                'operativo_dispositivos.vehiculos_impactados',
                'operativo_dispositivos.personas_impactadas',
                'operativo_dispositivos.estado_fuerza_participante',
                'operativo_dispositivos.kilometros_recorridos',
                'operativo_dispositivos.crps_participantes',
                'operativo_dispositivos.observaciones'
            )
            ->selectRaw('1 as total_operativos')
            ->selectRaw('COALESCE(operativo_dispositivos.cantidad, 0) as dispositivos_realizados')
            ->orderByDesc('operativo_dispositivos.fecha')
            ->orderByDesc('operativo_dispositivos.hora');

            return $q->paginate($per)->toArray();
        });
    }

    public function puestasDisposicion(Request $request)
    {
        return $this->cachedJson($request, 'puestasDisposicion', function () use ($request) {
            $per = (int) $request->query('per', 25);
            $per = max(1, min(200, $per));

            $q = $this->basePuestasQuery($request);
            $this->applySearchPuestas($q, $request);

            $q->leftJoin('puestas_disposicion_personas', 'puestas_disposicion_personas.puesta_disposicion_id', '=', 'puestas_disposicion.id')
                ->leftJoin('puestas_disposicion_vehiculos', 'puestas_disposicion_vehiculos.puesta_disposicion_id', '=', 'puestas_disposicion.id')
                ->leftJoin('puestas_disposicion_objetos', 'puestas_disposicion_objetos.puesta_disposicion_id', '=', 'puestas_disposicion.id')
                ->select([
                    'puestas_disposicion.id',
                    'puestas_disposicion.numero_puesta',
                    'puestas_disposicion.anio',
                    'puestas_disposicion.tipo_puesta',
                    'puestas_disposicion.motivo',
                    'puestas_disposicion.estatus',
                    'puestas_disposicion.nombre_policia',
                    'puestas_disposicion.nombre_mp',
                    'puestas_disposicion.autoridad_receptora',
                    'puestas_disposicion.area',
                    'puestas_disposicion.carpeta_investigacion',
                    'puestas_disposicion.oficio',
                    'puestas_disposicion.fecha_puesta',
                    'puestas_disposicion.hora_puesta',
                    'puestas_disposicion.lugar_puesta',
                    'puestas_disposicion.unidad_id',
                    'puestas_disposicion.delegacion_id',
                    'puestas_disposicion.destacamento_id',
                ])
                ->selectRaw('COUNT(DISTINCT puestas_disposicion_personas.id) as total_personas')
                ->selectRaw('COUNT(DISTINCT puestas_disposicion_vehiculos.id) as total_vehiculos')
                ->selectRaw('COUNT(DISTINCT puestas_disposicion_objetos.id) as total_objetos')
                ->groupBy(
                    'puestas_disposicion.id',
                    'puestas_disposicion.numero_puesta',
                    'puestas_disposicion.anio',
                    'puestas_disposicion.tipo_puesta',
                    'puestas_disposicion.motivo',
                    'puestas_disposicion.estatus',
                    'puestas_disposicion.nombre_policia',
                    'puestas_disposicion.nombre_mp',
                    'puestas_disposicion.autoridad_receptora',
                    'puestas_disposicion.area',
                    'puestas_disposicion.carpeta_investigacion',
                    'puestas_disposicion.oficio',
                    'puestas_disposicion.fecha_puesta',
                    'puestas_disposicion.hora_puesta',
                    'puestas_disposicion.lugar_puesta',
                    'puestas_disposicion.unidad_id',
                    'puestas_disposicion.delegacion_id',
                    'puestas_disposicion.destacamento_id'
                )
                ->orderByDesc('puestas_disposicion.fecha_puesta')
                ->orderByDesc('puestas_disposicion.numero_puesta');

            return $q->paginate($per)->toArray();
        });
    }

    public function exportActividades(Request $request)
    {
        $q = $this->baseActividadesQuery($request);
        $this->applySearchActividades($q, $request);
        $q->leftJoin('actividad_categorias', 'actividad_categorias.id', '=', 'actividades.actividad_categoria_id')
            ->leftJoin('actividad_subcategorias', 'actividad_subcategorias.id', '=', 'actividades.actividad_subcategoria_id')
            ->leftJoin('destacamentos', 'destacamentos.id', '=', 'actividades.destacamento_id')
            ->select([
                'actividades.id', 'actividades.fecha', 'actividades.hora', 'actividades.nombre',
                'actividad_categorias.nombre as categoria', 'actividad_subcategorias.nombre as subcategoria',
                'destacamentos.nombre as destacamento', 'actividades.cantidad', 'actividades.motivo',
                'actividades.estado_revision', 'actividades.fuente_importacion',
            ])
            ->orderBy('actividades.fecha')
            ->orderBy('actividades.id');

        $filename = 'actividades_carreteras_' . now()->format('Ymd_His') . '.csv';

        return new StreamedResponse(function () use ($q) {
            $out = fopen('php://output', 'w');
            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, ['id', 'fecha', 'hora', 'nombre', 'categoria', 'subcategoria', 'destacamento', 'cantidad', 'motivo', 'estado_revision', 'fuente_importacion']);
            $q->chunk(1000, function ($rows) use ($out) {
                foreach ($rows as $row) {
                    fputcsv($out, (array) $row);
                }
            });
            fclose($out);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ]);
    }

    public function exportOperativos(Request $request)
    {
        $q = $this->baseOperativosQuery($request);
        $this->applySearchOperativos($q, $request);

        $q->select(
            'operativo_dispositivos.id',
            'operativo_dispositivos.client_uuid',
            'operativo_dispositivos.tipo_reporte',
            'operativo_dispositivos.asunto',
            'operativo_dispositivos.fecha',
            'operativo_dispositivos.hora',
            'operativo_dispositivos.unidad_org_id',
            'operativo_dispositivos.delegacion_id',
            'operativo_dispositivos.destacamento_id',
            'operativo_dispositivos.descripcion',
            'operativo_dispositivos.lugar',
            'operativo_dispositivos.carretera',
            'operativo_dispositivos.tramo',
            'operativo_dispositivos.kilometro',
            'operativo_dispositivos.vehiculos_inspeccionados',
            'operativo_dispositivos.personas_inspeccionadas',
            'operativo_dispositivos.vehiculos_impactados',
            'operativo_dispositivos.personas_impactadas',
            'operativo_dispositivos.estado_fuerza_participante',
            'operativo_dispositivos.kilometros_recorridos',
            'operativo_dispositivos.crps_participantes'
        )
        ->selectRaw('1 as total_operativos')
        ->selectRaw('COALESCE(operativo_dispositivos.cantidad, 0) as dispositivos_realizados')
        ->orderByDesc('operativo_dispositivos.fecha')
        ->orderByDesc('operativo_dispositivos.hora');

        $filename = 'dispositivos_carreteras_' . now()->format('Ymd_His') . '.csv';

        return new StreamedResponse(function () use ($q) {
            $out = fopen('php://output', 'w');

            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, [
                'id',
                'client_uuid',
                'tipo_reporte',
                'asunto',
                'fecha',
                'hora',
                'unidad_org_id',
                'delegacion_id',
                'destacamento_id',
                'descripcion',
                'lugar',
                'carretera',
                'tramo',
                'kilometro',
                'total_operativos',
                'dispositivos_realizados',
                'vehiculos_inspeccionados',
                'personas_inspeccionadas',
                'vehiculos_impactados',
                'personas_impactadas',
                'estado_fuerza_participante',
                'kilometros_recorridos',
                'crps_participantes',
            ]);

            $q->chunk(1000, function ($rows) use ($out) {
                foreach ($rows as $r) {
                    fputcsv($out, [
                        $r->id,
                        $r->client_uuid,
                        $r->tipo_reporte,
                        $r->asunto,
                        $r->fecha,
                        $r->hora,
                        $r->unidad_org_id,
                        $r->delegacion_id,
                        $r->destacamento_id,
                        $r->descripcion,
                        $r->lugar,
                        $r->carretera,
                        $r->tramo,
                        $r->kilometro,
                        $r->total_operativos,
                        $r->dispositivos_realizados,
                        $r->vehiculos_inspeccionados,
                        $r->personas_inspeccionadas,
                        $r->vehiculos_impactados,
                        $r->personas_impactadas,
                        $r->estado_fuerza_participante,
                        $r->kilometros_recorridos,
                        $r->crps_participantes,
                    ]);
                }
            });

            fclose($out);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ]);
    }

    public function exportPuestasDisposicion(Request $request)
    {
        $q = $this->basePuestasQuery($request);
        $this->applySearchPuestas($q, $request);

        $q->leftJoin('puestas_disposicion_personas', 'puestas_disposicion_personas.puesta_disposicion_id', '=', 'puestas_disposicion.id')
            ->leftJoin('puestas_disposicion_vehiculos', 'puestas_disposicion_vehiculos.puesta_disposicion_id', '=', 'puestas_disposicion.id')
            ->leftJoin('puestas_disposicion_objetos', 'puestas_disposicion_objetos.puesta_disposicion_id', '=', 'puestas_disposicion.id')
            ->select([
                'puestas_disposicion.id',
                'puestas_disposicion.numero_puesta',
                'puestas_disposicion.anio',
                'puestas_disposicion.tipo_puesta',
                'puestas_disposicion.motivo',
                'puestas_disposicion.estatus',
                'puestas_disposicion.nombre_policia',
                'puestas_disposicion.nombre_mp',
                'puestas_disposicion.autoridad_receptora',
                'puestas_disposicion.area',
                'puestas_disposicion.carpeta_investigacion',
                'puestas_disposicion.oficio',
                'puestas_disposicion.fecha_puesta',
                'puestas_disposicion.hora_puesta',
                'puestas_disposicion.lugar_puesta',
                'puestas_disposicion.unidad_id',
                'puestas_disposicion.delegacion_id',
                'puestas_disposicion.destacamento_id',
                'puestas_disposicion.fuente_importacion',
                'puestas_disposicion.secuencia_origen',
                'puestas_disposicion.folio_origen',
                'puestas_disposicion.numero_origen',
                'puestas_disposicion.descripcion_origen',
                'puestas_disposicion.personal_participante',
                'puestas_disposicion.detenidos_descripcion',
                'puestas_disposicion.rnd',
                'puestas_disposicion.numero_faltas_administrativas',
                'puestas_disposicion.numero_detenidos',
                'puestas_disposicion.numero_aseguramientos',
                'puestas_disposicion.numero_menores',
                'puestas_disposicion.sexo_resumen',
            ])
            ->selectRaw('COUNT(DISTINCT puestas_disposicion_personas.id) as total_personas')
            ->selectRaw('COUNT(DISTINCT puestas_disposicion_vehiculos.id) as total_vehiculos')
            ->selectRaw('COUNT(DISTINCT puestas_disposicion_objetos.id) as total_objetos')
            ->groupBy(
                'puestas_disposicion.id',
                'puestas_disposicion.numero_puesta',
                'puestas_disposicion.anio',
                'puestas_disposicion.tipo_puesta',
                'puestas_disposicion.motivo',
                'puestas_disposicion.estatus',
                'puestas_disposicion.nombre_policia',
                'puestas_disposicion.nombre_mp',
                'puestas_disposicion.autoridad_receptora',
                'puestas_disposicion.area',
                'puestas_disposicion.carpeta_investigacion',
                'puestas_disposicion.oficio',
                'puestas_disposicion.fecha_puesta',
                'puestas_disposicion.hora_puesta',
                'puestas_disposicion.lugar_puesta',
                'puestas_disposicion.unidad_id',
                'puestas_disposicion.delegacion_id',
                'puestas_disposicion.destacamento_id',
                'puestas_disposicion.fuente_importacion',
                'puestas_disposicion.secuencia_origen',
                'puestas_disposicion.folio_origen',
                'puestas_disposicion.numero_origen',
                'puestas_disposicion.descripcion_origen',
                'puestas_disposicion.personal_participante',
                'puestas_disposicion.detenidos_descripcion',
                'puestas_disposicion.rnd',
                'puestas_disposicion.numero_faltas_administrativas',
                'puestas_disposicion.numero_detenidos',
                'puestas_disposicion.numero_aseguramientos',
                'puestas_disposicion.numero_menores',
                'puestas_disposicion.sexo_resumen'
            )
            ->orderByDesc('puestas_disposicion.fecha_puesta')
            ->orderByDesc('puestas_disposicion.numero_puesta');

        $filename = 'puestas_disposicion_carreteras_' . now()->format('Ymd_His') . '.csv';

        return new StreamedResponse(function () use ($q) {
            $out = fopen('php://output', 'w');

            fprintf($out, chr(0xEF) . chr(0xBB) . chr(0xBF));
            fputcsv($out, [
                'id',
                'numero_puesta',
                'anio',
                'tipo_puesta',
                'motivo',
                'estatus',
                'nombre_policia',
                'nombre_mp',
                'autoridad_receptora',
                'area',
                'carpeta_investigacion',
                'oficio',
                'fecha_puesta',
                'hora_puesta',
                'lugar_puesta',
                'unidad_id',
                'delegacion_id',
                'destacamento_id',
                'total_personas',
                'total_vehiculos',
                'total_objetos',
                'fuente_importacion',
                'secuencia_origen',
                'folio_origen',
                'numero_origen',
                'descripcion_origen',
                'personal_participante',
                'detenidos_descripcion',
                'rnd',
                'numero_faltas_administrativas',
                'numero_detenidos',
                'numero_aseguramientos',
                'numero_menores',
                'sexo_resumen',
            ]);

            $q->chunk(1000, function ($rows) use ($out) {
                foreach ($rows as $r) {
                    fputcsv($out, [
                        $r->id,
                        $r->numero_puesta,
                        $r->anio,
                        $r->tipo_puesta,
                        $r->motivo,
                        $r->estatus,
                        $r->nombre_policia,
                        $r->nombre_mp,
                        $r->autoridad_receptora,
                        $r->area,
                        $r->carpeta_investigacion,
                        $r->oficio,
                        $r->fecha_puesta,
                        $r->hora_puesta,
                        $r->lugar_puesta,
                        $r->unidad_id,
                        $r->delegacion_id,
                        $r->destacamento_id,
                        $r->total_personas,
                        $r->total_vehiculos,
                        $r->total_objetos,
                        $r->fuente_importacion,
                        $r->secuencia_origen,
                        $r->folio_origen,
                        $r->numero_origen,
                        $r->descripcion_origen,
                        $r->personal_participante,
                        $r->detenidos_descripcion,
                        $r->rnd,
                        $r->numero_faltas_administrativas,
                        $r->numero_detenidos,
                        $r->numero_aseguramientos,
                        $r->numero_menores,
                        $r->sexo_resumen,
                    ]);
                }
            });

            fclose($out);
        }, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"$filename\"",
        ]);
    }

    private function baseOperativosQuery(Request $request)
    {
        $q = DB::table('operativo_dispositivos')
            ->whereNotNull('operativo_dispositivos.id')
            ->where('operativo_dispositivos.estado_revision', 'aprobado');

        $this->applyOperativosDateFilter($q, $request);
        $this->applyOperativosVisibilityScope($q, $request, $request->user());

        if ($request->filled('operativo_catalogo_id')) {
            $catalogoId = (int) $request->query('operativo_catalogo_id');
            $q->where('operativo_dispositivos.operativo_dispositivo_catalogo_id', $catalogoId);
        }

        if ($request->filled('destacamento_id')) {
            $q->where('operativo_dispositivos.destacamento_id', (int) $request->query('destacamento_id'));
        }

        if ($request->filled('delegacion_id')) {
            $q->where('operativo_dispositivos.delegacion_id', (int) $request->query('delegacion_id'));
        }

        $this->applyTimeFilter($q, $request, 'operativo_dispositivos.hora');

        return $q;
    }

    private function basePuestasQuery(Request $request)
    {
        $q = DB::table('puestas_disposicion');

        $this->applyPuestasDateFilter($q, $request);
        $this->applyPuestasVisibilityScope($q, $request, $request->user());

        if ($request->filled('motivo')) {
            $q->where('puestas_disposicion.motivo', strtoupper(trim((string) $request->query('motivo'))));
        }

        if ($request->filled('tipo_puesta')) {
            $q->where('puestas_disposicion.tipo_puesta', strtoupper(trim((string) $request->query('tipo_puesta'))));
        }

        if ($request->filled('elemento')) {
            $elemento = strtoupper(trim((string) $request->query('elemento')));
            $q->whereRaw('UPPER(TRIM(puestas_disposicion.nombre_policia)) = ?', [$elemento]);
        }

        $this->applyPuestasDetachmentFilter($q, $request);
        $this->applyPuestasAnalyticalFilters($q, $request, true);

        return $q;
    }

    private function baseActividadesQuery(Request $request)
    {
        $q = DB::table('actividades');

        $unidadId = $this->filterUnitId($request);
        if ($unidadId !== null) {
            $q->where('actividades.unidad_org_id', $unidadId);
        }

        $desde = trim((string) $request->query('desde', ''));
        $hasta = trim((string) $request->query('hasta', ''));
        if ($desde !== '') {
            $q->whereDate('actividades.fecha', '>=', $desde);
        }
        if ($hasta !== '') {
            $q->whereDate('actividades.fecha', '<=', $hasta);
        }

        foreach ([
            'actividad_categoria_id' => 'actividades.actividad_categoria_id',
            'actividad_subcategoria_id' => 'actividades.actividad_subcategoria_id',
            'delegacion_id' => 'actividades.delegacion_id',
            'destacamento_id' => 'actividades.destacamento_id',
            'estado_revision' => 'actividades.estado_revision',
            'municipio' => 'actividades.municipio',
        ] as $parameter => $column) {
            $value = trim((string) $request->query($parameter, ''));
            if ($value !== '') {
                $q->where($column, $value);
            }
        }

        $this->applyTimeFilter($q, $request, 'actividades.hora');
        $this->applyActivityAgeFilter($q, $request);

        $articulo = trim((string) $request->query('articulo', ''));
        if ($articulo !== '') {
            $this->applyArticleFilter($q, $articulo, 'actividades.infracciones_actividad');
        }

        return $q;
    }

    private function basePuestasPersonasQuery(Request $request)
    {
        $q = DB::table('puestas_disposicion_personas')
            ->join('puestas_disposicion', 'puestas_disposicion.id', '=', 'puestas_disposicion_personas.puesta_disposicion_id');

        $this->applyPuestasDateFilter($q, $request);
        $this->applyPuestasVisibilityScope($q, $request, $request->user());

        if ($request->filled('motivo')) {
            $q->where('puestas_disposicion.motivo', strtoupper(trim((string) $request->query('motivo'))));
        }

        if ($request->filled('tipo_puesta')) {
            $q->where('puestas_disposicion.tipo_puesta', strtoupper(trim((string) $request->query('tipo_puesta'))));
        }

        $this->applyPuestasDetachmentFilter($q, $request);
        $this->applyPuestasAnalyticalFilters($q, $request, false);
        $this->applyAgeRange($q, $request, 'puestas_disposicion_personas');

        return $q;
    }

    private function basePuestasVehiculosQuery(Request $request)
    {
        $q = DB::table('puestas_disposicion_vehiculos')
            ->join('puestas_disposicion', 'puestas_disposicion.id', '=', 'puestas_disposicion_vehiculos.puesta_disposicion_id');

        $this->applyPuestasDateFilter($q, $request);
        $this->applyPuestasVisibilityScope($q, $request, $request->user());

        if ($request->filled('motivo')) {
            $q->where('puestas_disposicion.motivo', strtoupper(trim((string) $request->query('motivo'))));
        }

        if ($request->filled('tipo_puesta')) {
            $q->where('puestas_disposicion.tipo_puesta', strtoupper(trim((string) $request->query('tipo_puesta'))));
        }

        $this->applyPuestasDetachmentFilter($q, $request);
        $this->applyPuestasAnalyticalFilters($q, $request, true);

        return $q;
    }

    private function basePuestasObjetosQuery(Request $request)
    {
        $q = DB::table('puestas_disposicion_objetos')
            ->join('puestas_disposicion', 'puestas_disposicion.id', '=', 'puestas_disposicion_objetos.puesta_disposicion_id');

        $this->applyPuestasDateFilter($q, $request);
        $this->applyPuestasVisibilityScope($q, $request, $request->user());

        if ($request->filled('motivo')) {
            $q->where('puestas_disposicion.motivo', strtoupper(trim((string) $request->query('motivo'))));
        }

        if ($request->filled('tipo_puesta')) {
            $q->where('puestas_disposicion.tipo_puesta', strtoupper(trim((string) $request->query('tipo_puesta'))));
        }

        $this->applyPuestasDetachmentFilter($q, $request);
        $this->applyPuestasAnalyticalFilters($q, $request, true);

        return $q;
    }

    private function applyPuestasDetachmentFilter($query, Request $request): void
    {
        if ($request->filled('destacamento_id')) {
            $query->where('puestas_disposicion.destacamento_id', (int) $request->query('destacamento_id'));
        }
    }

    private function applyPuestasAnalyticalFilters($query, Request $request, bool $filterByRelatedAge): void
    {
        if ($request->filled('delegacion_id')) {
            $query->where('puestas_disposicion.delegacion_id', (int) $request->query('delegacion_id'));
        }

        $activityFilters = array_filter([
            'actividad_categoria_id' => trim((string) $request->query('actividad_categoria_id', '')),
            'actividad_subcategoria_id' => trim((string) $request->query('actividad_subcategoria_id', '')),
            'municipio' => trim((string) $request->query('municipio', '')),
        ], fn ($value) => $value !== '');

        if ($activityFilters !== []) {
            if ($this->hasColumn('puestas_disposicion', 'actividad_id')) {
                $query->whereExists(function ($actividad) use ($activityFilters) {
                    $actividad->selectRaw('1')
                        ->from('actividades as actividad_puesta')
                        ->whereColumn('actividad_puesta.id', 'puestas_disposicion.actividad_id');

                    foreach ($activityFilters as $field => $value) {
                        $actividad->where('actividad_puesta.' . $field, $value);
                    }
                });
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        $articulo = trim((string) $request->query('articulo', ''));
        if ($articulo !== '') {
            if ($this->hasColumn('puestas_disposicion', 'actividad_id')) {
                $query->whereExists(function ($actividad) use ($articulo) {
                    $actividad->selectRaw('1')
                        ->from('actividades as actividad_puesta_articulo')
                        ->whereColumn('actividad_puesta_articulo.id', 'puestas_disposicion.actividad_id');
                    $this->applyArticleFilter($actividad, $articulo, 'actividad_puesta_articulo.infracciones_actividad');
                });
            } else {
                $query->whereRaw('1 = 0');
            }
        }

        if ($filterByRelatedAge && $this->hasAgeFilter($request)) {
            if ($this->hasTable('puestas_disposicion_personas')) {
                $query->whereExists(function ($personas) use ($request) {
                    $personas->selectRaw('1')
                        ->from('puestas_disposicion_personas as persona_edad_puesta')
                        ->whereColumn('persona_edad_puesta.puesta_disposicion_id', 'puestas_disposicion.id');
                    $this->applyAgeRange($personas, $request, 'persona_edad_puesta');
                });
            } else {
                $query->whereRaw('1 = 0');
            }
        }
    }

    private function applyActivityAgeFilter($query, Request $request): void
    {
        if (!$this->hasAgeFilter($request)) {
            return;
        }

        if (!$this->hasTable('actividad_personas')) {
            $query->whereRaw('1 = 0');
            return;
        }

        $query->whereExists(function ($personas) use ($request) {
            $personas->selectRaw('1')
                ->from('actividad_personas as persona_edad_actividad')
                ->whereColumn('persona_edad_actividad.actividad_id', 'actividades.id');
            $this->applyAgeRange($personas, $request, 'persona_edad_actividad');
        });
    }

    private function hasAgeFilter(Request $request): bool
    {
        return trim((string) $request->query('edad_min', '')) !== ''
            || trim((string) $request->query('edad_max', '')) !== '';
    }

    private function applyAgeRange($query, Request $request, string $alias): void
    {
        $min = trim((string) $request->query('edad_min', ''));
        $max = trim((string) $request->query('edad_max', ''));

        if ($min !== '' && is_numeric($min)) {
            $query->where($alias . '.edad', '>=', max(0, (int) $min));
        }
        if ($max !== '' && is_numeric($max)) {
            $query->where($alias . '.edad', '<=', min(130, (int) $max));
        }
    }

    private function applyArticleFilter($query, string $articulo, string $jsonColumn): void
    {
        if (!$this->hasTable('licencia_punto_infracciones')) {
            $query->whereRaw('1 = 0');
            return;
        }

        $ids = DB::table('licencia_punto_infracciones')
            ->where('articulo', $articulo)
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->all();

        if ($ids === []) {
            $query->whereRaw('1 = 0');
            return;
        }

        $query->where(function ($articles) use ($ids, $articulo, $jsonColumn) {
            foreach ($ids as $id) {
                $articles->orWhereRaw("JSON_CONTAINS({$jsonColumn}, ?)", [json_encode(['id' => $id])]);
            }
            $articles->orWhereRaw("JSON_SEARCH({$jsonColumn}, 'one', ?, NULL, '$[*].articulo') IS NOT NULL", [$articulo]);
        });
    }

    private function applyTimeFilter($query, Request $request, string $column): void
    {
        $desde = $this->normalizeHour($request->query('hora_desde', ''));
        $hasta = $this->normalizeHour($request->query('hora_hasta', ''));

        if ($desde !== null) {
            $query->whereTime($column, '>=', $desde);
        }
        if ($hasta !== null) {
            $query->whereTime($column, '<=', $hasta);
        }
    }

    private function normalizeHour($value): ?string
    {
        $value = trim((string) $value);
        if (preg_match('/^\d{2}:\d{2}$/', $value)) {
            return $value . ':00';
        }
        if (preg_match('/^\d{2}:\d{2}:\d{2}$/', $value)) {
            return $value;
        }
        return null;
    }

    private function applyOperativosDateFilter($q, Request $request): void
    {
        $desde = trim((string) $request->query('desde', ''));
        $hasta = trim((string) $request->query('hasta', ''));

        if ($desde !== '' && $hasta !== '') {
            $q->whereBetween('operativo_dispositivos.fecha', [$desde, $hasta]);
        } elseif ($desde !== '') {
            $q->whereDate('operativo_dispositivos.fecha', '>=', $desde);
        } elseif ($hasta !== '') {
            $q->whereDate('operativo_dispositivos.fecha', '<=', $hasta);
        }
    }

    private function applyPuestasDateFilter($q, Request $request): void
    {
        $desde = trim((string) $request->query('desde', ''));
        $hasta = trim((string) $request->query('hasta', ''));

        if ($desde !== '' && $hasta !== '') {
            $q->whereBetween('puestas_disposicion.fecha_puesta', [$desde, $hasta]);
        } elseif ($desde !== '') {
            $q->whereDate('puestas_disposicion.fecha_puesta', '>=', $desde);
        } elseif ($hasta !== '') {
            $q->whereDate('puestas_disposicion.fecha_puesta', '<=', $hasta);
        }

        $this->applyTimeFilter($q, $request, 'puestas_disposicion.hora_puesta');
    }

    private function applySearchOperativos($q, Request $request): void
    {
        $search = trim((string) $request->query('q', ''));
        if ($search === '') {
            return;
        }

        $q->where(function ($qq) use ($search) {
            $qq->where('operativo_dispositivos.lugar', 'like', "%$search%")
                ->orWhere('operativo_dispositivos.carretera', 'like', "%$search%")
                ->orWhere('operativo_dispositivos.tramo', 'like', "%$search%")
                ->orWhere('operativo_dispositivos.tipo_reporte', 'like', "%$search%")
                ->orWhere('operativo_dispositivos.asunto', 'like', "%$search%")
                ->orWhere('operativo_dispositivos.descripcion', 'like', "%$search%")
                ->orWhere('operativo_dispositivos.narrativa', 'like', "%$search%")
                ->orWhere('operativo_dispositivos.acciones_realizadas', 'like', "%$search%")
                ->orWhere('operativo_dispositivos.observaciones', 'like', "%$search%")
                ->orWhere('operativo_dispositivos.crps_participantes', 'like', "%$search%");
        });
    }

    private function applySearchPuestas($q, Request $request): void
    {
        $search = trim((string) $request->query('q', ''));
        if ($search === '') {
            return;
        }

        $q->where(function ($qq) use ($search) {
            $qq->where('puestas_disposicion.numero_puesta', 'like', "%$search%")
                ->orWhere('puestas_disposicion.tipo_puesta', 'like', "%$search%")
                ->orWhere('puestas_disposicion.motivo', 'like', "%$search%")
                ->orWhere('puestas_disposicion.nombre_policia', 'like', "%$search%")
                ->orWhere('puestas_disposicion.nombre_mp', 'like', "%$search%")
                ->orWhere('puestas_disposicion.autoridad_receptora', 'like', "%$search%")
                ->orWhere('puestas_disposicion.carpeta_investigacion', 'like', "%$search%")
                ->orWhere('puestas_disposicion.oficio', 'like', "%$search%")
                ->orWhere('puestas_disposicion.lugar_puesta', 'like', "%$search%")
                ->orWhere('puestas_disposicion.folio_origen', 'like', "%$search%")
                ->orWhere('puestas_disposicion.numero_origen', 'like', "%$search%")
                ->orWhere('puestas_disposicion.descripcion_origen', 'like', "%$search%")
                ->orWhere('puestas_disposicion.personal_participante', 'like', "%$search%")
                ->orWhere('puestas_disposicion.detenidos_descripcion', 'like', "%$search%")
                ->orWhere('puestas_disposicion.rnd', 'like', "%$search%");
        });
    }

    private function applySearchPuestasPersonas($q, Request $request): void
    {
        $search = trim((string) $request->query('q', ''));
        if ($search === '') {
            return;
        }

        $q->where(function ($qq) use ($search) {
            $qq->where('puestas_disposicion.numero_puesta', 'like', "%$search%")
                ->orWhere('puestas_disposicion.motivo', 'like', "%$search%")
                ->orWhere('puestas_disposicion.tipo_puesta', 'like', "%$search%")
                ->orWhere('puestas_disposicion_personas.nombre_completo', 'like', "%$search%")
                ->orWhere('puestas_disposicion_personas.alias', 'like', "%$search%")
                ->orWhere('puestas_disposicion_personas.calidad', 'like', "%$search%")
                ->orWhere('puestas_disposicion_personas.delito_o_motivo', 'like', "%$search%");
        });
    }

    private function applySearchPuestasVehiculos($q, Request $request): void
    {
        $search = trim((string) $request->query('q', ''));
        if ($search === '') {
            return;
        }

        $q->where(function ($qq) use ($search) {
            $qq->where('puestas_disposicion.numero_puesta', 'like', "%$search%")
                ->orWhere('puestas_disposicion.motivo', 'like', "%$search%")
                ->orWhere('puestas_disposicion.tipo_puesta', 'like', "%$search%")
                ->orWhere('puestas_disposicion_vehiculos.tipo', 'like', "%$search%")
                ->orWhere('puestas_disposicion_vehiculos.marca', 'like', "%$search%")
                ->orWhere('puestas_disposicion_vehiculos.submarca', 'like', "%$search%")
                ->orWhere('puestas_disposicion_vehiculos.placas', 'like', "%$search%")
                ->orWhere('puestas_disposicion_vehiculos.serie', 'like', "%$search%")
                ->orWhere('puestas_disposicion_vehiculos.calidad', 'like', "%$search%");
        });
    }

    private function applySearchPuestasObjetos($q, Request $request): void
    {
        $search = trim((string) $request->query('q', ''));
        if ($search === '') {
            return;
        }

        $q->where(function ($qq) use ($search) {
            $qq->where('puestas_disposicion.numero_puesta', 'like', "%$search%")
                ->orWhere('puestas_disposicion.motivo', 'like', "%$search%")
                ->orWhere('puestas_disposicion.tipo_puesta', 'like', "%$search%")
                ->orWhere('puestas_disposicion_objetos.tipo_objeto', 'like', "%$search%")
                ->orWhere('puestas_disposicion_objetos.descripcion', 'like', "%$search%")
                ->orWhere('puestas_disposicion_objetos.cadena_custodia', 'like', "%$search%");
        });
    }

    private function applySearchActividades($q, Request $request): void
    {
        $search = trim((string) $request->query('q', ''));
        if ($search === '') {
            return;
        }

        $q->where(function ($qq) use ($search) {
            $qq->where('actividades.nombre', 'like', "%{$search}%")
                ->orWhere('actividades.motivo', 'like', "%{$search}%")
                ->orWhere('actividades.lugar', 'like', "%{$search}%")
                ->orWhere('actividades.municipio', 'like', "%{$search}%")
                ->orWhere('actividades.carretera', 'like', "%{$search}%")
                ->orWhere('actividades.tramo', 'like', "%{$search}%")
                ->orWhere('actividades.observaciones', 'like', "%{$search}%");
        });
    }

    private function applyDefaultReportDates(Request $request): void
    {
        if (!$request->query->has('desde') && !$request->query->has('hasta')) {
            $request->query->set('desde', now()->startOfYear()->toDateString());
            $request->query->set('hasta', now()->toDateString());
        }
    }

    private function reportFilters(Request $request): array
    {
        return [
            'desde' => trim((string) $request->query('desde', '')),
            'hasta' => trim((string) $request->query('hasta', '')),
            'destacamento_id' => (int) $request->query('destacamento_id', 0),
            'q' => trim((string) $request->query('q', '')),
        ];
    }

    private function applyReportDetachmentFilter($query, Request $request): void
    {
        $detachmentId = (int) $request->query('destacamento_id', 0);
        if ($detachmentId > 0) {
            $query->where('puestas_disposicion.destacamento_id', $detachmentId);
        }
    }

    private function applyCarreterasUnitFilter($query): void
    {
        $query->where('puestas_disposicion.unidad_id', $this->carreterasUnitId());
    }

    private function carreterasUnitId(): int
    {
        $unitId = (int) Unidad::query()->where('slug', 'carreteras')->value('id');
        if ($unitId <= 0) {
            throw new \RuntimeException('No existe la unidad Carreteras.');
        }

        return $unitId;
    }

    private function reportDetachments(Request $request)
    {
        $unitId = (int) Unidad::query()->where('slug', 'carreteras')->value('id');
        $query = DB::table('destacamentos')
            ->where('unidad_id', $unitId)
            ->where('activo', true)
            ->orderBy('nombre');

        $user = $request->user();
        if ($user && !$user->hasRole('Superadmin') && !is_null($user->destacamento_id)) {
            $query->where('id', $user->destacamento_id);
        }

        return $query->get(['id', 'nombre']);
    }

    private function splitElementNames(?string $value): array
    {
        $value = trim((string) $value);
        if ($value === '') return [];

        return collect(preg_split('/\s*(?:,|;|\r?\n|\s+Y\s+)\s*/iu', $value) ?: [])
            ->map(fn ($name) => trim((string) preg_replace('/\s+/', ' ', $name)))
            ->filter(function ($name) {
                if ($name === '') return false;
                $normalized = $this->normalizePersonName($name);
                return !in_array($normalized, ['SIN PARTICIPACION', 'SIN PERSONAL', 'NINGUNO', 'NINGUNA', 'NO APLICA', 'NA'], true);
            })
            ->unique(fn ($name) => $this->personKey($name))
            ->values()
            ->all();
    }

    private function personKey(?string $name): string
    {
        $tokens = array_values(array_filter(explode(' ', $this->normalizePersonName($name))));
        sort($tokens);
        return implode(' ', $tokens);
    }

    private function normalizePersonName(?string $name): string
    {
        return trim((string) preg_replace('/\s+/', ' ', preg_replace('/[^A-Z0-9]+/', ' ', Str::upper(Str::ascii((string) $name)))));
    }

    private function addElementParticipation(array &$people, $puesta, string $name, string $role): void
    {
        $personKey = $this->personKey($name);
        if ($personKey === '') return;

        $detachmentId = (int) ($puesta->destacamento_id ?? 0);
        $key = $detachmentId . '|' . $personKey;
        if (!isset($people[$key])) {
            $people[$key] = [
                'nombre' => Str::upper(trim((string) preg_replace('/\s+/', ' ', $name))),
                'destacamento_id' => $detachmentId,
                'destacamento' => $puesta->destacamento,
                'primer_ids' => [],
                'participacion_ids' => [],
                'puesta_ids' => [],
                'motivos' => [],
            ];
        }

        $id = (int) $puesta->id;
        $people[$key]['puesta_ids'][$id] = true;
        if ($role === 'primer_respondiente') {
            $people[$key]['primer_ids'][$id] = true;
        } else {
            $people[$key]['participacion_ids'][$id] = true;
        }

        $reason = trim((string) ($puesta->motivo ?: 'SIN MOTIVO ESPECIFICADO'));
        $people[$key]['motivos'][$reason] = ($people[$key]['motivos'][$reason] ?? 0) + 1;
    }

    private function personalIdsPorNombres(array $nombres, array $indices): array
    {
        $ids = [];
        foreach ($nombres as $nombre) {
            $coincidencias = $indices[$this->personKey($nombre)] ?? [];
            // Si dos expedientes comparten exactamente el mismo nombre no se atribuye
            // automáticamente la actuación para evitar falsos positivos.
            if (count($coincidencias) === 1) {
                $ids[] = $coincidencias[0];
            }
        }

        return array_values(array_unique($ids));
    }

    private function calificarRendimientoCarreteras($filas, int $minimoPuestas, int $minimoDias)
    {
        foreach ($filas as $fila) {
            $fila->muestra_suficiente = $fila->total >= $minimoPuestas && $fila->dias_activos >= $minimoDias;
        }

        $grupos = $filas->groupBy(fn ($fila) => (string) $fila->destacamento_id);

        return $filas->map(function ($fila) use ($grupos) {
            $fila->calificacion = null;
            $fila->nivel_calificacion = 'Sin muestra';
            $fila->score_principal = null;
            $fila->score_participacion = null;
            $fila->score_constancia = null;
            $fila->score_amplitud = null;
            $fila->pares_comparables = 0;
            $fila->motivo_sin_calificacion = 'Muestra insuficiente';

            if (!$fila->muestra_suficiente) {
                return $fila;
            }

            $pares = $grupos->get((string) $fila->destacamento_id, collect())
                ->where('muestra_suficiente', true);
            $fila->pares_comparables = $pares->count();
            if ($fila->pares_comparables < 3) {
                $fila->nivel_calificacion = 'Sin pares';
                $fila->motivo_sin_calificacion = 'Menos de 3 compañeros comparables';
                return $fila;
            }

            $fila->score_principal = $this->indiceRendimientoCarreteras($fila->ritmo_principal, (float) $pares->median('ritmo_principal'));
            $fila->score_participacion = $this->indiceRendimientoCarreteras($fila->promedio_dia, (float) $pares->median('promedio_dia'));
            $fila->score_constancia = $this->indiceRendimientoCarreteras($fila->dias_activos, (float) $pares->median('dias_activos'));
            $fila->score_amplitud = $this->indiceRendimientoCarreteras($fila->amplitud, (float) $pares->median('amplitud'));

            $nota = ($fila->score_principal * .40)
                + ($fila->score_participacion * .30)
                + ($fila->score_constancia * .20)
                + ($fila->score_amplitud * .10);
            $fila->calificacion = round(min(100, max(0, $nota)), 1);
            $fila->motivo_sin_calificacion = null;
            $fila->nivel_calificacion = match (true) {
                $fila->calificacion >= 90 => 'Sobresaliente',
                $fila->calificacion >= 80 => 'Alto',
                $fila->calificacion >= 65 => 'Sólido',
                default => 'Por fortalecer',
            };

            return $fila;
        });
    }

    private function indiceRendimientoCarreteras(float|int $valor, float $mediana): float
    {
        if ($mediana <= 0) {
            return $valor > 0 ? 100.0 : 0.0;
        }

        // La mediana equivale a 80 puntos y 125% de la mediana alcanza 100.
        return round(min(100, max(0, ($valor / ($mediana * 1.25)) * 100)), 1);
    }

    private function porcentajeCarreteras(int $parte, int $total): float
    {
        return $total > 0 ? round(($parte / $total) * 100, 1) : 0.0;
    }

    private function variacionCarreteras(int $actual, int $anterior): ?float
    {
        if ($anterior === 0) {
            return $actual === 0 ? 0.0 : null;
        }

        return round((($actual - $anterior) / $anterior) * 100, 1);
    }

    private function applyOperativosVisibilityScope($query, Request $request, $usuario): void
    {
        if (!$usuario) {
            $query->whereRaw('1=0');
            return;
        }

        $unidadId = $this->filterUnitId($request, $usuario);
        if ($unidadId !== null) {
            $query->where('operativo_dispositivos.unidad_org_id', $unidadId);
        }

        if ($this->canFilterUnits($usuario)) {
            return;
        }

        if (!is_null($usuario->destacamento_id) && $this->hasColumn('operativo_dispositivos', 'destacamento_id')) {
            $query->where('operativo_dispositivos.destacamento_id', $usuario->destacamento_id);
        }
    }

    private function applyPuestasVisibilityScope($query, Request $request, $usuario): void
    {
        PuestaDisposicion::applyVisibleScope($query);

        if (!$usuario) {
            $query->whereRaw('1=0');
            return;
        }

        $unidadId = $this->filterUnitId($request, $usuario);
        if ($unidadId !== null) {
            $query->where('puestas_disposicion.unidad_id', $unidadId);
        }

        if ($this->canFilterUnits($usuario)) {
            return;
        }

        if (!is_null($usuario->delegacion_id) && $this->hasColumn('puestas_disposicion', 'delegacion_id')) {
            $query->where('puestas_disposicion.delegacion_id', $usuario->delegacion_id);
        }

        if (!is_null($usuario->destacamento_id) && $this->hasColumn('puestas_disposicion', 'destacamento_id')) {
            $query->where('puestas_disposicion.destacamento_id', $usuario->destacamento_id);
        }
    }

    private function canFilterUnits($usuario): bool
    {
        return $usuario
            && ($usuario->hasRole('Superadmin') || (int) ($usuario->unidad_id ?? 0) === 3);
    }

    private function filterUnitId(Request $request, $usuario = null): ?int
    {
        $usuario ??= $request->user();
        $carreterasId = $this->carreterasUnitId();

        if (!$this->canFilterUnits($usuario)) {
            return $carreterasId;
        }

        $raw = $request->query('unidad_org_id', $request->query('unidad_id'));
        if ($raw === null || trim((string) $raw) === '') {
            return $carreterasId;
        }

        $unidadId = (int) $raw;
        return $unidadId > 0 ? $unidadId : null;
    }

    private function grouping(Request $request): string
    {
        $g = strtolower(trim((string) $request->query('group', 'day')));
        return in_array($g, ['day', 'month'], true) ? $g : 'day';
    }

    private function cachedJson(Request $request, string $key, \Closure $fn)
    {
        $ttl = (int) $request->query('cache_ttl', 60);
        $ttl = max(0, min(600, $ttl));

        if ($ttl === 0) {
            return response()->json($fn());
        }

        $user = $request->user();
        $scope = implode('|', [
            (int) ($user->id ?? 0),
            (int) ($user->unidad_id ?? 0),
            (int) ($user->delegacion_id ?? 0),
            (int) ($user->destacamento_id ?? 0),
        ]);
        $hash = sha1($scope . '|' . $request->fullUrl());
        $cacheKey = "estadisticas_carreteras:$key:$hash";

        $data = Cache::remember($cacheKey, $ttl, function () use ($fn) {
            return $fn();
        });

        return response()->json($data);
    }

    private function hasTable(string $table): bool
    {
        if (array_key_exists($table, $this->tableExistsCache)) {
            return $this->tableExistsCache[$table];
        }

        try {
            return $this->tableExistsCache[$table] = DB::getSchemaBuilder()->hasTable($table);
        } catch (\Throwable $e) {
            return $this->tableExistsCache[$table] = false;
        }
    }

    private function hasColumn(string $table, string $column): bool
    {
        $key = $table . '.' . $column;

        if (array_key_exists($key, $this->columnExistsCache)) {
            return $this->columnExistsCache[$key];
        }

        try {
            if (!$this->hasTable($table)) {
                return $this->columnExistsCache[$key] = false;
            }

            return $this->columnExistsCache[$key] = DB::getSchemaBuilder()->hasColumn($table, $column);
        } catch (\Throwable $e) {
            return $this->columnExistsCache[$key] = false;
        }
    }
}
