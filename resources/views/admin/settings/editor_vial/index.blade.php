@extends('adminlte::page')

@section('title', 'Editor vial 2D')

@section('css')
    <link rel="stylesheet" href="{{ asset('css/editor-vial.css') }}?v={{ filemtime(public_path('css/editor-vial.css')) }}">
@stop

@section('content_header')
    <div class="ev-heading">
        <div><h1>Editor vial 2D</h1><p>Infraestructura, croquis y auditorías viales</p></div>
        <a href="{{ route('settings.reconstructor_transito.index') }}" class="btn btn-sm btn-outline-secondary">Editor anterior</a>
    </div>
@stop

@section('content')
<div id="editor-vial" data-user="{{ auth()->id() }}">
    <div class="ev-topbar">
        <input id="ev-name" aria-label="Nombre del proyecto" value="Proyecto sin título" maxlength="100">
        <div class="ev-actions">
            <button id="ev-new" type="button"><i class="fas fa-file"></i> Nuevo</button>
            <button id="ev-save" type="button"><i class="fas fa-save"></i> Guardar borrador</button>
            <button id="ev-export" type="button" title="Exportar proyecto editable"><i class="fas fa-download"></i> Exportar</button>
            <button id="ev-report" type="button" title="Exportar informe imprimible"><i class="fas fa-file-alt"></i> Informe</button>
            <button id="ev-import" type="button"><i class="fas fa-folder-open"></i> Importar</button>
            <input id="ev-file" type="file" accept=".json,application/json" hidden>
            <button id="ev-fullscreen" type="button" aria-pressed="false"><i class="fas fa-expand"></i> Pantalla completa</button>
        </div>
        <span id="ev-status" role="status">Iniciando editor…</span>
        <span id="ev-reference-note" hidden></span>
    </div>

    <div class="ev-workspace">
        <aside class="ev-panel ev-left">
            <h2>Herramientas</h2>
            <button class="ev-tool active" type="button" data-tool="select"><i class="fas fa-mouse-pointer"></i> Seleccionar</button>
            <button class="ev-tool" type="button" data-tool="pan"><i class="fas fa-hand-paper"></i> Mover vista</button>
            <h3>Participantes</h3>
            <label class="ev-auto-join"><input id="ev-align-vehicle" type="checkbox" checked> Orientar a la vía</label>
            <button class="ev-tool" type="button" data-tool="car"><i class="fas fa-car"></i> Añadir automóvil</button>
            <button class="ev-tool" type="button" data-tool="truck"><i class="fas fa-truck-pickup"></i> Añadir camioneta</button>
            <button class="ev-tool" type="button" data-tool="train"><i class="fas fa-train"></i> Añadir tren</button>
            <h3>Infraestructura</h3>
            <button class="ev-tool" type="button" data-tool="road"><i class="fas fa-road"></i> Dibujar calle</button>
            <button class="ev-tool" type="button" data-tool="rail"><i class="fas fa-train"></i> Dibujar vía férrea</button>
            <label class="ev-auto-join"><input id="ev-auto-join" type="checkbox" checked> Unión automática</label>
            <button class="ev-tool" type="button" data-tool="median"><i class="fas fa-tree"></i> Dibujar camellón</button>
            <button class="ev-tool" type="button" data-tool="junction"><i class="fas fa-road"></i> Área de unión</button>
            <button class="ev-tool" type="button" data-tool="crosswalk"><i class="fas fa-bars"></i> Paso peatonal</button>
            <button class="ev-tool" type="button" data-tool="sign"><i class="fas fa-exclamation-triangle"></i> Señal</button>
            <h3>Entorno construido</h3>
            <select id="ev-building-type" aria-label="Tipo de edificación"></select>
            <button id="ev-place-building" type="button"><i class="fas fa-house"></i> Colocar edificación</button>
            <h3>Catálogo de vehículos <small id="ev-vehicle-count"></small></h3>
            <select id="ev-vehicle-category" aria-label="Categoría de vehículo"><option value="">Todas las categorías</option></select>
            <input id="ev-vehicle-search" type="search" placeholder="Buscar modelo" aria-label="Buscar vehículo">
            <div id="ev-vehicle-catalog" role="group" aria-label="Modelos de vehículos"></div>
            <h3>Auditoría</h3>
            <button class="ev-tool" type="button" data-tool="measure"><i class="fas fa-ruler"></i> Medición</button>
            <button class="ev-tool" type="button" data-tool="note"><i class="fas fa-sticky-note"></i> Observación</button>
            <h3>Cruces prefabricados</h3>
            <select id="ev-preset-list" aria-label="Tipo de cruce">
                <option value="cross">Cruce de cuatro ramas</option>
                <option value="tee">Intersección en T</option>
                <option value="oblique">Entronque oblicuo</option>
                <option value="avenue">Avenida con calzadas separadas</option>
            </select>
            <button id="ev-preset-insert" type="button"><i class="fas fa-plus"></i> Insertar cruce</button>
            <h3>Escenarios preinstalados</h3>
            <select id="ev-regional-list" aria-label="Escenario preinstalado">
                <option value="cointzio">Morelia · Cointzio (según captura)</option>
                <option value="mixed">Auditoría urbana · pavimento mixto</option>
            </select>
            <button id="ev-regional-insert" type="button"><i class="fas fa-plus"></i> Insertar escenario</button>
            <h3>Biblioteca local</h3>
            <button id="ev-template-save" type="button"><i class="fas fa-plus"></i> Guardar infraestructura</button>
            <select id="ev-template-list" aria-label="Escenarios guardados"><option value="">Elegir escenario</option></select>
            <button id="ev-template-insert" type="button">Insertar escenario</button>
        </aside>

        <main class="ev-main">
            <div class="ev-canvasbar">
                <span id="ev-help">Selecciona un elemento o dibuja una calle.</span>
                <label class="ev-label-control">Etiquetas <select id="ev-label-mode"><option value="participants">Vehículos</option><option value="selected">Solo selección</option><option value="all">Todas</option></select></label>
                <button id="ev-undo" type="button" title="Deshacer" aria-label="Deshacer"><i class="fas fa-undo"></i></button>
                <button id="ev-redo" type="button" title="Rehacer" aria-label="Rehacer"><i class="fas fa-redo"></i></button>
                <button id="ev-delete" type="button" title="Eliminar selección"><i class="fas fa-trash"></i></button>
                <button id="ev-zoom-out" type="button" title="Alejar">−</button>
                <span id="ev-zoom">100%</span>
                <button id="ev-zoom-in" type="button" title="Acercar">+</button>
                <button id="ev-center" type="button" title="Encuadrar escena y recorridos"><i class="fas fa-crosshairs"></i> Ver todo</button>
            </div>
            <div id="ev-stage" aria-label="Lienzo del editor vial"></div>
            <div class="ev-footer">
                <span id="ev-coordinate" title="Coordenadas locales del plano, no GPS">X: 0.0 m · Y: 0.0 m</span>
                <span id="ev-grid-size">Cuadrícula: 5 m</span>
            </div>
            <div class="ev-playback">
                <div class="ev-playback-actions">
                    <button id="ev-play" type="button" disabled>Reproducir todos</button>
                    <button id="ev-reset" type="button">Volver a editar</button>
                    <select id="ev-rate" aria-label="Ritmo de reproducción" style="width:auto"><option value="1">Tiempo real</option><option value="0.5">Cámara lenta ×½</option><option value="0.25">Cámara lenta ×¼</option></select>
                    <button type="button" id="ev-response" hidden>Simular después del contacto</button>
                    <details class="ev-demo"><summary>Más opciones</summary><button id="ev-physics" type="button">Demostración física</button></details>
                </div>
                <div class="ev-timeline-row">
                    <label for="ev-timeline">Tiempo</label>
                    <input id="ev-timeline" type="range" min="0" max="1" step="0.01" value="0" disabled>
                    <span id="ev-time">0.0 s</span>
                </div>
                <div id="ev-review-warning" role="alert" hidden><strong>Reproducción detenida</strong><span>Primer contacto aproximado. Puedes revisar el instante o continuar con una respuesta física ilustrativa.</span></div>
                <p id="ev-playback-guide" role="status" hidden></p>
                <small>Simulación ilustrativa · Las rutas propuestas no son evidencia.</small>
            </div>
        </main>

        <aside class="ev-panel ev-right">
            <h2>Simulación 2D</h2>
            <button type="button" id="ev-demo-cointzio" style="width:100%;margin-bottom:8px">Probar ejemplo de Cointzio</button>
            <button type="button" id="ev-aim" style="background:#096253;color:white;font-weight:700;width:100%;min-height:48px">Marcar encuentro de dos vehículos</button>
            <div id="ev-plan-summary" role="status" style="padding:8px 0;line-height:1.45"></div>
            <div class="ev-inspector-tabs" role="group" aria-label="Panel de trabajo">
                <button type="button" data-inspector="route" class="active" aria-pressed="true">Recorrido</button>
                <button type="button" data-inspector="contact" aria-pressed="false">Contacto</button>
                <button type="button" data-inspector="properties" aria-pressed="false">Datos</button>
                <button type="button" data-inspector="scene" aria-pressed="false">Escena</button>
            </div>
            <div id="ev-preview-mode" hidden>
                <strong id="ev-preview-mode-label">Vista de revisión</strong>
                <button id="ev-edit-preview" type="button">Volver a editar</button>
            </div>
            <p id="ev-selection">Sin selección</p>
            <section id="ev-inspector-route">
                <label for="ev-route-vehicle">Vehículo seleccionado</label>
                <select id="ev-route-vehicle"><option value="">Selecciona un vehículo</option></select>
                <details id="ev-participants-details" class="ev-participants-details">
                    <summary>Participantes y recorridos</summary>
                    <label for="ev-route-view">Mostrar recorridos</label>
                    <select id="ev-route-view"><option value="all">Todos los participantes</option><option value="selected">Solo seleccionado</option><option value="none">Ocultar recorridos</option></select>
                    <div id="ev-route-legend" aria-label="Participantes y colores"></div>
                    <button id="ev-contact-add" type="button"><i class="fas fa-map-marker-alt"></i> Registro de contacto</button>
                </details>
                <p id="ev-route-empty" class="ev-model-note">Coloca un vehículo o selecciónalo en el plano para marcar su recorrido.</p>
                <section id="ev-route-panel" hidden>
                    <section style="border:1px solid #479dbb;border-radius:8px;padding:12px;margin:8px 0">
                        <label for="ev-drive-speed">Velocidad de simulación (km/h)</label>
                        <input type="number" id="ev-drive-speed" placeholder="Usar tiempos registrados" min="0" max="300" step="0.1" style="font-size:22px;font-weight:bold">
                        <div style="display:flex;gap:6px;margin:6px 0">
                            <button type="button" id="ev-slower">−5</button>
                            <button type="button" id="ev-park">Detener</button>
                            <button type="button" id="ev-faster">+5</button>
                        </div>
                        <label><input type="checkbox" id="ev-round"> Suavizar curvas</label>
                        <p id="ev-drive-info" class="ev-model-note"></p>
                        <button type="button" id="ev-recorded">Usar tiempos registrados</button>
                    </section>
                    <div class="ev-route-progress" id="ev-route-progress" role="status"></div>
                    <button id="ev-route-fit" type="button">Ver recorrido completo</button>
                    <div class="ev-rotation">
                        <label for="ev-initial-angle">Orientación inicial (°)</label>
                        <div class="ev-rotation-buttons">
                            <button id="ev-rotate-left" type="button" title="Girar 90 grados a la izquierda" aria-label="Girar 90 grados a la izquierda">↶ 90°</button>
                            <input id="ev-initial-angle" type="number" min="-360" max="360" step="0.1" value="0">
                            <button id="ev-rotate-right" type="button" title="Girar 90 grados a la derecha" aria-label="Girar 90 grados a la derecha">90° ↷</button>
                        </div>
                        <button id="ev-rotate-flip" type="button">Invertir frente 180°</button>
                        <p class="ev-model-note">También puedes arrastrar el círculo Frente junto al vehículo.</p>
                        <label for="ev-heading-mode">Orientación en reproducción</label>
                        <select id="ev-heading-mode">
                            <option value="track">Seguir el trazo (visual)</option>
                            <option value="recorded">Orientaciones registradas</option>
                            <option value="reverse">Frente opuesto (reversa visual)</option>
                        </select>
                    </div>
                    <label for="ev-route-source">Fuente de las posiciones</label>
                    <input id="ev-route-source" type="text" maxlength="200" placeholder="Video, levantamiento, registro…">
                    <div class="ev-route-form">
                        <label for="ev-route-time">Siguiente tiempo (s)<input id="ev-route-time" type="number" min="0.01" max="600" step="0.01" value="1"></label>
                    </div>
                    <label id="ev-route-angle-field" for="ev-route-angle" hidden>Orientación del siguiente punto (°)
                        <input id="ev-route-angle" type="number" min="-360" max="360" step="0.1" value="0" disabled>
                    </label>
                    <button id="ev-route-add" type="button" aria-pressed="false">Marcar recorrido</button>
                    <p id="ev-route-instruction" class="ev-model-note">La posición del vehículo en el plano es el inicio. Marca las posiciones siguientes. El tiempo avanza 1 s por punto como referencia; corrígelo con tus registros.</p>
                    <button id="ev-route-play" type="button" disabled>Reproducir todos</button>
                    <details class="ev-route-details">
                        <summary>Puntos del recorrido</summary>
                        <div id="ev-route-list"></div>
                        <button id="ev-route-clear" type="button" disabled>Borrar recorrido</button>
                    </details>
                    <details class="ev-route-details">
                        <summary>Importar posiciones registradas</summary>
                        <button id="ev-route-import" type="button">Cargar tabla CSV</button>
                        <input id="ev-route-file" type="file" accept=".csv,text/csv" hidden>
                        <p class="ev-model-note">Columnas: tiempo_s, x_m, y_m, orientacion_grados. La primera fila de datos debe tener tiempo 0; utiliza coordenadas del plano y tiempos documentados.</p>
                    </details>
                    <details class="ev-route-details">
                        <summary>Velocidad documentada</summary>
                        <label for="ev-observed-speed">Velocidad documentada (km/h)</label>
                        <input id="ev-observed-speed" type="number" min="0" max="300" step="0.1" placeholder="Sin dato">
                        <label for="ev-speed-source">Fuente de la velocidad</label>
                        <input id="ev-speed-source" type="text" maxlength="200" placeholder="Video, registro, declaración…">
                        <p class="ev-model-note">Dato de registro independiente de la reproducción.</p>
                    </details>
                </section>
            </section>
            <section id="ev-inspector-contact" hidden>
                <label for="ev-contact-records">Registros de contacto</label>
                <select id="ev-contact-records"><option value="">Seleccionar contacto</option></select>
                <button id="ev-contact-new" type="button">+ Ubicar contacto documentado</button>
                <p id="ev-contact-empty" class="ev-model-note">Marca el lugar del contacto según tu evidencia y vincula los vehículos identificados.</p>
                <section id="ev-contact-record" hidden>
                    <button type="button" id="ev-auto">Generar dos rutas rectas</button>
                    <p class="ev-model-note">La propuesta sincroniza la llegada de los centros a la marca. Los contornos pueden tocarse antes. No sigue carriles ni sustituye las posiciones registradas.</p>
                    <div class="ev-evidence-summary">
                        <strong id="ev-contact-summary" role="status"></strong>
                        <p id="ev-contact-missing"></p>
                    </div>
                    <label for="ev-contact-name">Nombre de la marca</label>
                    <input id="ev-contact-name" maxlength="100" type="text">
                    <label for="ev-contact-source">Evidencia o fuente</label>
                    <textarea id="ev-contact-source" maxlength="200" rows="2" placeholder="Referencia a fotografía, croquis o video"></textarea>
                    <label for="ev-contact-time">Tiempo documentado (s, opcional)</label>
                    <input id="ev-contact-time" type="number" min="0" max="600" step="0.1" placeholder="Sin dato">
                    <div class="ev-contact-actions">
                        <button id="ev-contact-move" type="button">Mover marca</button>
                        <button id="ev-contact-remove" type="button">Eliminar marca</button>
                    </div>
                    <h3>Participantes identificados</h3>
                    <p class="ev-model-note">Marca los vehículos que correspondan y abre sus recorridos. Las posiciones originales se conservan.</p>
                    <div id="ev-contact-participants"></div>
                </section>
            </section>
            <section id="ev-inspector-properties" hidden>
                <div id="ev-properties"></div>
            </section>
            <section id="ev-inspector-scene" hidden>
                <h3>Orientación del plano</h3>
                <label for="ev-north-angle">Norte (° desde arriba, opcional)</label>
                <input id="ev-north-angle" type="number" min="-360" max="360" step="1" placeholder="Sin determinar">
                <p class="ev-model-note">0° indica norte hacia arriba. Introduce la referencia conocida; no modifica la geometría.</p>
                <h3>Revisión de información</h3>
                <div id="ev-scene-review"></div>
                <h3>Elementos del proyecto</h3>
                <div class="ev-folder-controls">
                    <button id="ev-folder-collapse" type="button">Cerrar carpetas</button>
                    <button id="ev-folder-expand" type="button">Abrir carpetas</button>
                </div>
                <div id="ev-objects"></div>
            </section>
        </aside>
    </div>
</div>
@stop

@section('js')
    @if(file_exists(public_path('js/editor-vial.js')))
        <script src="{{ asset('js/editor-vial.js') }}?v={{ filemtime(public_path('js/editor-vial.js')) }}"></script>
    @else
        <script>document.getElementById('ev-status').textContent = 'Falta compilar el editor. Ejecuta npm run dev.';</script>
    @endif
@stop

