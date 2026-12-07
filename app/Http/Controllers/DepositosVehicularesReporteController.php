<?php

namespace App\Http\Controllers;

use Carbon\Carbon;
use Illuminate\Database\Query\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\Rule;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\Border;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Worksheet\Table;
use PhpOffice\PhpSpreadsheet\Worksheet\Table\TableStyle;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class DepositosVehicularesReporteController extends Controller
{
    private array $columnas = [];

    public function index(Request $request)
    {
        $this->autorizar($request);
        $this->validar($request);

        $perPage = (int) $request->query('per_page', 25);
        $vehiculos = $this->detalle($request)
            ->orderByDesc('fecha_ingreso')
            ->orderByDesc('v.id')
            ->paginate($perPage)
            ->appends($request->query());

        
        return view('admin.settings.estadisticas.depositos_vehiculares', [
            'vehiculos' => $vehiculos,
            'resumen' => $this->resumen($request),
            'opciones' => $this->opciones($request),
            'filtros' => $request->query(),
            'rutas' => $this->rutas($request),
        ]);
    }

    public function vistaExcel(Request $request)
    {
        $this->autorizar($request);
        $this->validar($request, false);

        $limite = 1000;
        $total = $this->base($request)->count();
        $vehiculos = $this->detalle($request)
            ->orderBy('fecha_ingreso')
            ->orderBy('v.id')
            ->limit($limite)
            ->get();

        return response()->json([
            'data' => $vehiculos,
            'summary' => $this->resumen($request),
            'total' => $total,
            'limit' => $limite,
            'truncated' => $total > $limite,
        ]);
    }

    public function apiIndex(Request $request)
    {
        $this->autorizar($request);
        $this->validar($request);

        $perPage = (int) $request->query('per_page', 25);
        $vehiculos = $this->detalle($request)
            ->orderByDesc('fecha_ingreso')
            ->orderByDesc('v.id')
            ->paginate($perPage)
            ->appends($request->query());

        return response()->json([
            'data' => $vehiculos->items(),
            'summary' => $this->resumen($request),
            'options' => $this->opciones($request),
            'pagination' => [
                'current_page' => $vehiculos->currentPage(),
                'last_page' => $vehiculos->lastPage(),
                'per_page' => $vehiculos->perPage(),
                'total' => $vehiculos->total(),
            ],
        ]);
    }

    public function export(Request $request)
    {
        $this->autorizar($request);
        $this->validar($request, false);

        $nombre = 'depositos_vehiculares_' . now(config('app.timezone', 'America/Mexico_City'))->format('Y-m-d') . '.xlsx';

        return response()->streamDownload(function () use ($request) {
            $spreadsheet = $this->crearExcel($request);
            (new Xlsx($spreadsheet))->save('php://output');
            $spreadsheet->disconnectWorksheets();
        }, $nombre, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Cache-Control' => 'max-age=0, no-cache, no-store, must-revalidate',
        ]);
    }

    private function base(Request $request): Builder
    {
        $ultimosHechos = DB::table('hecho_vehiculo')
            ->select('vehiculo_id')
            ->selectRaw('MAX(hecho_id) as hecho_id')
            ->groupBy('vehiculo_id');

        $ultimasActividades = DB::table('actividad_vehiculo as av_origen')
            ->leftJoin('conduce_legalidad_capturas as cl_origen', 'cl_origen.actividad_id', '=', 'av_origen.actividad_id')
            ->select('av_origen.vehiculo_id')
            ->selectRaw(
                'COALESCE(MAX(CASE WHEN cl_origen.id IS NOT NULL THEN av_origen.actividad_id END), '
                . 'MAX(av_origen.actividad_id)) as actividad_id'
            )
            ->groupBy('av_origen.vehiculo_id');

        $fundamentosConduce = DB::table('conduce_legalidad_captura_fundamentos as cf')
            ->leftJoin('licencia_punto_infracciones as li', 'li.id', '=', 'cf.licencia_punto_infraccion_id')
            ->select('cf.captura_id')
            ->selectRaw("GROUP_CONCAT(DISTINCT NULLIF(TRIM(COALESCE(li.nombre, cf.infraccion_codigo)), '')) as infracciones")
            ->selectRaw("GROUP_CONCAT(DISTINCT NULLIF(TRIM(CONCAT_WS(' ', "
                . "CASE WHEN NULLIF(TRIM(li.articulo), '') IS NOT NULL THEN CONCAT('ART.', li.articulo) END, "
                . "CASE WHEN NULLIF(TRIM(li.fraccion), '') IS NOT NULL THEN CONCAT('FRACC.', li.fraccion) END, "
                . "CASE WHEN NULLIF(TRIM(li.inciso), '') IS NOT NULL THEN CONCAT('INCISO', li.inciso) END)), '')) as articulos")
            ->selectRaw("GROUP_CONCAT(DISTINCT NULLIF(TRIM(COALESCE(cf.fundamento_legal, li.fundamento_legal)), '')) as fundamentos")
            ->groupBy('cf.captura_id');

        $ultimasLiberaciones = DB::table('liberaciones')
            ->select('vehiculo_id')
            ->selectRaw('MAX(id) as liberacion_id')
            ->groupBy('vehiculo_id');

        $q = DB::table('vehiculos as v')
            ->leftJoinSub($ultimosHechos, 'hv', 'hv.vehiculo_id', '=', 'v.id')
            ->leftJoinSub($ultimasActividades, 'av', 'av.vehiculo_id', '=', 'v.id')
            ->leftJoinSub($ultimasLiberaciones, 'ul', 'ul.vehiculo_id', '=', 'v.id')
            ->leftJoin('liberaciones as l', 'l.id', '=', 'ul.liberacion_id')
            ->leftJoin('hechos as h', function ($join) {
                $join->on('h.id', '=', DB::raw('COALESCE(l.hecho_id, hv.hecho_id)'));
            })
            ->leftJoin('actividades as a', 'a.id', '=', 'av.actividad_id')
            ->leftJoin('conduce_legalidad_capturas as clc', 'clc.actividad_id', '=', 'a.id')
            ->leftJoin('conduce_legalidad_operativos as clo', 'clo.id', '=', 'clc.operativo_id')
            ->leftJoinSub($fundamentosConduce, 'clf', 'clf.captura_id', '=', 'clc.id')
            ->leftJoin('licencia_punto_infracciones as cli', 'cli.id', '=', 'clc.licencia_punto_infraccion_id')
            ->leftJoin('unidades as u', function ($join) {
                $join->on('u.id', '=', DB::raw($this->unidad()));
            })
            ->leftJoin('gruas as g', 'g.id', '=', 'v.grua_id')
            ->where(function ($w) {
                $w->whereNotNull('l.id')
                    ->orWhereNotNull('v.fecha_inventario_grua')
                    ->orWhereRaw("TRIM(COALESCE(v.numero_inventario_grua, '')) <> ''")
                    ->orWhereRaw("UPPER(TRIM(COALESCE(v.corralon, ''))) NOT IN ('', 'N/A', 'NA', 'SIN ESPECIFICAR', 'NINGUNO', 'NO APLICA', 'NULL')");
            });

        $this->aplicarFiltrosFechaHora($q, $request);

        $usuario = $request->user();
        if ($usuario && !$this->puedeVerTodasLasUnidades($usuario)) {
            $unidadActor = (int) ($usuario->unidad_id ?? 0);
            if ($unidadActor > 0) {
                $q->whereRaw($this->unidad() . ' = ?', [$unidadActor]);
            } else {
                $q->whereRaw('1 = 0');
            }
        } elseif ($request->filled('unidad_id')) {
            $q->whereRaw($this->unidad() . ' = ?', [(int) $request->query('unidad_id')]);
        }

        if ($request->filled('origen')) {
            $q->whereRaw($this->origen() . ' = ?', [$request->query('origen')]);
        }

        if ($request->query('estado') === 'liberado') {
            $q->whereNotNull('l.fecha_liberacion');
        } elseif ($request->query('estado') === 'sin_liberacion') {
            $q->whereNull('l.fecha_liberacion');
        }

        foreach (['tipo', 'marca', 'color', 'linea', 'modelo'] as $campo) {
            if ($request->filled($campo)) {
                $q->where("v.{$campo}", $request->query($campo));
            }
        }

        if ($request->filled('municipio')) {
            $q->whereRaw($this->municipio() . ' LIKE ?', ['%' . $request->query('municipio') . '%']);
        }

        if ($request->filled('corralon')) {
            $q->whereRaw($this->corralon() . ' LIKE ?', ['%' . $request->query('corralon') . '%']);
        }

        if ($request->filled('q')) {
            $valor = '%' . trim((string) $request->query('q')) . '%';
            $q->where(function ($w) use ($valor) {
                $w->where('v.placas', 'LIKE', $valor)
                    ->orWhere('v.serie', 'LIKE', $valor)
                    ->orWhere('v.numero_inventario_grua', 'LIKE', $valor)
                    ->orWhere('v.marca', 'LIKE', $valor)
                    ->orWhere('v.linea', 'LIKE', $valor)
                    ->orWhere('l.folio_anual', 'LIKE', $valor)
                    ->orWhereRaw($this->folioApp() . ' LIKE ?', [$valor])
                    ->orWhereRaw("CONCAT('', h.id) LIKE ?", [$valor])
                    ->orWhereRaw("CONCAT('', a.id) LIKE ?", [$valor]);
            });
        }

        return $q;
    }

    private function detalle(Request $request): Builder
    {
        return $this->base($request)->select([
            'v.id as vehiculo_id',
            'v.tipo',
            'v.marca',
            'v.linea',
            'v.modelo',
            'v.color',
            'v.placas',
            'v.serie',
            'v.numero_inventario_grua as inventario',
            'l.id as liberacion_id',
            'l.folio_anual as folio_liberacion',
            'l.fecha_liberacion as fecha_egreso',
            'h.id as hecho_id',
            'a.id as actividad_id',
            'clc.id as conduce_captura_id',
            'u.nombre as unidad_nombre',
            DB::raw($this->fechaHoraIngreso() . ' as fecha_ingreso'),
            DB::raw($this->folioApp() . ' as folio_app'),
            DB::raw($this->conducta() . ' as conducta'),
            DB::raw($this->unidad() . ' as unidad_id'),
            DB::raw($this->municipio() . ' as municipio'),
            DB::raw($this->ubicacion() . ' as ubicacion'),
            DB::raw($this->corralon() . ' as corralon'),
            DB::raw($this->origen() . ' as origen'),
            DB::raw("CASE WHEN clc.id IS NOT NULL THEN 1 ELSE 0 END as es_conduce"),
            DB::raw($this->infraccionConduce() . ' as conduce_infraccion'),
            DB::raw($this->articuloConduce() . ' as conduce_articulo'),
            DB::raw($this->fundamentoConduce() . ' as conduce_fundamento'),
            DB::raw("CASE WHEN l.fecha_liberacion IS NOT NULL THEN 'LIBERADO' ELSE 'SIN LIBERACIÓN REGISTRADA' END as estado"),
        ]);
    }

    private function resumen(Request $request): array
    {
        $row = $this->base($request)->selectRaw(
            'COUNT(*) as total, '
            . 'SUM(CASE WHEN l.fecha_liberacion IS NOT NULL THEN 1 ELSE 0 END) as liberados, '
            . 'SUM(CASE WHEN l.fecha_liberacion IS NULL THEN 1 ELSE 0 END) as sin_liberacion'
        )->first();

        return [
            'total' => (int) ($row->total ?? 0),
            'liberados' => (int) ($row->liberados ?? 0),
            'sin_liberacion' => (int) ($row->sin_liberacion ?? 0),
        ];
    }

    private function opciones(Request $request): array
    {
        $base = $this->base($request);

        return [
            'unidades' => $this->opcionesUnidades($request),
            'tipos' => (clone $base)->whereNotNull('v.tipo')->distinct()->orderBy('v.tipo')->pluck('v.tipo'),
            'marcas' => (clone $base)->whereNotNull('v.marca')->distinct()->orderBy('v.marca')->pluck('v.marca'),
            'corralones' => (clone $base)->whereNotNull('v.corralon')->distinct()->orderBy('v.corralon')->pluck('v.corralon'),
        ];
    }

    private function opcionesUnidades(Request $request)
    {
        $usuario = $request->user();
        if ($usuario && !$this->puedeVerTodasLasUnidades($usuario)) {
            $unidadId = (int) ($usuario->unidad_id ?? 0);

            return $unidadId > 0
                ? DB::table('unidades')->where('id', $unidadId)->pluck('nombre', 'id')
                : collect();
        }

        $unidades = DB::table('hechos')->whereNotNull('unidad_org_id')->distinct()->pluck('unidad_org_id');
        $campo = $this->columna('actividades', 'unidad_org_id')
            ? 'unidad_org_id'
            : ($this->columna('actividades', 'unidad_id') ? 'unidad_id' : null);

        if ($campo !== null) {
            $unidades = $unidades->merge(
                DB::table('actividades')->whereNotNull($campo)->distinct()->pluck($campo)
            );
        }

        
        return DB::table('unidades')
            ->whereIn('id', $unidades->unique()->values()->all())
            ->orderBy('nombre')
            ->pluck('nombre', 'id');
    }

    private function fechaHoraIngreso(): string
    {
        return 'COALESCE(h.created_at, a.created_at, v.fecha_inventario_grua)';
    }

    private function folioApp(): string
    {
        return "CASE WHEN clc.id IS NOT NULL THEN CONCAT('CL-', clc.operativo_id, '-', COALESCE(clc.folio_numero, clc.id)) "
            . "WHEN h.id IS NOT NULL THEN CONCAT('', h.id) "
            . "WHEN a.id IS NOT NULL THEN CONCAT('', a.id) "
            . "ELSE CONCAT('', v.id) END";
    }

    private function conducta(): string
    {
        return "COALESCE(NULLIF(TRIM(h.tipo_hecho), ''), NULLIF(TRIM(v.situacion_conductor), ''), 'SIN ESPECIFICAR')";
    }

    private function horaIngreso(): string
    {
        return 'TIME(' . $this->fechaHoraIngreso() . ')';
    }

    private function aplicarFiltrosFechaHora(Builder $q, Request $request): void
    {
        if ($request->query('fecha_campo', 'ingreso') === 'egreso') {
            if ($request->filled('desde')) {
                $q->whereDate('l.fecha_liberacion', '>=', $request->query('desde'));
            }

            if ($request->filled('hasta')) {
                $q->whereDate('l.fecha_liberacion', '<=', $request->query('hasta'));
            }

            return;
        }

        $fechaHora = $this->fechaHoraIngreso();

        if ($request->filled('desde')) {
            $hora = $request->filled('hora_desde') ? $request->query('hora_desde') . ':00' : '00:00:00';
            $q->whereRaw($fechaHora . ' >= ?', [$request->query('desde') . ' ' . $hora]);
        } elseif ($request->filled('hora_desde')) {
            $q->whereRaw($this->horaIngreso() . ' >= ?', [$request->query('hora_desde')]);
        }

        if ($request->filled('hasta')) {
            $hora = $request->filled('hora_hasta') ? $request->query('hora_hasta') . ':00' : '23:59:59';
            $q->whereRaw($fechaHora . ' <= ?', [$request->query('hasta') . ' ' . $hora]);
        } elseif ($request->filled('hora_hasta')) {
            $q->whereRaw($this->horaIngreso() . ' <= ?', [$request->query('hora_hasta')]);
        }
    }

    private function unidad(): string
    {
        $unidadActividad = $this->columna('actividades', 'unidad_org_id')
            ? 'a.unidad_org_id'
            : ($this->columna('actividades', 'unidad_id') ? 'a.unidad_id' : 'NULL');

        return "COALESCE(h.unidad_org_id, clc.unidad_id, {$unidadActividad})";
    }

    private function municipio(): string
    {
        $municipioActividad = $this->columna('actividades', 'municipio') ? 'a.municipio' : 'NULL';

        return "COALESCE(NULLIF(TRIM(h.municipio), ''), NULLIF(TRIM({$municipioActividad}), ''))";
    }

    private function ubicacion(): string
    {
        $ubicacionActividad = $this->columna('actividades', 'ubicacion')
            ? 'a.ubicacion'
            : ($this->columna('actividades', 'lugar') ? 'a.lugar' : 'NULL');

        return "COALESCE(NULLIF(CONCAT_WS(', ', NULLIF(TRIM(h.calle), ''), NULLIF(TRIM(h.colonia), ''), NULLIF(TRIM(h.municipio), '')), ''), NULLIF(TRIM({$ubicacionActividad}), ''), 'SIN ESPECIFICAR')";
    }

    private function corralon(): string
    {
        return "COALESCE(NULLIF(TRIM(g.nombre), ''), NULLIF(TRIM(v.corralon), ''), 'SIN ESPECIFICAR')";
    }

    private function origen(): string
    {
        return "CASE WHEN clc.id IS NOT NULL THEN 'CONDUCE CON LEGALIDAD' WHEN l.hecho_id IS NOT NULL OR hv.hecho_id IS NOT NULL THEN 'SINIESTROS' WHEN av.actividad_id IS NOT NULL THEN 'ACTIVIDADES' ELSE 'OTROS' END";
    }

    private function infraccionConduce(): string
    {
        return "COALESCE(NULLIF(TRIM(clf.infracciones), ''), NULLIF(TRIM(cli.nombre), ''), NULLIF(TRIM(clc.infraccion_codigo), ''))";
    }

    private function articuloConduce(): string
    {
        return "COALESCE(NULLIF(TRIM(clf.articulos), ''), NULLIF(TRIM(CONCAT_WS(' ', "
            . "CASE WHEN NULLIF(TRIM(cli.articulo), '') IS NOT NULL THEN CONCAT('ART.', cli.articulo) END, "
            . "CASE WHEN NULLIF(TRIM(cli.fraccion), '') IS NOT NULL THEN CONCAT('FRACC.', cli.fraccion) END, "
            . "CASE WHEN NULLIF(TRIM(cli.inciso), '') IS NOT NULL THEN CONCAT('INCISO', cli.inciso) END)), ''))";
    }

    private function fundamentoConduce(): string
    {
        return "COALESCE(NULLIF(TRIM(clf.fundamentos), ''), NULLIF(TRIM(clc.fundamento_legal), ''), NULLIF(TRIM(cli.fundamento_legal), ''))";
    }

    private function puedeVerTodasLasUnidades($usuario): bool
    {
        return $usuario->hasRole('Superadmin') || (int) ($usuario->unidad_id ?? 0) === 3;
    }

    private function columna(string $tabla, string $columna): bool
    {
        $clave = $tabla . '.' . $columna;

        if (!array_key_exists($clave, $this->columnas)) {
            $this->columnas[$clave] = Schema::hasColumn($tabla, $columna);
        }

        return $this->columnas[$clave];
    }

    private function crearExcel(Request $request): Spreadsheet
    {
        $spreadsheet = new Spreadsheet();
        $spreadsheet->getProperties()
            ->setCreator('Sistema Estadístico')
            ->setTitle('Depósitos vehiculares')
            ->setSubject('Ingresos y liberaciones de vehículos');

        $sheet = $spreadsheet->getActiveSheet();
        $sheet->setTitle('Depósitos');
        $sheet->setShowGridlines(false);
        $sheet->freezePane('A7');
        $sheet->mergeCells('A2:R2');
        $sheet->setCellValue('A2', 'Depósitos vehiculares - Tabla de remolques');
        $sheet->setCellValue('A3', 'Total de registros');
        $sheet->setCellValue('B3', $this->base($request)->count());

        $sheet->mergeCells('A5:D5');
        $sheet->mergeCells('E5:H5');
        $sheet->mergeCells('J5:K5');
        $sheet->mergeCells('L5:O5');
        $sheet->mergeCells('P5:R5');
        $sheet->setCellValue('A5', 'IDENTIFICACIÓN');
        $sheet->setCellValue('E5', 'VEHÍCULO');
        $sheet->setCellValue('I5', 'LUGAR DE RETIRO');
        $sheet->setCellValue('J5', 'CONDUCTA');
        $sheet->setCellValue('L5', 'DEPÓSITO VEHICULAR');
        $sheet->setCellValue('P5', 'OPERATIVO CONDUCE CON LEGALIDAD');
        $sheet->fromArray([
            'Núm.', 'Fecha de ingreso', 'Ticket CL / ID sistema', 'Inventario',
            'Tipo', 'Marca / línea', 'Modelo / color', 'Placas / serie',
            'Lugar de donde se retira', 'Origen', 'Tipo de conducta',
            'Unidad', 'Corralón', 'Fecha de egreso', 'Estado',
            'Infracción', 'Artículo', 'Fundamento legal',
        ], null, 'A6');

        $fila = 7;
        foreach ($this->detalle($request)->orderBy('fecha_ingreso')->orderBy('v.id')->cursor() as $v) {
            $sheet->setCellValue("A{$fila}", $fila - 6);
            $this->celdaFecha($sheet, "B{$fila}", $v->fecha_ingreso);
            $campos = [
                'C' => $v->folio_app,
                'D' => $v->inventario,
                'E' => $v->tipo,
                'F' => collect([$v->marca, $v->linea])->filter()->implode(' / '),
                'G' => collect([$v->modelo, $v->color])->filter()->implode(' / '),
                'H' => collect([$v->placas, $v->serie])->filter()->implode(' / '),
                'I' => $v->ubicacion,
                'J' => $v->origen,
                'K' => $v->conducta,
                'L' => $v->unidad_nombre ?: $v->unidad_id,
                'M' => $v->corralon,
                'O' => $v->estado,
                'P' => $v->conduce_infraccion,
                'Q' => $v->conduce_articulo,
                'R' => $v->conduce_fundamento,
            ];

            foreach ($campos as $columna => $valor) {
                $sheet->setCellValueExplicit("{$columna}{$fila}", (string) ($valor ?? ''), DataType::TYPE_STRING);
            }

            $this->celdaFecha($sheet, "N{$fila}", $v->fecha_egreso);
            $fila++;
        }

        $ultima = max(6, $fila - 1);
        if ($ultima > 6) {
            $tabla = new Table("A6:R{$ultima}", 'TablaDepositosVehiculares');
            $estilo = new TableStyle(TableStyle::TABLE_STYLE_MEDIUM2);
            $estilo->setShowRowStripes(true);
            $tabla->setStyle($estilo);
            $sheet->addTable($tabla);
        } else {
            $sheet->setAutoFilter('A6:R6');
        }

        $sheet->getStyle('A2:R2')->applyFromArray([
            'font' => ['bold' => true, 'size' => 18, 'color' => ['rgb' => '0F172A']],
            'alignment' => ['horizontal' => Alignment::HORIZONTAL_LEFT],
        ]);
        $sheet->getStyle('A3:B3')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => '0F766E']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => 'ECFDF5']],
            'borders' => ['bottom' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'A7F3D0']]],
        ]);
        $sheet->getStyle('A5:R5')->applyFromArray([
            'font' => ['bold' => true, 'color' => ['rgb' => 'FFFFFF']],
            'fill' => ['fillType' => Fill::FILL_SOLID, 'startColor' => ['rgb' => '155E75']],
            'alignment' => [
                'horizontal' => Alignment::HORIZONTAL_CENTER,
                'vertical' => Alignment::VERTICAL_CENTER,
            ],
            'borders' => [
                'allBorders' => ['borderStyle' => Border::BORDER_THIN, 'color' => ['rgb' => 'FFFFFF']],
            ],
        ]);
        $sheet->getStyle('A6:R6')->getFont()->setBold(true)->getColor()->setRGB('FFFFFF');
        $sheet->getStyle('A6:R6')->getFill()->setFillType(Fill::FILL_SOLID)->getStartColor()->setRGB('0F766E');
        $sheet->getStyle('A6:R6')->getAlignment()->setHorizontal(Alignment::HORIZONTAL_CENTER);
        $sheet->getStyle("A6:R{$ultima}")->getAlignment()->setVertical(Alignment::VERTICAL_TOP)->setWrapText(true);
        if ($ultima >= 7) {
            $sheet->getStyle("B7:B{$ultima}")->getNumberFormat()->setFormatCode('dd/mm/yyyy hh:mm');
            $sheet->getStyle("N7:N{$ultima}")->getNumberFormat()->setFormatCode('dd/mm/yyyy');
        }

        foreach (['A' => 8, 'B' => 22, 'C' => 18, 'D' => 16, 'E' => 20,
                  'F' => 30, 'G' => 20, 'H' => 34, 'I' => 48, 'J' => 16,
                  'K' => 34, 'L' => 26, 'M' => 30, 'N' => 16, 'O' => 28,
                  'P' => 34, 'Q' => 24, 'R' => 48] as $columna => $ancho) {
            $sheet->getColumnDimension($columna)->setWidth($ancho);
        }

        $sheet->getRowDimension(2)->setRowHeight(28);
        $sheet->getRowDimension(5)->setRowHeight(24);
        $sheet->getRowDimension(6)->setRowHeight(36);
        $sheet->getPageSetup()
            ->setOrientation(\PhpOffice\PhpSpreadsheet\Worksheet\PageSetup::ORIENTATION_LANDSCAPE)
            ->setFitToWidth(1)
            ->setFitToHeight(0);
        $sheet->getPageMargins()->setTop(0.35)->setRight(0.25)->setBottom(0.35)->setLeft(0.25);
        $sheet->getPageSetup()->setRowsToRepeatAtTopByStartAndEnd(5, 6);

        return $spreadsheet;
    }

    
    private function celdaFecha(\PhpOffice\PhpSpreadsheet\Worksheet\Worksheet $sheet, string $celda, $valor): void
    {
        if ($valor !== null && $valor !== '') {
            $sheet->setCellValue($celda, ExcelDate::PHPToExcel(Carbon::parse($valor)));
        }
    }

    private function rutas(Request $request): array
    {
        $rutaActual = (string) optional($request->route())->getName();
        $esRutaGlobal = str_starts_with($rutaActual, 'estadisticas_globales.depositos_vehiculares.');
        $seccion = (string) $request->query('seccion', '');

        $volver = match ($seccion) {
            'siniestros' => 'settings.estadisticas_siniestros.index',
            'delegaciones' => 'settings.estadisticas_delegaciones.index',
            'vialidades-urbanas' => 'settings.estadisticas_vialidad.index',
            default => $esRutaGlobal ? 'estadisticas_globales.index' : 'estadisticas.index',
        };

        return [
            'index' => $esRutaGlobal
                ? 'estadisticas_globales.depositos_vehiculares.index'
                : 'reportes.depositos_vehiculares.index',
            'excel' => $esRutaGlobal
                ? 'estadisticas_globales.depositos_vehiculares.excel'
                : 'reportes.depositos_vehiculares.excel',
            'vista_excel' => 'estadisticas_globales.depositos_vehiculares.vista_excel',
            'volver' => $volver,
        ];
    }


    private function autorizar(Request $request): void
    {
        $usuario = $request->user();
        $accesoDesdeSubmenu = $usuario && !$request->is('api/*') && (
            $usuario->can('menu-estadisticas-siniestros')
            || $usuario->can('menu-estadisticas-delegaciones')
            || $usuario->can('menu-vialidades-urbanas')
            || $usuario->can('menu-estadisticas-actividades-vialidades')
        );
        $permitido = $usuario && (
            $usuario->hasRole('Superadmin')
            || $usuario->can('ver estadisticas globales')
            || $accesoDesdeSubmenu
            || ($usuario->can('ver configuraciones') && $usuario->can('ver estadisticas'))
        );

        abort_unless($permitido, 403);
    }

    private function validar(Request $request, bool $conPaginacion = true): void
    {
        $reglas = [
            'desde' => ['nullable', 'date'],
            'hasta' => ['nullable', 'date', 'after_or_equal:desde'],
            'hora_desde' => ['nullable', 'date_format:H:i'],
            'hora_hasta' => ['nullable', 'date_format:H:i'],
            'fecha_campo' => ['nullable', Rule::in(['ingreso', 'egreso'])],
            'unidad_id' => ['nullable', 'integer', 'min:1'],
            'origen' => ['nullable', Rule::in(['CONDUCE CON LEGALIDAD', 'SINIESTROS', 'ACTIVIDADES', 'OTROS'])],
            'estado' => ['nullable', Rule::in(['liberado', 'sin_liberacion'])],
            'q' => ['nullable', 'string', 'max:150'],
            'municipio' => ['nullable', 'string', 'max:120'],
            'corralon' => ['nullable', 'string', 'max:120'],
            'tipo' => ['nullable', 'string', 'max:80'],
            'marca' => ['nullable', 'string', 'max:80'],
            'color' => ['nullable', 'string', 'max:50'],
            'linea' => ['nullable', 'string', 'max:100'],
            'modelo' => ['nullable', 'string', 'max:20'],
            'seccion' => ['nullable', Rule::in(['siniestros', 'delegaciones', 'vialidades-urbanas'])],
            '_excel_title' => ['nullable', 'string', 'max:120'],
        ];

        if ($conPaginacion) {
            $reglas['per_page'] = ['nullable', Rule::in([25, 50, 100])];
        }

        $request->validate($reglas);
    }
}
