@extends('adminlte::page')

@section('title', 'Listas de Asistencia')

@section('content_header')
    <div class="d-flex flex-wrap justify-content-between align-items-center">
        <div>
            <h1 class="m-0">Listas de Asistencia</h1>
            <small class="text-muted">Unidad de Atención a Siniestros</small>
        </div>
        <a href="{{ route('settings.estadisticas_siniestros.index') }}" class="btn btn-outline-secondary mt-2 mt-sm-0">
            <i class="fas fa-arrow-left mr-1"></i> Volver
        </a>
    </div>
@stop

@section('content')
    @php
        $soloLectura = (int) auth()->user()->unidad_id === 3 && !auth()->user()->hasRole('Superadmin');
    @endphp

    @if (session('success'))
        <div class="alert alert-success alert-dismissible fade show">
            <button type="button" class="close" data-dismiss="alert" aria-label="Cerrar"><span aria-hidden="true">&times;</span></button>
            <i class="fas fa-check-circle mr-1"></i> {{ session('success') }}
        </div>
    @endif

    @if ($errors->any())
        <div class="alert alert-danger">
            <strong>No se pudo generar la lista.</strong>
            <ul class="mb-0 mt-2">
                @foreach ($errors->all() as $error)
                    <li>{{ $error }}</li>
                @endforeach
            </ul>
        </div>
    @endif

    <div class="card card-outline card-danger">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-clock mr-2"></i>Generación diaria</h3>
        </div>
        <div class="card-body">
            <p class="text-muted">
                El sistema crea automáticamente a las <strong>10:00 p. m.</strong> la lista correspondiente al día siguiente.
                La regeneración sustituye el PDF de la fecha elegida usando la información más reciente del personal.
            </p>

            @if ($soloLectura)
                <div class="alert alert-info mb-0">
                    <i class="fas fa-eye mr-1"></i> Su unidad puede consultar y descargar las listas, pero no regenerarlas.
                </div>
            @else
                <form method="POST" action="{{ route('settings.estadisticas_siniestros.lista_asistencia.regenerar') }}" class="form-inline">
                    @csrf
                    <label for="fecha" class="mr-2">Fecha de servicio</label>
                    <input
                        type="date"
                        id="fecha"
                        name="fecha"
                        class="form-control mr-2 mb-2 mb-sm-0 @error('fecha') is-invalid @enderror"
                        value="{{ old('fecha', $fechaSugerida) }}"
                        required
                    >
                    <button type="submit" class="btn btn-danger">
                        <i class="fas fa-rotate mr-1"></i> Generar / regenerar
                    </button>
                </form>
            @endif
        </div>
    </div>

    <div class="card">
        <div class="card-header">
            <h3 class="card-title"><i class="fas fa-file-pdf mr-2"></i>Listas disponibles</h3>
        </div>
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-hover mb-0">
                    <thead>
                        <tr>
                            <th>Fecha de servicio</th>
                            <th>Archivo</th>
                            <th>Última generación</th>
                            <th class="text-right">Acciones</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($listas as $lista)
                            <tr>
                                <td>{{ \Carbon\Carbon::parse($lista['fecha'])->locale('es')->isoFormat('dddd D [de] MMMM [de] YYYY') }}</td>
                                <td><code>{{ $lista['archivo'] }}</code></td>
                                <td>{{ \Carbon\Carbon::createFromTimestamp($lista['generado_en'], 'America/Mexico_City')->format('d/m/Y H:i') }}</td>
                                <td class="text-right text-nowrap">
                                    <a href="{{ $lista['url_descarga'] }}" class="btn btn-sm btn-outline-danger">
                                        <i class="fas fa-download mr-1"></i> Descargar
                                    </a>
                                    @unless ($soloLectura)
                                        <form method="POST" action="{{ route('settings.estadisticas_siniestros.lista_asistencia.regenerar') }}" class="d-inline">
                                            @csrf
                                            <input type="hidden" name="fecha" value="{{ $lista['fecha'] }}">
                                            <button type="submit" class="btn btn-sm btn-outline-secondary" title="Sustituir con los datos actuales">
                                                <i class="fas fa-rotate mr-1"></i> Regenerar
                                            </button>
                                        </form>
                                    @endunless
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="4" class="text-center text-muted py-4">
                                    Aún no hay listas generadas.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    </div>
@stop
