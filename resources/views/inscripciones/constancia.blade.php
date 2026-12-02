<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="UTF-8">
<title>Constancia de resultado {{ $d['numero'] }}</title>
<style>
    @page { margin: 30px 34px 44px 34px; }
    body { font-family: 'DejaVu Sans', sans-serif; font-size: 10px; color: #1f2933; }
    table { border-collapse: collapse; width: 100%; }
    td { vertical-align: top; padding: 0; }
    .banda { background: #091d36; }
    .banda td { vertical-align: middle; }
    .marca { font-size: 17px; font-weight: bold; letter-spacing: 4px; color: #ffffff; }
    .modulo { font-size: 7.5px; font-weight: bold; letter-spacing: 2.5px; color: #2c9caf; margin-top: 2px; }
    .filete { height: 4px; background: #2c9caf; }
    .marco { border: 3px solid #091d36; padding: 4px; margin-top: 16px; }
    .marco-i { border: 1px solid #2c9caf; padding: 26px 30px; text-align: center; }
    .eyebrow { font-size: 8px; font-weight: bold; letter-spacing: 3px; color: #2c9caf; }
    .titulo { font-size: 24px; font-weight: bold; color: #091d36; letter-spacing: 2px; margin-top: 6px; }
    .regla { width: 56px; height: 3px; background: #2c9caf; margin: 12px auto; }
    .txt { font-size: 10.5px; color: #4a5a6e; line-height: 1.6; }
    .nombre { font-size: 22px; font-weight: bold; color: #091d36; margin: 8px 0 2px 0; }
    .evento { font-size: 14px; font-weight: bold; color: #091d36; margin-top: 6px; }
    .cifra { border: 1px solid #d5dde8; text-align: center; padding: 12px 4px; }
    .cifra .n { font-size: 24px; font-weight: bold; color: #091d36; }
    .cifra .l { font-size: 7px; letter-spacing: 1.5px; color: #66758a; margin-top: 3px; }
    .podio { background: #091d36; }
    .podio .n { color: #ffffff; }
    .podio .l { color: #2c9caf; }
    .premio { background: #e6f5f8; border: 1px solid #2c9caf; padding: 9px 12px; margin-top: 14px; text-align: center; }
    .premio .t { font-size: 7.5px; font-weight: bold; letter-spacing: 2px; color: #1b7585; }
    .premio .v { font-size: 12px; font-weight: bold; color: #091d36; margin-top: 2px; }
    .peq { font-size: 7.5px; color: #66758a; line-height: 1.5; }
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
    <td style="text-align:right;padding-right:14px;color:#ffffff;font-size:8px;">{{ $d['numero'] }}</td>
</tr></table>
<div class="filete"></div>

<div class="marco"><div class="marco-i">
    <div class="eyebrow">{{ $d['podio'] ? 'RECONOCIMIENTO DE PODIO' : 'CONSTANCIA DE PARTICIPACIÓN' }}</div>
    <div class="titulo">CONSTANCIA DE RESULTADO</div>
    <div class="regla"></div>
    <div class="txt">Se certifica que</div>
    <div class="nombre">{{ $d['participante'] }}</div>
    @if($d['documento'])<div class="peq">{{ $d['documento'] }}</div>@endif
    <div class="txt" style="margin-top:10px;">completó su participación en</div>
    <div class="evento">{{ $d['evento'] }}</div>
    <div class="txt">{{ $d['fecha'] }}@if($d['lugar']) · {{ $d['lugar'] }}@endif</div>

    <table style="margin-top:18px;"><tr>
        <td style="width:32%;"><div class="cifra {{ $d['podio'] ? 'podio' : '' }}"><div class="n">{{ $d['posicion'] ?? '—' }}.º</div><div class="l">POSICIÓN GENERAL @if($d['totalClasificados']) · DE {{ $d['totalClasificados'] }}@endif</div></div></td>
        <td style="width:2%;"></td>
        <td style="width:32%;"><div class="cifra"><div class="n" style="font-size:15px;padding:5px 0;">{{ $d['tiempo'] }}</div><div class="l">TIEMPO OFICIAL</div></div></td>
        <td style="width:2%;"></td>
        <td><div class="cifra"><div class="n">{{ $d['posicionCategoria'] ? $d['posicionCategoria'] . '.º' : '—' }}</div><div class="l">EN {{ mb_strtoupper($d['categoria'] ?? 'SU CATEGORÍA') }}</div></div></td>
    </tr></table>

    @if($d['dorsal'])<div class="peq" style="margin-top:10px;">Dorsal {{ $d['dorsal'] }}</div>@endif

    @if($d['premio'])
    <div class="premio">
        <div class="t">PREMIO OBTENIDO</div>
        <div class="v">{{ $d['premio']['nombre'] }}</div>
        @if($d['premio']['descripcion'])<div class="peq">{{ $d['premio']['descripcion'] }}</div>@endif
    </div>
    @endif
</div></div>

<div class="peq" style="margin-top:12px;">Constancia generada automáticamente por SKYED el {{ $d['emitido'] }} a partir del resultado oficial registrado por la organización del evento.</div>

</body>
</html>
