<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Comprobante de reserva {{ $d['codigo'] }}</title>
@php
    $t = $tema;
    $pildora = ['ok' => ['#dcfce7', '#166534'], 'mal' => ['#fee2e2', '#991b1b'], 'aviso' => ['#fef3c7', '#92400e'], 'info' => ['#dbeafe', '#1e40af'], 'neutro' => ['#eceef3', '#475569']];
    $meses = ['', 'ene', 'feb', 'mar', 'abr', 'may', 'jun', 'jul', 'ago', 'sep', 'oct', 'nov', 'dic'];
    $emitido = $ahora->format('d') . ' de ' . $meses[(int) $ahora->format('n')] . ' de ' . $ahora->format('Y') . ', ' . $ahora->format('H:i');
    $col = fn ($tono) => $pildora[$tono] ?? $pildora['neutro'];
@endphp
<style>
    @page { margin: 96px 34px 60px 34px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1f2430; }

    #banda { position: fixed; top: -96px; left: -34px; width: 816px; height: 62px; background: {{ $t['primario'] }}; }
    #banda table { width: 100%; height: 62px; border-collapse: collapse; }
    #banda td { vertical-align: middle; padding: 0; height: 62px; }
    #filete { position: fixed; top: -34px; left: -34px; width: 816px; height: 4px; background: {{ $t['linea'] }}; }
    #pie { position: fixed; bottom: -60px; left: -34px; width: 816px; height: 34px; background: {{ $t['suave'] }}; border-top: 2px solid {{ $t['linea'] }}; }
    .insignia { width: 50px; height: 36px; background: #ffffff; border-radius: 9px; text-align: center; }
    .marca { font-size: 17px; font-weight: bold; letter-spacing: 4px; color: #ffffff; }
    .modulo-banda { font-size: 7.5px; font-weight: bold; letter-spacing: 2.5px; text-transform: uppercase; color: {{ $t['marca'] }}; margin-top: 2px; }
    .rep-banda { font-size: 8px; color: #ffffff; text-align: right; letter-spacing: .4px; }

    .eyebrow { font-size: 7.5px; font-weight: bold; letter-spacing: 2.5px; text-transform: uppercase; color: {{ $t['acento'] }}; }
    .titulo { font-family: 'DejaVu Serif', serif; font-size: 24px; font-weight: bold; color: {{ $t['primario'] }}; margin-top: 3px; }
    .subtitulo { font-size: 10px; color: #6b6878; margin-top: 4px; }
    .regla { width: 46px; height: 3px; background: {{ $t['linea'] }}; margin: 8px 0 0 0; }

    .codigo { background: {{ $t['primario'] }}; border-radius: 8px; padding: 9px 14px; text-align: center; }
    .codigo .l { font-size: 6.5px; letter-spacing: 1.6px; text-transform: uppercase; color: {{ $t['marca'] }}; font-weight: bold; }
    .codigo .n { font-size: 15px; font-weight: bold; letter-spacing: 1.5px; color: #ffffff; margin-top: 2px; }

    .pildora { display: inline-block; padding: 2px 10px; border-radius: 10px; font-size: 7.6px; font-weight: bold; }

    .seccion { margin-top: 14px; }
    .seccion h3 { margin: 0 0 6px 0; font-size: 8px; letter-spacing: 2px; text-transform: uppercase; color: {{ $t['acento'] }}; border-bottom: 2px solid {{ $t['linea'] }}; padding-bottom: 3px; }
    table.kv { width: 100%; border-collapse: collapse; }
    table.kv td { padding: 5px 8px; border-bottom: 1px solid {{ $t['trazo'] }}; vertical-align: top; }
    table.kv td.k { width: 30%; color: #6b6878; background: {{ $t['zebra'] }}; font-size: 8px; }
    table.kv td.v { font-weight: bold; color: {{ $t['primario'] }}; }
    table.dos { width: 100%; border-collapse: separate; border-spacing: 0; }
    table.dos td.col { vertical-align: top; width: 49%; }
    table.dos td.sep { width: 2%; }

    .ambiente { background: {{ $t['suave'] }}; border-left: 4px solid {{ $t['linea'] }}; border-radius: 6px; padding: 10px 14px; }
    .ambiente .nombre { font-family: 'DejaVu Serif', serif; font-size: 15px; font-weight: bold; color: {{ $t['primario'] }}; }
    .ambiente .meta { font-size: 8px; color: {{ $t['acento'] }}; font-weight: bold; letter-spacing: 1px; text-transform: uppercase; margin-top: 3px; }
    .ambiente .desc { font-size: 8.4px; color: #4b4858; margin-top: 5px; line-height: 1.45; }
    .porasignar { background: #fbf8ee; border: 1px dashed {{ $t['linea'] }}; border-radius: 6px; padding: 9px 14px; color: #6b6878; font-style: italic; }

    table.lista { width: 100%; border-collapse: collapse; }
    table.lista th { background: {{ $t['primario'] }}; color: #ffffff; text-align: left; padding: 6px 8px; font-size: 7px; letter-spacing: .9px; text-transform: uppercase; border-bottom: 3px solid {{ $t['linea'] }}; }
    table.lista td { padding: 5px 8px; border-bottom: 1px solid {{ $t['trazo'] }}; vertical-align: middle; }
    table.lista tr.alt td { background: {{ $t['zebra'] }}; }
    table.lista th.c, table.lista td.c { text-align: center; }

    .total { background: {{ $t['primario'] }}; border-radius: 8px; padding: 12px 16px; }
    .total .l { font-size: 7px; letter-spacing: 1.8px; text-transform: uppercase; color: {{ $t['marca'] }}; font-weight: bold; }
    .total .n { font-family: 'DejaVu Serif', serif; font-size: 22px; font-weight: bold; color: #ffffff; margin-top: 2px; }
    .total .s { font-size: 8px; color: #d9cdef; margin-top: 2px; }
    .ppto { background: {{ $t['suave'] }}; border-radius: 8px; padding: 12px 16px; }
    .ppto .l { font-size: 7px; letter-spacing: 1.8px; text-transform: uppercase; color: {{ $t['acento'] }}; font-weight: bold; }
    .ppto .n { font-size: 15px; font-weight: bold; color: {{ $t['primario'] }}; margin-top: 3px; }

    .nota { background: {{ $t['zebra'] }}; border-left: 3px solid {{ $t['linea'] }}; padding: 7px 10px; color: #4b4858; line-height: 1.45; }
    table.hist { width: 100%; border-collapse: collapse; }
    table.hist td { padding: 4px 6px; border-bottom: 1px solid {{ $t['trazo'] }}; vertical-align: top; }
    table.hist td.f { width: 22%; color: #8d8a99; font-size: 7.8px; }

    .aviso-legal { margin-top: 18px; text-align: center; font-size: 7.4px; color: #8d8a99; line-height: 1.5; border-top: 1px solid {{ $t['trazo'] }}; padding-top: 8px; }
    .sello { text-align: center; margin-top: 8px; font-size: 7.4px; letter-spacing: 1.6px; text-transform: uppercase; color: {{ $t['acento'] }}; }
</style>
</head>
<body>
    <div id="banda">
        <table>
            <tr>
                <td style="width: 34px;"></td>
                @if ($logo)
                    <td style="width: 62px;"><div class="insignia"><img src="{{ $logo['src'] }}" width="{{ $logo['w'] }}" height="{{ $logo['h'] }}" style="margin-top: {{ (int) floor((36 - $logo['h']) / 2) }}px;" alt="SKYED"></div></td>
                @endif
                <td>
                    <div class="marca">SKYED</div>
                    <div class="modulo-banda">Skyed Social</div>
                </td>
                <td style="text-align: right; width: 46%; vertical-align: middle;"><div class="rep-banda">Comprobante de reserva</div></td>
                <td style="width: 34px;"></td>
            </tr>
        </table>
    </div>
    <div id="filete"></div>
    <div id="pie"></div>

    {{-- Título y código --}}
    <table style="width: 100%; border-collapse: collapse;">
        <tr>
            <td style="vertical-align: top;">
                <div class="eyebrow">Skyed Social · {{ $d['tipo'] }}</div>
                <div class="titulo">{{ $d['nombre'] }}</div>
                <div class="subtitulo">Comprobante de reserva · emitido el {{ $emitido }}</div>
                <div class="regla"></div>
            </td>
            <td style="width: 175px; vertical-align: top;">
                <div class="codigo">
                    <div class="l">Reserva</div>
                    <div class="n">{{ $d['codigo'] }}</div>
                    @php [$bg, $fg] = $col($d['estado']['tono']); @endphp
                    <div style="margin-top: 6px;"><span class="pildora" style="background: {{ $bg }}; color: {{ $fg }};">{{ $d['estado']['texto'] }}</span></div>
                </div>
            </td>
        </tr>
    </table>

    {{-- Evento y cliente --}}
    <div class="seccion">
        <table class="dos">
            <tr>
                <td class="col">
                    <h3 style="margin-bottom: 0; border-bottom: 2px solid {{ $t['linea'] }}; font-size: 8px; letter-spacing: 2px; text-transform: uppercase; color: {{ $t['acento'] }}; padding-bottom: 3px;">Tu evento</h3>
                    <table class="kv">
                        <tr><td class="k">Tipo de evento</td><td class="v">{{ $d['tipo'] }}</td></tr>
                        <tr><td class="k">{{ $d['fecha_etiqueta'] }}</td><td class="v">{{ $d['fecha_texto'] }}</td></tr>
                        @if ($d['horario'])<tr><td class="k">Horario</td><td class="v">{{ $d['horario'] }}</td></tr>@endif
                        @if ($d['duracion'])<tr><td class="k">Duración</td><td class="v">{{ $d['duracion'] }}</td></tr>@endif
                        <tr><td class="k">Invitados</td><td class="v">{{ number_format((int) $d['invitados'], 0, ',', '.') }} personas</td></tr>
                        @if ($d['ubicacion'])<tr><td class="k">Ubicación</td><td class="v">{{ $d['ubicacion'] }}</td></tr>@endif
                        @if ($d['evento_asociado'])<tr><td class="k">Evento asociado</td><td class="v">{{ $d['evento_asociado'] }}</td></tr>@endif
                        @if ($d['creada'])<tr><td class="k">Reservada el</td><td class="v">{{ $d['creada'] }}</td></tr>@endif
                    </table>
                </td>
                <td class="sep"></td>
                <td class="col">
                    <h3 style="margin-bottom: 0; border-bottom: 2px solid {{ $t['linea'] }}; font-size: 8px; letter-spacing: 2px; text-transform: uppercase; color: {{ $t['acento'] }}; padding-bottom: 3px;">Titular de la reserva</h3>
                    <table class="kv">
                        <tr><td class="k">Nombre</td><td class="v">{{ $d['cliente']['nombre'] ?: '—' }}</td></tr>
                        @if ($d['cliente']['documento'])<tr><td class="k">Documento</td><td class="v">{{ $d['cliente']['documento'] }}</td></tr>@endif
                        @if ($d['cliente']['correo'])<tr><td class="k">Correo</td><td class="v">{{ $d['cliente']['correo'] }}</td></tr>@endif
                        @if ($d['cliente']['telefono'])<tr><td class="k">Teléfono</td><td class="v">{{ $d['cliente']['telefono'] }}</td></tr>@endif
                        @if ($d['cliente']['ciudad'])<tr><td class="k">Ciudad</td><td class="v">{{ $d['cliente']['ciudad'] }}</td></tr>@endif
                    </table>
                </td>
            </tr>
        </table>
    </div>

    {{-- Ambiente --}}
    <div class="seccion">
        <h3>Ambiente</h3>
        @if ($d['ambiente'])
            <div class="ambiente">
                <div class="nombre">{{ $d['ambiente']['nombre'] }}</div>
                @if ($d['ambiente']['capacidad'])
                    <div class="meta">Capacidad · {{ number_format((int) $d['ambiente']['capacidad'], 0, ',', '.') }} personas</div>
                @endif
                @if (!empty($d['ambiente']['descripcion']))
                    <div class="desc">{{ \Illuminate\Support\Str::limit($d['ambiente']['descripcion'], 320) }}</div>
                @endif
            </div>
        @else
            <div class="porasignar">El equipo de Skyed Social aún está asignando el ambiente para tu evento. Te avisaremos cuando esté definido.</div>
        @endif
    </div>

    {{-- Servicios --}}
    <div class="seccion">
        <h3>Servicios incluidos</h3>
        @if (count($d['servicios']))
            <table class="lista">
                <thead><tr><th>Servicio</th><th class="c" style="width: 14%;">Cantidad</th><th class="c" style="width: 22%;">Estado</th></tr></thead>
                <tbody>
                    @foreach ($d['servicios'] as $i => $s)
                        @php [$bg, $fg] = $col($s['tono']); @endphp
                        <tr class="{{ $i % 2 ? 'alt' : '' }}">
                            <td style="font-weight: bold; color: {{ $t['primario'] }};">{{ $s['nombre'] }}</td>
                            <td class="c">{{ $s['cantidad'] }}</td>
                            <td class="c"><span class="pildora" style="background: {{ $bg }}; color: {{ $fg }};">{{ $s['estado'] }}</span></td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        @else
            <div class="porasignar">Esta reserva no tiene servicios adicionales registrados.</div>
        @endif
    </div>

    {{-- Detalles según el tipo de evento --}}
    @if (count($d['detalles']))
        <div class="seccion">
            <h3>Detalles del evento</h3>
            <table class="kv">
                @foreach ($d['detalles'] as $k => $v)
                    <tr><td class="k">{{ $k }}</td><td class="v">{{ $v }}</td></tr>
                @endforeach
            </table>
        </div>
    @endif

    @if (count($d['decoracion']))
        <div class="seccion">
            <h3>Decoración</h3>
            <table class="kv">
                @foreach ($d['decoracion'] as $k => $v)
                    <tr><td class="k">{{ $k }}</td><td class="v">{{ $v }}</td></tr>
                @endforeach
            </table>
        </div>
    @endif

    @if (count($d['requerimientos']) || $d['observaciones'])
        <div class="seccion">
            <h3>Requerimientos y observaciones</h3>
            @foreach ($d['requerimientos'] as $k => $v)
                <div class="nota" style="margin-bottom: 5px;"><b style="color: {{ $t['primario'] }};">{{ $k }}:</b> {{ $v }}</div>
            @endforeach
            @if ($d['observaciones'])
                <div class="nota"><b style="color: {{ $t['primario'] }};">Tus observaciones:</b> {{ $d['observaciones'] }}</div>
            @endif
        </div>
    @endif

    {{-- Valores --}}
    <div class="seccion" style="page-break-inside: avoid;">
        <h3>Resumen económico</h3>
        <table class="dos">
            <tr>
                <td class="col">
                    <div class="ppto">
                        <div class="l">Presupuesto indicado</div>
                        <div class="n">{{ $d['presupuesto'] ?? 'No indicado' }}</div>
                    </div>
                </td>
                <td class="sep"></td>
                <td class="col">
                    <div class="total">
                        <div class="l">Total de la reserva</div>
                        <div class="n">{{ $d['total'] ?? 'Por definir' }}</div>
                        @if (!$d['total'])<div class="s">El equipo te confirmará el valor final.</div>@endif
                    </div>
                </td>
            </tr>
        </table>
    </div>

    {{-- Historial --}}
    @if (count($d['historial']))
        <div class="seccion" style="page-break-inside: avoid;">
            <h3>Seguimiento de tu reserva</h3>
            <table class="hist">
                @foreach ($d['historial'] as $h)
                    <tr><td class="f">{{ $h['fecha'] }}</td><td>{{ $h['texto'] }}</td></tr>
                @endforeach
            </table>
        </div>
    @endif

    <div class="sello">— Gracias por elegir Skyed Social —</div>
    <div class="aviso-legal">
        Este comprobante resume la información de tu reserva a la fecha de emisión ({{ $emitido }}, generado por {{ $generadoPor }}).<br>
        Es un documento informativo de Skyed Social y no es una factura electrónica ni un documento fiscal.
    </div>
</body>
</html>