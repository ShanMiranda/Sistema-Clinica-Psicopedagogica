<?php

namespace App\Http\Controllers;

use App\Models\BitacoraClinica;
use App\Models\Cita;
use App\Models\EvidenciaBitacora;
use App\Models\Paciente;
use App\Services\Archivos;
use App\Services\Auditoria;
use App\Services\Autorizaciones;
use App\Services\Bitacoras;
use App\Services\Notificador;
use Illuminate\Http\Request;

/**
 * Intervenciones y bitácora clínica. El Administrativo no tiene acceso a este módulo:
 * todas las acciones exigen permisos clínicos y pertenencia (responsable / asignado / participante).
 */
class BitacoraController extends Controller
{
    private function reglasCampos(bool $obligatorios): array
    {
        $r = $obligatorios ? 'required' : 'nullable';

        return [
            'objetivo' => [$r, 'string', 'max:5000'],
            'descripcion_actividad' => [$r, 'string', 'max:10000'],
            'observaciones' => [$r, 'string', 'max:10000'],
            'hora_inicio' => [$r, 'date_format:H:i'],
            'hora_termino' => [$r, 'date_format:H:i', 'after:hora_inicio'],
        ];
    }

    private function reglasEvidencias(): array
    {
        return [
            'evidencias' => ['nullable', 'array', 'max:'.config('clinica.limites.evidencias_por_bitacora')],
            'evidencias.*' => ['file', 'mimes:jpg,jpeg,png', 'mimetypes:image/jpeg,image/png', 'max:'.config('clinica.limites.evidencia_kb')],
        ];
    }

    private function mensajes(): array
    {
        return [
            'objetivo.required' => 'El objetivo es obligatorio.',
            'descripcion_actividad.required' => 'La descripción de la actividad es obligatoria.',
            'observaciones.required' => 'Las observaciones son obligatorias.',
            'hora_inicio.required' => 'Indica la hora real de inicio.',
            'hora_termino.required' => 'Indica la hora real de término.',
            'hora_termino.after' => 'La hora de término debe ser posterior a la de inicio.',
            'evidencias.*.mimes' => 'Las evidencias deben ser imágenes JPG o PNG.',
            'evidencias.*.max' => 'Cada imagen debe pesar como máximo 5 MB.',
        ];
    }

    public function show(Request $request, Cita $cita)
    {
        $yo = $request->user();
        abort_unless($yo->can('registrarBitacora', $cita) || $yo->can('verBitacora', $cita), 403);
        $cita->load('paciente', 'participantes.usuario.perfil', 'area', 'asistencia', 'observaciones.autor.perfil',
            'bitacora.evidencias', 'bitacora.versiones.editor.perfil', 'bitacora.autor.perfil');
        Auditoria::registrar('consultar', 'bitacora', "Consulta de la bitácora de la cita #{$cita->id}", $cita->bitacora ?? $cita);

        return view('bitacora.show', ['cita' => $cita, 'bitacora' => $cita->bitacora, 'puedeEditar' => $yo->can('registrarBitacora', $cita)]);
    }

    public function store(Request $request, Cita $cita, Bitacoras $bitacoras)
    {
        $this->authorize('registrarBitacora', $cita);
        $registrar = $request->input('accion') === 'registrar';
        $datos = $request->validate($this->reglasCampos($registrar) + $this->reglasEvidencias() + ['confirmar_asistencia' => ['nullable', 'boolean']], $this->mensajes());
        $bitacoras->guardar($cita->load('paciente', 'participantes', 'asistencia', 'bitacora'), $datos, $request->file('evidencias', []), $request->user(), $registrar, $request->boolean('confirmar_asistencia'));

        return redirect()->route('bitacoras.show', $cita)->with('exito', $registrar
            ? 'Bitácora registrada. La intervención quedó en el historial clínico y la cita se marcó como completada.'
            : 'Borrador guardado. Recuerda registrarlo para cerrar la sesión.');
    }

    public function corregirForm(Cita $cita)
    {
        $this->authorize('registrarBitacora', $cita);
        $bitacora = $cita->bitacora;
        abort_unless($bitacora?->estaRegistrada(), 404);

        return view('bitacora.corregir', ['cita' => $cita->load('paciente'), 'bitacora' => $bitacora]);
    }

