@extends('adminlte::page')

@section('title', 'Panel de Carreteras')

@php
    $fechaPanel = \Carbon\Carbon::parse($fecha);
    $personas = (int) ($totalesDispositivos->personas_inspeccionadas ?? 0) + (int) ($totalesDispositivos->personas_impactadas ?? 0);
    $vehiculos = (int) ($totalesDispositivos->vehiculos_inspeccionados ?? 0) + (int) ($totalesDispositivos->vehiculos_impactados ?? 0);
@endphp

@section('content_header')
    <div class="sv-hero"><div class="sv-hero__inner">
        <div class="sv-hero__badge"><span class="sv-dot"></span><span>Protección a Carreteras · Guardianes del Camino</span></div>
        <div class="sv-hero__title">Operación diaria de Carreteras</div>
        <div class="sv-hero__subtitle">Dispositivos y actividades del {{ $fechaPanel->translatedFormat('d \d\e F \d\e Y') }}</div>
        <div class="sv-hero-actions">
            @can('crear operativos carreteras')
                <a href="{{ route('guardianes_camino.dispositivos.create', ['fecha' => $fecha]) }}" class="btn sv-btn"><i class="fa-solid fa-plus"></i> Nuevo dispositivo</a>
            @endcan
            @can('ver estadisticas carreteras')
                <a href="{{ route('estadisticas_carreteras.index') }}" class="btn sv-btn sv-btn--ghost"><i class="fa-solid fa-chart-line"></i> Ver estadísticas</a>
                <a href="{{ route('estadisticas_carreteras.concentrado', ['desde' => $fecha, 'hasta' => $fecha]) }}" class="btn sv-btn sv-btn--ghost"><i class="fa-solid fa-table-list"></i> Concentrado</a>
            @endcan
        </div>
    </div></div>
@stop

