<?php

namespace App\Http\Controllers;

use App\Models\Notificacion;
use Illuminate\Http\Request;

class NotificacionController extends Controller
{
    public function index(Request $request)
    {
        $notificaciones = Notificacion::where('usuario_id', $request->user()->id)
            ->when($request->filtro === 'no_leidas', fn ($q) => $q->noLeidas())
            ->latest('created_at')->paginate(20)->withQueryString();

        return view('notificaciones.index', compact('notificaciones'));
    }

    public function resumen(Request $request)
    {
        return response()->json([
            'no_leidas' => Notificacion::where('usuario_id', $request->user()->id)->noLeidas()->count(),
        ]);
    }

    /** Marca como leída y lleva al elemento relacionado. */
    public function abrir(Request $request, Notificacion $notificacion)
    {
        abort_unless($notificacion->usuario_id === $request->user()->id, 404);
        $notificacion->update(['leida_en' => $notificacion->leida_en ?? now()]);

        return $notificacion->enlace && str_starts_with($notificacion->enlace, url('/'))
            ? redirect()->to($notificacion->enlace)
            : back();
    }

    public function leerTodas(Request $request)
    {
        Notificacion::where('usuario_id', $request->user()->id)->noLeidas()->update(['leida_en' => now()]);

        return back()->with('exito', 'Todas las notificaciones se marcaron como leídas.');
    }
}