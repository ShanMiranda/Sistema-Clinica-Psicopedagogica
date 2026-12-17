<?php

namespace App\Http\Controllers;

use App\Models\SolicitudAutorizacion;
use App\Services\Autorizaciones;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AutorizacionController extends Controller
{
    public function index(Request $request)
    {
        $yo = $request->user();
        $esAprobador = $yo->tienePermiso('autorizaciones.aprobar');
        $consulta = SolicitudAutorizacion::with('solicitante.perfil', 'decisor.perfil')
            ->when(! $esAprobador, fn ($q) => $q->where('solicitada_por', $yo->id))
            ->when($request->estado, fn ($q, $e) => $q->where('estado', $e));

        return view('autorizaciones.index', [
            'pendientes' => $esAprobador ? (clone $consulta)->where('estado', 'pendiente')->oldest()->get() : collect(),
            'solicitudes' => $consulta->latest()->paginate(20)->withQueryString(),
            'esAprobador' => $esAprobador,
        ]);
    }

    public function show(Request $request, SolicitudAutorizacion $solicitud, Autorizaciones $servicio)
    {
        $yo = $request->user();
        abort_unless($yo->tienePermiso('autorizaciones.aprobar') || $solicitud->solicitada_por === $yo->id, 403);
        if ($solicitud->estado === 'aprobada' && ! $solicitud->estaVigente()) {
            $solicitud->update(['estado' => 'expirada']);
        }
        $operacion = $servicio->operacion($solicitud->operacion);

        try {
            $detalle = $operacion->describir($solicitud->carga);
        } catch (\Throwable $e) {
            $detalle = ['Registro' => 'El registro relacionado ya no está disponible.'];
        }

        return view('autorizaciones.show', [
            'solicitud' => $solicitud->load('solicitante.perfil', 'decisor.perfil'), 'operacion' => $operacion, 'detalle' => $detalle,
            'cambioDesdeSolicitud' => $solicitud->estado === 'pendiente' && $servicio->cambioDesdeSolicitud($solicitud),
        ]);
    }

    public function aprobar(Request $request, SolicitudAutorizacion $solicitud, Autorizaciones $servicio)
    {
        $d = $request->validate(['contrasena_seguridad' => ['required', 'string'], 'notas' => ['nullable', 'string', 'max:1000']],
            ['contrasena_seguridad.required' => 'Escribe tu contraseña de seguridad.']);
        try {
            $servicio->aprobar($solicitud, $request->user(), $d['contrasena_seguridad'], $d['notas'] ?? null);
        } catch (ValidationException $e) {
            // Errores de la contraseña bajo su campo; los del cambio (registro modificado, conflictos de agenda…), en «autorizacion».
            $errores = $e->errors();
            $clave = isset($errores['autorizacion.contrasena']) ? 'contrasena_seguridad' : 'autorizacion';
            throw ValidationException::withMessages([$clave => collect($errores)->flatten()->first()]);
        }

        return back()->with('exito', 'Solicitud aprobada: el cambio se aplicó y el solicitante fue notificado.');
    }

    public function rechazar(Request $request, SolicitudAutorizacion $solicitud, Autorizaciones $servicio)
    {
        $motivo = $request->validate(['motivo' => ['required', 'string', 'min:5', 'max:1000']])['motivo'];
        $servicio->rechazar($solicitud, $request->user(), $motivo);

        return back()->with('exito', 'Solicitud rechazada.');
    }

    public function ejecutar(Request $request, SolicitudAutorizacion $solicitud, Autorizaciones $servicio)
    {
        $servicio->ejecutarAprobada($solicitud, $request->user());

        return back()->with('exito', 'El cambio autorizado se aplicó correctamente.');
    }

    public function cancelar(Request $request, SolicitudAutorizacion $solicitud, Autorizaciones $servicio)
    {
        $servicio->cancelar($solicitud, $request->user());

        return back()->with('exito', 'Solicitud cancelada.');
    }
}