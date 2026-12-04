<?php

namespace App\Services;

use App\Models\Configuracion;
use App\Models\SolicitudAutorizacion;
use App\Models\Usuario;
use App\Services\Operaciones\OperacionCritica;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

/**
 * Autorizaciones del coordinador para operaciones críticas.
 *
 *  - Presencial: el coordinador escribe su correo y su contraseña de seguridad en el formulario.
 *    El servidor verifica el hash, registra la autorización (aprobada y usada) y ejecuta
 *    la operación en la misma transacción.
 *  - Remota: se guarda la solicitud con el cambio exacto (carga + hash) y la fotografía de los
 *    valores actuales, y se notifica a los coordinadores. Al aprobarla (con su contraseña de
 *    seguridad) el cambio se APLICA en ese momento, una sola vez, a nombre del solicitante
 *    (decisión 15-A). Si el registro cambió desde la solicitud, no se aplica.
 *  - Las solicitudes aprobadas con la versión anterior (estado «aprobada», sin aplicar) aún
 *    pueden aplicarse una vez por su solicitante con ejecutarAprobada().
 *
 * La contraseña de seguridad nunca se valida en JavaScript ni se guarda en texto plano.
 */
class Autorizaciones
{
    private const INTENTOS_MAXIMOS = 5;

    /** @var array<string, class-string<OperacionCritica>> */
    public const OPERACIONES = [
        'cita.corregir_protegida' => Operaciones\CorregirCitaProtegida::class,
        'bitacora.corregir_fuera_plazo' => Operaciones\CorregirBitacoraFueraPlazo::class,
        'personal.reactivar' => Operaciones\ReactivarCuenta::class,
        'personal.editar_identidad' => Operaciones\EditarIdentidadPersonal::class,
        'paciente.editar_identidad' => Operaciones\EditarIdentidadPaciente::class,
        'paciente.cambiar_estado' => Operaciones\CambiarEstadoExpediente::class,
        'perfil.corregir_datos' => Operaciones\CorregirDatosPropios::class,
    ];

    public function operacion(string $clave): OperacionCritica
    {
        abort_unless(isset(self::OPERACIONES[$clave]), 404);

        return app(self::OPERACIONES[$clave]);
    }

    /**
     * Procesa una operación crítica según el modo elegido en el formulario.
     * Devuelve ['ejecutada' => bool, 'resultado' => mixed, 'solicitud' => SolicitudAutorizacion].
     */
    public function procesar(Request $request, string $clave, array $carga, Usuario $actor): array
    {
        $datos = $request->validate([
            'autorizacion.modo' => ['required', 'in:presencial,remota'],
            'autorizacion.justificacion' => ['required', 'string', 'min:10', 'max:2000'],
            'autorizacion.correo' => ['nullable', 'email'],
            'autorizacion.contrasena' => ['required_if:autorizacion.modo,presencial', 'nullable', 'string'],
        ], [
            'autorizacion.justificacion.required' => 'Escribe la justificación de la modificación.',
            'autorizacion.justificacion.min' => 'La justificación debe tener al menos 10 caracteres.',
            'autorizacion.contrasena.required_if' => 'Se requiere la contraseña de seguridad del coordinador.',
        ])['autorizacion'];

        $operacion = $this->operacion($clave);
        $operacion->validarCarga($carga, $actor);

        if ($datos['modo'] === 'remota') {
            if ($actor->esCoordinador()) {
                throw ValidationException::withMessages(['autorizacion.modo' => 'Como coordinador, autoriza con tu contraseña de seguridad.']);
            }

            return ['ejecutada' => false, 'resultado' => null, 'solicitud' => $this->solicitarRemota($clave, $carga, $datos['justificacion'], $actor)];
        }

        $coordinador = $actor->esCoordinador() && empty($datos['correo'])
            ? $actor
            : Usuario::where('correo', $datos['correo'] ?? '')->first();
        $this->verificarCoordinador($coordinador, $datos['contrasena'] ?? '', $actor);

        return DB::transaction(function () use ($clave, $carga, $datos, $actor, $coordinador, $operacion) {
            $solicitud = $this->crear($clave, $carga, $datos['justificacion'], $actor, 'presencial', [
                'estado' => 'usada',
                'decidida_por' => $coordinador->id,
                'decidida_en' => now(),
                'usada_en' => now(),
                // Se usa en el mismo momento; la vigencia solo completa el registro (ya no es configurable en Ajustes).
                'expira_en' => now()->addMinutes((int) Configuracion::valor('minutos_autorizacion_presencial', 10)),
            ]);
            $resultado = $operacion->ejecutar($carga, $actor, $solicitud);
            Notificador::aCoordinadores('autorizacion.usada', 'Modificación crítica autorizada',
                "{$actor->nombre_corto} ejecutó «{$operacion->etiqueta()}» con autorización presencial de {$coordinador->nombre_corto}.",
                route('autorizaciones.show', $solicitud), $solicitud);

            return ['ejecutada' => true, 'resultado' => $resultado, 'solicitud' => $solicitud];
        });
    }