@section('content')
    <div class="sv-panel">
        <div class="sv-panel__title"><i class="fa-solid fa-filter"></i> Consulta por fecha</div>
        <form method="GET" action="{{ route('guardianes_camino.index') }}" id="formFiltroFecha" class="sv-form" autocomplete="off">
            <div class="sv-toolbar">
                <div class="sv-field sv-date-field"><label for="fecha">Fecha de operación</label><input type="date" id="fecha" name="fecha" class="form-control form-control-sm" value="{{ $fecha }}"></div>
                <button type="submit" class="btn sv-btn"><i class="fa-solid fa-magnifying-glass"></i> Consultar</button>
                <a href="{{ route('guardianes_camino.index') }}" class="btn sv-btn sv-btn--ghost"><i class="fa-solid fa-calendar-day"></i> Hoy</a>
                <a href="{{ route('guardianes_camino.resumen', ['fecha' => $fecha]) }}" class="btn sv-btn sv-btn--ghost"><i class="fa-solid fa-chart-column"></i> Resumen</a>
                <a href="{{ route('guardianes_camino.whatsapp', ['fecha' => $fecha]) }}" class="btn sv-btn sv-btn--success"><i class="fa-brands fa-whatsapp"></i> WhatsApp</a>
                @can('editar operativos carreteras')
                    <a href="{{ route('guardianes_camino.dispositivos.pendientes_revision', ['fecha' => $fecha]) }}" class="btn sv-btn sv-btn--warning"><i class="fa-solid fa-clipboard-check"></i> Pendientes</a>
                @endcan
            </div>
            <div class="sv-hint">La información mostrada corresponde exclusivamente a Protección a Carreteras.</div>
        </form>
    </div>

    <div class="row">
        @foreach ([
            ['bg-info', 'fa-road-barrier', 'Dispositivos', $dispositivos->total(), 'Aprobados'],
            ['bg-maroon', 'fa-bullseye', 'Acciones', (int) ($totalesDispositivos->cantidad ?? 0), 'Realizadas'],
            ['bg-navy', 'fa-users', 'Personas', $personas, 'Atendidas'],
            ['bg-purple', 'fa-car-side', 'Vehículos', $vehiculos, 'Atendidos'],
            ['bg-olive', 'fa-route', 'Kilómetros', number_format((float) ($totalesDispositivos->kilometros_recorridos ?? 0), 1), 'Recorridos'],
            ['bg-teal', 'fa-clipboard-list', 'Actividades', (int) ($resumenActividades->cantidad ?? 0), number_format((int) ($resumenActividades->registros ?? 0)).' registros']
        ] as $kpi)
            <div class="col-xl-2 col-md-4 col-6"><div class="sv-kpi"><div class="sv-kpi__icon {{ $kpi[0] }}"><i class="fa-solid {{ $kpi[1] }}"></i></div><div class="sv-kpi__body"><div class="sv-kpi__label">{{ $kpi[2] }}</div><div class="sv-kpi__value">{{ is_numeric($kpi[3]) ? number_format($kpi[3]) : $kpi[3] }}</div><small>{{ $kpi[4] }}</small></div></div></div>
        @endforeach
    </div>

    <div class="row">
        <div class="col-xl-9 col-12"><div class="sv-panel">
            <div class="sv-panel__title sv-panel-heading"><span><i class="fa-solid fa-shield-halved"></i> Dispositivos registrados</span><span class="sv-count">{{ $dispositivos->total() }} registros aprobados</span></div>
            <div class="sv-panel__body p-0">
                @if ($dispositivos->count() === 0)
                    <div class="sv-empty"><i class="fa-regular fa-folder-open"></i><strong>Sin dispositivos registrados</strong><span>No hay capturas aprobadas para la fecha seleccionada.</span></div>
                @else
                    <div class="table-responsive"><table class="table table-hover mb-0 sv-data-table">
                        <thead><tr><th>Hora</th><th>Dispositivo</th><th>Lugar</th><th>Destacamento</th><th>Capturó</th><th>Revisión</th><th class="text-center">Acciones</th></tr></thead>
                        <tbody>@foreach ($dispositivos as $dispositivo)<tr>
                            <td><span class="sv-time">{{ $dispositivo->hora ?? 'Sin hora' }}</span><small>#{{ $dispositivo->id }}</small></td>
                            <td><strong>{{ $dispositivo->catalogo->nombre ?? 'Sin tipo' }}</strong></td>
                            <td>{{ $dispositivo->lugar ?? 'Sin lugar' }}</td>
                            <td>{{ $dispositivo->destacamento->nombre ?? 'Sin destacamento' }}</td>
                            <td>{{ $dispositivo->usuario->name ?? 'Desconocido' }}</td>
                            <td><span class="sv-status sv-status--approved"><i class="fa-solid fa-circle-check"></i> Aprobado</span>@if($dispositivo->revisadoPor)<small>{{ $dispositivo->revisadoPor->name }}</small>@endif</td>
                            <td class="text-center text-nowrap">
                                <a href="{{ route('guardianes_camino.dispositivos.show', $dispositivo->id) }}" class="btn btn-info btn-sm" title="Ver"><i class="fa-regular fa-eye"></i></a>
                                @can('editar operativos carreteras')<a href="{{ route('guardianes_camino.dispositivos.edit', $dispositivo->id) }}" class="btn btn-success btn-sm" title="Editar"><i class="fa-solid fa-pencil"></i></a>@endcan
                                @can('eliminar operativos carreteras')<form action="{{ route('guardianes_camino.dispositivos.destroy', $dispositivo->id) }}" method="POST" class="d-inline">@csrf @method('DELETE')<button type="button" class="btn btn-danger btn-sm delete-btn" data-name="{{ $dispositivo->catalogo->nombre ?? 'Dispositivo' }}" title="Eliminar"><i class="fa-solid fa-trash"></i></button></form>@endcan
                            </td>
                        </tr>@endforeach</tbody>
                    </table></div>
                @endif
            </div>
            @if ($dispositivos->hasPages())<div class="sv-pagination">{{ $dispositivos->links() }}</div>@endif
        </div></div>

        <div class="col-xl-3 col-12">
            <div class="sv-panel"><div class="sv-panel__title"><i class="fa-solid fa-ranking-star"></i> Resumen por dispositivo</div><div class="sv-panel__body">
                @forelse ($resumenDispositivos as $item)
                    @php $maximo = max(1, (int) $resumenDispositivos->max('total_cantidad')); @endphp
                    <div class="sv-summary-item"><div><strong>{{ $item->catalogo->nombre ?? 'Sin tipo' }}</strong><span>{{ number_format((int) $item->total_cantidad) }} acciones</span></div><div class="sv-progress"><span style="width: {{ min(100, ((int) $item->total_cantidad / $maximo) * 100) }}%"></span></div></div>
                @empty
                    <div class="sv-empty sv-empty--small"><i class="fa-solid fa-chart-simple"></i><span>Sin datos para resumir.</span></div>
                @endforelse
            </div></div>
            <div class="sv-panel"><div class="sv-panel__title"><i class="fa-solid fa-bolt"></i> Accesos rápidos</div><div class="sv-panel__body sv-quick-links">
                @can('ver estadisticas carreteras')<a href="{{ route('estadisticas_carreteras.index') }}"><i class="fa-solid fa-chart-pie"></i><span><strong>Panel estadístico</strong><small>Actividades, operativos y puestas</small></span><i class="fa-solid fa-chevron-right"></i></a>@endcan
                <a href="{{ route('guardianes_camino.resumen', ['fecha' => $fecha]) }}"><i class="fa-solid fa-file-lines"></i><span><strong>Resumen diario</strong><small>Concentrado del operativo</small></span><i class="fa-solid fa-chevron-right"></i></a>
            </div></div>
        </div>
    </div>
