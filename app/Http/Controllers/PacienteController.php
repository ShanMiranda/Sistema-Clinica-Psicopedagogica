<?php

namespace App\Http\Controllers;

use App\Http\Requests\PacienteRequest;
use App\Models\AreaClinica;
use App\Models\AsignacionPaciente;
use App\Models\Cita;
use App\Models\Paciente;
use App\Models\PlantillaCuestionario;
use App\Services\Agenda;
use App\Services\Autorizaciones;
use App\Services\Pacientes;
use App\Support\Curp;
use Illuminate\Http\Request;

class PacienteController extends Controller
{
    public function index(Request $request)
    {
        $yo = $request->user();
        $pacientes = Paciente::visiblesPara($yo)
            ->with(['area', 'registrador.perfil', 'tutores', 'especialistasAsignados.perfil'])
            ->withCount(['citas as citas_completadas' => fn ($q) => $q->where('estado', 'completada')])
            ->with('planVigente')
            ->when($request->q, function ($q, $texto) {
                $q->where(function ($w) use ($texto) {
                    $w->whereRaw("(nombre || ' ' || apellido_paterno || ' ' || coalesce(apellido_materno,'')) ilike ?", ["%{$texto}%"])
                        ->orWhere('folio', 'ilike', "%{$texto}%")
                        ->orWhere('curp', 'ilike', "%{$texto}%")
                        ->orWhereHas('tutores', fn ($t) => $t->whereRaw("(nombre || ' ' || apellido_paterno) ilike ?", ["%{$texto}%"]));
                });
            })
            ->when($request->area, fn ($q, $a) => $q->where('area_clinica_id', $a))
            ->when($request->boolean('asignados'), fn ($q) => $q->whereHas('asignaciones', fn ($a) => $a->where('usuario_id', $yo->id)->where('estado', 'activa')))
            ->when($request->estado, fn ($q, $e) => $q->where('estado_expediente', $e), fn ($q) => $q->where('estado_expediente', '<>', 'baja'))
            ->orderBy('apellido_paterno')->orderBy('nombre')
            ->paginate(20)->withQueryString();

        $base = Paciente::visiblesPara($yo);

        return view('pacientes.index', [
            'pacientes' => $pacientes,
            'areas' => AreaClinica::activas()->get(),
            'metricas' => [
                'total' => (clone $base)->count(),
                'activos' => (clone $base)->where('estado_expediente', 'activo')->count(),
                'sin_cuestionario' => (clone $base)->where('estado_expediente', 'activo')->where('cuestionario_completado', false)->count(),
                'citas_hoy' => Cita::whereIn('paciente_id', (clone $base)->select('id'))->whereDate('inicia_en', today())->whereNotIn('estado', ['cancelada', 'reagendada'])->count(),
            ],
        ]);
    }

    public function create()
    {
        return view('pacientes.create', ['areas' => AreaClinica::activas()->get()]);
    }

    public function store(PacienteRequest $request, Pacientes $servicio)
    {
        $datos = $request->validated();
        $paciente = $servicio->crear(
            collect($datos)->except(['tutores', 'confirmar_no_duplicado'])->all(),
           
            array_values(array_filter($datos['tutores'] ?? [], fn ($t) => ! empty($t['nombre']) || ! empty($t['tutor_id']))),
            $request->user(),
            $request->boolean('confirmar_no_duplicado'),
        );

        return redirect()->route('pacientes.show', $paciente)->with('exito', "Paciente registrado con el folio {$paciente->folio}.");
    }

    
    public function duplicados(Request $request, Pacientes $servicio)
    {
        $datos = $request->validate([
            'nombre' => ['nullable', 'string', 'max:80'], 'apellido_paterno' => ['nullable', 'string', 'max:80'],
            'apellido_materno' => ['nullable', 'string', 'max:80'], 'fecha_nacimiento' => ['nullable', 'date'], 'curp' => ['nullable', 'string', 'max:18'],
        ]);
        $lista = $servicio->posiblesDuplicados($datos)->map(fn ($p) => [
            'folio' => $p->folio, 'nombre' => $p->nombre_completo, 'nacimiento' => $p->fecha_nacimiento->format('d/m/Y'),
            'estado' => $p->trashed() ? 'Baja' : Paciente::ESTADOS[$p->estado_expediente],
        ]);

        return response()->json(['duplicados' => $lista]);
    }

