@if($destacamentos->isNotEmpty())
    @php
        $asignaciones = isset($grua) ? $grua->destacamentos->keyBy('id') : collect();
        $destacamentosSeleccionados = collect(old(
            'destacamentos',
            old('formulario_destacamentos') ? [] : $asignaciones->keys()->all()
        ))->filter(fn ($id) => is_scalar($id))->map(fn ($id) => (string) $id)->all();
    @endphp

    <div class="col-md-12">
        <input type="hidden" name="formulario_destacamentos" value="1">
        <div class="form-group">
            <label for="destacamentos">Destacamentos de Carreteras</label>
            <select name="destacamentos[]" id="destacamentos" class="form-control" multiple>
                @foreach($destacamentos as $destacamento)
                    <option value="{{ $destacamento->id }}"
                        {{ in_array((string) $destacamento->id, $destacamentosSeleccionados, true) ? 'selected' : '' }}>
                        {{ $destacamento->nombre }}{{ $destacamento->clave ? ' ('.$destacamento->clave.')' : '' }}
                    </option>
                @endforeach
            </select>
        </div>

        @foreach($destacamentos as $destacamento)
            @php
                $seleccionado = in_array((string) $destacamento->id, $destacamentosSeleccionados, true);
                $campo = 'ubicaciones_destacamentos.'.$destacamento->id;
                $ubicacion = optional(optional($asignaciones->get($destacamento->id))->pivot)->ubicacion_corralon;
            @endphp
            <div class="form-group" data-destacamento-id="{{ $destacamento->id }}"
                style="display: {{ $seleccionado ? 'block' : 'none' }}">
                <label for="ubicacion_destacamento_{{ $destacamento->id }}">
                    Dirección del corralón para {{ $destacamento->nombre }}
                </label>
                <input type="text" id="ubicacion_destacamento_{{ $destacamento->id }}"
                    name="ubicaciones_destacamentos[{{ $destacamento->id }}]"
                    class="form-control @error($campo) is-invalid @enderror"
                    value="{{ old($campo, $ubicacion) }}" maxlength="2000"
                    {{ $seleccionado ? '' : 'disabled' }}>
                @error($campo)
                    <span class="invalid-feedback">{{ $message }}</span>
                @enderror
            </div>
        @endforeach
    </div>
@endif
