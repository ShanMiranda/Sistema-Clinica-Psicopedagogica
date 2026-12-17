<?php

namespace App\Http\Controllers;

use App\Models\Rol;
use App\Models\SolicitudRegistro;
use App\Services\ConfirmacionCoordinador;
use App\Services\RegistroPersonal;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class SolicitudRegistroController extends Controller
{
    public function index(Request $request)
    {
        $estado = $request->get('estado', 'pendiente');
        $solicitudes = SolicitudRegistro::with('usuario.perfil', 'rolSolicitado', 'revisor.perfil')
            ->when($estado !== 'todas', fn ($q) => $q->where('estado', $estado))
            ->latest('enviada_en')->paginate(15)->withQueryString();

        return view('solicitudes.index', [
            'solicitudes' => $solicitudes, 'estado' => $estado,
            'conteo' => SolicitudRegistro::selectRaw('estado, count(*) total')->groupBy('estado')->pluck('total', 'estado'),
        ]);
    }

    public function show(SolicitudRegistro $solicitud)
    {
        $solicitud->load('usuario.perfil.areas', 'usuario.perfil.contactosEmergencia', 'usuario.perfil.cursos.documento', 'rolSolicitado', 'revisor.perfil', 'documentos');
        $faltantes = collect(config('clinica.documentos_requeridos'))->keys()->diff($solicitud->documentos->pluck('tipo'));

        return view('solicitudes.show', ['solicitud' => $solicitud, 'roles' => Rol::deLaClinica()->orderBy('prioridad')->get(), 'faltantes' => $faltantes]);
    }

    public function aprobar(Request $request, SolicitudRegistro $solicitud, RegistroPersonal $registro)
    {
        $datos = $request->validate([
            'roles' => ['required', 'array', 'min:1'],
            'roles.*' => ['integer', Rule::in(Rol::idsAsignablesPor($request->user()))],
            'notas' => ['nullable', 'string', 'max:1000'],
            'contrasena_seguridad' => ['nullable', 'string', 'max:255'],
        ], ['roles.required' => 'Selecciona al menos un rol para la cuenta.']);
        if (in_array(Rol::where('clave', ConfirmacionCoordinador::CLAVE_ROL)->value('id'), array_map('intval', $datos['roles']), true)) {
            ConfirmacionCoordinador::exigir($request->user(), $datos['contrasena_seguridad'] ?? null);
        }
        $registro->aprobar($solicitud, $datos['roles'], $request->user(), $datos['notas'] ?? null);

        return redirect()->route('solicitudes.index')->with('exito', 'Solicitud aprobada: la cuenta quedó activa.');
    }

    public function rechazar(Request $request, SolicitudRegistro $solicitud, RegistroPersonal $registro)
    {
        $motivo = $request->validate(['motivo' => ['required', 'string', 'min:10', 'max:1000']], ['motivo.required' => 'Indica el motivo del rechazo.'])['motivo'];
        $registro->rechazar($solicitud, $motivo, $request->user());

        return redirect()->route('solicitudes.index')->with('exito', 'Solicitud rechazada. El motivo quedó registrado.');
    }
}