    public function show(Request $request, Paciente $paciente)
    {
        $this->authorize('ver', $paciente);
        $yo = $request->user();
        $clinico = $yo->can('verClinico', $paciente);
        $paciente->load('area', 'registrador.perfil', 'tutores', 'asignaciones.usuario.perfil', 'asignaciones.usuario.roles');

        $pestana = $request->get('pestana', 'general');
        if (! $clinico && in_array($pestana, ['cuestionario', 'evaluaciones'], true)) {
            $pestana = 'general';
        }


        $citas = Cita::with('participantes.usuario.perfil', 'area', 'asistencia', 'bitacora', 'citaOriginal:id,inicia_en')
            ->where('paciente_id', $paciente->id)
            ->where('estado', '!=', 'reagendada')
        
            ->when(! ($clinico || $yo->tienePermiso('pacientes.ver_todos') || $yo->can('editar', $paciente)), fn ($q) => $q->deUsuario($yo->id))
            ->latest('inicia_en')->get();

        return view('pacientes.show', [
            'paciente' => $paciente,
            'pestana' => $pestana,
            'clinico' => $clinico,
            'citas' => $citas,
            'cuestionarios' => $clinico ? $paciente->cuestionarios()->with('plantilla', 'registrador.perfil')->latest('aplicado_en')->get() : collect(),
            'plantillaActiva' => PlantillaCuestionario::activa(),
            'evaluaciones' => $clinico ? $paciente->evaluaciones()->with('prueba', 'aplicador.perfil')->latest()->get() : collect(),
            'diagnosticos' => $clinico ? $paciente->diagnosticos()->with('especialista.perfil', 'evaluaciones.prueba')->latest('fecha_diagnostico')->get() : collect(),
            'especialistas' => $yo->can('asignar', $paciente) ? app(Agenda::class)->especialistas()->filter->puedeSerResponsable() : collect(),
            'planVigente' => $paciente->planVigente()->with('subidoPor.perfil')->first(),
            'planes' => $paciente->planesIntervencion()->with('subidoPor.perfil')->get(),
            'puedeSubirPlan' => $yo->can('subirPlanIntervencion', $paciente),
        ]);
    }

    public function edit(Paciente $paciente)
    {
        $this->authorize('editar', $paciente);

        return view('pacientes.edit', ['paciente' => $paciente, 'areas' => AreaClinica::activas()->get()]);
    }

    public function update(Request $request, Paciente $paciente, Pacientes $servicio)
    {
        $this->authorize('editar', $paciente);
        $datos = $request->validate(PacienteRequest::reglasGenerales());
        $servicio->actualizarGenerales($paciente, $datos);

        return redirect()->route('pacientes.show', $paciente)->with('exito', 'Datos generales actualizados.');
    }

   
    public function identidad(Request $request, Paciente $paciente, Autorizaciones $autorizaciones)
    {
        $this->authorize('editar', $paciente);
        $campos = $request->validate([
            'campos.nombre' => ['required', 'string', 'max:80'],
            'campos.apellido_paterno' => ['required', 'string', 'max:80'],
            'campos.apellido_materno' => ['nullable', 'string', 'max:80'],
            'campos.fecha_nacimiento' => PacienteRequest::reglasFechaNacimiento(),
            'campos.curp' => ['nullable', 'string', 'max:24'],
        ], PacienteRequest::mensajesFechaNacimiento('campos.fecha_nacimiento'))['campos'];
        $campos['curp'] = Curp::normalizar($campos['curp'] ?? null);
        $r = $autorizaciones->procesar($request, 'paciente.editar_identidad', ['paciente_id' => $paciente->id, 'campos' => $campos], $request->user());

        return $this->respuestaAutorizacion($r, route('pacientes.show', $paciente), 'Datos de identidad actualizados.');
    }

    public function estado(Request $request, Paciente $paciente, Autorizaciones $autorizaciones)
    {
        $this->authorize('cambiarEstado', $paciente);
        $datos = $request->validate(['estado' => ['required', 'in:activo,suspendido,baja'], 'motivo' => ['required', 'string', 'min:5', 'max:1000']]);
        $autorizaciones->procesar($request, 'paciente.cambiar_estado', ['paciente_id' => $paciente->id] + $datos, $request->user());

        return redirect()->route('pacientes.show', $paciente)->with('exito', 'Estado del expediente actualizado.');
    }

    public function asignar(Request $request, Paciente $paciente, Pacientes $servicio)
    {
        $this->authorize('asignar', $paciente);
        $servicio->asignar($paciente, (int) $request->validate(['usuario_id' => ['required', 'integer']])['usuario_id'], $request->user());

        return back()->with('exito', 'Especialista asignado.');
    }

    public function finalizarAsignacion(Request $request, AsignacionPaciente $asignacion, Pacientes $servicio)
    {
        $this->authorize('asignar', $asignacion->paciente);
        $servicio->finalizarAsignacion($asignacion, $request->user());

        return back()->with('exito', 'Asignación finalizada.');
    }

   
    public static function respuestaAutorizacion(array $r, string $destino, string $mensaje)
    {
        return $r['ejecutada']
            ? redirect()->to($destino)->with('exito', $mensaje.' (autorizado)')
            : redirect()->route('autorizaciones.show', $r['solicitud'])->with('aviso', 'Se envió la solicitud a la coordinación. Si la aprueba, el cambio se aplicará en ese momento y recibirás una notificación.');
    }
}