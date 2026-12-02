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
 * Procedimiento inicial y ÚNICO para crear la cuenta técnica Root.
 *  - Se ejecuta en el servidor; las credenciales se escriben de forma interactiva (nunca en archivos,
 *    seeders ni en el historial de la terminal) y no existen credenciales predeterminadas.
 *  - Se niega si ya existe una cuenta Root (la base de datos también lo impide).
 *  - Configura el segundo factor obligatorio y muestra una sola vez los códigos de recuperación.
 */
class CrearRoot extends Command
{
    protected $signature = 'clinica:crear-root {--correo= : Correo de acceso de la cuenta técnica}';

    protected $description = 'Crea la cuenta técnica única Root (contraseña y segundo factor obligatorios)';

    public function handle(DosFactores $dosFactores): int
    {
        $rol = Rol::where('clave', 'root')->first();
        if (! $rol) {
            $this->error('Falta el rol Root. Ejecuta primero: php artisan db:seed --class=RolesPermisosSeeder');

            return self::FAILURE;
        }
        if ($rol->usuarios()->exists()) {
            $this->error('Ya existe una cuenta Root. Para recuperar el acceso usa: php artisan clinica:root-recuperar');

            return self::FAILURE;
        }

        $this->warn('La cuenta Root es técnica: no atiende pacientes y no ve información clínica.');
        $datos = [
            'correo' => $this->option('correo') ?: $this->ask('Correo de acceso de la cuenta técnica'),
            'contrasena' => $this->secret('Contraseña (mínimo 12 caracteres, mayúsculas, minúsculas, números y símbolos)'),
            'contrasena_confirmation' => $this->secret('Confirma la contraseña'),
        ];
        $v = Validator::make($datos, [
            'correo' => ['required', 'email', 'unique:usuarios,correo'],
            'contrasena' => ['required', 'confirmed', Password::min(12)->letters()->mixedCase()->numbers()->symbols()],
        ], [], ['contrasena' => 'contraseña']);
        if ($v->fails()) {
            foreach ($v->errors()->all() as $e) {
                $this->error($e);
            }

            return self::FAILURE;
        }

        $secreto = $dosFactores->generarSecreto();
        $this->newLine();
        $this->info('Segundo factor: agrega la cuenta en tu aplicación autenticadora (Google/Microsoft Authenticator, Aegis, 2FAS…).');
        $this->line('  Clave (escríbela a mano): <options=bold>'.$dosFactores->claveLegible($secreto).'</>');
        $this->line('  Tipo: basada en tiempo · 6 dígitos · 30 segundos');
        $this->line('  Enlace (opcional): '.$dosFactores->enlaceOtpauth($datos['correo'], $secreto));
        $this->newLine();

        for ($intento = 1; $intento <= 3; $intento++) {
            $codigo = (string) $this->ask('Escribe el código de 6 dígitos que muestra la aplicación');
            if ($dosFactores->pasoValido($secreto, $codigo) !== null) {
                break;
            }
            $this->error('El código no es correcto.');
            if ($intento === 3) {
                $this->error('No se creó la cuenta. Verifica la hora del servidor y del teléfono e inténtalo de nuevo.');

                return self::FAILURE;
            }
        }

        [$usuario, $codigos] = DB::transaction(function () use ($datos, $rol, $dosFactores, $secreto, $codigo) {
            $u = new Usuario(['correo' => $datos['correo']]);
            $u->contrasena = $datos['contrasena'];
            $u->estado = 'activa';
            $u->save();
            $u->roles()->attach($rol->id, ['asignado_en' => now()]);
            $codigos = $dosFactores->activar($u, $secreto, $codigo);
            Auditoria::registrar('crear_root', 'sistema', 'Cuenta técnica Root creada desde la consola del servidor', $u, null, ['correo' => $u->correo], null, null, $u);

            return [$u, $codigos];
        });

        $this->newLine();
        $this->info("Cuenta Root creada: {$usuario->correo}");
        $this->warn('Códigos de recuperación (cada uno sirve una sola vez). Guárdalos fuera del servidor; no se volverán a mostrar:');
        foreach ($codigos as $c) {
            $this->line('  '.$c);
        }
        $this->line('Inicia sesión en /login: la consola técnica está en /sistema.');

        return self::SUCCESS;
    }
}