    /** Corrección con versión anterior + justificación; fuera de plazo exige autorización del coordinador. */
    public function corregir(Request $request, Cita $cita, Bitacoras $bitacoras, Autorizaciones $autorizaciones)
    {
        $this->authorize('registrarBitacora', $cita);
        $bitacora = $cita->bitacora;
        abort_unless($bitacora?->estaRegistrada(), 404);
        $datos = $request->validate($this->reglasCampos(true) + ['justificacion_correccion' => ['required', 'string', 'min:10', 'max:2000']],
            $this->mensajes() + ['justificacion_correccion.required' => 'Explica el motivo de la corrección.']);
        $campos = collect($datos)->only(BitacoraClinica::CAMPOS_CLINICOS)->all();

        if ($bitacora->dentroDePlazoCorreccion()) {
            $bitacoras->corregir($bitacora, $campos, $request->user(), $datos['justificacion_correccion']);

            return redirect()->route('bitacoras.show', $cita)->with('exito', 'Corrección guardada. La versión anterior se conserva en el historial.');
        }

        $r = $autorizaciones->procesar($request, 'bitacora.corregir_fuera_plazo', [
            'bitacora_id' => $bitacora->id, 'campos' => $campos, 'justificacion_correccion' => $datos['justificacion_correccion'],
        ], $request->user());

        return PacienteController::respuestaAutorizacion($r, route('bitacoras.show', $cita), 'Corrección guardada.');
    }

    public function agregarEvidencias(Request $request, Cita $cita, Bitacoras $bitacoras)
    {
        $this->authorize('registrarBitacora', $cita);
        abort_unless($cita->bitacora, 404);
        $request->validate(['evidencias' => ['required', 'array', 'min:1']] + $this->reglasEvidencias(), $this->mensajes());
        $bitacoras->agregarEvidencias($cita->bitacora, $request->file('evidencias'), $request->user());

        return back()->with('exito', 'Evidencia agregada.');
    }

    public function evidencia(EvidenciaBitacora $evidencia)
    {
        $this->authorize('ver', $evidencia);

        return Archivos::entregar($evidencia->ruta, $evidencia->nombre_original, $evidencia->tipo_mime);
    }

    public function eliminarEvidencia(Request $request, EvidenciaBitacora $evidencia, Bitacoras $bitacoras)
    {
        $this->authorize('eliminar', $evidencia);
        $bitacoras->eliminarEvidencia($evidencia, $request->user());

        return back()->with('exito', 'Evidencia retirada (se conserva en el registro de auditoría).');
    }

    /** Observaciones del co-terapeuta (u otro participante) sobre la sesión. */
    public function observar(Request $request, Cita $cita)
    {
        $this->authorize('observar', $cita);
        $contenido = $request->validate(['contenido' => ['required', 'string', 'min:3', 'max:5000']])['contenido'];
        $obs = $cita->observaciones()->create(['autor_id' => $request->user()->id, 'contenido' => $contenido]);
        Auditoria::registrar('observar', 'bitacora', "Observación agregada a la sesión de la cita #{$cita->id}", $obs);
        Notificador::enviar($cita->idResponsable(), 'bitacora.observacion', 'Nueva observación de sesión',
            "{$request->user()->nombre_corto} agregó una observación a la sesión del {$cita->inicia_en->format('d/m/Y')}.", route('bitacoras.show', $cita), $cita);

        return back()->with('exito', 'Observación agregada.');
    }

    /** Historial cronológico de intervenciones del paciente. */
    public function seguimiento(Request $request, Paciente $paciente)
    {
        $this->authorize('verClinico', $paciente);
        $bitacoras = BitacoraClinica::with('cita.participantes.usuario.perfil', 'cita.area', 'autor.perfil', 'evidencias')
            ->withCount('versiones')
            ->where('bitacoras_clinicas.paciente_id', $paciente->id)->where('bitacoras_clinicas.estado', 'registrada')
            ->join('citas', 'citas.id', '=', 'bitacoras_clinicas.cita_id')
            ->orderByDesc('citas.inicia_en')->select('bitacoras_clinicas.*')
            ->paginate(10);
        Auditoria::registrar('consultar', 'bitacora', "Consulta del historial de seguimiento de {$paciente->folio}", $paciente);

        return view('bitacora.seguimiento', compact('paciente', 'bitacoras'));
    }
}