    public function solicitarRemota(string $clave, array $carga, string $justificacion, Usuario $actor): SolicitudAutorizacion
    {
        $operacion = $this->operacion($clave);
        // Plazo para que la coordinación decida (parámetro «Plazo para resolver una solicitud remota», en horas).
        $solicitud = $this->crear($clave, $carga, $justificacion, $actor, 'remota', [
            'estado' => 'pendiente',
            'expira_en' => now()->addHours((int) Configuracion::valor('horas_autorizacion_remota', 24)),
        ]);
        Auditoria::registrar('solicitar_autorizacion', 'autorizaciones', "Solicitud remota: {$operacion->etiqueta()}", $solicitud, null, $carga, $justificacion, $solicitud->id);
        Notificador::aCoordinadores('autorizacion.pendiente', 'Autorización pendiente',
            "{$actor->nombre_corto} solicita autorización para «{$operacion->etiqueta()}».", route('autorizaciones.show', $solicitud), $solicitud);

        return $solicitud;
    }

    /**
     * Aprueba y APLICA el cambio solicitado en la misma transacción. Se vuelve a validar todo:
     * integridad de la carga, vigencia, permisos actuales del solicitante y que el registro no haya
     * cambiado desde la solicitud. Si algo falla, la solicitud queda pendiente y nada se modifica.
     */
    public function aprobar(SolicitudAutorizacion $s, Usuario $coordinador, string $contrasena, ?string $notas): mixed
    {
        $this->exigirPendiente($s);
        $this->verificarCoordinador($coordinador, $contrasena, $coordinador, permitirPropia: true);
        if (! $s->estaVigente()) {
            $s->update(['estado' => 'expirada']);
            throw ValidationException::withMessages(['autorizacion' => 'La solicitud expiró sin decisión; el solicitante debe enviar una nueva.']);
        }
        if (! hash_equals($s->carga_hash, $this->hash($s->carga))) {
            throw ValidationException::withMessages(['autorizacion' => 'La solicitud fue alterada y no puede aplicarse.']);
        }
        $operacion = $this->operacion($s->operacion);
        $solicitante = $s->solicitante;
        try {
            $operacion->validarCarga($s->carga, $solicitante);
        } catch (HttpException) {
            throw ValidationException::withMessages(['autorizacion' => 'El solicitante ya no tiene permiso para este cambio. Rechaza la solicitud.']);
        }
        if ($this->cambioDesdeSolicitud($s)) {
            throw ValidationException::withMessages(['autorizacion' => 'El registro cambió desde que se envió la solicitud; no se aplicó. Rechaza la solicitud y pide que se envíe una nueva.']);
        }

        return DB::transaction(function () use ($s, $coordinador, $notas, $operacion, $solicitante) {
            $s->update(['estado' => 'aprobada', 'decidida_por' => $coordinador->id, 'decidida_en' => now(), 'notas_decision' => $notas]);
            Auditoria::registrar('aprobar_autorizacion', 'autorizaciones', "Autorización aprobada y aplicada: {$operacion->etiqueta()}", $s, null, null, $notas, $s->id);
            $resultado = $operacion->ejecutar($s->carga, $solicitante, $s);
            $s->update(['estado' => 'usada', 'usada_en' => now()]);
            Notificador::enviar($s->solicitada_por, 'autorizacion.aprobada', 'Solicitud aprobada y aplicada',
                "Tu solicitud «{$operacion->etiqueta()}» fue aprobada por {$coordinador->nombre_corto} y el cambio ya se aplicó.", route('autorizaciones.show', $s), $s);

            return $resultado;
        });
    }

    /** ¿El registro cambió entre la solicitud y ahora? (Las solicitudes sin fotografía no se comparan.) */
    public function cambioDesdeSolicitud(SolicitudAutorizacion $s): bool
    {
        if ($s->valores_actuales === null) {
            return false;
        }
        try {
            $ahora = $this->operacion($s->operacion)->valoresActuales($s->carga);
        } catch (\Throwable) {
            return true;
        }

        return $this->hash($this->comparable($ahora)) !== $this->hash($this->comparable($s->valores_actuales));
    }

    /** Normaliza valores para comparar (jsonb no distingue 5 de "5"). */
    private function comparable(array $valores): array
    {
        return array_map(fn ($v) => is_array($v) ? $this->comparable($v) : ($v === null ? null : (string) $v), $valores);
    }

    public function rechazar(SolicitudAutorizacion $s, Usuario $coordinador, string $motivo): void
    {
        $this->exigirPendiente($s);
        $s->update(['estado' => 'rechazada', 'decidida_por' => $coordinador->id, 'decidida_en' => now(), 'notas_decision' => $motivo]);
        Auditoria::registrar('rechazar_autorizacion', 'autorizaciones', "Autorización rechazada: {$this->operacion($s->operacion)->etiqueta()}", $s, null, null, $motivo, $s->id);
        Notificador::enviar($s->solicitada_por, 'autorizacion.rechazada', 'Autorización rechazada',
            "Tu solicitud «{$this->operacion($s->operacion)->etiqueta()}» fue rechazada: {$motivo}", route('autorizaciones.show', $s), $s);
    }

