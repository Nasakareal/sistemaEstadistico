@extends('adminlte::page')

@section('title', 'Radar operativo de riesgo vial')

@section('content_header')
    <div class="risk-header">
        <div>
            <p class="risk-kicker">Prevencion basada en evidencia</p>
            <h1>Radar operativo de riesgo vial</h1>
        </div>
        <div class="risk-header-meta">
            <span>{{ number_format((int) ($hechosConCoordenada ?? 0)) }} hechos georreferenciados</span>
            <span>{{ (int) ($diasDisponibles ?? 0) }} dias de historia</span>
            <span>{{ number_format((int) ($wazeRecientes ?? 0)) }} Waze recientes</span>
        </div>
    </div>
@stop

@section('content')
<div class="risk-shell" id="riskConsole">
    <section class="risk-toolbar" aria-label="Filtros del radar operativo">
        <div class="risk-preset-group" aria-label="Periodos rapidos de historia">
            <button type="button" data-preset="30">30d</button>
            <button type="button" data-preset="90">90d</button>
            <button type="button" data-preset="180" class="is-active">180d</button>
            <button type="button" data-preset="todo">Todo</button>
        </div>

        <label class="risk-field">
            <span>Desde</span>
            <input type="date" id="desde" class="form-control" value="{{ $fechaInicio }}"
                   min="{{ $fechaMin ?? '' }}" max="{{ $fechaMax ?? '' }}" aria-describedby="help-fechas">
        </label>

        <label class="risk-field">
            <span>Hasta</span>
            <input type="date" id="hasta" class="form-control" value="{{ $fechaFin }}"
                   min="{{ $fechaMin ?? '' }}" max="{{ $fechaMax ?? '' }}" aria-describedby="help-fechas">
            <small id="help-fechas" class="sr-only">Periodo historico usado para estimar el indice. La fecha inicial no puede ser posterior a la final.</small>
        </label>

        <label class="risk-field compact">
            <span title="Horas futuras que se priorizan segun el patron historico de la hora actual.">Horizonte <i aria-hidden="true">ⓘ</i></span>
            <select id="horizonte" class="form-control" aria-describedby="help-horizonte">
                <option value="1">1 h</option>
                <option value="3" selected>3 h</option>
                <option value="6">6 h</option>
                <option value="12">12 h</option>
            </select>
            <small id="help-horizonte" class="sr-only">Horas futuras consideradas por el radar; no representa una certeza de que ocurrira un choque.</small>
        </label>

        <label class="risk-field compact">
            <span title="Antiguedad maxima de alertas Waze incorporadas como evidencia en vivo.">Waze <i aria-hidden="true">ⓘ</i></span>
            <select id="wazeHoras" class="form-control" aria-describedby="help-waze">
                <option value="4">4 h</option>
                <option value="8">8 h</option>
                <option value="12">12 h</option>
                <option value="24" selected>24 h</option>
                <option value="72">72 h</option>
                <option value="168">7 d</option>
            </select>
            <small id="help-waze" class="sr-only">Antiguedad maxima de alertas Waze incorporadas como evidencia en vivo.</small>
        </label>

        <label class="risk-field compact">
            <span title="Minutos recientes usados para dar mayor peso a la senal Waze.">Ventana viva <i aria-hidden="true">ⓘ</i></span>
            <select id="ventana" class="form-control" aria-describedby="help-ventana">
                <option value="30">30 m</option>
                <option value="60" selected>60 m</option>
                <option value="120">120 m</option>
                <option value="240">240 m</option>
            </select>
            <small id="help-ventana" class="sr-only">Minutos recientes usados para dar mayor peso a la senal Waze.</small>
        </label>

        <label class="risk-field compact">
            <span title="Tamano de las celdas. Mayor detalle requiere mas datos y procesamiento.">Resolucion <i aria-hidden="true">ⓘ</i></span>
            <select id="precision" class="form-control" aria-describedby="help-precision">
                <option value="2">Regional</option>
                <option value="3" selected>Operativa</option>
                <option value="4">Calle</option>
            </select>
            <small id="help-precision" class="sr-only">Regional agrupa aproximadamente por kilometro, operativa por cien metros y calle por decenas de metros.</small>
        </label>

        <label class="risk-field compact">
            <span title="Numero maximo de celdas priorizadas que se muestran.">Prioridades <i aria-hidden="true">ⓘ</i></span>
            <select id="limite" class="form-control" aria-describedby="help-limite">
                <option value="30">30</option>
                <option value="50" selected>50</option>
                <option value="80">80</option>
                <option value="120">120</option>
            </select>
            <small id="help-limite" class="sr-only">Numero maximo de celdas priorizadas que se muestran.</small>
        </label>

        <div class="risk-layer-toggles" aria-label="Capas">
            <label><input type="checkbox" id="verRiesgo" checked> Riesgo</label>
            <label><input type="checkbox" id="verWaze" checked> Waze</label>
            <label><input type="checkbox" id="verHechos"> Historico</label>
            <label><input type="checkbox" id="verMatches"> Matches</label>
        </div>

        <div class="risk-actions">
            <button type="button" class="btn risk-primary" id="btnCargar">
                <i class="fa-solid fa-rotate"></i>
                <span>Actualizar</span>
            </button>
            <button type="button" class="btn risk-secondary" id="btnVista" aria-label="Centrar mapa">
                <i class="fa-solid fa-crosshairs"></i>
            </button>
            <button type="button" class="btn risk-secondary" id="btnFullscreen" aria-label="Pantalla completa">
                <i class="fa-solid fa-expand"></i>
            </button>
            <button type="button" class="btn risk-secondary" id="btnCompartir" aria-label="Copiar enlace de esta vista" title="Copiar enlace de esta vista">
                <i class="fa-solid fa-link" aria-hidden="true"></i>
            </button>
        </div>
    </section>

    <section class="risk-kpi-strip" aria-label="Indicadores predictivos">
        <div class="risk-kpi danger">
            <span>Indice maximo</span>
            <strong id="k_top">0</strong>
            <small id="k_top_label">Indice 0–100</small>
        </div>
        <div class="risk-kpi warn">
            <span>Zonas altas</span>
            <strong id="k_zonas">0</strong>
            <small>prioridad</small>
        </div>
        <div class="risk-kpi">
            <span>Hechos</span>
            <strong id="k_hechos">0</strong>
            <small id="k_periodo">periodo</small>
        </div>
        <div class="risk-kpi live">
            <span>Waze</span>
            <strong id="k_waze">0</strong>
            <small><span id="k_jams">0</span> jams / <span id="k_accidents">0</span> acc.</small>
        </div>
        <div class="risk-kpi signal">
            <span>Calidad de evidencia</span>
            <strong id="k_matches">0</strong>
            <small id="k_hora">hora base</small>
        </div>
        <div class="risk-status" id="status-sub" role="status" aria-live="polite" aria-atomic="true">Listo para analizar.</div>
    </section>

    <section class="risk-feedback" id="risk-feedback" role="alert" hidden>
        <span id="risk-feedback-text">No se pudo actualizar el radar.</span>
        <button type="button" id="btnRetry" class="btn btn-sm">Reintentar</button>
    </section>

    <div class="risk-workspace" id="riskWorkspace">
        <main class="risk-map-panel">
            <div id="map" class="risk-map" role="region" tabindex="0"
                 aria-label="Mapa interactivo de prioridades de riesgo vial"
                 aria-describedby="map-help"></div>
            <p id="map-help" class="sr-only">Las celdas rectangulares representan el indice de riesgo. La lista de prioridad operativa permite navegar las zonas con teclado.</p>
            <div class="risk-legend" role="list" aria-label="Leyenda del mapa">
                <span role="listitem"><i class="cell critical"></i>Celda critica</span>
                <span role="listitem"><i class="cell high"></i>Celda alta</span>
                <span role="listitem"><i class="cell watch"></i>Vigilancia</span>
                <span role="listitem"><i class="cell latent"></i>Latente</span>
                <span role="listitem"><i class="source history"></i>Historico</span>
                <span role="listitem"><i class="source waze"></i>Waze</span>
                <span role="listitem"><i class="source match"></i>Match</span>
            </div>
        </main>

        <aside class="risk-side-panel">
            <section class="risk-panel risk-selected" id="selected-zone">
                <div class="risk-panel-head">
                    <h2>Zona seleccionada</h2>
                    <span>--</span>
                </div>
                <p>Selecciona una celda para conocer su evidencia, incertidumbre y accion sugerida.</p>
            </section>

            <section class="risk-panel">
                <div class="risk-panel-head">
                    <h2>Prioridad operativa</h2>
                    <span id="top-zones-count">0</span>
                </div>
                <div id="top-zones" class="risk-zone-list"></div>
            </section>
        </aside>
    </div>

    <section class="risk-intel-grid">
        <div class="risk-panel">
            <div class="risk-panel-head">
                <h2>Firma horaria</h2>
                <span id="hour-total">0</span>
            </div>
            <div id="hour-chart" class="risk-hour-chart"></div>
        </div>

        <div class="risk-panel">
            <div class="risk-panel-head">
                <h2>Tipo de hecho</h2>
                <span>top</span>
            </div>
            <div id="rank-tipo" class="risk-ranking"></div>
        </div>

        <div class="risk-panel">
            <div class="risk-panel-head">
                <h2>Municipios</h2>
                <span>top</span>
            </div>
            <div id="rank-municipio" class="risk-ranking"></div>
        </div>

        <div class="risk-panel">
            <div class="risk-panel-head">
                <h2>Bandas</h2>
                <span id="band-total">0</span>
            </div>
            <div id="band-bars" class="risk-bands"></div>
        </div>
    </section>

    <section class="risk-trust-grid" aria-label="Transparencia del radar">
        <article class="risk-panel" id="model-panel">
            <div class="risk-panel-head">
                <h2>Modelo e interpretacion</h2>
                <span id="model-version">No reportado</span>
            </div>
            <div id="model-details" class="risk-trust-content">
                <p>El indice ordena prioridades operativas; no equivale por si solo a una probabilidad de choque.</p>
            </div>
        </article>
        <article class="risk-panel" id="quality-panel">
            <div class="risk-panel-head">
                <h2>Calidad y frescura de datos</h2>
                <span id="quality-status">No reportada</span>
            </div>
            <div id="quality-details" class="risk-trust-content">
                <p>El backend actual no informo metricas de cobertura o frescura.</p>
            </div>
        </article>
    </section>
