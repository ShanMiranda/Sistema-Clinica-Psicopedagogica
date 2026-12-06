<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Plan de citas · {{ ucfirst($inicio->translatedFormat('F Y')) }}</title>
<style>
    @page { margin: 26px 30px 40px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #3C3345; }
    .cab { border-bottom: 3px solid #9A78C4; padding-bottom: 8px; margin-bottom: 10px; }
    .cab table { width: 100%; }
    .cab img { width: 58px; }
    h1 { font-size: 18px; margin: 0; color: #3C3345; }
    .etq { font-size: 8px; letter-spacing: 1.5px; text-transform: uppercase; color: #9A78C4; font-weight: bold; }
    .suave { color: #756A7C; }
    .resumen { margin: 0 0 8px; }
    h2 { font-size: 10.5px; margin: 12px 0 4px; color: #7E5FA8; page-break-after: avoid; }
    table.datos { width: 100%; border-collapse: collapse; table-layout: fixed; }
    table.datos th { background: #F0E0EF; color: #7E5FA8; text-align: left; font-size: 7.5px; text-transform: uppercase; letter-spacing: .5px; padding: 4px 5px; }
    table.datos td { border-bottom: 1px solid #EDE5F2; padding: 4px 5px; vertical-align: top; }
    table.datos tr { page-break-inside: avoid; }
    .estado { color: #2F6F9F; font-weight: bold; }
    .vacio { text-align: center; padding: 30px; color: #756A7C; }
    .pie { position: fixed; bottom: -24px; left: 0; right: 0; font-size: 7.5px; color: #756A7C; text-align: center; }
</style>
</head>
<body>
<div class="pie">Clínica Psicopedagógica Jean Piaget · Plan de citas de uso interno (sin información clínica) · Generado por {{ $generado_por }} el {{ $generado_en->format('d/m/Y H:i') }}</div>
<div class="cab">
    <table><tr>
        <td style="width:70px"><img src="{{ public_path('img/logo.jpg') }}" alt=""></td>
        <td><div class="etq">Clínica Psicopedagógica Jean Piaget · Agenda</div>
            <h1>Plan de citas · {{ ucfirst($inicio->translatedFormat('F Y')) }}</h1>
            <div class="suave">Mes completo: del {{ $inicio->format('d/m/Y') }} al {{ $fin->format('d/m/Y') }}</div></td>
    </tr></table>
</div>

<p class="resumen"><strong>{{ $citas->count() }}</strong> citas programadas en {{ $porDia->count() }} días · {{ $citas->pluck('paciente_id')->unique()->count() }} pacientes</p>

@forelse ($porDia as $fecha => $delDia)
    <h2>{{ ucfirst(\Carbon\Carbon::parse($fecha)->translatedFormat('l j \d\e F')) }} · {{ $delDia->count() }} {{ $delDia->count() === 1 ? 'cita' : 'citas' }}</h2>
    <table class="datos">
        <thead><tr><th style="width:12%">Horario</th><th style="width:29%">Paciente</th><th style="width:16%">Módulo</th><th style="width:17%">Responsable</th><th style="width:16%">Co-terapeuta</th><th style="width:10%">Estado</th></tr></thead>
        <tbody>
        @foreach ($delDia as $c)
            <tr>
                <td>{{ $c->inicia_en->format('H:i') }}–{{ $c->termina_en->format('H:i') }}</td>
                <td>{{ $c->paciente->nombre_completo }} <span class="suave">· {{ $c->paciente->folio }}</span></td>
                <td>{{ $c->area->nombre }}</td>
                <td>{{ $c->participantes->firstWhere('papel', 'responsable')?->usuario->nombre_completo ?? '—' }}</td>
                <td>{{ $c->participantes->firstWhere('papel', 'co_terapeuta')?->usuario->nombre_completo ?? '—' }}</td>
                <td class="estado">Programada</td>
            </tr>
        @endforeach
        </tbody>
    </table>
@empty
    <p class="vacio">No hay citas programadas en este mes.</p>
@endforelse
</body>
</html>