<?php

namespace App\Http\Controllers;

use App\Models\Cita;
use App\Models\SolicitudAutorizacion;
use App\Models\Usuario;
use App\Services\Archivos;
use App\Services\Auditoria;
use App\Services\Autorizaciones;
use App\Services\Operaciones\CorregirDatosPropios;
use App\Support\Curp;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class PerfilController extends Controller
{
    public function show(Request $request)
    {
        $yo = $request->user()->load('perfil.areas', 'perfil.contactosEmergencia', 'roles');
        // El historial de citas solo tiene sentido para quien atiende pacientes; el Administrativo nunca atiende citas.
        $citas = $yo->tienePracticaClinica()
            ? Cita::with('paciente', 'participantes.usuario.perfil')->deUsuario($yo->id)
                ->whereIn('estado', ['completada', 'en_curso', 'inasistencia'])->latest('inicia_en')->paginate(10)
            : null;

        $solicitudDatosPendiente = SolicitudAutorizacion::where('operacion', 'perfil.corregir_datos')
            ->where('solicitada_por', $yo->id)->where('estado', 'pendiente')->latest()->first();

        return view('perfil.show', compact('yo', 'citas', 'solicitudDatosPendiente'));
    }

    /**
     * Solicitud de corrección de los datos personales críticos propios (decisión 15-A).
     * Con el coordinador presente se aplica en el momento; en remoto, al aprobarse.
     */
    public function solicitarCorreccion(Request $request, Autorizaciones $autorizaciones)
    {
        $yo = $request->user()->load('perfil');
        abort_unless($yo->perfil, 404);
        abort_if($yo->tienePermiso('personal.gestionar'), 403, 'El coordinador corrige sus datos desde Personal.');
        $campos = $request->validate([
            'campos.correo' => ['required', 'email'],
            'campos.nombre' => ['required', 'string', 'max:80'],
            'campos.apellido_paterno' => ['required', 'string', 'max:80'],
            'campos.apellido_materno' => ['nullable', 'string', 'max:80'],
            'campos.curp' => ['nullable', 'string', 'max:24'],
            'campos.fecha_nacimiento' => ['nullable', 'date'],
        ])['campos'];
        $campos['curp'] = Curp::normalizar($campos['curp'] ?? null);
        $campos['apellido_materno'] ??= null;
        $campos['fecha_nacimiento'] ??= null;

        $actuales = app(CorregirDatosPropios::class)->valoresActuales(['usuario_id' => $yo->id]);
        if (collect($campos)->every(fn ($v, $k) => (string) $v === (string) ($actuales[$k] ?? ''))) {
            return back()->with('aviso', 'No hay cambios respecto a tus datos actuales.');
        }
        $r = $autorizaciones->procesar($request, 'perfil.corregir_datos', ['usuario_id' => $yo->id, 'campos' => $campos], $yo);

        return redirect()->route('perfil.show')->with('exito', $r['ejecutada']
            ? 'Tus datos se corrigieron con la autorización presencial de la coordinación.'
            : 'Solicitud enviada a la coordinación. Te avisaremos cuando la revisen.');
    }

    /** El colaborador solo actualiza datos de contacto; los datos críticos los cambia el coordinador. */
    public function update(Request $request)
    {
        $datos = $request->validate([
            'telefono' => ['nullable', 'regex:/^[0-9 +()-]{8,20}$/'],
            'direccion' => ['nullable', 'string', 'max:500'],
        ]);
        $perfil = $request->user()->perfil;
        abort_unless($perfil, 404);
        $perfil->fill($datos);
        [$antes, $despues] = Auditoria::diferencias($perfil);
        $perfil->save();
        if ($despues) {
            Auditoria::registrar('actualizar', 'perfil', 'Actualización de datos de contacto propios', $request->user(), $antes, $despues);
        }

        return back()->with('exito', 'Datos actualizados.');
    }

    public function tema(Request $request)
    {
        $color = $request->validate(['color' => ['required', Rule::in(array_keys(config('clinica.paletas')))]])['color'];
        $request->user()->update(['color_tema' => $color]);

        return response()->json(['ok' => true]);
    }

    /** Foto del colaborador: visible para cualquier usuario autenticado (no es un documento confidencial). */
    public function foto(Usuario $usuario)
    {
        $ruta = $usuario->perfil?->foto_ruta;
        abort_unless($ruta, 404);

        return Archivos::entregar($ruta, 'foto', str_ends_with($ruta, '.png') ? 'image/png' : 'image/jpeg');
    }
}