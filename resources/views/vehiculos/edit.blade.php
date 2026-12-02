@extends('adminlte::page')

@section('title', 'Editar Vehículo del Hecho')

@section('content_header')
    <h1>Editar Vehículo del Hecho: {{ $hecho->folio_c5i }}</h1>
@stop

@section('content')
    <div class="row">
        <div class="col-md-12">
            <div class="card card-outline card-primary">
                <div class="card-header">
                    <h3 class="card-title">Datos del Vehículo</h3>
                </div>
                <div class="card-body">
                    <form action="{{ route('vehiculos.update', [$hecho->id, $vehiculo->id]) }}" method="POST" enctype="multipart/form-data">
                        @csrf
                        @method('PUT')

                        @if(!empty($gruaCampoBloqueado) || !empty($corralonCampoBloqueado))
                            <div class="alert alert-warning">
                                <i class="fa-solid fa-lock"></i>
                                Los datos de grúa o corralón que ya estén capturados quedaron fijos para este hecho de Delegaciones. Los campos vacíos todavía se pueden capturar.
                            </div>
                        @endif

                        <div class="row">
                            <!-- Marca -->
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="marca">Marca</label>
                                    <select name="marca" id="marca" class="form-control @error('marca') is-invalid @enderror" required>
                                        <option value="">-- Seleccione --</option>
                                        @foreach ($vehiculoCatalogos['marcas'] as $valor => $etiqueta)
                                            <option value="{{ $valor }}" {{ strcasecmp((string) old('marca', $vehiculo->marca), $valor) === 0 ? 'selected' : '' }}>{{ $etiqueta }}</option>
                                        @endforeach
                                    </select>
                                    @error('marca')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <!-- Modelo -->
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="modelo">Modelo</label>
                                    <input type="text" name="modelo" id="modelo" class="form-control @error('modelo') is-invalid @enderror" 
                                           value="{{ old('modelo', $vehiculo->modelo) }}" placeholder="Ingrese el modelo">
                                    @error('modelo')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <!-- Tipo General -->
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="tipo_general">Tipo de Vehículo<span style="color: red">*</span></label>
                                    <select name="tipo_general" id="tipo_general" class="form-control" required>
                                        <option value="">-- Seleccione --</option>
                                        @foreach ($vehiculoCatalogos['tipos_generales'] as $valor => $etiqueta)
                                            <option value="{{ $valor }}" {{ old('tipo_general', $tipoGeneralActual) === $valor ? 'selected' : '' }}>{{ $etiqueta }}</option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>

                            <!-- Carrocería -->
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="tipo">Carrocería<span style="color: red">*</span></label>
                                    <select name="tipo" id="tipo" class="form-control @error('tipo') is-invalid @enderror" required>
                                        <option value="">-- Seleccione un tipo general primero --</option>
                                    </select>
                                    @error('tipo')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <!-- Fila para aseguradora -->
                            <div class="row">
                                <!-- Línea -->
                                <div class="col-md-3">
                                    <div class="form-group">
                                        <label for="linea">Línea</label>
                                        <input type="text" name="linea" id="linea" class="form-control @error('linea') is-invalid @enderror" 
                                                value="{{ old('linea', $vehiculo->linea) }}" placeholder="Ingrese la línea" required>
                                        @error('linea')
                                            <span class="invalid-feedback" role="alert">
                                                <strong>{{ $message }}</strong>
                                            </span>
                                        @enderror
                                    </div>
                                </div>
                                <!-- Aseguradora -->
                                <div class="col-md-4">
                                    <div class="form-group">
                                        <label for="aseguradora">Aseguradora</label>
                                        <select name="aseguradora" id="aseguradora" class="form-control @error('aseguradora') is-invalid @enderror">
                                            <option value="">-- Sin aseguradora --</option>
                                            @foreach ($vehiculoCatalogos['aseguradoras'] as $valor => $etiqueta)
                                                <option value="{{ $valor }}" {{ strcasecmp((string) old('aseguradora', optional($servicioActual)->aseguradora ?? $vehiculo->aseguradora), $valor) === 0 ? 'selected' : '' }}>{{ $etiqueta }}</option>
                                            @endforeach
                                        </select>
                                        @error('aseguradora')
                                            <span class="invalid-feedback" role="alert">
                                                <strong>{{ $message }}</strong>
                                            </span>
                                        @enderror
                                    </div>
                                </div>
                            </div>

                        <!-- Color, Placas, Estado de Placas -->
                        <div class="row">
                            <!-- Color -->
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="color">Color</label>
                                    <select name="color" id="color" class="form-control @error('color') is-invalid @enderror" required>
                                        <option value="">-- Seleccione --</option>
                                        @foreach ($vehiculoCatalogos['colores'] as $valor => $etiqueta)
                                            <option value="{{ $valor }}" {{ strcasecmp((string) old('color', $vehiculo->color), $valor) === 0 ? 'selected' : '' }}>{{ $etiqueta }}</option>
                                        @endforeach
                                    </select>
                                    @error('color')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <!-- Placas -->
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="placas">Placas (opcional)</label>
                                    <input type="text" name="placas" id="placas" class="form-control @error('placas') is-invalid @enderror" 
                                           value="{{ old('placas', $vehiculo->placas) }}" placeholder="Ingrese las placas" maxlength="15">
                                    @error('placas')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <!-- Estado de Placas -->
                            <div class="col-md-5" id="estado_placas_grupo">
                                <div class="form-group">
                                    <label for="estado_placas">Estado de Placas</label>
                                    <select name="estado_placas" id="estado_placas" class="form-control @error('estado_placas') is-invalid @enderror">
                                        <option value="">-- Seleccione --</option>
                                        @foreach ($vehiculoCatalogos['estados_placas'] as $valor => $etiqueta)
                                            <option value="{{ $valor }}" {{ strcasecmp((string) old('estado_placas', $vehiculo->estado_placas), $valor) === 0 ? 'selected' : '' }}>{{ $etiqueta }}</option>
                                        @endforeach
                                    </select>
                                    @error('estado_placas')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="numero_economico">Número económico (opcional)</label>
                                    <input type="text" name="numero_economico" id="numero_economico"
                                           class="form-control @error('numero_economico') is-invalid @enderror"
                                           value="{{ old('numero_economico', $vehiculo->numero_economico) }}" maxlength="50"
                                           placeholder="Ej. 04-151">
                                    @error('numero_economico')
                                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <!-- Serie, Capacidad -->
                        <div class="row">
                            <!-- Serie -->
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="serie">Serie</label>
                                    <input type="text" name="serie" id="serie" class="form-control @error('serie') is-invalid @enderror" 
                                           value="{{ old('serie', $vehiculo->serie) }}" placeholder="Ingrese la serie">
                                    @error('serie')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <!-- Capacidad de Personas -->
                            <div class="col-md-1">
                                <div class="form-group">
                                    <label for="capacidad_personas">Capacidad</label>
                                    <input type="number" name="capacidad_personas" id="capacidad_personas" class="form-control @error('capacidad_personas') is-invalid @enderror" 
                                           value="{{ old('capacidad_personas', $vehiculo->capacidad_personas) }}" min="0" required>
                                    @error('capacidad_personas')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>
                            
                            <!-- Tipo de Servicio -->
                            <div class="col-md-5">
                                <div class="form-group">
                                    <label for="tipo_servicio">Tipo de Servicio</label>
                                    <select name="tipo_servicio" id="tipo_servicio" class="form-control @error('tipo_servicio') is-invalid @enderror" required>
                                        @foreach ($vehiculoCatalogos['tipos_servicio'] as $valor => $etiqueta)
                                            <option value="{{ $valor }}" {{ strcasecmp((string) old('tipo_servicio', $vehiculo->tipo_servicio), $valor) === 0 ? 'selected' : '' }}>{{ $etiqueta }}</option>
                                        @endforeach
                                    </select>
                                    @error('tipo_servicio')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <!-- Tarjeta, Conductor, Teléfono -->
                        <div class="row">
                            <!-- Tarjeta de Circulación Nombre -->
                            <div class="col-md-5">
                                <div class="form-group">
                                    <label for="tarjeta_circulacion_nombre">Tarjeta de Circulación Nombre</label>
                                    <input type="text" name="tarjeta_circulacion_nombre" id="tarjeta_circulacion_nombre" class="form-control @error('tarjeta_circulacion_nombre') is-invalid @enderror" 
                                           value="{{ old('tarjeta_circulacion_nombre', $vehiculo->tarjeta_circulacion_nombre) }}" placeholder="Ingrese el nombre de la tarjeta de circulación">
                                    @error('tarjeta_circulacion_nombre')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <!-- Conductor -->
                            <div class="col-md-5">
                                <div class="form-group">
                                    <label for="conductor_nombre">Nombre del Conductor</label>
                                    <input type="text" name="conductor_nombre" id="conductor_nombre"
                                           class="form-control @error('conductor_nombre') is-invalid @enderror"
                                           value="{{ old('conductor_nombre', $conductor ? $conductor->nombre : '') }}" placeholder="Ingrese el nombre del conductor">
                                    @error('conductor_nombre')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <!-- Teléfono -->
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label for="telefono">Teléfono</label>
                                    <input type="tel" name="telefono" id="telefono"
                                           class="form-control @error('telefono') is-invalid @enderror"
                                           value="{{ old('telefono', $conductor ? $conductor->telefono : '') }}" placeholder="Ingrese el teléfono del conductor" pattern="[0-9]{10}">
                                    <small class="form-text text-muted">Formato: 10 dígitos</small>
                                    @error('telefono')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <!-- Domicilio, Sexo, Ocupación -->
                        <div class="row">
                            <!-- Domicilio -->
                            <div class="col-md-5">
                                <div class="form-group">
                                    <label for="domicilio">Domicilio</label>
                                    <input type="text" name="domicilio" id="domicilio"
                                           class="form-control @error('domicilio') is-invalid @enderror"
                                           value="{{ old('domicilio', $conductor ? $conductor->domicilio : '') }}" placeholder="Ingrese el domicilio del conductor">
                                    @error('domicilio')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <!-- Sexo -->
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="sexo">Sexo</label>
                                    <select name="sexo" id="sexo" class="form-control @error('sexo') is-invalid @enderror">
                                        <option value="" disabled {{ old('sexo', optional($conductor)->sexo) ? '' : 'selected' }}>Seleccione el sexo</option>
                                        <option value="MASCULINO" {{ old('sexo', optional($conductor)->sexo) == 'MASCULINO' ? 'selected' : '' }}>Masculino</option>
                                        <option value="FEMENINO" {{ old('sexo', optional($conductor)->sexo) == 'FEMENINO' ? 'selected' : '' }}>Femenino</option>
                                        <option value="OTRO" {{ old('sexo', optional($conductor)->sexo) == 'OTRO' ? 'selected' : '' }}>Otro</option>
                                    </select>
                                    @error('sexo')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <!-- Ocupación -->
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="ocupacion">Ocupación</label>
                                    <input type="text" name="ocupacion" id="ocupacion"
                                           class="form-control @error('ocupacion') is-invalid @enderror"
                                           value="{{ old('ocupacion', $conductor ? $conductor->ocupacion : '') }}" placeholder="Ingrese la ocupación del conductor">
                                    @error('ocupacion')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <!-- Edad, Tipo de Licencia, Estado de Licencia, Vigencia de Licencia -->
                        <div class="row">
                            <!-- Edad -->
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label for="edad">Edad</label>
                                    <input type="number" name="edad" id="edad"
                                           class="form-control @error('edad') is-invalid @enderror"
                                           value="{{ old('edad', $conductor ? $conductor->edad : '') }}" placeholder="Ingrese la edad del conductor" min="0" max="100">
                                    @error('edad')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <!-- Tipo de Licencia -->
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="tipo_licencia">Tipo de Licencia</label>
                                    <input type="text" name="tipo_licencia" id="tipo_licencia"
                                           class="form-control @error('tipo_licencia') is-invalid @enderror"
                                           value="{{ old('tipo_licencia', $conductor ? $conductor->tipo_licencia : '') }}" placeholder="Ingrese el tipo de licencia">
                                    @error('tipo_licencia')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <!-- Estado de Licencia -->
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="estado_licencia">Estado de Licencia</label>
                                    <input type="text" name="estado_licencia" id="estado_licencia"
                                           class="form-control @error('estado_licencia') is-invalid @enderror"
                                           value="{{ old('estado_licencia', $conductor ? $conductor->estado_licencia : '') }}" placeholder="Ingrese el estado de la licencia">
                                    @error('estado_licencia')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <!-- Vigencia de Licencia -->
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="vigencia_licencia">Vigencia de Licencia</label>
                                    <input type="date" name="vigencia_licencia" id="vigencia_licencia"
                                           class="form-control @error('vigencia_licencia') is-invalid @enderror"
                                           value="{{ old('vigencia_licencia', $conductor ? $conductor->vigencia_licencia : '') }}">
                                    @error('vigencia_licencia')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <!-- Número de Licencia -->
                        <div class="row">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="numero_licencia">Número de Licencia</label>
                                    <input type="text" name="numero_licencia" id="numero_licencia"
                                           class="form-control @error('numero_licencia') is-invalid @enderror"
                                           value="{{ old('numero_licencia', $conductor ? $conductor->numero_licencia : '') }}" placeholder="Ingrese el número de licencia">
                                    @error('numero_licencia')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <!-- Checkbox para licencia permanente -->
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="permanente">Licencia Permanente</label>
                                    <input type="hidden" name="permanente" value="0">
                                    <input type="checkbox" name="permanente" id="permanente" 
                                           class="@error('permanente') is-invalid @enderror" 
                                           {{ old('permanente') ? 'checked' : '' }}>
                                    @error('permanente')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <div class="col-md-2">
                                <div class="form-group">
                                    <label class="d-block">&nbsp;</label>
                                    @if(auth()->user() && auth()->user()->hasRole('Superadmin'))
                                        <button
                                            type="button"
                                            class="btn btn-outline-warning btn-block js-licencia-puntos-prueba"
                                            data-url="{{ route('licencias_puntos.index') }}"
                                            data-conductor-id="{{ $conductor ? $conductor->id : '' }}"
                                            data-hecho-id="{{ $hecho->id }}"
                                            data-referencia="{{ $hecho->folio_c5i }}"
                                        >
                                            <i class="fa-solid fa-triangle-exclamation"></i> Añadir multa (en prueba)
                                        </button>
                                    @else
                                        <button type="button" class="btn btn-outline-secondary btn-block" disabled title="Disponible solo para Superadmin">
                                            <i class="fa-solid fa-lock"></i> Añadir multa (en prueba)
                                        </button>
                                    @endif
                                </div>
                            </div>
                        </div>

                        <div class="row" id="permiso_circular_grupo">
                            <div class="col-md-6">
                                <div class="form-group">
                                    <label for="permiso_circular">Permiso para circular: estado o asociación</label>
                                    <input type="text" name="permiso_circular" id="permiso_circular"
                                           class="form-control @error('permiso_circular') is-invalid @enderror"
                                           value="{{ old('permiso_circular', $vehiculo->permiso_circular) }}" maxlength="60"
                                           placeholder="Ej. MICHOACÁN o UDC">
                                    @error('permiso_circular')
                                        <span class="invalid-feedback" role="alert"><strong>{{ $message }}</strong></span>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <!-- Partes Dañadas, Monto de los Daños, Grúa, Corralón -->
                        <div class="row">
                            <!-- Partes Dañadas -->
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="partes_danadas">Partes Dañadas</label>
                                    <textarea name="partes_danadas" id="partes_danadas"
                                              class="form-control @error('partes_danadas') is-invalid @enderror"
                                              placeholder="Describa las partes dañadas del vehículo" required>{{ old('partes_danadas', $vehiculo->partes_danadas) }}</textarea>
                                    @error('partes_danadas')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <!-- Monto de los Daños -->
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="monto_danos">Monto de los Daños</label>
                                    <input type="number" name="monto_danos" id="monto_danos"
                                           class="form-control @error('monto_danos') is-invalid @enderror"
                                           value="{{ old('monto_danos', $vehiculo->monto_danos) }}" placeholder="Ingrese el monto estimado" min="0" step="0.01" required>
                                    @error('monto_danos')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <!-- Grúa -->
                            <div class="col-md-3">
                                <div class="form-group">
                                    <label for="grua_id">Grúa</label>
                                    <select name="grua_id" id="grua_id" class="form-control @error('grua_id') is-invalid @enderror" {{ !empty($gruaCampoBloqueado) ? 'disabled' : '' }}>
                                        <option value="">Seleccione una grúa</option>
                                        @foreach ($gruas as $grua)
                                            @php
                                                $corralonGrua = trim((string) ($grua->ubicacion_corralon ?: $grua->nombre));
                                            @endphp
                                            <option value="{{ $grua->id }}" 
                                                data-corralon="{{ $corralonGrua }}"
                                                {{ old('grua_id', $gruaActualId) == $grua->id ? 'selected' : '' }}>
                                                {{ $grua->nombre }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('grua_id')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <!-- Corralón -->
                            <div class="col-md-2">
                                <div class="form-group">
                                    <label for="corralon">Corralón</label>
                                    <select name="corralon" id="corralon"
                                            class="form-control @error('corralon') is-invalid @enderror" {{ !empty($corralonCampoBloqueado) ? 'disabled' : '' }}>
                                        <option value="">Seleccione un corralón</option>
                                        @php
                                            $corralonSeleccionado = old('corralon', $vehiculo->corralon);
                                        @endphp
                                        @foreach (($corralones ?? collect()) as $corralon)
                                            <option value="{{ $corralon }}" {{ (string) $corralonSeleccionado === (string) $corralon ? 'selected' : '' }}>
                                                {{ $corralon }}
                                            </option>
                                        @endforeach
                                    </select>
                                    @error('corralon')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <!-- Daños Patrimoniales, Propiedad, Monto de Daños -->
                        <div class="row">
                            <!-- Daños Patrimoniales -->
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="danos_patrimoniales">Daños Patrimoniales</label>
                                    <textarea name="danos_patrimoniales" id="danos_patrimoniales"
                                              class="form-control @error('danos_patrimoniales') is-invalid @enderror"
                                              placeholder="Describa los daños patrimoniales">{{ old('danos_patrimoniales', $hecho->danos_patrimoniales ?? '') }}</textarea>
                                    @error('danos_patrimoniales')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <!-- Propiedad -->
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="propiedad">Propiedad</label>
                                    <input type="text" name="propiedad" id="propiedad"
                                           class="form-control @error('propiedad') is-invalid @enderror"
                                           value="{{ old('propiedad', $hecho->propiedades_afectadas ?? '') }}" placeholder="Ingrese el nombre del propietario afectado">
                                    @error('propiedad')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>

                            <!-- Monto de Daños -->
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="monto_danos_patrimoniales">Monto de los Daños</label>
                                    <input type="number" name="monto_danos_patrimoniales" id="monto_danos_patrimoniales"
                                           class="form-control @error('monto_danos_patrimoniales') is-invalid @enderror"
                                           value="{{ old('monto_danos_patrimoniales', $hecho->monto_danos_patrimoniales ?? '') }}" placeholder="Ingrese el monto estimado" min="0" step="0.01">
                                    @error('monto_danos_patrimoniales')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>
                        </div>

                        <!-- Sección de Foto en el formulario de edición -->
                        <div class="row">
                            <!-- Mostrar Foto Actual 
                            <div class="col-md-8">
                                <div class="form-group">
                                    <label>Foto Actual</label>
                                    <div class="d-flex flex-wrap">
                                        @if(!empty($vehiculo->fotos))
                                            <div class="m-2">
                                                <img src="{{ app(\App\Services\Fotos\HechoFotoStorage::class)->url($vehiculo->fotos) }}" alt="Foto del vehículo" class="img-thumbnail" width="120">
                                            </div>
                                        @else
                                            <p class="text-muted">No hay foto disponible.</p>
                                        @endif
                                    </div>
                                </div>
                            </div>
                            -->


                            <!-- Verificaciones, condición física y aseguradora (edit) -->
                            <div class="row">
                                <!-- Antecedentes del vehículo -->
                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label>
                                            <input type="checkbox" name="antecedente_vehiculo" value="1"
                                                   {{ old('antecedente_vehiculo', $vehiculo->antecedente_vehiculo) ? 'checked' : '' }}>
                                            ¿Antecedente vehicular?
                                        </label>
                                    </div>
                                </div>

                                @if($esDelegaciones)
                                    @php
                                        $reporteRoboValue = (string) old('reporte_robo', (int) ($vehiculo->reporte_robo ?? false));
                                    @endphp
                                    <div class="col-md-4">
                                        <div class="form-group">
                                            <label>¿Este vehículo tiene reporte de robo? <span class="text-danger">*</span></label>
                                            <select name="reporte_robo" class="form-control @error('reporte_robo') is-invalid @enderror" required>
                                                <option value="">Seleccione una opción</option>
                                                <option value="0" {{ $reporteRoboValue === '0' ? 'selected' : '' }}>No</option>
                                                <option value="1" {{ $reporteRoboValue === '1' ? 'selected' : '' }}>Sí</option>
                                            </select>
                                            @error('reporte_robo')
                                                <div class="text-danger small"><strong>{{ $message }}</strong></div>
                                            @enderror
                                        </div>
                                    </div>
                                @endif

                                <!-- Antecedentes del conductor -->
                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label>
                                            <input type="checkbox" name="antecedente_conductor" value="1"
                                                   {{ old('antecedente_conductor', optional($conductor)->antecedente_conductor) ? 'checked' : '' }}>
                                            ¿Antecedente conductor?
                                        </label>
                                    </div>
                                </div>

                                <!-- Cinturón -->
                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label>
                                            <input type="checkbox" name="cinturon" value="1"
                                                   {{ old('cinturon', optional($conductor)->cinturon) ? 'checked' : '' }}>
                                            ¿Usaba cinturón?
                                        </label>
                                    </div>
                                </div>

                                <!-- Certificado de lesiones -->
                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label>
                                            <input type="checkbox" name="certificado_lesiones" value="1"
                                                   {{ old('certificado_lesiones', optional($conductor)->certificado_lesiones) ? 'checked' : '' }}>
                                            Cert. lesiones
                                        </label>
                                    </div>
                                </div>

                                <!-- Certificado de alcoholemia -->
                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label>
                                            <input type="checkbox" name="certificado_alcoholemia" value="1"
                                                   {{ old('certificado_alcoholemia', optional($conductor)->certificado_alcoholemia) ? 'checked' : '' }}>
                                            Cert. alcoholemia
                                        </label>
                                    </div>
                                </div>

                                <!-- Aliento etílico -->
                                <div class="col-md-2">
                                    <div class="form-group">
                                        <label>
                                            <input type="checkbox" name="aliento_etilico" value="1"
                                                   {{ old('aliento_etilico', optional($conductor)->aliento_etilico) ? 'checked' : '' }}>
                                            Aliento etílico
                                        </label>
                                    </div>
                                </div>
                            </div>

                           

                            <!--
                            // Subir Nueva Foto 
                            <div class="col-md-4">
                                <div class="form-group">
                                    <label for="fotos">Cambiar Foto</label>
                                    <input type="file" name="fotos" id="fotos" class="form-control @error('fotos') is-invalid @enderror" accept="image/*">
                                    @error('fotos')
                                        <span class="invalid-feedback" role="alert">
                                            <strong>{{ $message }}</strong>
                                        </span>
                                    @enderror
                                </div>
                            </div>
                            -->
                        </div>




                        <!-- Botones -->
                        <div class="form-group text-center">
                            <button type="submit" class="btn btn-primary">
                                <i class="fa-solid fa-check"></i> Actualizar
                            </button>
                            <a href="{{ route('hechos.show', $hecho->id) }}" class="btn btn-secondary">
                                <i class="fa-solid fa-ban"></i> Cancelar
                            </a>
                        </div>
                    </form>
                </div>
            </div>
        </div>
    </div>
@stop

@section('css')
<style>
    /* ===== Labels ===== */
    .form-group label {
        font-weight: bold;
        color: #eaf0ff;
    }

    /* ===== Inputs & Selects (AdminLTE / Dark) ===== */
    .form-control,
    select.form-control {
        color: #eaf0ff;
        background-color: rgba(255,255,255,.06);
        border: 1px solid rgba(255,255,255,.12);
        border-radius: 12px;
    }

    /* ===== Placeholder ===== */
    .form-control::placeholder {
        color: rgba(234,240,255,.55);
    }

    /* ===== Dropdown options ===== */
    select option {
        color: #111 !important;
        background-color: #ffffff !important;
    }

    select optgroup {
        color: #111 !important;
        background-color: #ffffff !important;
        font-weight: bold;
    }

    /* ===== Selected & Hover ===== */
    select option:checked {
        background-color: #dbeafe !important;
        color: #0b1220 !important;
    }

    select option:hover {
        background-color: #bfdbfe !important;
        color: #0b1220 !important;
    }

    /* ===== Focus ===== */
    .form-control:focus,
    select:focus {
        outline: none;
        box-shadow: 0 0 0 2px rgba(45,168,255,.35);
        border-color: rgba(45,168,255,.55);
    }
</style>
@stop


@section('js')
<script>
document.addEventListener('DOMContentLoaded', function () {
    const tipoGeneral = document.getElementById('tipo_general');
    const tipo = document.getElementById('tipo');

    const carrocerias = {
                automovil: ['Sedán', 'Hatchback', 'Coupé', 'SUV', 'Convertible'],

                camioneta: ['Pick-up', 'Panel', 'Vagoneta', 'Furgoneta', 'Van'],

                camion: [
                    'Caja seca',
                    'Caja cerrada',
                    'Caja abierta',
                    'Plataforma',
                    'Volteo',
                    'Refrigerado',
                    'Cisterna',
                    'Pipa',
                    'Grúa',
                    'Torton',
                    'Rabón',
                    'Tracto',
                    'Redilas',
                    'Autobús'
                ],

                motocicleta: [
                    'Trabajo',
                    'Cruiser',
                    'Doble Propósito',
                    'Scooter',
                    'Enduro',
                    'Naked',
                    'Pista',
                    'Chopper',
                    'Cuatrimoto'
                ],

                bicicleta: ['Montaña', 'Ruta', 'BMX', 'Urbana', 'Plegable'],

                remolque: [
                    'Plataforma',
                    'Caja cerrada',
                    'Caja seca',
                    'Cama baja',
                    'Refrigerado',
                    'Volteo',
                    'Góndola',
                    'Dolly',
                    'Portacontenedor'
                ],

                maquinaria: [
                    'Retroexcavadora',
                    'Excavadora',
                    'Cargador frontal',
                    'Motoconformadora',
                    'Bulldozer',
                    'Rodillo compactador',
                    'Grúa industrial',
                    'Montacargas',
                    'Tractor agrícola',
                    'Pavimentadora',
                    'Compactadora'
                ],

                tren: [
                    'Locomotora',
                    'Vagón',
                    'Tren de carga',
                    'Tren de pasajeros',
                    'Tranvía',
                    'Metro'
                ],

                semoviente: ['Caballo', 'Burro', 'Vaca', 'Mula', 'Otro animal de tiro']
            };

    function norm(s) {
        return (s || '')
            .toString()
            .trim()
            .normalize('NFD')
            .replace(/[\u0300-\u036f]/g, '')
            .toUpperCase();
    }

    const tipoActualRaw = "{{ old('tipo', $vehiculo->tipo ?? '') }}";
    const tipoActualNorm = norm(tipoActualRaw);

    let tipoGeneralDetectado = '';

    for (const [categoria, lista] of Object.entries(carrocerias)) {
        const match = lista.some(op => norm(op) === tipoActualNorm);
        if (match) {
            tipoGeneralDetectado = categoria;
            break;
        }
    }

    const tipoGeneralActual = "{{ old('tipo_general') }}";
    tipoGeneral.value = tipoGeneralActual || tipoGeneralDetectado;

    function cargarOpciones() {
        const seleccion = tipoGeneral.value;
        tipo.innerHTML = '<option value="">-- Seleccione --</option>';

        if (carrocerias[seleccion]) {
            carrocerias[seleccion].forEach(function (opcion) {
                const opt = document.createElement('option');
                opt.value = opcion;
                opt.textContent = opcion;
                tipo.appendChild(opt);
            });
        }

        if (tipoActualRaw) {
            const opciones = Array.from(tipo.options);
            const encontrada = opciones.find(o => norm(o.value) === tipoActualNorm);
            if (encontrada) {
                tipo.value = encontrada.value;
            }
        }
    }

    tipoGeneral.addEventListener('change', cargarOpciones);

    if (tipoGeneral.value) {
        cargarOpciones();
    }

    const placasInput = document.getElementById('placas');
    const tipoServicioSelect = document.getElementById('tipo_servicio');
    const estadoPlacasGrupo = document.getElementById('estado_placas_grupo');
    const estadoPlacasSelect = document.getElementById('estado_placas');
    const permisoCircularGrupo = document.getElementById('permiso_circular_grupo');

    function sincronizarCamposPlacas() {
        const tienePlacas = (placasInput?.value || '').trim() !== '';
        const esFederal = tipoServicioSelect?.value === 'SERVICIO PÚBLICO FEDERAL';
        const requiereEstado = tienePlacas && !esFederal;

        if (estadoPlacasGrupo) estadoPlacasGrupo.style.display = requiereEstado ? '' : 'none';
        if (estadoPlacasSelect) {
            estadoPlacasSelect.required = requiereEstado;
            if (!requiereEstado) estadoPlacasSelect.value = '';
        }
        if (permisoCircularGrupo) permisoCircularGrupo.style.display = tienePlacas ? 'none' : '';
    }

    placasInput?.addEventListener('input', sincronizarCamposPlacas);
    tipoServicioSelect?.addEventListener('change', sincronizarCamposPlacas);
    sincronizarCamposPlacas();

    const gruaSelect = document.getElementById('grua_id');
    const corralonSelect = document.getElementById('corralon');

    function asegurarOpcionCorralon(valor) {
        if (!corralonSelect || !valor) {
            return;
        }

        const existe = Array.from(corralonSelect.options).some(function (option) {
            return option.value === valor;
        });

        if (!existe) {
            const option = document.createElement('option');
            option.value = valor;
            option.textContent = valor;
            corralonSelect.appendChild(option);
        }
    }

    function sincronizarCorralonConGrua() {
        if (!gruaSelect || !corralonSelect || corralonSelect.disabled) {
            return;
        }

        const option = gruaSelect.options[gruaSelect.selectedIndex];
        const corralon = option ? (option.dataset.corralon || '') : '';
        asegurarOpcionCorralon(corralon);
        corralonSelect.value = corralon;
    }

    if (gruaSelect && corralonSelect && !gruaSelect.disabled) {
        gruaSelect.addEventListener('change', sincronizarCorralonConGrua);

        if (gruaSelect.value && !corralonSelect.value) {
            sincronizarCorralonConGrua();
        }
    }

    const multaPruebaBtn = document.querySelector('.js-licencia-puntos-prueba');
    if (multaPruebaBtn) {
        multaPruebaBtn.addEventListener('click', function () {
            const licencia = (document.getElementById('numero_licencia')?.value || '').trim();

            if (!licencia) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Captura el numero de licencia',
                    text: 'La multa de prueba necesita un numero de licencia para aplicar el descuento.',
                });
                return;
            }

            const url = new URL(this.dataset.url, window.location.origin);
            const params = {
                conductor_id: this.dataset.conductorId || '',
                numero_licencia: licencia,
                titular_nombre: (document.getElementById('conductor_nombre')?.value || '').trim(),
                tipo_licencia: (document.getElementById('tipo_licencia')?.value || '').trim(),
                telefono: (document.getElementById('telefono')?.value || '').trim(),
                hecho_id: this.dataset.hechoId || '',
                referencia: this.dataset.referencia || '',
            };

            Object.entries(params).forEach(function ([key, value]) {
                if (value) {
                    url.searchParams.set(key, value);
                }
            });

            window.open(url.toString(), '_blank', 'noopener');
        });
    }
});
</script>
@stop