</div>
@stop

@section('css')
<link rel="stylesheet" href="https://unpkg.com/leaflet@1.9.4/dist/leaflet.css">
<style>
    :root {
        --risk-bg: #081018;
        --risk-surface: #0d1720;
        --risk-surface-2: #111d27;
        --risk-line: #263b4a;
        --risk-soft-line: rgba(148, 190, 210, .20);
        --risk-text: #eef7ff;
        --risk-muted: #a8b8c5;
        --risk-cyan: #21c7df;
        --risk-green: #35d08f;
        --risk-amber: #f5a623;
        --risk-red: #ff4d4d;
        --risk-violet: #c084fc;
        --risk-radius: 8px;
    }

    .content-wrapper,
    .content-wrapper > .content,
    .content-wrapper > .content-header {
        background: var(--risk-bg) !important;
    }

    .content-wrapper > .content-header {
        padding: 14px 18px 8px;
        border-bottom: 1px solid rgba(255,255,255,.08);
    }

    .risk-header {
        display: flex;
        align-items: flex-end;
        justify-content: space-between;
        gap: 12px;
        color: var(--risk-text);
    }

    .risk-kicker {
        margin: 0 0 3px;
        color: var(--risk-green);
        font-size: .72rem;
        font-weight: 900;
        text-transform: uppercase;
        letter-spacing: 0;
    }

    .risk-header h1 {
        margin: 0;
        color: #fff !important;
        font-size: 1.55rem;
        line-height: 1.1;
        font-weight: 900;
        letter-spacing: 0;
    }

    .risk-header-meta {
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        justify-content: flex-end;
    }

    .risk-header-meta span {
        min-height: 32px;
        display: inline-flex;
        align-items: center;
        border: 1px solid var(--risk-line);
        border-radius: var(--risk-radius);
        padding: 6px 10px;
        background: #0b141d;
        color: #dff5ff;
        font-size: .82rem;
        font-weight: 800;
    }

    .risk-shell {
        display: grid;
        gap: 10px;
        padding-bottom: 16px;
        color: var(--risk-text);
    }

    .risk-toolbar,
    .risk-kpi-strip,
    .risk-map-panel,
    .risk-side-panel,
    .risk-panel {
        border: 1px solid var(--risk-line);
        border-radius: var(--risk-radius);
        background: var(--risk-surface);
        box-shadow: 0 12px 30px rgba(0, 0, 0, .24);
    }

    .risk-toolbar {
        display: flex;
        align-items: flex-end;
        gap: 8px;
        flex-wrap: wrap;
        padding: 10px;
    }

    .risk-preset-group {
        display: inline-grid;
        grid-template-columns: repeat(4, 50px);
        gap: 6px;
    }

    .risk-preset-group button,
    .risk-actions .btn {
        min-height: 38px;
        border-radius: var(--risk-radius);
        font-weight: 900;
    }

    .risk-preset-group button {
        border: 1px solid var(--risk-line);
        background: var(--risk-surface-2);
        color: #d7e8f2;
    }

    .risk-preset-group button.is-active,
    .risk-preset-group button:hover {
        border-color: var(--risk-cyan);
        background: rgba(33, 199, 223, .14);
        color: #fff;
    }

    .risk-field {
        display: grid;
        gap: 4px;
        min-width: 136px;
        margin: 0;
    }

    .risk-field.compact {
        min-width: 96px;
    }

    .risk-field span {
        color: var(--risk-muted);
        font-size: .72rem;
        font-weight: 900;
    }

    .risk-field span i {
        color: var(--risk-cyan);
        font-style: normal;
        cursor: help;
    }

    .risk-field .form-control {
        min-height: 38px;
        border: 1px solid var(--risk-line);
        border-radius: var(--risk-radius);
        background-color: #09131c !important;
        color: #f3fbff !important;
        font-weight: 800;
        color-scheme: dark;
    }

    .risk-layer-toggles {
        min-height: 38px;
        display: flex;
        align-items: center;
        gap: 8px;
        flex-wrap: wrap;
        padding: 6px 8px;
        border: 1px solid var(--risk-line);
        border-radius: var(--risk-radius);
        background: #09131c;
    }

    .risk-layer-toggles label {
        margin: 0;
        display: inline-flex;
        align-items: center;
        gap: 5px;
        color: #d7e8f2;
        font-size: .78rem;
        font-weight: 800;
        white-space: nowrap;
    }

    .risk-layer-toggles input {
        accent-color: var(--risk-cyan);
    }

    .risk-actions {
        display: inline-grid;
        grid-template-columns: minmax(108px, auto) 42px 42px 42px;
        gap: 6px;
        margin-left: auto;
    }

    .risk-primary,
    .risk-secondary {
        display: inline-flex;
        align-items: center;
        justify-content: center;
        gap: 7px;
    }

    .risk-primary {
        border: 0;
        background: var(--risk-cyan);
        color: #031117;
    }

    .risk-primary:hover,
    .risk-primary:focus {
        color: #031117;
        filter: brightness(1.08);
    }

    .risk-secondary {
        border: 1px solid var(--risk-line);
        background: var(--risk-surface-2);
        color: #e9f6ff;
    }

    .risk-secondary:hover,
    .risk-secondary:focus {
        border-color: var(--risk-cyan);
        color: #fff;
    }

    .risk-kpi-strip {
        display: grid;
        grid-template-columns: repeat(5, minmax(120px, 1fr)) minmax(220px, 1.4fr);
        gap: 0;
        overflow: hidden;
    }

    .risk-kpi,
    .risk-status {
        min-height: 72px;
        padding: 10px 12px;
        border-right: 1px solid rgba(255,255,255,.08);
    }

    .risk-kpi span,
    .risk-kpi small,
    .risk-status {
        color: var(--risk-muted);
        font-size: .76rem;
        font-weight: 800;
    }

    .risk-kpi strong {
        display: block;
        margin-top: 2px;
        color: #fff;
        font-size: 1.45rem;
        line-height: 1.05;
        font-weight: 900;
    }

    .risk-kpi.danger strong { color: var(--risk-red); }
    .risk-kpi.warn strong { color: var(--risk-amber); }
    .risk-kpi.live strong { color: var(--risk-green); }
    .risk-kpi.signal strong { color: var(--risk-cyan); }

    .risk-status {
        display: flex;
        align-items: center;
        border-right: 0;
        color: #d7e8f2;
    }

    .risk-status.is-loading::before {
        width: 14px;
        height: 14px;
        margin-right: 8px;
        border: 2px solid rgba(33, 199, 223, .25);
        border-top-color: var(--risk-cyan);
        border-radius: 50%;
        content: '';
        animation: risk-spin .8s linear infinite;
    }

    .risk-feedback {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 12px;
        padding: 9px 12px;
        border: 1px solid rgba(255, 77, 77, .55);
        border-radius: var(--risk-radius);
        background: rgba(255, 77, 77, .10);
        color: #ffe5e5;
        font-weight: 800;
    }

    .risk-feedback[hidden] {
        display: none;
    }

    .risk-feedback .btn {
        border: 1px solid rgba(255,255,255,.28);
        background: #fff;
        color: #5d1111;
        font-weight: 900;
        white-space: nowrap;
    }

    .risk-workspace {
        display: grid;
        grid-template-columns: minmax(0, 1fr) 360px;
        gap: 10px;
        min-width: 0;
    }

    .risk-map-panel {
        position: relative;
        min-width: 0;
        overflow: hidden;
    }

    .risk-map {
        width: 100%;
        height: min(64vh, 620px);
        min-height: 470px;
        background: #071017;
    }

    .leaflet-container {
        background: #071017;
        font-family: inherit;
    }

    .risk-legend {
        position: absolute;
        left: 12px;
        bottom: 12px;
        z-index: 420;
        display: flex;
        flex-wrap: wrap;
        gap: 8px;
        padding: 8px;
        border: 1px solid rgba(255,255,255,.14);
        border-radius: var(--risk-radius);
        background: rgba(7, 16, 23, .88);
        color: #d7e8f2;
        font-size: .75rem;
        font-weight: 900;
    }

    .risk-legend span {
        display: inline-flex;
        align-items: center;
        gap: 6px;
    }

    .risk-legend i {
        width: 10px;
        height: 10px;
        display: inline-block;
        flex: 0 0 auto;
    }

    .risk-legend .cell { border-radius: 2px; }
    .risk-legend .critical { background: var(--risk-red); }
    .risk-legend .high { background: var(--risk-amber); }
    .risk-legend .watch { background: var(--risk-cyan); }
    .risk-legend .latent { background: var(--risk-green); }
    .risk-legend .source.history {
        border: 2px solid #8bb8d8;
        border-radius: 50%;
        background: transparent;
    }
    .risk-legend .source.waze {
        background: var(--risk-violet);
        clip-path: polygon(50% 0, 100% 100%, 0 100%);
    }
    .risk-legend .source.match {
        background: #fff;
        transform: rotate(45deg) scale(.75);
    }

    .risk-source-icon {
        width: 14px !important;
        height: 14px !important;
        margin: 0 !important;
        border: 0 !important;
        background: transparent !important;
    }

    .risk-source-marker {
        width: 12px;
        height: 12px;
        display: block;
        filter: drop-shadow(0 1px 2px rgba(0,0,0,.75));
    }

    .risk-source-marker.waze {
        border: 1px solid #fff;
        background: var(--source-color, var(--risk-violet));
        clip-path: polygon(50% 0, 100% 100%, 0 100%);
    }

    .risk-source-marker.history {
        border: 2px solid var(--source-color, #8bb8d8);
        border-radius: 50%;
        background: rgba(7,16,23,.72);
    }

    .risk-source-marker.match {
        border: 2px solid #fff;
        background: var(--risk-violet);
        transform: rotate(45deg) scale(.78);
    }

    .risk-side-panel {
        display: grid;
        grid-template-rows: auto minmax(0, 1fr);
        gap: 10px;
        min-height: 0;
        padding: 10px;
    }

    .risk-panel {
        min-width: 0;
        padding: 12px;
        background: #0b141d;
    }

    .risk-panel-head {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }

    .risk-panel-head h2 {
        margin: 0;
        color: #fff;
        font-size: .94rem;
        font-weight: 900;
    }

    .risk-panel-head span {
        color: var(--risk-green);
        font-size: .78rem;
        font-weight: 900;
    }

    .risk-selected p {
        margin: 8px 0 0;
        color: var(--risk-muted);
        font-weight: 800;
    }

    .risk-selected dl {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 7px;
        margin: 10px 0 0;
    }

    .risk-selected dl div {
        border: 1px solid var(--risk-soft-line);
        border-radius: var(--risk-radius);
        padding: 8px;
        background: #101b25;
    }

    .risk-selected dt {
        margin: 0;
        color: var(--risk-muted);
        font-size: .7rem;
        font-weight: 900;
    }

    .risk-selected dd {
        margin: 2px 0 0;
        color: #fff;
        font-size: .95rem;
        font-weight: 900;
    }

    .risk-zone-summary {
        display: grid;
        gap: 7px;
        margin-top: 10px;
        padding: 9px;
        border-left: 3px solid var(--zone-color, var(--risk-cyan));
        background: rgba(255,255,255,.035);
    }

    .risk-zone-summary strong,
    .risk-zone-summary p {
        margin: 0;
    }

    .risk-live-incident {
        margin-top: 8px;
        border: 1px solid rgba(255,77,77,.5);
        border-radius: var(--risk-radius);
        padding: 8px;
        background: rgba(255,77,77,.10);
        color: #ffdede;
        font-size: .76rem;
        font-weight: 800;
    }

    .risk-evidence-list,
    .risk-warning-list {
        margin: 8px 0 0;
        padding-left: 18px;
        color: #d7e8f2;
        font-size: .78rem;
        font-weight: 700;
    }

    .risk-contributions {
        display: grid;
        gap: 6px;
        margin-top: 10px;
    }

    .risk-contribution {
        display: grid;
        grid-template-columns: minmax(90px, 1fr) minmax(90px, 1.2fr) auto;
        align-items: center;
        gap: 7px;
        color: var(--risk-muted);
        font-size: .72rem;
        font-weight: 800;
    }

    .risk-zone-list {
        display: grid;
        gap: 7px;
        margin-top: 10px;
        max-height: 430px;
        overflow: auto;
        padding-right: 2px;
        scrollbar-width: thin;
    }

    .risk-zone-row {
        width: 100%;
        border: 1px solid var(--risk-soft-line);
        border-left: 4px solid var(--zone-color, var(--risk-cyan));
        border-radius: var(--risk-radius);
        padding: 9px 10px;
        background: #101b25;
        color: var(--risk-text);
        text-align: left;
    }

    .risk-zone-row:hover,
    .risk-zone-row.is-active,
    .risk-zone-row:focus-visible {
        background: #142433;
        border-color: var(--zone-color, var(--risk-cyan));
    }

    .risk-zone-title,
    .risk-zone-meta {
        display: flex;
        align-items: center;
        justify-content: space-between;
        gap: 10px;
    }

    .risk-zone-title strong {
        min-width: 0;
        color: #fff;
        font-size: .86rem;
        font-weight: 900;
    }

    .risk-zone-title span {
        color: var(--zone-color, var(--risk-cyan));
        font-weight: 900;
        flex: 0 0 auto;
    }

    .risk-zone-cell {
        margin-top: 3px;
        color: var(--risk-muted);
        font-size: .74rem;
        font-weight: 800;
        word-break: break-word;
    }

    .risk-zone-meta {
        margin-top: 5px;
        color: var(--risk-muted);
        font-size: .72rem;
        font-weight: 800;
    }

    .risk-meter {
        height: 4px;
        margin-top: 7px;
        overflow: hidden;
        border-radius: 999px;
        background: rgba(255,255,255,.08);
    }

    .risk-meter span {
        display: block;
        width: var(--w, 0%);
        height: 100%;
        background: var(--c, var(--risk-cyan));
    }

    .risk-intel-grid {
        display: grid;
        grid-template-columns: 1.25fr 1fr 1fr .85fr;
        gap: 10px;
    }

    .risk-trust-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 10px;
    }

    .risk-trust-content {
        margin-top: 10px;
        color: var(--risk-muted);
        font-size: .8rem;
        font-weight: 700;
    }

    .risk-trust-content p {
        margin: 0 0 7px;
    }

    .risk-trust-metrics {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 7px;
        margin-bottom: 8px;
    }

    .risk-trust-metrics div {
        border: 1px solid var(--risk-soft-line);
        border-radius: var(--risk-radius);
        padding: 8px;
        background: #101b25;
    }

    .risk-trust-metrics span,
    .risk-trust-metrics strong {
        display: block;
    }

    .risk-trust-metrics span {
        color: var(--risk-muted);
        font-size: .68rem;
    }

    .risk-trust-metrics strong {
        margin-top: 2px;
        color: #fff;
        font-size: .86rem;
    }

    .risk-hour-chart {
        height: 112px;
        display: grid;
        grid-template-columns: repeat(24, minmax(7px, 1fr));
        align-items: end;
        gap: 3px;
        margin-top: 12px;
    }

    .risk-hour-bar {
        min-width: 0;
        height: 100%;
        display: flex;
        flex-direction: column;
        align-items: center;
        justify-content: flex-end;
        gap: 4px;
    }

    .risk-hour-bar span {
        width: 100%;
        min-height: 4px;
        height: var(--h, 0%);
        border-radius: 4px 4px 0 0;
        background: var(--risk-cyan);
    }

    .risk-hour-bar strong {
        color: var(--risk-muted);
        font-size: .58rem;
        font-weight: 900;
    }

    .risk-ranking,
    .risk-bands {
        display: grid;
        gap: 8px;
        margin-top: 12px;
    }

    .risk-rank-row,
    .risk-band-row {
        display: grid;
        gap: 5px;
        color: #eaf7ff;
        font-size: .78rem;
        font-weight: 800;
    }

    .risk-rank-main,
    .risk-band-main {
        display: flex;
        justify-content: space-between;
        gap: 10px;
    }

    .risk-rank-main span {
        min-width: 0;
        overflow: hidden;
        text-overflow: ellipsis;
        white-space: nowrap;
    }

    .risk-empty {
        padding: 10px;
        border: 1px dashed rgba(255,255,255,.18);
        border-radius: var(--risk-radius);
        color: var(--risk-muted);
        font-weight: 800;
    }

    .risk-popup {
        min-width: 220px;
        color: #0b141d;
    }

    .risk-popup-title {
        font-weight: 900;
        font-size: .96rem;
    }

    .risk-popup-meta {
        margin-top: 5px;
        color: #475569;
        font-size: .78rem;
        font-weight: 800;
    }

    .risk-popup-grid {
        display: grid;
        grid-template-columns: repeat(2, minmax(0, 1fr));
        gap: 6px;
        margin-top: 10px;
    }

    .risk-popup-grid div {
        border: 1px solid #dbe5ef;
        border-radius: 8px;
        padding: 6px;
        background: #f8fafc;
    }

    .risk-popup-grid span {
        display: block;
        color: #64748b;
        font-size: .68rem;
        font-weight: 900;
    }

    .risk-popup-grid strong {
        display: block;
        color: #0f172a;
        font-size: .9rem;
        font-weight: 900;
    }

    .risk-popup-explanation {
        margin-top: 8px;
        color: #334155;
        font-size: .76rem;
        font-weight: 700;
    }

    .risk-shell button:focus-visible,
    .risk-shell select:focus-visible,
    .risk-shell input:focus-visible,
    #map:focus-visible {
        outline: 3px solid #fff;
        outline-offset: 2px;
        box-shadow: 0 0 0 5px rgba(33,199,223,.55);
    }

    .risk-workspace:fullscreen {
        height: 100vh;
        padding: 12px;
        background: var(--risk-bg);
        grid-template-columns: minmax(0, 1fr) minmax(310px, 380px);
        overflow: hidden;
    }

    .risk-workspace:fullscreen .risk-map-panel,
    .risk-workspace:fullscreen .risk-side-panel {
        height: calc(100vh - 24px);
    }

    .risk-workspace:fullscreen .risk-map {
        height: 100%;
        min-height: 0;
        max-height: none;
    }

    .risk-workspace:fullscreen .risk-side-panel {
        overflow: auto;
    }

    @keyframes risk-spin {
        to { transform: rotate(360deg); }
    }

    @media (prefers-reduced-motion: reduce) {
        .risk-status.is-loading::before { animation: none; }
    }

    @media (max-width: 1400px) {
        .risk-kpi-strip {
            grid-template-columns: repeat(3, minmax(120px, 1fr));
        }

        .risk-status {
            grid-column: span 3;
        }

        .risk-workspace {
            grid-template-columns: minmax(0, 1fr) 330px;
        }

        .risk-intel-grid {
            grid-template-columns: repeat(2, minmax(0, 1fr));
        }
    }

    @media (max-width: 1050px) {
        .risk-workspace {
            grid-template-columns: 1fr;
        }

        .risk-map {
            height: 560px;
        }

        .risk-zone-list {
            max-height: 320px;
        }

        .risk-workspace:fullscreen {
            grid-template-columns: minmax(0, 1fr) 320px;
        }
    }

    @media (max-width: 760px) {
        .risk-header {
            align-items: flex-start;
            flex-direction: column;
        }

        .risk-preset-group {
            grid-template-columns: repeat(4, 1fr);
            width: 100%;
        }

        .risk-toolbar {
            display: grid;
            grid-template-columns: repeat(2, minmax(0, 1fr));
            align-items: end;
        }

        .risk-preset-group,
        .risk-layer-toggles,
        .risk-actions {
            grid-column: 1 / -1;
            width: 100%;
        }

        .risk-field,
        .risk-field.compact {
            width: 100%;
            min-width: 0;
        }

        .risk-actions {
            grid-template-columns: 1fr 44px 44px 44px;
        }

        .risk-kpi-strip,
        .risk-intel-grid,
        .risk-trust-grid {
            grid-template-columns: 1fr;
        }

        .risk-status {
            grid-column: auto;
        }

        .risk-map {
            height: 58vh;
            min-height: 360px;
        }

        .risk-legend {
            right: 8px;
            left: 8px;
            bottom: 8px;
            max-height: 88px;
            overflow: auto;
        }

        .risk-workspace:fullscreen {
            display: block;
            padding: 0;
        }

        .risk-workspace:fullscreen .risk-map-panel,
        .risk-workspace:fullscreen .risk-map {
            height: 100vh;
        }

        .risk-workspace:fullscreen .risk-side-panel {
            display: none;
        }

        .risk-contribution {
            grid-template-columns: minmax(90px, 1fr) 1fr auto;
        }
    }
