<!DOCTYPE html>
<html lang="es">
<head>
<meta charset="utf-8">
<title>Informe mensual de citas</title>
<style>
    @page { margin: 26px 30px 40px; }
    body { font-family: DejaVu Sans, sans-serif; font-size: 9.5px; color: #3C3345; }
    .cab { border-bottom: 3px solid #9A78C4; padding-bottom: 8px; margin-bottom: 12px; }
    .cab table { width: 100%; }
    .cab img { width: 58px; }
    h1 { font-size: 18px; margin: 0; color: #3C3345; }
    .etq { font-size: 8px; letter-spacing: 1.5px; text-transform: uppercase; color: #9A78C4; font-weight: bold; }
    .suave { color: #756A7C; }
    .totales { width: 100%; border-collapse: separate; border-spacing: 6px; margin: 0 -6px 10px; }
    .totales td { background: #F6F0FA; border: 1px solid #DED2E7; border-left: 4px solid #9A78C4; padding: 6px 8px; width: 16%; }
    .totales strong { display: block; font-size: 16px; }
    table.datos { width: 100%; border-collapse: collapse; }
    table.datos th { background: #F0E0EF; color: #7E5FA8; text-align: left; font-size: 8px; text-transform: uppercase; letter-spacing: .5px; padding: 5px; }
    table.datos td { border-bottom: 1px solid #EDE5F2; padding: 4px 5px; }
    h2 { font-size: 11px; margin: 14px 0 6px; color: #7E5FA8; }
    .pie { position: fixed; bottom: -24px; left: 0; right: 0; font-size: 7.5px; color: #756A7C; text-align: center; }
</style>
</head>
<body>
<div class="pie">Sistema de Gestión Psicopedagógica · Informe administrativo (sin información clínica) · Generado por {{ $generado_por }} el {{ $generado_en->format('d/m/Y H:i') }}</div>
<div class="cab">
    <table><tr>
        <td style="width:70px"><img src="{{ public_path('img/sistema.svg') }}" alt=""></td>
        <td><div class="etq">Sistema de Gestión Psicopedagógica · Bitácora administrativa</div>
            <h1>Informe mensual de citas · {{ ucfirst($inicio->translatedFormat('F Y')) }}</h1>
            <div class="suave">Periodo: {{ $inicio->format('d/m/Y') }} al {{ $fin->format('d/m/Y') }}</div></td>
    </tr></table>
</div>

<table class="totales"><tr>
    <td>Programadas<strong>{{ $totales['programadas'] }}</strong></td>
    <td>Completadas<strong>{{ $totales['completadas'] }}</strong></td>
    <td>Inasistencias<strong>{{ $totales['inasistencias'] }}</strong></td>
    <td>Canceladas<strong>{{ $totales['canceladas'] }}</strong></td>
    <td>Reagendadas<strong>{{ $totales['reagendadas'] }}</strong></td>
    <td>Pacientes atendidos<strong>{{ $totales['pacientes_atendidos'] }}</strong></td>
</tr></table>
<p class="suave">Citas aún pendientes de cierre en el periodo: {{ $totales['pendientes'] }} · Horas de atención completadas: {{ $totales['horas_atencion'] }}</p>

<h2>Terapeutas participantes</h2>
<table class="datos">
    <thead><tr><th>Especialista</th><th>Como responsable</th><th>Como co-terapeuta</th><th>Completadas</th><th>Inasistencias</th></tr></thead>
    <tbody>@forelse ($terapeutas as $t)<tr><td>{{ $t['nombre'] }}</td><td>{{ $t['responsable'] }}</td><td>{{ $t['coterapeuta'] }}</td><td>{{ $t['completadas'] }}</td><td>{{ $t['inasistencias'] }}</td></tr>@empty<tr><td colspan="5">Sin participación en el periodo.</td></tr>@endforelse</tbody>
</table>

<h2>Detalle de citas</h2>
<table class="datos">
    <thead><tr><th>Fecha</th><th>Horario</th><th>Folio</th><th>Paciente</th><th>Módulo</th><th>Responsable</th><th>Co-terapeuta</th><th>Asistencia</th><th>Estado</th></tr></thead>
    <tbody>
    @forelse ($citas as $c)
        <tr><td>{{ $c->inicia_en->format('d/m/Y') }}</td><td>{{ $c->inicia_en->format('H:i') }}–{{ $c->termina_en->format('H:i') }}</td><td>{{ $c->paciente->folio }}</td><td>{{ $c->paciente->nombre_completo }}</td><td>{{ $c->area->nombre }}</td>
            <td>{{ $c->participantes->firstWhere('papel', 'responsable')?->usuario->nombre_completo }}</td><td>{{ $c->participantes->firstWhere('papel', 'co_terapeuta')?->usuario->nombre_completo ?? '—' }}</td>
            <td>{{ $c->asistencia ? ($c->asistencia->asistio ? 'Asistió' : 'No asistió') : '—' }}</td><td>{{ \App\Models\Cita::ESTADOS[$c->estado] }}</td></tr>
    @empty
        <tr><td colspan="9">No hay citas registradas en el periodo.</td></tr>
    @endforelse
    </tbody>
</table>
</body>
</html>