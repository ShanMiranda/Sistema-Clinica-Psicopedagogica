<?php

namespace App\Console\Commands;

use App\Models\Rol;
use App\Models\Usuario;
use App\Services\Auditoria;
use App\Services\DosFactores;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Recuperación de la cuenta Root, solo desde la consola del servidor (no existe por correo ni por web).
 * Cada acción exige una justificación, queda auditada y cierra las sesiones abiertas de la cuenta.
 *
 *   php artisan clinica:root-recuperar estado
 *   php artisan clinica:root-recuperar contrasena   --justificacion="..."
 *   php artisan clinica:root-recuperar dos-factores --justificacion="..."
 *   php artisan clinica:root-recuperar bloquear     --justificacion="..."
 *   php artisan clinica:root-recuperar desbloquear  --justificacion="..."
 */
class RecuperarRoot extends Command
{
    protected $signature = 'clinica:root-recuperar
                            {accion : estado | contrasena | dos-factores | bloquear | desbloquear}
                            {--justificacion= : Motivo (obligatorio salvo en «estado»)}';

    protected $description = 'Recupera o protege la cuenta técnica Root (contraseña, segundo factor, bloqueo)';

    public function handle(DosFactores $dosFactores): int
    {
        $root = Rol::where('clave', 'root')->first()?->usuarios()->first();
        if (! $root) {
            $this->error('No existe una cuenta Root. Créala con: php artisan clinica:crear-root');

            return self::FAILURE;
        }
        $accion = $this->argument('accion');
        if ($accion === 'estado') {
            $this->table(['Dato', 'Valor'], [
                ['Correo', $root->correo], ['Estado', Usuario::ESTADOS[$root->estado]],
                ['Segundo factor', $root->tieneDosFactores() ? 'Activo desde '.$root->dos_factores_activado_en->format('d/m/Y H:i') : 'NO configurado'],
                ['Códigos de recuperación disponibles', count($root->dos_factores_recuperacion ?? [])],
                ['Último acceso', $root->ultimo_acceso_en?->format('d/m/Y H:i') ?? '—'],
            ]);

            return self::SUCCESS;
        }
        if (! in_array($accion, ['contrasena', 'dos-factores', 'bloquear', 'desbloquear'], true)) {
            $this->error('Acción no válida.');

            return self::INVALID;
        }

        $justificacion = trim((string) ($this->option('justificacion') ?: $this->ask('Justificación (quién la solicita y por qué)')));
        if (mb_strlen($justificacion) < 10) {
            $this->error('La justificación debe tener al menos 10 caracteres.');

            return self::FAILURE;
        }

        return match ($accion) {
            'contrasena' => $this->contrasena($root, $justificacion),
            'dos-factores' => $this->dosFactores($root, $justificacion, $dosFactores),
            'bloquear' => $this->cambiarEstado($root, 'suspendida', $justificacion),
            'desbloquear' => $this->cambiarEstado($root, 'activa', $justificacion),
        };
    }

    private function contrasena(Usuario $root, string $justificacion): int
    {
        $datos = [
            'contrasena' => $this->secret('Nueva contraseña (mínimo 12 caracteres, mayúsculas, minúsculas, números y símbolos)'),
            'contrasena_confirmation' => $this->secret('Confirma la contraseña'),
        ];
        $v = Validator::make($datos, ['contrasena' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()->symbols()]], [], ['contrasena' => 'contraseña']);
        if ($v->fails()) {
            foreach ($v->errors()->all() as $e) {
                $this->error($e);
            }

            return self::FAILURE;
        }
        DB::transaction(function () use ($root, $datos, $justificacion) {
            $root->contrasena = $datos['contrasena'];
            $root->save();
            $this->cerrarSesiones($root);
            Auditoria::registrar('recuperar_root', 'sistema', 'Contraseña de la cuenta Root restablecida desde la consola del servidor', $root, null, ['accion' => 'contrasena'], $justificacion, null, $root);
        });
        $this->info('Contraseña actualizada. Se cerraron las sesiones abiertas de la cuenta Root.');

        return self::SUCCESS;
    }

    private function dosFactores(Usuario $root, string $justificacion, DosFactores $dosFactores): int
    {
        $secreto = $dosFactores->generarSecreto();
        $this->info('Nuevo segundo factor. Agrega la cuenta en la aplicación autenticadora y BORRA la anterior:');
        $this->line('  Clave: <options=bold>'.$dosFactores->claveLegible($secreto).'</>');
        $this->line('  Enlace: '.$dosFactores->enlaceOtpauth($root->correo, $secreto));
        $codigo = (string) $this->ask('Código de 6 dígitos de la aplicación');
        if ($dosFactores->pasoValido($secreto, $codigo) === null) {
            $this->error('El código no es correcto. No se cambió nada.');

            return self::FAILURE;
        }
        $codigos = DB::transaction(function () use ($root, $dosFactores, $secreto, $codigo, $justificacion) {
            $codigos = $dosFactores->activar($root, $secreto, $codigo);
            $this->cerrarSesiones($root);
            Auditoria::registrar('recuperar_root', 'sistema', 'Segundo factor de la cuenta Root reconfigurado desde la consola del servidor', $root, null, ['accion' => 'dos_factores'], $justificacion, null, $root);

            return $codigos;
        });
        $this->warn('Nuevos códigos de recuperación (los anteriores ya no sirven):');
        foreach ($codigos as $c) {
            $this->line('  '.$c);
        }

        return self::SUCCESS;
    }

    private function cambiarEstado(Usuario $root, string $estado, string $justificacion): int
    {
        if ($root->estado === $estado) {
            $this->info('La cuenta ya está '.mb_strtolower(Usuario::ESTADOS[$estado]).'.');

            return self::SUCCESS;
        }
        DB::transaction(function () use ($root, $estado, $justificacion) {
            // Autoriza el cambio para el trigger trg_usuario_root (solo dentro de esta transacción).
            DB::statement("SET LOCAL clinica.root_cli = 'on'");
            $antes = $root->estado;
            $root->forceFill(['estado' => $estado, 'motivo_estado' => $estado === 'suspendida' ? $justificacion : null, 'estado_cambiado_en' => now()])->save();
            $this->cerrarSesiones($root);
            Auditoria::registrar($estado === 'suspendida' ? 'bloquear_root' : 'desbloquear_root', 'sistema',
                'Cuenta Root '.($estado === 'suspendida' ? 'bloqueada' : 'desbloqueada').' desde la consola del servidor', $root, ['estado' => $antes], ['estado' => $estado], $justificacion, null, $root);
        });
        $this->info($estado === 'suspendida' ? 'Cuenta Root bloqueada.' : 'Cuenta Root desbloqueada.');

        return self::SUCCESS;
    }

    private function cerrarSesiones(Usuario $root): void
    {
        DB::table('sessions')->where('user_id', $root->id)->delete();
    }
}