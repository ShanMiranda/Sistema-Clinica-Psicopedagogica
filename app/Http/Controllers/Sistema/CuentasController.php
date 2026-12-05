<?php

namespace App\Http\Controllers\Sistema;

use App\Http\Controllers\Controller;
use App\Models\Usuario;
use App\Services\Auditoria;
use App\Services\Notificador;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cuentas de la clínica vistas desde la consola técnica: nombre, correo, roles, estado, último acceso
 * y sesiones. Root puede suspender o reactivar con justificación y cerrar sesiones. No ve expedientes.
 */
class CuentasController extends Controller
{
    public function index(Request $request)
    {
        $sesiones = DB::table('sessions')->whereNotNull('user_id')->selectRaw('user_id, count(*) n')->groupBy('user_id')->pluck('n', 'user_id');
        $cuentas = Usuario::deLaClinica()->with('perfil', 'roles')
            ->when($request->q, fn ($q, $t) => $q->where(fn ($w) => $w->where('correo', 'ilike', "%{$t}%")
                ->orWhereHas('perfil', fn ($p) => $p->whereRaw("(nombre || ' ' || apellido_paterno) ilike ?", ["%{$t}%"]))))
            ->when($request->estado, fn ($q, $e) => $q->where('estado', $e))
            ->orderBy('id')->paginate(30)->withQueryString();

        return view('sistema.cuentas', ['cuentas' => $cuentas, 'sesiones' => $sesiones]);
    }

    public function estado(Request $request, Usuario $cuenta)
    {
        $d = $request->validate(['estado' => ['required', 'in:activa,suspendida'], 'justificacion' => ['required', 'string', 'min:10', 'max:1000']],
            [], ['justificacion' => 'justificación']);
        if (! in_array($cuenta->estado, ['activa', 'suspendida'], true)) {
            throw ValidationException::withMessages(['estado' => 'Las cuentas pendientes o rechazadas se resuelven en «Solicitudes» de la clínica.']);
        }
        if ($d['estado'] === 'suspendida' && $cuenta->esCoordinador() && Usuario::activos()->conRol('coordinador')->where('id', '<>', $cuenta->id)->doesntExist()) {
            throw ValidationException::withMessages(['estado' => 'No se puede suspender al último coordinador activo.']);
        }
        if ($cuenta->estado === $d['estado']) {
            return back()->with('aviso', 'La cuenta ya estaba en ese estado.');
        }
        DB::transaction(function () use ($cuenta, $d, $request) {
            $antes = $cuenta->estado;
            $cuenta->forceFill(['estado' => $d['estado'], 'motivo_estado' => $d['estado'] === 'suspendida' ? $d['justificacion'] : null,
                'estado_cambiado_por' => $request->user()->id, 'estado_cambiado_en' => now()])->save();
            if ($d['estado'] === 'suspendida') {
                DB::table('sessions')->where('user_id', $cuenta->id)->delete();
            }
            Auditoria::registrar($d['estado'] === 'suspendida' ? 'suspender' : 'reactivar', 'sistema',
                ($d['estado'] === 'suspendida' ? 'Suspensión' : 'Reactivación')." de la cuenta {$cuenta->correo} desde la consola técnica", $cuenta,
                ['estado' => $antes], ['estado' => $d['estado']], $d['justificacion']);
            Notificador::aCoordinadores('sistema.cuenta', 'Cambio de estado desde la consola técnica',
                'El equipo técnico '.($d['estado'] === 'suspendida' ? 'suspendió' : 'reactivó')." la cuenta de {$cuenta->nombre_completo}. Motivo: {$d['justificacion']}");
        });

        return back()->with('exito', 'Estado de la cuenta actualizado.');
    }

    public function cerrarSesiones(Request $request, Usuario $cuenta)
    {
        $n = DB::table('sessions')->where('user_id', $cuenta->id)->delete();
        Auditoria::registrar('cerrar_sesiones', 'sistema', "Cierre de {$n} sesión(es) de {$cuenta->correo} desde la consola técnica", $cuenta);

        return back()->with('exito', "Se cerraron {$n} sesión(es).");
    }
}