@stop

@section('css')
    <link rel="stylesheet" href="{{ asset('css/sv-dashboard.css') }}">
    <style>
        .sv-hero-actions{display:flex;justify-content:center;gap:8px;flex-wrap:wrap;margin-top:16px}.sv-toolbar{display:flex;align-items:flex-end;gap:10px;flex-wrap:wrap}.sv-date-field{min-width:220px}.sv-btn--success{background:linear-gradient(135deg,#18a66c,#19d38c)!important;color:#fff!important}.sv-btn--warning{background:linear-gradient(135deg,#d18b12,#f5b942)!important;color:#17120a!important}.sv-kpi small,.sv-data-table td small{display:block;color:var(--sv-muted);font-size:11px}.sv-panel-heading{justify-content:space-between}.sv-count{font-size:12px;color:var(--sv-muted);font-weight:700}.sv-data-table td{padding:12px 14px!important}.sv-time{display:block;color:var(--sv-text);font-weight:900}.sv-status{display:inline-flex;align-items:center;gap:5px;padding:5px 9px;border-radius:999px;font-size:11px;font-weight:900}.sv-status--approved{color:#78f0bd;background:rgba(25,211,140,.12);border:1px solid rgba(25,211,140,.25)}.sv-empty{min-height:220px;display:flex;flex-direction:column;align-items:center;justify-content:center;gap:7px;color:var(--sv-muted);text-align:center}.sv-empty i{font-size:32px}.sv-empty strong{color:var(--sv-text)}.sv-empty--small{min-height:100px}.sv-pagination{padding:12px 14px;border-top:1px solid var(--sv-stroke)}.sv-summary-item{margin-bottom:16px}.sv-summary-item>div:first-child{display:flex;justify-content:space-between;gap:10px;color:var(--sv-text);font-size:12px}.sv-summary-item span{color:var(--sv-muted);white-space:nowrap}.sv-progress{height:7px;margin-top:8px;border-radius:99px;background:rgba(255,255,255,.08);overflow:hidden}.sv-progress span{display:block;height:100%;border-radius:99px;background:linear-gradient(90deg,#2da8ff,#7c5cff)}.sv-quick-links{padding:0}.sv-quick-links a{display:flex;align-items:center;gap:12px;padding:14px;color:var(--sv-text);border-bottom:1px solid var(--sv-stroke)}.sv-quick-links a:last-child{border:0}.sv-quick-links a>i:first-child{width:28px;color:#51b9ff;font-size:18px}.sv-quick-links a>i:last-child{margin-left:auto;color:var(--sv-muted)}.sv-quick-links span{display:flex;flex-direction:column}.sv-quick-links small{color:var(--sv-muted)}@media(max-width:576px){.sv-toolbar>*{width:100%}.sv-panel-heading{align-items:flex-start;flex-direction:column}.sv-hero__title{font-size:23px}}
    </style>
@stop

@section('js')
<script>
    $('#fecha').on('change', function () { $('#formFiltroFecha').submit(); });
    $(document).on('click', '.delete-btn', function (e) {
        e.preventDefault();
        const form = $(this).closest('form');
        const nombre = $(this).data('name');
        Swal.fire({title:'¿Estás seguro?',text:'Se eliminará el dispositivo '+nombre+'.',icon:'warning',showCancelButton:true,confirmButtonColor:'#d33',cancelButtonColor:'#3085d6',confirmButtonText:'Sí, eliminar',cancelButtonText:'Cancelar'}).then((result) => { if (result.isConfirmed) form.submit(); });
    });
</script>
@stop