</style>
@stop

@section('js')
<script src="https://unpkg.com/leaflet@1.9.4/dist/leaflet.js"></script>
<script>
    const urlData = @json(route('waze.riesgo.data'));
    const initialDates = {
        min: @json($fechaMin ?? null),
        max: @json($fechaMax ?? null),
        desde: @json($fechaInicio),
        hasta: @json($fechaFin)
    };

    const centerDefault = [19.703, -101.186];
    const markerByCell = new Map();
    let activeZoneCell = null;
    let latestRiskCells = [];
    let latestDataQuality = {};
    let activeRequest = null;
    let requestSequence = 0;
    let hasValidView = false;

    const controls = {
        desde: document.getElementById('desde'),
        hasta: document.getElementById('hasta'),
        horizonte: document.getElementById('horizonte'),
        wazeHoras: document.getElementById('wazeHoras'),
        ventana: document.getElementById('ventana'),
        precision: document.getElementById('precision'),
        limite: document.getElementById('limite'),
        verRiesgo: document.getElementById('verRiesgo'),
        verWaze: document.getElementById('verWaze'),
        verHechos: document.getElementById('verHechos'),
        verMatches: document.getElementById('verMatches'),
        btnCargar: document.getElementById('btnCargar'),
        btnVista: document.getElementById('btnVista'),
        btnFullscreen: document.getElementById('btnFullscreen'),
        btnCompartir: document.getElementById('btnCompartir'),
        btnRetry: document.getElementById('btnRetry')
    };

    const dom = {
        status: document.getElementById('status-sub'),
        kTop: document.getElementById('k_top'),
        kTopLabel: document.getElementById('k_top_label'),
        kZonas: document.getElementById('k_zonas'),
        kHechos: document.getElementById('k_hechos'),
        kPeriodo: document.getElementById('k_periodo'),
        kWaze: document.getElementById('k_waze'),
        kJams: document.getElementById('k_jams'),
        kAccidents: document.getElementById('k_accidents'),
        kMatches: document.getElementById('k_matches'),
        kHora: document.getElementById('k_hora'),
        selectedZone: document.getElementById('selected-zone'),
        topZones: document.getElementById('top-zones'),
        topZonesCount: document.getElementById('top-zones-count'),
        hourChart: document.getElementById('hour-chart'),
        hourTotal: document.getElementById('hour-total'),
        rankTipo: document.getElementById('rank-tipo'),
        rankMunicipio: document.getElementById('rank-municipio'),
        bandBars: document.getElementById('band-bars'),
        bandTotal: document.getElementById('band-total'),
        feedback: document.getElementById('risk-feedback'),
        feedbackText: document.getElementById('risk-feedback-text'),
        workspace: document.getElementById('riskWorkspace'),
        modelVersion: document.getElementById('model-version'),
        modelDetails: document.getElementById('model-details'),
        qualityStatus: document.getElementById('quality-status'),
        qualityDetails: document.getElementById('quality-details')
    };

    const map = L.map('map', {
        zoomControl: true,
        preferCanvas: true
    }).setView(centerDefault, 12);

    const riskRenderer = L.svg({ padding: .5 });

    L.tileLayer('https://{s}.tile.openstreetmap.org/{z}/{x}/{y}.png', {
        maxZoom: 19,
        attribution: '&copy; <a href="https://www.openstreetmap.org/copyright">OpenStreetMap</a> contributors'
    }).addTo(map);

    const layerHechos = L.layerGroup();
    const layerRiesgo = L.layerGroup().addTo(map);
    const layerWaze = L.layerGroup().addTo(map);
    const layerMatches = L.layerGroup().addTo(map);

    setTimeout(() => map.invalidateSize(), 220);

    function esc(value) {
        if (value === null || value === undefined) return '';
        return String(value)
            .replaceAll('&', '&amp;')
            .replaceAll('<', '&lt;')
            .replaceAll('>', '&gt;')
            .replaceAll('"', '&quot;')
            .replaceAll("'", '&#039;');
    }

    function number(value) {
        const n = Number(value || 0);
        return Number.isFinite(n) ? n.toLocaleString('es-MX') : '0';
    }

    function numeric(value) {
        if (value === null || value === undefined || String(value).trim() === '') return null;
        const n = Number(value);
        return Number.isFinite(n) ? n : null;
    }

    function coordinatePair(latValue, lngValue) {
        const lat = numeric(latValue);
        const lng = numeric(lngValue);
        if (lat === null || lng === null || lat < -90 || lat > 90 || lng < -180 || lng > 180) {
            return null;
        }
        return [lat, lng];
    }

    function localIso(date) {
        const copy = new Date(date.getTime() - (date.getTimezoneOffset() * 60000));
        return copy.toISOString().slice(0, 10);
    }

    function coord(value) {
        const n = numeric(value);
        return n === null ? '--' : n.toFixed(5);
    }

    function colorForLevel(level, fallback) {
        if (typeof fallback === 'string' && /^#[0-9a-f]{3,8}$/i.test(fallback)) return fallback;
        if (level === 'critico') return '#ff4d4d';
        if (level === 'alto') return '#f5a623';
        if (level === 'vigilancia') return '#21c7df';
        return '#35d08f';
    }

    function scoreValue(value) {
        const n = numeric(value);
        return n === null ? 0 : Math.max(0, Math.min(100, n));
    }

    function scoreText(value) {
        return scoreValue(value).toFixed(1);
    }

    function listValue(value) {
        if (Array.isArray(value)) return value.filter((item) => item !== null && item !== undefined && String(item).trim() !== '');
        if (value === null || value === undefined || String(value).trim() === '') return [];
        return [value];
    }

    function formatDateTime(value) {
        if (!value) return 'No reportada';
        const date = new Date(value);
        if (Number.isNaN(date.getTime())) return String(value);
        return new Intl.DateTimeFormat('es-MX', {
            dateStyle: 'medium',
            timeStyle: 'short'
        }).format(date);
    }

    function uncertaintyFor(zone) {
        const uncertainty = zone?.uncertainty || {};
        const low = numeric(uncertainty.low);
        const high = numeric(uncertainty.high);
        return {
            low,
            high,
            label: uncertainty.label || (low !== null && high !== null ? 'Rango estimado' : 'No reportada'),
            text: low !== null && high !== null ? `${scoreText(low)}–${scoreText(high)}` : 'No reportado'
        };
    }

    function evidenceLabel(zone) {
        return zone?.evidence_label || 'Evidencia no clasificada';
    }

    function locationLabel(zone) {
        if (zone?.location_label) return String(zone.location_label);
        const pair = coordinatePair(zone?.lat, zone?.lng);
        return pair ? `${coord(pair[0])}, ${coord(pair[1])}` : 'Ubicacion no disponible';
    }

    function cellBounds(zone) {
        const pair = coordinatePair(zone?.lat, zone?.lng);
        if (!pair) return null;

        const precision = Math.max(2, Math.min(4, Number(controls.precision.value || 3)));
        const parts = String(zone?.cell || '').split(',');
        const cellPair = parts.length === 2 ? coordinatePair(parts[0], parts[1]) : null;
        const center = cellPair || pair;
        const halfStep = Math.pow(10, -precision) / 2;

        return L.latLngBounds(
            [center[0] - halfStep, center[1] - halfStep],
            [center[0] + halfStep, center[1] + halfStep]
        );
    }

    function sourceIcon(kind, color) {
        const safeColor = /^#[0-9a-f]{3,8}$/i.test(color || '') ? color : '#c084fc';
        return L.divIcon({
            className: 'risk-source-icon',
            html: `<span class="risk-source-marker ${kind}" style="--source-color:${safeColor}"></span>`,
            iconSize: [14, 14],
            iconAnchor: [7, 7],
            popupAnchor: [0, -8]
        });
    }

    function makePathAccessible(layer, label, activate) {
        layer.on('add', () => {
            const element = layer.getElement?.();
            if (!element || element.dataset.riskKeyboardReady === '1') return;
            element.dataset.riskKeyboardReady = '1';
            element.setAttribute('tabindex', '0');
            element.setAttribute('role', 'button');
            element.setAttribute('aria-label', label);
            element.addEventListener('keydown', (event) => {
                if (event.key !== 'Enter' && event.key !== ' ') return;
                event.preventDefault();
                activate();
            });
        });
    }

    function layerToggle() {
        controls.verRiesgo.checked ? map.addLayer(layerRiesgo) : map.removeLayer(layerRiesgo);
        controls.verWaze.checked ? map.addLayer(layerWaze) : map.removeLayer(layerWaze);
        controls.verHechos.checked ? map.addLayer(layerHechos) : map.removeLayer(layerHechos);
        controls.verMatches.checked ? map.addLayer(layerMatches) : map.removeLayer(layerMatches);
    }

    function clearLayers() {
        markerByCell.clear();
        layerHechos.clearLayers();
        layerRiesgo.clearLayers();
        layerWaze.clearLayers();
        layerMatches.clearLayers();
    }

    function setLoading(loading, message = '') {
        controls.btnCargar.disabled = loading;
        controls.btnCargar.setAttribute('aria-busy', loading ? 'true' : 'false');
        document.getElementById('riskConsole').setAttribute('aria-busy', loading ? 'true' : 'false');
        dom.status.classList.toggle('is-loading', loading);
        if (message) dom.status.textContent = message;
    }

    function hideError() {
        dom.feedback.hidden = true;
        dom.feedbackText.textContent = '';
    }

    function showError(message) {
        dom.feedbackText.textContent = message;
        dom.feedback.hidden = false;
    }

    function validateFilters() {
        if (!controls.desde.value || !controls.hasta.value) {
            return 'Selecciona una fecha inicial y una fecha final.';
        }
        if (controls.desde.value > controls.hasta.value) {
            return 'La fecha inicial no puede ser posterior a la fecha final.';
        }
        return '';
    }

    function riskPopup(zone) {
        const uncertainty = uncertaintyFor(zone);
        const explanations = listValue(zone.explanations).slice(0, 2);
        const confidence = numeric(zone.confidence);
        return `
            <div class="risk-popup">
                <div class="risk-popup-title">${esc(zone.nivel_label || 'Prioridad')} · indice ${scoreText(zone.score)}/100</div>
                <div class="risk-popup-meta">
                    ${esc(locationLabel(zone))}<br>
                    ${esc(zone.accion || zone.action || 'Mantener observacion preventiva')}
                </div>
                <div class="risk-popup-grid">
                    <div><span>Rango del indice</span><strong>${esc(uncertainty.text)}</strong></div>
                    <div><span>Calidad de evidencia</span><strong>${confidence === null ? '--' : `${scoreText(confidence)}%`}</strong></div>
                    <div><span>Historico</span><strong>${number(zone.hechos_hist)}</strong></div>
                    <div><span>Waze</span><strong>${number(zone.waze_total)}</strong></div>
                </div>
                ${explanations.length ? `<div class="risk-popup-explanation">${explanations.map(esc).join(' · ')}</div>` : ''}
            </div>
        `;
    }

    function zoneContributions(zone) {
        const explicit = Array.isArray(zone?.contributions) ? zone.contributions : [];
        const rows = explicit.map((item, index) => {
            if (item === null || item === undefined) return null;
            if (typeof item !== 'object') {
                const value = numeric(item);
                return value === null ? null : { label: `Factor ${index + 1}`, value };
            }
            const value = numeric(item.points ?? item.contribution ?? item.value ?? item.score);
            if (value === null) return null;
            return {
                label: item.label || item.name || item.key || `Factor ${index + 1}`,
                value
            };
        }).filter(Boolean);

        if (rows.length) return rows;

        return Object.entries(zone?.signals || {}).map(([key, value]) => ({
            label: key.replaceAll('_', ' '),
            value: numeric(value)
        })).filter((item) => item.value !== null);
    }

    function contributionsHtml(zone) {
        const rows = zoneContributions(zone);
        if (!rows.length) return '';
        const max = Math.max(1, ...rows.map((row) => Math.abs(row.value)));
        return `
            <div class="risk-contributions" aria-label="Contribuciones al indice">
                ${rows.map((row) => {
                    const width = Math.max(2, Math.round((Math.abs(row.value) / max) * 100));
                    return `
                        <div class="risk-contribution">
                            <span>${esc(row.label)}</span>
                            <div class="risk-meter" aria-hidden="true"><span style="--w:${width}%;--c:var(--risk-cyan)"></span></div>
                            <strong>${Number(row.value).toFixed(1)}</strong>
                        </div>
                    `;
                }).join('')}
            </div>
        `;
    }

    function selectZone(zone) {
        activeZoneCell = zone.cell;
        document.querySelectorAll('.risk-zone-row').forEach((row) => {
            row.classList.toggle('is-active', row.dataset.cell === activeZoneCell);
        });

        const color = colorForLevel(zone.nivel, zone.color);
        const uncertainty = uncertaintyFor(zone);
        const confidence = numeric(zone.confidence);
        const explanations = listValue(zone.explanations);
        const freshness = latestDataQuality?.waze_feed_last_success_at || latestDataQuality?.waze_last_at
            ? `Recolector Waze actualizado ${formatDateTime(latestDataQuality.waze_feed_last_success_at || latestDataQuality.waze_last_at)}`
            : 'Frescura Waze no reportada';

        dom.selectedZone.innerHTML = `
            <div class="risk-panel-head">
                <h2>${esc(zone.nivel_label || 'Zona priorizada')}</h2>
                <span style="color:${color}">${scoreText(zone.score)}/100</span>
            </div>
            <p><strong>${esc(locationLabel(zone))}</strong><br>${esc(freshness)}</p>
            <div class="risk-zone-summary" style="--zone-color:${color}">
                <strong>Accion sugerida</strong>
                <p>${esc(zone.accion || zone.action || 'Mantener observacion preventiva y validar en campo.')}</p>
            </div>
            ${zone.incidente_live ? `<div class="risk-live-incident"><strong>Incidente ya reportado</strong><br>${esc(zone.incident_action || 'Validar y atender por separado del pronostico.')}</div>` : ''}
            <dl>
                <div><dt>Indice 0–100</dt><dd>${scoreText(zone.score)}</dd></div>
                <div><dt>Incertidumbre ${esc(uncertainty.label)}</dt><dd>${esc(uncertainty.text)}</dd></div>
                <div><dt>Calidad evidencia</dt><dd>${confidence === null ? '--' : `${scoreText(confidence)}%`}</dd></div>
                <div><dt>Evidencia</dt><dd>${esc(evidenceLabel(zone))}</dd></div>
                <div><dt>Historico</dt><dd>${number(zone.hechos_hist)}</dd></div>
                <div><dt>30 dias</dt><dd>${number(zone.hechos_30d)}</dd></div>
                <div><dt>Waze vivo</dt><dd>${number(zone.waze_total)}</dd></div>
                <div><dt>Matches</dt><dd>${number(zone.matches)}</dd></div>
                <div><dt>Hora</dt><dd>${number(zone.hechos_horizonte)}</dd></div>
                <div><dt>Tendencia</dt><dd>${numeric(zone.trend_pct) === null ? '--' : `${numeric(zone.trend_pct).toFixed(1)}%`}</dd></div>
            </dl>
            ${explanations.length ? `
                <strong>Por que se prioriza</strong>
                <ul class="risk-evidence-list">${explanations.map((item) => `<li>${esc(item)}</li>`).join('')}</ul>
            ` : '<p>El backend no proporciono explicaciones para esta celda.</p>'}
            ${contributionsHtml(zone)}
        `;
    }

    function addRiskCells(items) {
        (items || []).forEach((zone) => {
            const bounds = cellBounds(zone);
            if (!bounds) return;

            const color = colorForLevel(zone.nivel, zone.color);
            const marker = L.rectangle(bounds, {
                color: color,
                fillColor: color,
                fillOpacity: .12 + (scoreValue(zone.score) / 250),
                opacity: .9,
                weight: zone.nivel === 'critico' || zone.nivel === 'alto' ? 2 : 1.25,
                renderer: riskRenderer
            })
                .bindPopup(riskPopup(zone))
                .on('click', () => selectZone(zone));

            makePathAccessible(
                marker,
                `${zone.nivel_label || 'Prioridad'}: indice ${scoreText(zone.score)} en ${locationLabel(zone)}`,
                () => {
                    selectZone(zone);
                    marker.openPopup();
                }
            );
            markerByCell.set(zone.cell, marker);
            marker.addTo(layerRiesgo);
        });
    }

    function addHechosCells(items) {
        (items || []).forEach((point) => {
            const pair = coordinatePair(point.lat, point.lng);
            if (!pair) return;

            const total = Number(point.total || point.hechos_hist || 0);
            L.marker(pair, {
                icon: sourceIcon('history', '#8bb8d8'),
                keyboard: true,
                title: `${number(total)} hechos historicos en ${point.location_label || 'la celda'}`
            }).bindPopup(`
                <div class="risk-popup">
                    <div class="risk-popup-title">Historico</div>
                    <div class="risk-popup-meta">${number(total)} hechos · ${esc(point.location_label || `${coord(pair[0])}, ${coord(pair[1])}`)}</div>
                </div>
            `).addTo(layerHechos);
        });
    }

    function addWazePoints(items) {
        (items || []).forEach((point) => {
            const pair = coordinatePair(point.lat, point.lng);
            if (!pair) return;

            const type = String(point.type || '').toUpperCase();
            const color = type === 'ACCIDENT' ? '#ff4d4d' : (type === 'JAM' ? '#f5a623' : '#35d08f');

            L.marker(pair, {
                icon: sourceIcon('waze', color),
                keyboard: true,
                title: `Waze ${type || 'evento'} en ${point.street_norm || point.street || 'calle no reportada'}`
            }).bindPopup(`
                <div class="risk-popup">
                    <div class="risk-popup-title">Waze - ${esc(type || '-')}</div>
                    <div class="risk-popup-meta">
                        ${esc(point.street_norm || point.street || 'Sin calle')}<br>
                        Visto activo: ${esc(formatDateTime(point.observed_at || point.last_seen_at || point.published_at))}<br>
                        Reportado: ${esc(formatDateTime(point.published_at))}
                    </div>
                </div>
            `).addTo(layerWaze);
        });
    }

    function addMatches(items) {
        (items || []).forEach((match) => {
            const pair = coordinatePair(match.lat, match.lng);
            if (!pair) return;

            L.marker(pair, {
                icon: sourceIcon('match', '#c084fc'),
                keyboard: true,
                title: `Coincidencia retrospectiva del hecho ${match.hecho_id || ''}`
            }).bindPopup(`
                <div class="risk-popup">
                    <div class="risk-popup-title">Coincidencia retrospectiva</div>
                    <div class="risk-popup-meta">
                        Hecho ${esc(match.hecho_id || '-')}<br>
                        Accidente: ${esc(formatDateTime(match.waze_accident_at))}<br>
                        Jam posterior: ${esc(formatDateTime(match.waze_first_jam_at))}<br>
                        No forma parte del pronostico actual.
                    </div>
                </div>
            `).addTo(layerMatches);
        });
    }

    function renderKpis(kpis, filters) {
        dom.kTop.textContent = scoreText(kpis?.top);
        dom.kTopLabel.textContent = `${kpis?.top_nivel || 'Sin senal'} · indice 0–100`;
        dom.kZonas.textContent = number(kpis?.zonas_altas || 0);
        dom.kHechos.textContent = number(kpis?.hechos || 0);
        dom.kWaze.textContent = number(kpis?.waze_total || 0);
        dom.kJams.textContent = number(kpis?.jams || 0);
        dom.kAccidents.textContent = number(kpis?.accidents || 0);
        dom.kMatches.textContent = `${scoreText(kpis?.evidencia_media)}%`;
        dom.kHora.textContent = `${kpis?.hora_base || '--:--'} / ${number(kpis?.horizonte || 0)}h`;
        dom.kPeriodo.textContent = `${filters?.desde || controls.desde.value} a ${filters?.hasta || controls.hasta.value}`;
    }

    function renderTopZones(zones) {
        const items = Array.isArray(zones) ? zones : [];
        dom.topZonesCount.textContent = number(items.length);

        if (!items.length) {
            dom.topZones.innerHTML = '<div class="risk-empty">Sin nodos con esos filtros.</div>';
            return;
        }

        dom.topZones.innerHTML = items.map((zone, index) => {
            const color = colorForLevel(zone.nivel, zone.color);
            const width = Math.round(scoreValue(zone.score));
            const uncertainty = uncertaintyFor(zone);
            return `
                <button type="button" class="risk-zone-row" data-cell="${esc(zone.cell)}" style="--zone-color:${esc(color)}">
                    <div class="risk-zone-title">
                        <strong>#${index + 1} - ${esc(zone.nivel_label)}</strong>
                        <span>${scoreText(zone.score)}</span>
                    </div>
                    <div class="risk-zone-cell">${esc(locationLabel(zone))}</div>
                    <div class="risk-zone-meta">
                        <span>${number(zone.hechos_hist)} hist</span>
                        <span>${number(zone.waze_total)} Waze</span>
                        <span>${esc(evidenceLabel(zone))}</span>
                        <span>${esc(uncertainty.text)}</span>
                    </div>
                    <div class="risk-meter"><span style="--w:${width}%;--c:${esc(color)}"></span></div>
                </button>
            `;
        }).join('');
    }

    function renderHourChart(rows) {
        const items = Array.isArray(rows) ? rows : [];
        const total = items.reduce((acc, row) => acc + Number(row.total || 0), 0);
        const max = Math.max(1, ...items.map((row) => Number(row.total || 0)));

        dom.hourTotal.textContent = number(total);
        dom.hourChart.innerHTML = items.map((row) => {
            const height = Math.max(4, Math.round((Number(row.total || 0) / max) * 100));
            return `
                <div class="risk-hour-bar" title="${esc(row.label)} - ${number(row.total)}">
                    <span style="--h:${height}%"></span>
                    <strong>${esc(String(row.label || '').slice(0, 2))}</strong>
                </div>
            `;
        }).join('');
    }

    function renderRanking(container, rows) {
        const items = Array.isArray(rows) ? rows : [];
        const max = Math.max(1, ...items.map((row) => Number(row.total || 0)));

        if (!items.length) {
            container.innerHTML = '<div class="risk-empty">Sin datos.</div>';
            return;
        }

        const palette = ['#21c7df', '#35d08f', '#f5a623', '#c084fc', '#ff4d4d'];
        container.innerHTML = items.map((row, index) => {
            const width = Math.round((Number(row.total || 0) / max) * 100);
            const color = palette[index % palette.length];
            return `
                <div class="risk-rank-row">
                    <div class="risk-rank-main">
                        <span title="${esc(row.label)}">${esc(row.label)}</span>
                        <strong>${number(row.total)}</strong>
                    </div>
                    <div class="risk-meter"><span style="--w:${width}%;--c:${color}"></span></div>
                </div>
            `;
        }).join('');
    }

    function renderBands(bands) {
        const order = [
            ['critico', 'Critico', '#ff4d4d'],
            ['alto', 'Alto', '#f5a623'],
            ['vigilancia', 'Vigilancia', '#21c7df'],
            ['latente', 'Latente', '#35d08f']
        ];
        const values = order.map(([key, label, color]) => ({ key, label, color, total: Number(bands?.[key] || 0) }));
        const total = values.reduce((acc, item) => acc + item.total, 0);
        const max = Math.max(1, ...values.map((item) => item.total));

        dom.bandTotal.textContent = number(total);
        dom.bandBars.innerHTML = values.map((item) => {
            const width = Math.round((item.total / max) * 100);
            return `
                <div class="risk-band-row">
                    <div class="risk-band-main">
                        <span>${item.label}</span>
                        <strong>${number(item.total)}</strong>
                    </div>
                    <div class="risk-meter"><span style="--w:${width}%;--c:${item.color}"></span></div>
                </div>
            `;
        }).join('');
    }

    function renderIntel(summary) {
        renderTopZones(summary?.top_zonas || []);
        renderHourChart(summary?.por_hora || []);
        renderRanking(dom.rankTipo, summary?.ranking_tipo || []);
        renderRanking(dom.rankMunicipio, summary?.ranking_municipio || []);
        renderBands(summary?.bandas || {});
    }

    function renderModel(model) {
        const methodology = listValue(model?.methodology);
        const limitations = listValue(model?.limitations);
        dom.modelVersion.textContent = model?.version || 'No reportada';
        dom.modelDetails.innerHTML = `
            <div class="risk-trust-metrics">
                <div><span>Producto</span><strong>${esc(model?.name || 'Indice operativo')}</strong></div>
                <div><span>Interpretacion</span><strong>${model?.calibrated_probability === true ? 'Probabilidad calibrada' : 'Indice relativo 0–100'}</strong></div>
                <div><span>Horizonte</span><strong>${number(model?.horizon_hours || controls.horizonte.value)} h</strong></div>
                <div><span>Generado</span><strong>${esc(formatDateTime(model?.generated_at))}</strong></div>
            </div>
            ${methodology.length ? `<p><strong>Como se construye</strong></p><ul>${methodology.map((item) => `<li>${esc(item)}</li>`).join('')}</ul>` : ''}
            ${limitations.length ? `<p><strong>Limites que debe conocer el operador</strong></p><ul>${limitations.map((item) => `<li>${esc(item)}</li>`).join('')}</ul>` : ''}
        `;
    }

    function renderQuality(quality) {
        latestDataQuality = quality && typeof quality === 'object' ? quality : {};
        const statusLabels = {
            operativo: 'Waze operativo',
            rezagado: 'Waze rezagado',
            obsoleto: 'Waze obsoleto',
            sin_datos: 'Waze sin datos'
        };
        const warnings = listValue(latestDataQuality.warnings);
        const age = numeric(latestDataQuality.waze_age_minutes);
        const historyAge = numeric(latestDataQuality.history_age_days);
        const coverage = numeric(latestDataQuality.history_coverage_pct);
        dom.qualityStatus.textContent = statusLabels[latestDataQuality.waze_status] || 'Calidad no clasificada';
        dom.qualityDetails.innerHTML = `
            <div class="risk-trust-metrics">
                <div><span>Cobertura geografica</span><strong>${coverage === null ? '--' : `${coverage.toFixed(1)}%`}</strong></div>
                <div><span>Hechos georreferenciados</span><strong>${number(latestDataQuality.history_geocoded)} / ${number(latestDataQuality.history_total)}</strong></div>
                <div><span>Antiguedad del ultimo hecho</span><strong>${historyAge === null ? 'Sin dato' : `${number(historyAge)} dias`}</strong></div>
                <div><span>Antiguedad Waze</span><strong>${age === null ? 'Sin dato' : `${number(age)} min`}</strong></div>
                <div><span>Ultimo feed exitoso</span><strong>${esc(formatDateTime(latestDataQuality.waze_feed_last_success_at))}</strong></div>
                <div><span>Ultimo evento visto</span><strong>${esc(formatDateTime(latestDataQuality.waze_last_at))}</strong></div>
            </div>
            ${warnings.length ? `<ul>${warnings.map((item) => `<li>${esc(item)}</li>`).join('')}</ul>` : '<p>Sin advertencias de calidad para esta consulta.</p>'}
        `;
    }

    function fitToRisk(items) {
        const coords = (items || [])
            .map((zone) => coordinatePair(zone.lat, zone.lng))
            .filter(Boolean);

        if (coords.length === 1) {
            map.setView(coords[0], 14);
        } else if (coords.length > 1) {
            map.fitBounds(coords, { padding: [34, 34], maxZoom: 14 });
        }
    }

    function buildUrl() {
        const url = new URL(urlData, window.location.origin);
        url.searchParams.set('desde', controls.desde.value);
        url.searchParams.set('hasta', controls.hasta.value);
        url.searchParams.set('horizonte', controls.horizonte.value);
        url.searchParams.set('waze_horas', controls.wazeHoras.value);
        url.searchParams.set('ventana', controls.ventana.value);
        url.searchParams.set('precision', controls.precision.value);
        url.searchParams.set('limite', controls.limite.value);
        url.searchParams.set('incluir_hechos', controls.verHechos.checked ? '1' : '0');
        url.searchParams.set('incluir_waze', controls.verWaze.checked ? '1' : '0');
        url.searchParams.set('incluir_matches', controls.verMatches.checked ? '1' : '0');
        return url;
    }

    function currentPageUrl() {
        const url = new URL(window.location.href);
        url.search = '';
        url.searchParams.set('desde', controls.desde.value);
        url.searchParams.set('hasta', controls.hasta.value);
        url.searchParams.set('horizonte', controls.horizonte.value);
        url.searchParams.set('waze_horas', controls.wazeHoras.value);
        url.searchParams.set('ventana', controls.ventana.value);
        url.searchParams.set('precision', controls.precision.value);
        url.searchParams.set('limite', controls.limite.value);
        url.searchParams.set('riesgo', controls.verRiesgo.checked ? '1' : '0');
        url.searchParams.set('waze', controls.verWaze.checked ? '1' : '0');
        url.searchParams.set('historico', controls.verHechos.checked ? '1' : '0');
        url.searchParams.set('matches', controls.verMatches.checked ? '1' : '0');
        return url;
    }

    function syncBrowserUrl() {
        window.history.replaceState({}, '', currentPageUrl());
    }

    function setSelectFromQuery(control, value) {
        if (!control || value === null) return;
        const exists = [...control.options].some((option) => option.value === value);
        if (exists) control.value = value;
    }

    function applyUrlState() {
        const query = new URLSearchParams(window.location.search);
        const from = query.get('desde');
        const to = query.get('hasta');
        if (/^\d{4}-\d{2}-\d{2}$/.test(from || '')) controls.desde.value = from;
        if (/^\d{4}-\d{2}-\d{2}$/.test(to || '')) controls.hasta.value = to;
        setSelectFromQuery(controls.horizonte, query.get('horizonte'));
        setSelectFromQuery(controls.wazeHoras, query.get('waze_horas'));
        setSelectFromQuery(controls.ventana, query.get('ventana'));
        setSelectFromQuery(controls.precision, query.get('precision'));
        setSelectFromQuery(controls.limite, query.get('limite'));
        if (query.has('riesgo')) controls.verRiesgo.checked = query.get('riesgo') !== '0';
        if (query.has('waze')) controls.verWaze.checked = query.get('waze') !== '0';
        if (query.has('historico')) controls.verHechos.checked = query.get('historico') === '1';
        if (query.has('matches')) controls.verMatches.checked = query.get('matches') === '1';
        if (from || to) {
            document.querySelectorAll('.risk-preset-group button').forEach((button) => button.classList.remove('is-active'));
        }
    }

    async function cargar({ fit = true } = {}) {
        const validationError = validateFilters();
        if (validationError) {
            showError(validationError);
            dom.status.textContent = validationError;
            return;
        }

        if (activeRequest) activeRequest.abort();
        const controller = new AbortController();
        const sequence = ++requestSequence;
        activeRequest = controller;
        hideError();
        setLoading(true, 'Calculando el indice y la calidad de evidencia...');

        try {
            const response = await fetch(buildUrl().toString(), {
                headers: { 'Accept': 'application/json' },
                cache: 'no-store',
                signal: controller.signal
            });
            if (!response.ok) {
                const errorPayload = await response.json().catch(() => ({}));
                throw new Error(errorPayload.error || `El servidor respondio HTTP ${response.status}.`);
            }

            const json = await response.json();
            if (sequence !== requestSequence) return;

            const previousCell = activeZoneCell;
            clearLayers();
            latestRiskCells = Array.isArray(json.riesgo_cells) ? json.riesgo_cells : [];

            addHechosCells(json.hechos_cells || []);
            addRiskCells(latestRiskCells);
            addWazePoints(json.waze_points || []);
            addMatches(json.matches || []);
            layerToggle();
            renderKpis(json.kpis || {}, json.filters || {});
            renderIntel(json.summary || {});
            renderModel(json.model || {});
            renderQuality(json.data_quality || {});

            if (latestRiskCells.length) {
                const selected = latestRiskCells.find((zone) => zone.cell === previousCell) || latestRiskCells[0];
                selectZone(selected);
                if (fit) fitToRisk(latestRiskCells.slice(0, 30));
            } else {
                activeZoneCell = null;
                dom.selectedZone.innerHTML = `
                    <div class="risk-panel-head"><h2>Zona seleccionada</h2><span>--</span></div>
                    <p>No hay evidencia espacial valida con esos filtros.</p>
                `;
            }

            const k = json.kpis || {};
            dom.status.textContent = `${number(k.celdas || 0)} celdas · ${number(k.zonas_altas || 0)} prioridades altas · evidencia media ${scoreText(k.evidencia_media)}%`;
            hasValidView = true;
            syncBrowserUrl();
        } catch (error) {
            if (error?.name === 'AbortError') return;
            console.error(error);
            if (sequence !== requestSequence) return;
            const message = error?.message || 'No se pudo actualizar el radar.';
            showError(`${message} ${hasValidView ? 'Se conserva la ultima vista valida.' : 'Puedes reintentar.'}`);
            dom.status.textContent = hasValidView
                ? 'Actualizacion fallida; se conserva la ultima vista valida.'
                : 'No se pudo cargar el radar.';
        } finally {
            if (sequence === requestSequence) {
                activeRequest = null;
                setLoading(false);
                setTimeout(() => map.invalidateSize(), 80);
            }
        }
    }

    function setPreset(preset) {
        document.querySelectorAll('.risk-preset-group button').forEach((button) => {
            button.classList.toggle('is-active', button.dataset.preset === preset);
        });

        const maxDate = initialDates.max ? new Date(`${initialDates.max}T12:00:00`) : new Date();

        if (preset === 'todo') {
            controls.desde.value = initialDates.min || initialDates.desde;
            controls.hasta.value = initialDates.max || initialDates.hasta;
            return;
        }

        const days = Number(preset || 180);
        const start = new Date(maxDate);
        start.setDate(maxDate.getDate() - Math.max(0, days - 1));
        controls.desde.value = localIso(start);
        controls.hasta.value = localIso(maxDate);
    }

    let reloadTimer = null;
    function scheduleReload() {
        window.clearTimeout(reloadTimer);
        reloadTimer = window.setTimeout(() => cargar({ fit: false }), 280);
    }

    async function copyShareLink() {
        const value = currentPageUrl().toString();
        try {
            if (navigator.clipboard?.writeText) {
                await navigator.clipboard.writeText(value);
            } else {
                const input = document.createElement('textarea');
                input.value = value;
                input.style.position = 'fixed';
                input.style.opacity = '0';
                document.body.appendChild(input);
                input.select();
                document.execCommand('copy');
                input.remove();
            }
            dom.status.textContent = 'Enlace de la vista copiado.';
        } catch (error) {
            showError('No fue posible copiar el enlace; copia la direccion del navegador.');
        }
    }

    controls.btnCargar.addEventListener('click', () => cargar());
    controls.btnRetry.addEventListener('click', () => cargar({ fit: !hasValidView }));
    controls.btnVista.addEventListener('click', () => fitToRisk(latestRiskCells.slice(0, 30)));
    controls.btnCompartir.addEventListener('click', copyShareLink);
    controls.btnFullscreen.addEventListener('click', async () => {
        const root = dom.workspace;
        if (!document.fullscreenElement && root.requestFullscreen) {
            await root.requestFullscreen();
        } else if (document.exitFullscreen) {
            await document.exitFullscreen();
        }
        setTimeout(() => map.invalidateSize(), 180);
    });

    controls.verRiesgo.addEventListener('change', () => {
        layerToggle();
        syncBrowserUrl();
    });

    [controls.verWaze, controls.verHechos, controls.verMatches].forEach((input) => {
        input.addEventListener('change', () => {
            layerToggle();
            scheduleReload();
        });
    });

    [controls.horizonte, controls.wazeHoras, controls.ventana, controls.precision, controls.limite].forEach((input) => {
        input.addEventListener('change', scheduleReload);
    });

    [controls.desde, controls.hasta].forEach((input) => {
        input.addEventListener('change', () => {
            document.querySelectorAll('.risk-preset-group button').forEach((button) => button.classList.remove('is-active'));
            scheduleReload();
        });
    });

    document.querySelectorAll('.risk-preset-group button').forEach((button) => {
        button.addEventListener('click', () => {
            setPreset(button.dataset.preset);
            cargar();
        });
    });

    dom.topZones.addEventListener('click', (event) => {
        const row = event.target.closest('.risk-zone-row');
        if (!row) return;

        const zone = latestRiskCells.find((item) => item.cell === row.dataset.cell);
        const marker = markerByCell.get(row.dataset.cell);
        if (!zone || !marker) return;

        selectZone(zone);
        const center = marker.getBounds ? marker.getBounds().getCenter() : marker.getLatLng();
        map.setView(center, Math.max(map.getZoom(), 15));
        marker.openPopup();
    });

    document.addEventListener('fullscreenchange', () => {
        setTimeout(() => map.invalidateSize(), 180);
    });

    applyUrlState();
    layerToggle();
    cargar();
</script>
@stop
