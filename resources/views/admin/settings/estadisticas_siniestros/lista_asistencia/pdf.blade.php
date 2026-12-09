<!doctype html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <style>
        @page { margin: 8mm 9mm 9mm; }
        * { box-sizing: border-box; }
        body { margin: 0; font-family: DejaVu Sans, sans-serif; color: #111; font-size: 11.5px; }
        .header { width: 100%; border-collapse: collapse; margin-bottom: 7px; }
        .header td { border: 0; vertical-align: middle; }
        .header-logo { width: 22%; text-align: center; }
        .header-logo img { max-width: 145px; max-height: 58px; }
        .header-logo--right img { max-width: 72px; max-height: 68px; }
        .header-title { width: 56%; text-align: center; font-weight: bold; line-height: 1.25; }
        .header-title .line-1 { font-size: 14px; }
        .header-title .line-2 { font-size: 13.5px; }
        .header-title .line-3 { font-size: 15px; margin-top: 10px; }
        .meta { width: 100%; border-collapse: collapse; margin: 4px 0 8px; }
        .meta td { border: 0; font-size: 11.5px; font-weight: bold; }
        .meta .periodo { width: 70%; text-align: left; }
        .meta .turno { width: 30%; text-align: center; font-size: 13px; line-height: 1.3; }
        table.roster { width: 100%; border-collapse: collapse; table-layout: fixed; }
        table.roster thead { display: table-header-group; }
        table.roster tr { page-break-inside: avoid; }
        table.roster th, table.roster td { border: .8px solid #333; padding: 4px 3px; vertical-align: middle; }
        table.roster th { background: #e8e8e8; text-align: center; font-size: 9.2px; line-height: 1.2; text-transform: uppercase; }
        table.roster td { height: 26px; font-size: 11.5px; line-height: 1.16; }
        .c-num { width: 3.3%; text-align: center; }
        .c-grado { width: 11.2%; text-align: center; font-weight: bold; }
        .c-nombre { width: 28%; font-weight: bold; }
        .c-servicio { width: 20%; text-align: center; font-weight: bold; }
        .c-hora { width: 6.2%; text-align: center; }
        .c-firma { width: 12.55%; text-align: center; font-weight: bold; }
        table.licenses { page-break-before: always; }
        table.licenses thead { page-break-inside: avoid; }
        .section th { height: 24px; background: #d8d8d8; text-align: center; font-weight: bold; font-size: 12px; letter-spacing: .4px; }
        .novedad { font-size: 10.5px; }
        .signature { margin-top: 24px; text-align: center; font-weight: bold; font-size: 12px; line-height: 1.4; page-break-inside: avoid; }
        .signature .respect { letter-spacing: 5px; margin-bottom: 28px; }
        .generated { margin-top: 8px; text-align: right; color: #666; font-size: 8px; }
    </style>
</head>
<body>
    <table class="header">
        <tr>
            <td class="header-logo">
                @if(is_file($logoSsp))
                    <img src="{{ $logoSsp }}" alt="Secretaría de Seguridad Pública">
                @endif
            </td>
            <td class="header-title">
                <div class="line-1">COORDINACIÓN DEL AGRUPAMIENTO DE SEGURIDAD VIAL</div>
                <div class="line-2">UNIDAD DE ATENCIÓN A SINIESTROS</div>
                <div class="line-3">ROL DE SERVICIO Y REGISTRO DE ASISTENCIA</div>
            </td>
            <td class="header-logo header-logo--right">
                @if(is_file($logoGuardia))
                    <img src="{{ $logoGuardia }}" alt="Guardia Civil">
                @endif
            </td>
        </tr>
    </table>

    <table class="meta">
        <tr>
            <td class="periodo">FECHA DEL SERVICIO: {{ $periodoTexto }}.</td>
            <td class="turno">{{ $diaSemana }}<br>TURNO "{{ $turno }}"</td>
        </tr>
    </table>

    <table class="roster">
        <thead>
            <tr>
                <th class="c-num">No.</th>
                <th class="c-grado">Grado</th>
                <th class="c-nombre">Nombre completo</th>
                <th class="c-servicio">Servicio asignado</th>
                <th class="c-hora">Hora de entrada</th>
                <th class="c-firma">Firma</th>
                <th class="c-hora">Hora de salida</th>
                <th class="c-firma">Firma</th>
            </tr>
        </thead>
        <tbody>
            @forelse($operativo as $fila)
                <tr>
                    <td class="c-num">{{ $fila['numero'] }}</td>
                    <td class="c-grado">{{ $fila['grado'] }}</td>
                    <td class="c-nombre">{{ $fila['nombre'] }}</td>
                    <td class="c-servicio">{{ $fila['servicio'] }}</td>
                    <td class="c-hora"></td>
                    <td class="c-firma novedad">{{ $fila['novedad'] }}</td>
                    <td class="c-hora"></td>
                    <td class="c-firma novedad">{{ $fila['novedad'] }}</td>
                </tr>
            @empty
                <tr><td colspan="8" style="text-align:center;">SIN PERSONAL OPERATIVO PROGRAMADO</td></tr>
            @endforelse

        </tbody>
    </table>

    @if($licencias->isNotEmpty())
        <table class="roster licenses">
            <thead>
                <tr class="section"><th colspan="8">MÓDULOS DE LICENCIAS</th></tr>
                <tr>
                    <th class="c-num">No.</th>
                    <th class="c-grado">Grado</th>
                    <th class="c-nombre">Nombre completo</th>
                    <th class="c-servicio">Servicio asignado</th>
                    <th class="c-hora">Hora de entrada</th>
                    <th class="c-firma">Firma</th>
                    <th class="c-hora">Hora de salida</th>
                    <th class="c-firma">Firma</th>
                </tr>
            </thead>
            <tbody>
                @foreach($licencias as $fila)
                    <tr>
                        <td class="c-num">{{ $fila['numero'] }}</td>
                        <td class="c-grado">{{ $fila['grado'] }}</td>
                        <td class="c-nombre">{{ $fila['nombre'] }}</td>
                        <td class="c-servicio">{{ $fila['servicio'] }}</td>
                        <td class="c-hora"></td>
                        <td class="c-firma novedad">{{ $fila['novedad'] }}</td>
                        <td class="c-hora"></td>
                        <td class="c-firma novedad">{{ $fila['novedad'] }}</td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    @endif

    <div class="signature">
        <div class="respect">RESPETUOSAMENTE</div>
        <div>LIC. {{ $firmaNombre }}</div>
        <div>{{ $firmaCargo }}</div>
    </div>

    <div class="generated">Generado por el sistema: {{ $generadoEn->format('d-m-Y H:i') }} h · {{ $total }} elementos</div>
</body>
</html>
