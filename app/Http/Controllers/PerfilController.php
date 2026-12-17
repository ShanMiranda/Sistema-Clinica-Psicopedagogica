<?php

namespace App\Http\Controllers;

use App\Models\AreaClinica;
use App\Models\Cita;
use App\Models\SolicitudAutorizacion;
use App\Models\Usuario;
use App\Services\Archivos;
use App\Services\Auditoria;
use App\Services\Autorizaciones;
use App\Services\FotoPerfil;
use App\Services\Operaciones\CorregirDatosPropios;
use App\Support\Curp;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;

class PerfilController extends Controller
{
    public function show(Request $request)
    {
        $yo = $request->user()->load('perfil.areas', 'perfil.contactosEmergencia', 'roles');
        
        $citas = $yo->tienePracticaClinica()
            ? Cita::with('paciente', 'participantes.usuario.perfil')->deUsuario($yo->id)
                ->whereIn('estado', ['completada', 'en_curso', 'inasistencia'])->latest('inicia_en')->paginate(10)
            : null;

        $solicitudDatosPendiente = $yo->esCoordinador()
            ? null
            : SolicitudAutorizacion::where('operacion', 'perfil.corregir_datos')
                ->where('solicitada_por', $yo->id)->where('estado', 'pendiente')->latest()->first();

        $areas = AreaClinica::activas()->get();

        return view('perfil.show', compact('yo', 'citas', 'solicitudDatosPendiente', 'areas'));
    }

    
    public function solicitarCorreccion(Request $request, Autorizaciones $autorizaciones)
    {
        $yo = $request->user()->load('perfil');
        abort_unless($yo->perfil, 404);
        $campos = $request->validate([
            'campos.correo' => ['required', 'email'],
            'campos.nombre' => ['required', 'string', 'max:80'],
            'campos.apellido_paterno' => ['required', 'string', 'max:80'],
            'campos.apellido_materno' => ['nullable', 'string', 'max:80'],
            'campos.curp' => ['nullable', 'string', 'max:24'],
            'campos.fecha_nacimiento' => ['nullable', 'date'],
            'campos.sexo' => ['nullable', Rule::in(['masculino', 'femenino', 'otro'])],
            'campos.licenciatura' => ['nullable', 'string', 'max:120'],
            'campos.modalidad' => ['nullable', Rule::in(['matutino', 'vespertino'])],
            'campos.tipo_perfil' => ['nullable', Rule::in(['profesional', 'practicante'])],
            'campos.areas' => ['nullable', 'array'],
            'campos.areas.*' => ['integer', Rule::exists('areas_clinicas', 'id')],
        ])['campos'];
        $campos['curp'] = Curp::normalizar($campos['curp'] ?? null);
        $campos = CorregirDatosPropios::normalizar($campos);

        $actuales = app(CorregirDatosPropios::class)->valoresActuales(['usuario_id' => $yo->id]);
        if ($campos == $actuales) {
            return back()->with('aviso', 'No hay cambios respecto a tus datos actuales.');
        }
        if ($yo->esCoordinador()) {
            app(CorregirDatosPropios::class)->ejecutarDirectamente([
                'usuario_id' => $yo->id,
                'campos' => $campos,
            ], $yo);

            return redirect()->route('perfil.show')->with('exito', 'Tus datos se actualizaron directamente.');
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
            'telefono' => ['nullable', 'regex:/^\d{1,9}$/'],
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

    /** Cambio directo de la fotografía (sin autorización): se recodifica y se borra la anterior. */
    public function guardarFoto(Request $request)
    {
        $request->validate(['foto' => ['required', 'file', 'mimes:jpg,jpeg,png', 'max:'.config('clinica.limites.foto_kb')]], [
            'foto.required' => 'Selecciona una fotografía.', 'foto.mimes' => 'La fotografía debe ser JPG o PNG.',
            'foto.max' => 'La fotografía no puede pesar más de '.(config('clinica.limites.foto_kb') / 1024).' MB.',
        ]);
        $perfil = $request->user()->perfil;
        abort_unless($perfil, 404);

        [$bytes, $extension] = FotoPerfil::procesar($request->file('foto'));
        $ruta = 'perfiles/fotos/'.Str::uuid().'.'.$extension;
        Storage::disk(Archivos::DISCO)->put($ruta, $bytes);

        $anterior = $perfil->foto_ruta;
        $perfil->update(['foto_ruta' => $ruta]);
        Archivos::eliminar($anterior);
        Auditoria::registrar('actualizar', 'perfil', 'Fotografía de perfil actualizada', $request->user());

        return back()->with('exito', 'Fotografía actualizada.');
    }

    public function eliminarFoto(Request $request)
    {
        $perfil = $request->user()->perfil;
        abort_unless($perfil, 404);
        $anterior = $perfil->foto_ruta;
        abort_unless($anterior, 404);
        $perfil->update(['foto_ruta' => null]);
        Archivos::eliminar($anterior);
        Auditoria::registrar('actualizar', 'perfil', 'Fotografía de perfil eliminada', $request->user());

        return back()->with('exito', 'Fotografía eliminada.');
    }

    /** Foto del colaborador: visible para cualquier usuario autenticado (no es un documento confidencial). */
    public function foto(Usuario $usuario)
    {
        $ruta = $usuario->perfil?->foto_ruta;
        abort_unless($ruta, 404);

        return Archivos::entregar($ruta, 'foto', str_ends_with($ruta, '.png') ? 'image/png' : 'image/jpeg');
    }
}