    /** El solicitante aplica una autorización remota aprobada (un solo uso, sin cambios en la carga). */
    public function ejecutarAprobada(SolicitudAutorizacion $s, Usuario $actor): mixed
    {
        abort_unless($s->solicitada_por === $actor->id, 403, 'Solo quien solicitó la autorización puede aplicarla.');
        if ($s->estado !== 'aprobada') {
            throw ValidationException::withMessages(['autorizacion' => 'La autorización no está aprobada o ya fue utilizada.']);
        }
        if (! $s->estaVigente()) {
            $s->update(['estado' => 'expirada']);
            throw ValidationException::withMessages(['autorizacion' => 'La autorización expiró. Solicita una nueva.']);
        }
        if (! hash_equals($s->carga_hash, $this->hash($s->carga))) {
            throw ValidationException::withMessages(['autorizacion' => 'La autorización fue alterada y no puede aplicarse.']);
        }
        $operacion = $this->operacion($s->operacion);
        $operacion->validarCarga($s->carga, $actor);

        return DB::transaction(function () use ($s, $actor, $operacion) {
            $resultado = $operacion->ejecutar($s->carga, $actor, $s);
            $s->update(['estado' => 'usada', 'usada_en' => now()]);

            return $resultado;
        });
    }

    public function cancelar(SolicitudAutorizacion $s, Usuario $actor): void
    {
        abort_unless($s->solicitada_por === $actor->id, 403);
        if (! in_array($s->estado, ['pendiente', 'aprobada'], true)) {
            throw ValidationException::withMessages(['autorizacion' => 'Esta solicitud ya no puede cancelarse.']);
        }
        $s->update(['estado' => 'cancelada']);
        Auditoria::registrar('cancelar_autorizacion', 'autorizaciones', 'Solicitud de autorización cancelada por el solicitante', $s, null, null, null, $s->id);
    }

    // ------------------------------------------------------------------ Internos

    private function verificarCoordinador(?Usuario $coordinador, string $contrasena, Usuario $actor, bool $permitirPropia = true): void
    {
        $llave = 'autorizacion:'.$actor->id;
        if (RateLimiter::tooManyAttempts($llave, self::INTENTOS_MAXIMOS)) {
            $seg = RateLimiter::availableIn($llave);
            throw ValidationException::withMessages(['autorizacion.contrasena' => "Demasiados intentos fallidos. Espera {$seg} segundos."]);
        }

        $valido = $coordinador
            && $coordinador->estado === 'activa'
            && $coordinador->tienePermiso('autorizaciones.aprobar')
            && $coordinador->contrasena_seguridad
            && Hash::check($contrasena, $coordinador->contrasena_seguridad);

        if (! $valido) {
            RateLimiter::hit($llave, 600);
            Auditoria::registrar('autorizacion_fallida', 'autorizaciones', 'Intento fallido de autorización con contraseña de seguridad', null, null, ['correo' => $coordinador?->correo], null, null, $actor, 'fallo');
            throw ValidationException::withMessages(['autorizacion.contrasena' => 'Las credenciales de autorización del coordinador no son válidas.']);
        }
        RateLimiter::clear($llave);
    }

    private function crear(string $clave, array $carga, string $justificacion, Usuario $actor, string $canal, array $extra): SolicitudAutorizacion
    {
        $operacion = $this->operacion($clave);
        $objetivo = $operacion->objetivo($carga);

        return SolicitudAutorizacion::create(array_merge([
            'uuid' => (string) Str::uuid(),
            'operacion' => $clave,
            'objetivo_tipo' => class_basename($objetivo),
            'objetivo_id' => $objetivo->getKey(),
            'carga' => $carga,
            'carga_hash' => $this->hash($carga),
            'valores_actuales' => $operacion->valoresActuales($carga),
            'justificacion' => $justificacion,
            'canal' => $canal,
            'solicitada_por' => $actor->id,
            'rol_solicitante_id' => $actor->rolActivo()?->id,
        ], $extra));
    }

    private function exigirPendiente(SolicitudAutorizacion $s): void
    {
        if ($s->estado !== 'pendiente') {
            throw ValidationException::withMessages(['autorizacion' => 'La solicitud ya fue resuelta.']);
        }
    }

    /** Hash estable de la carga (las llaves se ordenan porque jsonb reordena los objetos). */
    public function hash(array $carga): string
    {
        $ordenar = function ($v) use (&$ordenar) {
            if (! is_array($v)) {
                return $v;
            }
            if (! array_is_list($v)) {
                ksort($v);
            }

            return array_map($ordenar, $v);
        };

        return hash('sha256', json_encode($ordenar($carga), JSON_UNESCAPED_UNICODE));
    }
}