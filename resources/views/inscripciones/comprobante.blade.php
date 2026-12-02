<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Comprobante de inscripción {{ $d['numero'] }}</title>
@php
    $tonos = [
        'ok' => ['#e3f4ea', '#1c6b3c'],
        'aviso' => ['#fdf1d9', '#8a5a00'],
        'mal' => ['#fbe3e3', '#9b2226'],
        'neutro' => ['#e8edf3', '#41536a'],
    ];
    $pill = fn ($e) => 'background:' . $tonos[$e['tono']][0] . ';color:' . $tonos[$e['tono']][1] . ';';
@endphp
<style>
    @page { margin: 30px 34px 44px 34px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 9px; color: #1f2933; }
    table { border-collapse: collapse; width: 100%; }
    td { vertical-align: top; padding: 0; }
    .banda { background: #091d36; }
    .banda td { vertical-align: middle; }
    .marca { font-size: 17px; font-weight: bold; letter-spacing: 4px; color: #ffffff; }
    .modulo { font-size: 7.5px; font-weight: bold; letter-spacing: 2.5px; color: #2c9caf; margin-top: 2px; }
    .filete { height: 4px; background: #2c9caf; }
    .eyebrow { font-size: 7.5px; font-weight: bold; letter-spacing: 2.5px; color: #2c9caf; }
    .titulo { font-size: 20px; font-weight: bold; color: #091d36; letter-spacing: 1px; margin-top: 3px; }
    .numero { font-size: 15px; font-weight: bold; color: #091d36; text-align: right; }
    .peq { font-size: 7.5px; color: #66758a; }
    .pill { display: inline-block; padding: 3px 9px; font-size: 8px; font-weight: bold; border-radius: 8px; }
    .caja { border: 1px solid #d5dde8; }
    .caja-t { background: #eef3f8; padding: 5px 10px; font-size: 7.5px; font-weight: bold; letter-spacing: 1.8px; color: #091d36; border-bottom: 1px solid #d5dde8; }
    .caja-c { padding: 8px 10px; }
    .et { font-size: 7px; letter-spacing: 1px; color: #66758a; margin-top: 6px; }
    .v { font-size: 10px; font-weight: bold; color: #1f2933; margin-top: 1px; }
    .ev-nombre { font-size: 15px; font-weight: bold; color: #091d36; }
    .dorsal { background: #091d36; color: #ffffff; text-align: center; padding: 8px 4px; }
    .dorsal .n { font-size: 26px; font-weight: bold; color: #ffffff; }
    .dorsal .l { font-size: 6.5px; letter-spacing: 2px; color: #2c9caf; }
    .linea td { padding: 4px 0; border-bottom: 1px solid #e3e9f0; }
    .total td { padding: 6px 0 2px 0; font-size: 11px; font-weight: bold; color: #091d36; }
    .qr-t { font-size: 7.5px; font-weight: bold; letter-spacing: 1.5px; color: #091d36; text-align: center; margin-bottom: 3px; }
    .qr-c { font-size: 6.5px; color: #66758a; text-align: center; margin-top: 3px; }
    .aviso { background: #fdf1d9; color: #8a5a00; padding: 6px 10px; font-size: 8px; }
    .anulada { background: #fbe3e3; color: #9b2226; padding: 8px 10px; font-size: 10px; font-weight: bold; text-align: center; letter-spacing: 2px; }
    .pie-nota { font-size: 7px; color: #66758a; line-height: 1.5; }
</style>
</head>
<body>

<table class="banda"><tr>
    <td style="width:76px;padding:11px 0 11px 14px;">
        @if($d['logo'])
            <table style="width:66px;"><tr><td style="background:#fff;border-radius:9px;text-align:center;vertical-align:middle;height:44px;"><img src="{{ $d['logo']['src'] }}" width="{{ $d['logo']['w'] }}" height="{{ $d['logo']['h'] }}"></td></tr></table>
        @endif
    </td>
    <td style="padding:11px 10px;"><div class="marca">SKYED</div><div class="modulo">SKYED DEPORTIVO</div></td>
    <td style="text-align:right;padding-right:14px;color:#ffffff;font-size:8px;">Comprobante oficial<br>de inscripción</td>
</tr></table>
<div class="filete"></div>

<table style="margin-top:14px;"><tr>
    <td>
        <div class="eyebrow">INSCRIPCIÓN A EVENTO</div>
        <div class="titulo">COMPROBANTE DE INSCRIPCIÓN</div>
        <div class="peq" style="margin-top:3px;">Emitido el {{ $d['emitido'] }}</div>
    </td>
    <td style="width:150px;">
        <div class="numero">{{ $d['numero'] }}</div>
        <div style="text-align:right;margin-top:5px;"><span class="pill" style="{{ $pill($d['estado']) }}">{{ $d['estado']['texto'] }}</span></div>
    </td>
</tr></table>

@if($d['anulada'])
    <div class="anulada" style="margin-top:10px;">INSCRIPCIÓN CANCELADA · ESTE DOCUMENTO NO TIENE VALIDEZ DE ENTRADA</div>
@endif

<table style="margin-top:12px;"><tr>
    <td class="caja" style="width:{{ $d['dorsal'] ? '410px' : '100%' }};">
        <div class="caja-t">EVENTO</div>
        <div class="caja-c">
            <div class="ev-nombre">{{ $d['evento']['nombre'] }}</div>
            <table style="margin-top:4px;"><tr>
                <td style="width:50%;"><div class="et">FECHA</div><div class="v">{{ $d['evento']['fecha'] }}</div></td>
                <td><div class="et">HORA</div><div class="v">{{ $d['evento']['hora'] ?? '—' }}</div></td>
            </tr><tr>
                <td><div class="et">LUGAR</div><div class="v">{{ $d['evento']['lugar'] }}</div></td>
                <td><div class="et">MODALIDAD</div><div class="v">{{ $d['evento']['tipo'] ?? '—' }}@if($d['evento']['distancia']) · {{ rtrim(rtrim(number_format((float) $d['evento']['distancia'], 1, ',', '.'), '0'), ',') }} km @endif</div></td>
            </tr><tr>
                <td><div class="et">CATEGORÍA</div><div class="v">{{ $d['categoria'] ?? 'Sin categoría' }}@if($d['categoriaDistancia']) · {{ $d['categoriaDistancia'] }}@endif</div></td>
                <td>@if($d['evento']['desnivel'])<div class="et">DESNIVEL</div><div class="v">{{ $d['evento']['desnivel'] }} m</div>@endif</td>
            </tr></table>
        </div>
    </td>
    @if($d['dorsal'])
    <td style="width:12px;"></td>
    <td style="width:96px;vertical-align:middle;">
        <div class="dorsal"><div class="l">DORSAL</div><div class="n">{{ $d['dorsal'] }}</div></div>
    </td>
    @endif
</tr></table>

<table style="margin-top:10px;"><tr>
    <td class="caja" style="width:49%;">
        <div class="caja-t">PARTICIPANTE</div>
        <div class="caja-c">
            <div class="v" style="font-size:11px;">{{ $d['participante']['nombre'] }}</div>
            <div class="et">DOCUMENTO</div><div class="v">{{ $d['participante']['documento'] }}</div>
            <div class="et">CORREO</div><div class="v">{{ $d['participante']['correo'] }}</div>
            <div class="et">TELÉFONO</div><div class="v">{{ $d['participante']['telefono'] }}</div>
            <div class="et">INSCRITO EL</div><div class="v">{{ $d['participante']['inscrito'] }}</div>
        </div>
    </td>
    <td style="width:2%;"></td>
    <td class="caja">
        <div class="caja-t">PAGO</div>
        <div class="caja-c">
            <span class="pill" style="{{ $pill($d['pago']['estado']) }}">{{ $d['pago']['estado']['texto'] }}</span>
            @if($d['pago']['metodo'])<div class="et">MÉTODO</div><div class="v">{{ $d['pago']['metodo'] }}</div>@endif
            @if($d['pago']['referencia'])<div class="et">REFERENCIA</div><div class="v">{{ $d['pago']['referencia'] }}</div>@endif
            @if($d['pago']['fecha'])<div class="et">FECHA DE PAGO</div><div class="v">{{ $d['pago']['fecha'] }}</div>@endif
            <table style="margin-top:6px;">
                @foreach($d['pago']['lineas'] as $l)
                    <tr class="linea"><td>{{ $l['etiqueta'] }}</td><td style="text-align:right;">{{ $l['valor'] }}</td></tr>
                @endforeach
                <tr class="total"><td>Total</td><td style="text-align:right;">{{ $d['pago']['total'] }}</td></tr>
            </table>
        </div>
    </td>
</tr></table>

@if($d['kit'] || $d['invitado'])
<table style="margin-top:10px;"><tr>
    @if($d['kit'])
    <td class="caja" style="width:{{ $d['invitado'] ? '49%' : '100%' }};">
        <div class="caja-t">KIT DEL PARTICIPANTE</div>
        <div class="caja-c">
            @if($d['kit']['nombre'])<div class="v">{{ $d['kit']['nombre'] }}</div>@endif
            <div class="et">TALLA DE CAMISETA</div><div class="v">{{ $d['kit']['talla'] }}</div>
            <div class="et">ESTADO</div><div class="v">{{ $d['kit']['estado'] }}</div>
            @if($d['kit']['lugar'])<div class="et">ENTREGA EN</div><div class="v">{{ $d['kit']['lugar'] }}@if($d['kit']['fecha']) · {{ $d['kit']['fecha'] }}@endif</div>@endif
            @if($d['kit']['contenido'])<div class="et">CONTENIDO</div><div style="font-size:8px;">{{ $d['kit']['contenido'] }}</div>@endif
        </div>
    </td>
    @endif
    @if($d['kit'] && $d['invitado'])<td style="width:2%;"></td>@endif
    @if($d['invitado'])
    <td class="caja">
        <div class="caja-t">INVITADO</div>
        <div class="caja-c">
            <div class="v" style="font-size:11px;">{{ $d['invitado']['nombre'] }}</div>
            <div class="et">DOCUMENTO</div><div class="v">{{ $d['invitado']['documento'] ?: '—' }}</div>
            @if($d['invitado']['dorsal'])<div class="et">DORSAL</div><div class="v">{{ $d['invitado']['dorsal'] }}</div>@endif
            <div class="et">KIT</div><div class="v">{{ $d['invitado']['kit'] }}</div>
        </div>
    </td>
    @endif
</tr></table>
@endif

@if($d['qr'])
<table class="caja" style="margin-top:10px;"><tr>
    <td style="width:{{ $d['qr']['kit'] ? '33%' : '40%' }};padding:10px;">
        <div class="qr-t">QR DE ENTRADA</div>
        <div style="text-align:center;"><img src="{{ $d['qr']['entrada'] }}" width="112" height="112"></div>
        <div class="qr-c">{{ $d['qr']['codigoEntrada'] }}</div>
    </td>
    @if($d['qr']['kit'])
    <td style="width:33%;padding:10px;">
        <div class="qr-t">QR PARA RECLAMAR EL KIT</div>
        <div style="text-align:center;"><img src="{{ $d['qr']['kit'] }}" width="112" height="112"></div>
        <div class="qr-c">{{ $d['qr']['codigoKit'] }}</div>
    </td>
    @endif
    <td style="padding:10px 10px 10px 14px;vertical-align:middle;">
        <div class="et" style="margin-top:0;">USOS DEL QR</div><div class="v">{{ $d['qr']['usos'] }}</div>
        <div class="pie-nota" style="margin-top:8px;">Presenta este código, impreso o en tu celular, en el ingreso al evento.@if($d['qr']['kit']) El segundo código es solo para reclamar el kit.@endif No lo compartas: cada código se valida una sola vez.</div>
    </td>
</tr></table>
@endif

@if($d['pago']['estado']['tono'] === 'aviso' && !$d['anulada'])
    <div class="aviso" style="margin-top:10px;">Tu pago aún no está confirmado. La inscripción queda garantizada cuando el organizador valide el pago.</div>
@endif

<div class="pie-nota" style="margin-top:12px;">Este comprobante fue generado automáticamente por SKYED y acredita únicamente la inscripción descrita. Conserva el número {{ $d['numero'] }} para cualquier consulta con la organización.</div>

</body>
</html>
