@extends('adminlte::page')

@section('title', 'Inventario de Grúa')

@section('content_header')
    <h1>Inventario del Vehículo (Hecho: {{ $hecho->folio_c5i }})</h1>
@stop

@section('content')
<div class="row">
    <div class="col-md-12">
        <div class="card card-outline card-warning">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h3 class="card-title">
                    Vehículo: {{ $vehiculo->marca }} {{ $vehiculo->linea }} | Placas: {{ $vehiculo->placas ?: 'SIN PLACAS' }}
                </h3>
                <div class="card-tools">
                    <a href="{{ route('vehiculos.index', $hecho->id) }}" class="btn btn-secondary btn-sm">
                        <i class="fa-solid fa-arrow-left"></i> Volver
                    </a>
                </div>
            </div>

            <div class="card-body">
                @php
                    $fotoInventarioUrl = $vehiculo->foto_inventario_grua
                        ? app(\App\Services\Fotos\HechoFotoStorage::class)->url($vehiculo->foto_inventario_grua)
                        : null;
                @endphp

                @if ($vehiculo->numero_inventario_grua || $fotoInventarioUrl)
                    <div class="alert alert-light border">
                        <strong>Número de inventario:</strong>
                        {{ $vehiculo->numero_inventario_grua ?: 'Sin número capturado' }}
                        @if ($vehiculo->fecha_inventario_grua)
                            <br>
                            <small class="text-muted">
                                Última actualización: {{ \Carbon\Carbon::parse($vehiculo->fecha_inventario_grua)->format('d/m/Y H:i') }}
                            </small>
                        @endif
                    </div>

                    @if ($fotoInventarioUrl)
                        <div class="mb-3 text-center">
                            <a href="{{ $fotoInventarioUrl }}" target="_blank" rel="noopener">
                                <img src="{{ $fotoInventarioUrl }}" alt="Foto del inventario de grúa" class="img-fluid rounded border" style="max-height: 520px;">
                            </a>
                            <div class="mt-2">
                                <a href="{{ $fotoInventarioUrl }}" target="_blank" rel="noopener" class="btn btn-outline-info btn-sm">
                                    <i class="fa-solid fa-up-right-from-square"></i> Ver imagen completa
                                </a>
                            </div>
                        </div>
                    @endif

                    <div class="text-center mb-4">
                        <form action="{{ route('vehiculos.inventario_grua.destroy', ['hecho' => $hecho->id, 'vehiculo' => $vehiculo->id]) }}"
                              method="POST"
                              style="display:inline-block;"
                              onsubmit="return confirm('¿Eliminar el número y la foto del inventario?');">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="btn btn-danger btn-sm">
                                <i class="fa-solid fa-trash"></i> Eliminar inventario
                            </button>
                        </form>
                    </div>
                @else
                    <div class="alert alert-info">
                        Este vehículo no tiene inventario todavía.
                    </div>
                @endif

                <hr>

                <form action="{{ route('vehiculos.inventario_grua.update', ['hecho' => $hecho->id, 'vehiculo' => $vehiculo->id]) }}"
                      method="POST"
                      enctype="multipart/form-data">
                    @csrf

                    <div class="form-group">
                        <label for="numero_inventario_grua">Número de inventario <span class="text-danger">*</span></label>
                        <input type="text"
                               name="numero_inventario_grua"
                               id="numero_inventario_grua"
                               maxlength="100"
                               required
                               value="{{ old('numero_inventario_grua', $vehiculo->numero_inventario_grua) }}"
                               class="form-control @error('numero_inventario_grua') is-invalid @enderror"
                               placeholder="Ej. INV-2026-0042">
                        @error('numero_inventario_grua')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <div class="form-group">
                        <label for="foto_inventario_grua">Foto del inventario</label>
                        <input type="file"
                               name="foto_inventario_grua"
                               id="foto_inventario_grua"
                               class="form-control @error('foto_inventario_grua') is-invalid @enderror"
                               accept="image/jpeg,image/png,image/webp,image/gif,image/bmp">
                        <small class="text-muted">
                            Fotografía opcional. Formatos JPG, PNG, WEBP, GIF o BMP; máximo 6 MB.
                            @if ($vehiculo->foto_inventario_grua)
                                Si ya existe una foto, solo se reemplazará al seleccionar otra.
                            @endif
                        </small>
                        @error('foto_inventario_grua')
                            <div class="invalid-feedback">{{ $message }}</div>
                        @enderror
                    </div>

                    <button type="submit" class="btn btn-warning">
                        <i class="fa-solid fa-upload"></i> Guardar inventario
                    </button>
                </form>
            </div>
        </div>
    </div>
</div>
@stop

@section('js')
<script>
    @if (session('success'))
        Swal.fire({
            position: 'center',
            icon: 'success',
            title: @json(session('success')),
            showConfirmButton: false,
            timer: 2500
        });
    @endif
</script>
@stop
