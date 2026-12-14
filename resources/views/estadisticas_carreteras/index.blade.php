@extends('adminlte::page')

@section('title', 'Estadísticas Carreteras')

@section('content_header')
    <div class="sv-hero">
        <div class="sv-hero__inner">
            <div class="sv-hero__badge">
                <span class="sv-dot"></span>
                <span>Carreteras · Operativos · Puestas a Disposición</span>
            </div>

            <div class="sv-hero__title">
                Estadísticas Carreteras
            </div>

            <div class="sv-hero__subtitle">
                Coordinación del Agrupamiento de Seguridad Vial · Michoacán
            </div>
        </div>
    </div>
@stop

@section('content')
    <div class="row">
        <div class="col-12">
            <div class="sv-panel">
                <div class="sv-panel__title">
                    <i class="fa-solid fa-filter"></i> Filtros
                </div>

                <div class="sv-form">
                    <div class="sv-form__row">
                        <div class="sv-field">
                            <label>Unidad</label>
                            <select id="f_unidad" class="form-control form-control-sm" {{ $puedeFiltrarUnidades ? '' : 'disabled' }}>
                                @if($puedeFiltrarUnidades)
                                    <option value="0">Todas</option>
                                @endif
                                @foreach($unidadesFiltro as $unidad)
                                    <option value="{{ $unidad->id }}" {{ (int) $unidad->id === (int) $carreterasUnitId ? 'selected' : '' }}>
                                        {{ $unidad->nombre }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="sv-field">
                            <label>Desde</label>
                            <input type="date" id="f_desde" class="form-control form-control-sm">
                        </div>

                        <div class="sv-field">
                            <label>Hora desde</label>
                            <input type="time" id="f_hora_desde" class="form-control form-control-sm">
                        </div>

                        <div class="sv-field">
                            <label>Hasta</label>
                            <input type="date" id="f_hasta" class="form-control form-control-sm">
                        </div>

                        <div class="sv-field">
                            <label>Hora hasta</label>
                            <input type="time" id="f_hora_hasta" class="form-control form-control-sm">
                        </div>

                        <div class="sv-field">
                            <label>Delegación</label>
                            <select id="f_delegacion" class="form-control form-control-sm">
                                <option value="">Todas</option>
                                @foreach($delegaciones as $delegacion)
                                    <option value="{{ $delegacion->id }}">{{ $delegacion->nombre }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="sv-field">
                            <label>Destacamento</label>
                            <select id="f_destacamento" class="form-control form-control-sm">
                                <option value="">Todos</option>
                                @foreach($destacamentos as $destacamento)
                                    <option value="{{ $destacamento->id }}"
                                            data-unidad="{{ $destacamento->unidad_id ?? '' }}"
                                            data-delegacion="{{ $destacamento->delegacion_id ?? '' }}">
                                        {{ $destacamento->nombre }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="sv-field">
                            <label>Agrupar</label>
                            <select id="f_group" class="form-control form-control-sm">
                                <option value="day">Día</option>
                                <option value="month">Mes</option>
                            </select>
                        </div>

                        <div class="sv-field sv-field--actions">
                            <label>&nbsp;</label>
                            <button class="btn sv-btn w-100" id="btn_aplicar" type="button">
                                <i class="fas fa-sync-alt"></i> Aplicar
                            </button>
                        </div>
                    </div>

                    <div class="sv-form__row">
                        <div class="sv-field">
                            <label>Categoría</label>
                            <select id="f_categoria" class="form-control form-control-sm">
                                <option value="">Todas</option>
                                @foreach($categorias as $categoria)
                                    <option value="{{ $categoria->id }}" data-unidad="{{ $categoria->unidad_id }}">{{ $categoria->nombre }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="sv-field">
                            <label>Subcategoría</label>
                            <select id="f_subcategoria" class="form-control form-control-sm" disabled>
                                <option value="">Seleccione una categoría</option>
                                @foreach($subcategorias as $subcategoria)
                                    <option value="{{ $subcategoria->id }}"
                                        data-categoria="{{ $subcategoria->actividad_categoria_id }}"
                                        data-unidad="{{ $subcategoria->unidad_id }}">
                                        {{ $subcategoria->nombre }}
                                    </option>
                                @endforeach
                            </select>
                        </div>

                        <div class="sv-field">
                            <label>Artículo</label>
                            <select id="f_articulo" class="form-control form-control-sm">
                                <option value="">Todos</option>
                                @foreach($articulos as $articulo)
                                    <option value="{{ $articulo }}">Artículo {{ $articulo }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="sv-field">
                            <label>Municipio</label>
                            <select id="f_municipio" class="form-control form-control-sm">
                                <option value="">Todos</option>
                                @foreach($municipios as $municipio)
                                    <option value="{{ $municipio }}">{{ $municipio }}</option>
                                @endforeach
                            </select>
                        </div>

                        <div class="sv-field">
                            <label>Edad mínima</label>
                            <input type="number" id="f_edad_min" class="form-control form-control-sm" min="0" max="130" placeholder="0">
                        </div>

                        <div class="sv-field">
                            <label>Edad máxima</label>
                            <input type="number" id="f_edad_max" class="form-control form-control-sm" min="0" max="130" placeholder="130">
                        </div>

                        <div class="sv-field">
                            <label>Tipo de Puesta</label>
                            <input type="text" id="f_tipo_puesta" class="form-control form-control-sm" placeholder="PERSONA, VEHÍCULO...">
                        </div>

                        <div class="sv-field">
                            <label>Motivo de Puesta</label>
                            <input type="text" id="f_motivo" class="form-control form-control-sm" placeholder="ROBO, DELITO...">
                        </div>
                    </div>

                    <div class="sv-form__row sv-form__row--small">
                        <div class="sv-field sv-field--wide">
                            <label>Búsqueda general</label>
                            <input
                                type="text"
                                id="f_q"
                                class="form-control form-control-sm"
                                placeholder="Ej: tramo, descripción, policía, motivo, nombre..."
                            >
                        </div>

                        <div class="sv-field">
                            <label>Listado</label>
                            <select id="f_listado" class="form-control form-control-sm">
                                <option value="actividades">Actividades</option>
                                <option value="operativos">Operativos</option>
                                <option value="puestas-disposicion">Puestas a disposición</option>
                            </select>
                        </div>

                        <div class="sv-field">
                            <label>&nbsp;</label>
                            <a class="btn sv-btn sv-btn--ghost w-100" id="btn_export_actividades" href="#" target="_blank">
                                <i class="fa-solid fa-file-csv"></i> Actividades CSV
                            </a>
                        </div>

                        <div class="sv-field">
                            <label>&nbsp;</label>
                            <a class="btn sv-btn sv-btn--ghost w-100" id="btn_export_operativos" href="#" target="_blank">
                                <i class="fa-solid fa-file-csv"></i> Operativos CSV
                            </a>
                        </div>

                        <div class="sv-field">
                            <label>&nbsp;</label>
                            <a class="btn sv-btn sv-btn--ghost w-100" id="btn_export_puestas" href="#" target="_blank">
                                <i class="fa-solid fa-file-csv"></i> Puestas CSV
                            </a>
                        </div>
                    </div>

                    <div class="sv-hint">
                        * Superadmin y la Unidad 3 pueden consultar cualquier unidad aun entrando desde este submenú. Los demás usuarios permanecen limitados a su unidad. Categoría, subcategoría, artículo, municipio y edad se aplican a actividades y a puestas vinculadas.
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-2 col-md-4 col-12">
            <div class="sv-kpi">
                <div class="sv-kpi__icon bg-info"><i class="fa-solid fa-clipboard-list"></i></div>
                <div class="sv-kpi__body">
                    <div class="sv-kpi__label">Actividades</div>
                    <div class="sv-kpi__value" id="k_actividades">—</div>
                </div>
            </div>
        </div>

        <div class="col-lg-2 col-md-4 col-12">
            <div class="sv-kpi">
                <div class="sv-kpi__icon bg-maroon"><i class="fa-solid fa-shield-halved"></i></div>
                <div class="sv-kpi__body">
                    <div class="sv-kpi__label">Operativos</div>
                    <div class="sv-kpi__value" id="k_operativos">—</div>
                </div>
            </div>
        </div>

        <div class="col-lg-2 col-md-4 col-12">
            <div class="sv-kpi">
                <div class="sv-kpi__icon bg-teal"><i class="fas fa-gavel"></i></div>
                <div class="sv-kpi__body">
                    <div class="sv-kpi__label">Puestas</div>
                    <div class="sv-kpi__value" id="k_puestas">—</div>
                </div>
            </div>
        </div>

        <div class="col-lg-2 col-md-4 col-12">
            <div class="sv-kpi">
                <div class="sv-kpi__icon bg-navy"><i class="fa-solid fa-users"></i></div>
                <div class="sv-kpi__body">
                    <div class="sv-kpi__label">Personas</div>
                    <div class="sv-kpi__value" id="k_personas">—</div>
                </div>
            </div>
        </div>

        <div class="col-lg-2 col-md-4 col-12">
            <div class="sv-kpi">
                <div class="sv-kpi__icon bg-purple"><i class="fa-solid fa-car-side"></i></div>
                <div class="sv-kpi__body">
                    <div class="sv-kpi__label">Vehículos</div>
                    <div class="sv-kpi__value" id="k_vehiculos">—</div>
                </div>
            </div>
        </div>

        <div class="col-lg-2 col-md-4 col-12">
            <div class="sv-kpi">
                <div class="sv-kpi__icon bg-olive"><i class="fa-solid fa-box-open"></i></div>
                <div class="sv-kpi__body">
                    <div class="sv-kpi__label">Objetos</div>
                    <div class="sv-kpi__value" id="k_objetos">—</div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-lg-6 col-12">
            <div class="sv-panel">
                <div class="sv-panel__title">
                    <i class="fa-solid fa-chart-line"></i> Actividades en el tiempo
                </div>
                <div class="sv-panel__body">
                    <canvas id="ch_actividades_time" height="140"></canvas>
                </div>
            </div>
        </div>

        <div class="col-lg-6 col-12">
            <div class="sv-panel">
                <div class="sv-panel__title">
                    <i class="fa-solid fa-chart-line"></i> Operativos en el tiempo
                </div>
                <div class="sv-panel__body">
                    <canvas id="ch_operativos_time" height="140"></canvas>
                </div>
            </div>
        </div>

        <div class="col-lg-6 col-12">
            <div class="sv-panel">
                <div class="sv-panel__title">
                    <i class="fa-solid fa-chart-line"></i> Puestas en el tiempo
                </div>
                <div class="sv-panel__body">
                    <canvas id="ch_puestas_time" height="140"></canvas>
                </div>
            </div>
        </div>

        <div class="col-lg-6 col-12">
            <div class="sv-panel">
                <div class="sv-panel__title">
                    <i class="fa-solid fa-chart-pie"></i> Tipos de Puesta
                </div>
                <div class="sv-panel__body">
                    <canvas id="ch_tipo_puesta" height="140"></canvas>
                </div>
            </div>
        </div>

        <div class="col-lg-6 col-12">
            <div class="sv-panel">
                <div class="sv-panel__title">
                    <i class="fa-solid fa-chart-pie"></i> Calidad de Personas
                </div>
                <div class="sv-panel__body">
                    <canvas id="ch_calidad_persona" height="140"></canvas>
                </div>
            </div>
        </div>

        <div class="col-lg-6 col-12">
            <div class="sv-panel">
                <div class="sv-panel__title">
                    <i class="fa-solid fa-chart-bar"></i> Motivos de Puesta
                </div>
                <div class="sv-panel__body">
                    <canvas id="ch_motivo" height="140"></canvas>
                </div>
            </div>
        </div>

        <div class="col-lg-6 col-12">
            <div class="sv-panel">
                <div class="sv-panel__title">
                    <i class="fa-solid fa-chart-bar"></i> Tipos de Objeto
                </div>
                <div class="sv-panel__body">
                    <canvas id="ch_tipo_objeto" height="140"></canvas>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="sv-panel">
                <div class="sv-panel__title d-flex justify-content-between align-items-center">
                    <span><i class="fa-solid fa-ranking-star"></i> Elementos con más puestas a disposición</span>
                    <span class="text-muted small">Seleccione un elemento para consultar sus puestas</span>
                </div>

                <div class="sv-panel__body">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead>
                                <tr>
                                    <th style="width: 80px;">Lugar</th>
                                    <th>Elemento</th>
                                    <th style="width: 130px;" class="text-center">Puestas</th>
                                    <th style="width: 170px;"></th>
                                </tr>
                            </thead>
                            <tbody id="tb_elementos">
                                <tr>
                                    <td colspan="4" class="text-center text-muted">Sin datos…</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-12">
            <div class="sv-panel">
                <div class="sv-panel__title d-flex justify-content-between align-items-center">
                    <span><i class="fa-solid fa-list"></i> Drilldown</span>
                    <div class="d-flex align-items-center">
                        <span id="drilldown_title" class="text-muted small">Listado de Operativos</span>
                        <button
                            id="btn_limpiar_elemento"
                            class="btn btn-sm sv-btn sv-btn--ghost ml-2 d-none"
                            type="button"
                        >
                            <i class="fa-solid fa-xmark"></i> Ver todos
                        </button>
                    </div>
                </div>

                <div class="sv-panel__body">
                    <div class="table-responsive">
                        <table class="table table-sm table-hover mb-0">
                            <thead id="tb_head">
                                <tr>
                                    <th>UUID</th>
                                    <th>Fecha</th>
                                    <th>Hora</th>
                                    <th>Descripción</th>
                                    <th>Operativos</th>
                                    <th></th>
                                </tr>
                            </thead>
                            <tbody id="tb_data">
                                <tr><td colspan="6" class="text-center text-muted">Sin datos…</td></tr>
                            </tbody>
                        </table>
                    </div>

                    <div class="sv-pager">
                        <button class="btn sv-btn sv-btn--ghost" id="btn_prev" type="button">
                            <i class="fa-solid fa-chevron-left"></i>
                        </button>
                        <div class="sv-pager__info" id="pg_info">—</div>
                        <button class="btn sv-btn sv-btn--ghost" id="btn_next" type="button">
                            <i class="fa-solid fa-chevron-right"></i>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>
@stop

@section('css')
<link rel="stylesheet" href="{{ asset('css/sv-dashboard.css') }}">
@stop

@section('js')
<script src="https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js"></script>
<script>
(function(){
    const base = "{{ url('estadisticas-carreteras') }}";
    let page = 1;
    let lastPage = 1;
    let selectedElemento = '';

    const el = (id) => document.getElementById(id);
    const val = (id) => {
        const n = el(id);
        return n ? String(n.value ?? '').trim() : '';
    };

    function qsFromFilters(extra = {}){
        const params = new URLSearchParams();

        const desde = val('f_desde');
        const hora_desde = val('f_hora_desde');
        const hasta = val('f_hasta');
        const hora_hasta = val('f_hora_hasta');
        const unidad_org_id = val('f_unidad');
        const delegacion_id = val('f_delegacion');
        const group = val('f_group');
        const q = val('f_q');
        const tipo_puesta = val('f_tipo_puesta');
        const motivo = val('f_motivo');
        const destacamento_id = val('f_destacamento');
        const actividad_categoria_id = val('f_categoria');
        const actividad_subcategoria_id = val('f_subcategoria');
        const articulo = val('f_articulo');
        const municipio = val('f_municipio');
        const edad_min = val('f_edad_min');
        const edad_max = val('f_edad_max');

        if (desde) params.set('desde', desde);
        if (hora_desde) params.set('hora_desde', hora_desde);
        if (hasta) params.set('hasta', hasta);
        if (hora_hasta) params.set('hora_hasta', hora_hasta);
        if (unidad_org_id !== '') params.set('unidad_org_id', unidad_org_id);
        if (delegacion_id) params.set('delegacion_id', delegacion_id);
        if (group) params.set('group', group);
        if (q) params.set('q', q);
        if (tipo_puesta) params.set('tipo_puesta', tipo_puesta);
        if (motivo) params.set('motivo', motivo);
        if (destacamento_id) params.set('destacamento_id', destacamento_id);
        if (actividad_categoria_id) params.set('actividad_categoria_id', actividad_categoria_id);
        if (actividad_subcategoria_id) params.set('actividad_subcategoria_id', actividad_subcategoria_id);
        if (articulo) params.set('articulo', articulo);
        if (municipio) params.set('municipio', municipio);
        if (edad_min) params.set('edad_min', edad_min);
        if (edad_max) params.set('edad_max', edad_max);

        for (const k in extra){
            if (extra[k] !== null && extra[k] !== undefined && String(extra[k]).trim() !== ''){
                params.set(k, extra[k]);
            }
        }

        return params.toString();
    }

    async function getJson(path, extra = {}){
        const qs = qsFromFilters(extra);
        const bust = `_=${Date.now()}`;

        const url = qs
            ? `${base}/${path}?${qs}&${bust}`
            : `${base}/${path}?${bust}`;

        const res = await fetch(url, {
            headers: { 'Accept': 'application/json' },
            cache: 'no-store'
        });

        if (!res.ok) throw new Error(`HTTP ${res.status} en ${path}`);
        return await res.json();
    }

    function setExportLinks(){
        const qs = qsFromFilters();

        const a1 = el('btn_export_actividades');
        if (a1){
            a1.href = qs ? `${base}/export/actividades?${qs}` : `${base}/export/actividades`;
        }

        const a2 = el('btn_export_operativos');
        if (a2){
            a2.href = qs ? `${base}/export/operativos?${qs}` : `${base}/export/operativos`;
        }

        const a3 = el('btn_export_puestas');
        if (a3){
            a3.href = qs ? `${base}/export/puestas-disposicion?${qs}` : `${base}/export/puestas-disposicion`;
        }
    }

    function wireExportLinkUpdates(){
        const ids = [
            'f_desde','f_hora_desde','f_hasta','f_hora_hasta','f_unidad',
            'f_delegacion','f_destacamento','f_categoria','f_subcategoria',
            'f_articulo','f_municipio','f_group','f_q','f_edad_min','f_edad_max',
            'f_tipo_puesta','f_motivo','f_listado'
        ];

        ids.forEach(id => {
            const n = el(id);
            if (!n) return;

            n.addEventListener('change', setExportLinks);

            if (n.tagName === 'INPUT' && (n.type === 'text' || n.type === 'search' || n.type === 'number')){
                n.addEventListener('keyup', setExportLinks);
            }
        });
    }

    function syncCategoryOptions(){
        const select = el('f_categoria');
        if (!select) return;
        const unidad = val('f_unidad');

        Array.from(select.options).forEach(option => {
            if (!option.value) return;
            const optionUnit = option.dataset.unidad || '';
            const visible = unidad === '0' || optionUnit === '' || optionUnit === unidad;
            option.hidden = !visible;
            option.disabled = !visible;
        });

        if (select.selectedOptions[0]?.disabled) select.value = '';
        syncSubcategoryOptions();
    }

    function syncSubcategoryOptions(){
        const select = el('f_subcategoria');
        if (!select) return;
        const categoria = val('f_categoria');
        const unidad = val('f_unidad');

        select.disabled = categoria === '';
        Array.from(select.options).forEach(option => {
            if (!option.value) return;
            const sameCategory = option.dataset.categoria === categoria;
            const optionUnit = option.dataset.unidad || '';
            const sameUnit = unidad === '0' || optionUnit === '' || optionUnit === unidad;
            const visible = sameCategory && sameUnit;
            option.hidden = !visible;
            option.disabled = !visible;
        });

        if (select.selectedOptions[0]?.disabled || categoria === '') select.value = '';
        select.options[0].textContent = categoria === '' ? 'Seleccione una categoría' : 'Todas';
    }

    function syncDetachmentOptions(){
        const select = el('f_destacamento');
        if (!select) return;
        const unidad = val('f_unidad');
        const delegacion = val('f_delegacion');

        Array.from(select.options).forEach(option => {
            if (!option.value) return;
            const sameUnit = unidad === '0' || option.dataset.unidad === unidad;
            const sameDelegation = delegacion === '' || option.dataset.delegacion === delegacion;
            const visible = sameUnit && sameDelegation;
            option.hidden = !visible;
            option.disabled = !visible;
        });

        if (select.selectedOptions[0]?.disabled) select.value = '';
    }

    let chActividades = null;
    let chOperativos = null;
    let chPuestas = null;
    let chTipoPuesta = null;
    let chCalidadPersona = null;
    let chMotivo = null;
    let chTipoObjeto = null;

    function mountOrUpdateChart(canvasId, chartRef, type, labels, data){
        const canvas = el(canvasId);
        if (!canvas) return chartRef;

        if (chartRef){
            chartRef.data.labels = labels;
            chartRef.data.datasets[0].data = data;
            chartRef.update();
            return chartRef;
        }

        return new Chart(canvas, {
            type,
            data: {
                labels,
                datasets: [{ label: 'Total', data }]
            },
            options: {
                responsive: true,
                maintainAspectRatio: false,
                plugins: { legend: { display: false } },
                scales: (type === 'pie' || type === 'doughnut') ? {} : {
                    x: {
                        ticks: { color: 'rgba(234,240,255,.75)' },
                        grid: { color: 'rgba(255,255,255,.08)' }
                    },
                    y: {
                        ticks: { color: 'rgba(234,240,255,.75)' },
                        grid: { color: 'rgba(255,255,255,.08)' }
                    }
                }
            }
        });
    }

    function escapeHtml(str){
        return String(str ?? '')
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function currentListado(){
        return val('f_listado') || 'actividades';
    }

    function renderTableHead(mode){
        const th = el('tb_head');
        const title = el('drilldown_title');
        if (!th) return;

        const clearButton = el('btn_limpiar_elemento');
        if (clearButton) {
            clearButton.classList.toggle('d-none', mode !== 'puestas-disposicion' || !selectedElemento);
        }

        if (mode === 'actividades'){
            th.innerHTML = `
                <tr>
                    <th>Fecha</th>
                    <th>Categoría</th>
                    <th>Subcategoría</th>
                    <th>Destacamento</th>
                    <th class="text-center">Cantidad</th>
                    <th></th>
                </tr>
            `;
            if (title) title.textContent = 'Listado de Actividades de Carreteras';
            return;
        }

        if (mode === 'operativos'){
            th.innerHTML = `
                <tr>
                    <th>UUID</th>
                    <th>Fecha</th>
                    <th>Hora</th>
                    <th>Descripción</th>
                    <th>Operativos</th>
                    <th></th>
                </tr>
            `;
            if (title) title.textContent = 'Listado de Operativos';
            return;
        }

        th.innerHTML = `
            <tr>
                <th>No.</th>
                <th>Fecha</th>
                <th>Elemento</th>
                <th>Motivo</th>
                <th>Personas</th>
                <th>Vehículos</th>
                <th>Objetos</th>
                <th></th>
            </tr>
        `;
        if (title) {
            title.textContent = selectedElemento
                ? `Puestas de ${selectedElemento}`
                : 'Listado de Puestas a Disposición';
        }
    }

    function renderActividadesTable(paginated){
        const tb = el('tb_data');
        if (!tb) return;

        if (!paginated || !paginated.data || paginated.data.length === 0){
            tb.innerHTML = `<tr><td colspan="6" class="text-center text-muted">Sin actividades para los filtros seleccionados.</td></tr>`;
            if (el('pg_info')) el('pg_info').textContent = '—';
            lastPage = 1;
            return;
        }

        tb.innerHTML = paginated.data.map(r => `
            <tr>
                <td>${escapeHtml(r.fecha ?? '')}</td>
                <td>${escapeHtml(r.categoria ?? 'SIN CATEGORÍA')}</td>
                <td>${escapeHtml(r.subcategoria ?? 'SIN SUBCATEGORÍA')}</td>
                <td>${escapeHtml(r.destacamento ?? 'GENERAL')}</td>
                <td class="text-center"><span class="badge badge-info px-3 py-2">${escapeHtml(r.cantidad ?? 0)}</span></td>
                <td class="text-right">
                    <a class="btn btn-sm sv-btn" href="{{ url('actividades') }}/${encodeURIComponent(r.id)}">
                        <i class="fa-solid fa-eye"></i>
                    </a>
                </td>
            </tr>
        `).join('');

        page = paginated.current_page || 1;
        lastPage = paginated.last_page || 1;
        if (el('pg_info')) el('pg_info').textContent = `Página ${page} de ${lastPage} · ${paginated.total} registros`;
    }

    function renderOperativosTable(paginated){
        const tb = el('tb_data');
        if (!tb) return;

        if (!paginated || !paginated.data || paginated.data.length === 0){
            tb.innerHTML = `<tr><td colspan="6" class="text-center text-muted">Sin datos…</td></tr>`;
            if (el('pg_info')) el('pg_info').textContent = '—';
            lastPage = 1;
            return;
        }

        const rows = paginated.data.map(r => {
            const link = "{{ url('operativos') }}/" + encodeURIComponent(r.captura_uuid);

            return `
                <tr>
                    <td>${escapeHtml(r.captura_uuid ?? '')}</td>
                    <td>${escapeHtml(r.fecha ?? '')}</td>
                    <td>${escapeHtml(r.hora ?? '')}</td>
                    <td>${escapeHtml(r.descripcion ?? r.lugar ?? '')}</td>
                    <td>${escapeHtml(r.total_operativos ?? 0)}</td>
                    <td class="text-right">
                        <a class="btn btn-sm sv-btn" href="${link}">
                            <i class="fa-solid fa-eye"></i>
                        </a>
                    </td>
                </tr>
            `;
        }).join('');

        tb.innerHTML = rows;

        page = paginated.current_page || 1;
        lastPage = paginated.last_page || 1;
        if (el('pg_info')) el('pg_info').textContent = `Página ${page} de ${lastPage} · ${paginated.total} registros`;
    }

    function renderPuestasTable(paginated){
        const tb = el('tb_data');
        if (!tb) return;

        if (!paginated || !paginated.data || paginated.data.length === 0){
            tb.innerHTML = `<tr><td colspan="8" class="text-center text-muted">Sin datos…</td></tr>`;
            if (el('pg_info')) el('pg_info').textContent = '—';
            lastPage = 1;
            return;
        }

        const rows = paginated.data.map(r => {
            const link = "{{ url('puestas-disposicion') }}/" + r.id;

            return `
                <tr>
                    <td>${escapeHtml(r.numero_puesta ?? '')}</td>
                    <td>${escapeHtml(r.fecha_puesta ?? '')}</td>
                    <td>${escapeHtml(r.nombre_policia ?? '')}</td>
                    <td>${escapeHtml(r.motivo ?? '')}</td>
                    <td>${escapeHtml(r.total_personas ?? 0)}</td>
                    <td>${escapeHtml(r.total_vehiculos ?? 0)}</td>
                    <td>${escapeHtml(r.total_objetos ?? 0)}</td>
                    <td class="text-right">
                        <a class="btn btn-sm sv-btn" href="${link}">
                            <i class="fa-solid fa-eye"></i>
                        </a>
                    </td>
                </tr>
            `;
        }).join('');

        tb.innerHTML = rows;

        page = paginated.current_page || 1;
        lastPage = paginated.last_page || 1;
        if (el('pg_info')) el('pg_info').textContent = `Página ${page} de ${lastPage} · ${paginated.total} registros`;
    }

    async function loadDrilldown(){
        const mode = currentListado();
        renderTableHead(mode);

        if (mode === 'actividades'){
            const data = await getJson('actividades', { page });
            renderActividadesTable(data);
            return;
        }

        if (mode === 'operativos'){
            const data = await getJson('operativos', { page });
            renderOperativosTable(data);
            return;
        }

        const data = await getJson('puestas-disposicion', {
            page,
            elemento: selectedElemento
        });
        renderPuestasTable(data);
    }

    function renderElementosRanking(rows){
        const tb = el('tb_elementos');
        if (!tb) return;

        if (!rows || rows.length === 0){
            tb.innerHTML = `<tr><td colspan="4" class="text-center text-muted">No hay puestas a disposición para los filtros seleccionados.</td></tr>`;
            return;
        }

        tb.innerHTML = rows.map((r, index) => {
            const elemento = String(r.label ?? '');
            const encodedElemento = encodeURIComponent(elemento);
            const icon = index === 0
                ? '<i class="fa-solid fa-trophy text-warning"></i>'
                : `<span class="text-muted">${index + 1}</span>`;

            return `
                <tr>
                    <td class="text-center">${icon}</td>
                    <td><strong>${escapeHtml(elemento)}</strong></td>
                    <td class="text-center"><span class="badge badge-info px-3 py-2">${escapeHtml(r.total ?? 0)}</span></td>
                    <td class="text-right">
                        <button
                            type="button"
                            class="btn btn-sm sv-btn js-ver-puestas-elemento"
                            data-elemento="${encodedElemento}"
                        >
                            <i class="fa-solid fa-eye"></i> Ver puestas
                        </button>
                    </td>
                </tr>
            `;
        }).join('');
    }

    async function loadAll(){
        setExportLinks();

        const k = await getJson('kpis');

        if (el('k_actividades')) el('k_actividades').textContent = (k.totales?.actividades ?? 0);
        if (el('k_operativos')) el('k_operativos').textContent = (k.totales?.operativos ?? 0);
        if (el('k_puestas')) el('k_puestas').textContent = (k.totales?.puestas_disposicion ?? 0);
        if (el('k_personas')) el('k_personas').textContent = (k.totales?.personas ?? 0);
        if (el('k_vehiculos')) el('k_vehiculos').textContent = (k.totales?.vehiculos ?? 0);
        if (el('k_objetos')) el('k_objetos').textContent = (k.totales?.objetos ?? 0);
        renderElementosRanking((k.top?.elemento || []).slice(0, 20));

        const actividadesTime = await getJson('series/actividades');
        chActividades = mountOrUpdateChart(
            'ch_actividades_time',
            chActividades,
            'bar',
            (actividadesTime.series || []).map(r => r.x),
            (actividadesTime.series || []).map(r => Number(r.y || 0))
        );

        const operativosTime = await getJson('series/operativos');
        chOperativos = mountOrUpdateChart(
            'ch_operativos_time',
            chOperativos,
            'bar',
            (operativosTime.series || []).map(r => r.x),
            (operativosTime.series || []).map(r => Number(r.y || 0))
        );

        const puestasTime = await getJson('series/puestas-disposicion');
        chPuestas = mountOrUpdateChart(
            'ch_puestas_time',
            chPuestas,
            'bar',
            (puestasTime.series || []).map(r => r.x),
            (puestasTime.series || []).map(r => Number(r.y || 0))
        );

        const tipoPuesta = (k.top?.tipo_puesta || []).slice(0, 10);
        chTipoPuesta = mountOrUpdateChart(
            'ch_tipo_puesta',
            chTipoPuesta,
            'doughnut',
            tipoPuesta.map(r => r.label),
            tipoPuesta.map(r => Number(r.total || 0))
        );

        const calidadPersona = (k.top?.calidad_persona || []).slice(0, 10);
        chCalidadPersona = mountOrUpdateChart(
            'ch_calidad_persona',
            chCalidadPersona,
            'doughnut',
            calidadPersona.map(r => r.label),
            calidadPersona.map(r => Number(r.total || 0))
        );

        const motivo = (k.top?.motivo || []).slice(0, 10);
        chMotivo = mountOrUpdateChart(
            'ch_motivo',
            chMotivo,
            'bar',
            motivo.map(r => r.label),
            motivo.map(r => Number(r.total || 0))
        );

        const tipoObjeto = (k.top?.tipo_objeto || []).slice(0, 10);
        chTipoObjeto = mountOrUpdateChart(
            'ch_tipo_objeto',
            chTipoObjeto,
            'bar',
            tipoObjeto.map(r => r.label),
            tipoObjeto.map(r => Number(r.total || 0))
        );

        await loadDrilldown();
    }

    const btnAplicar = el('btn_aplicar');
    if (btnAplicar){
        btnAplicar.addEventListener('click', async function(e){
            e.preventDefault();
            page = 1;
            selectedElemento = '';
            await loadAll();
        });
    }

    const listado = el('f_listado');
    if (listado){
        listado.addEventListener('change', async function(){
            page = 1;
            selectedElemento = '';
            await loadDrilldown();
            setExportLinks();
        });
    }

    el('f_unidad')?.addEventListener('change', function(){
        syncCategoryOptions();
        syncDetachmentOptions();
    });
    el('f_delegacion')?.addEventListener('change', syncDetachmentOptions);
    el('f_categoria')?.addEventListener('change', syncSubcategoryOptions);

    const elementosTable = el('tb_elementos');
    if (elementosTable){
        elementosTable.addEventListener('click', async function(e){
            const button = e.target.closest('.js-ver-puestas-elemento');
            if (!button) return;

            selectedElemento = decodeURIComponent(button.dataset.elemento || '');
            page = 1;

            if (el('f_listado')) el('f_listado').value = 'puestas-disposicion';

            await loadDrilldown();
            el('drilldown_title')?.scrollIntoView({ behavior: 'smooth', block: 'center' });
        });
    }

    const btnLimpiarElemento = el('btn_limpiar_elemento');
    if (btnLimpiarElemento){
        btnLimpiarElemento.addEventListener('click', async function(){
            selectedElemento = '';
            page = 1;
            await loadDrilldown();
        });
    }

    const btnPrev = el('btn_prev');
    if (btnPrev){
        btnPrev.addEventListener('click', async function(e){
            e.preventDefault();
            if (page <= 1) return;
            page--;
            await loadDrilldown();
        });
    }

    const btnNext = el('btn_next');
    if (btnNext){
        btnNext.addEventListener('click', async function(e){
            e.preventDefault();
            if (page >= lastPage) return;
            page++;
            await loadDrilldown();
        });
    }

    function setDefaultDates(){
        const today = new Date();
        const yyyy = today.getFullYear();
        const mm = String(today.getMonth() + 1).padStart(2, '0');
        const dd = String(today.getDate()).padStart(2, '0');

        const end = `${yyyy}-${mm}-${dd}`;

        const start = `${yyyy}-01-01`;

        if (el('f_desde')) el('f_desde').value = start;
        if (el('f_hasta')) el('f_hasta').value = end;
    }

    setDefaultDates();
    syncCategoryOptions();
    syncDetachmentOptions();
    wireExportLinkUpdates();
    setExportLinks();
    loadAll().catch(err => console.error('SV CARRETERAS DASH ERROR:', err));
})();
</script>
@stop
