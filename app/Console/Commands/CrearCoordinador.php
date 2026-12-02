<?php

namespace App\Console\Commands;

use App\Models\Rol;
use App\Models\Usuario;
use App\Services\Auditoria;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rules\Password;

/**
 * Crea la cuenta inicial del Coordinador con credenciales propias (no existen credenciales por defecto).
 */
class CrearCoordinador extends Command
{
    protected $signature = 'clinica:crear-coordinador
                            {--correo= : Correo de acceso}
                            {--nombre= : Nombre(s)}
                            {--paterno= : Apellido paterno}
                            {--materno= : Apellido materno}
                            {--terapeuta : Asignar además el rol de Terapeuta}';

    protected $description = 'Crea la cuenta del coordinador con contraseña de acceso y contraseña de seguridad propias';

    public function handle(): int
    {
        if (Rol::where('clave', 'coordinador')->doesntExist()) {
            $this->error('Primero ejecuta: php artisan migrate --seed');

            return self::FAILURE;
        }

        $datos = [
            'correo' => $this->option('correo') ?: $this->ask('Correo electrónico del coordinador'),
            'nombre' => $this->option('nombre') ?: $this->ask('Nombre(s)'),
            'apellido_paterno' => $this->option('paterno') ?: $this->ask('Apellido paterno'),
            'apellido_materno' => $this->option('materno') ?? $this->ask('Apellido materno (opcional)', ''),
            'contrasena' => $this->secret('Contraseña de acceso (mínimo 10 caracteres, letras y números)'),
            'contrasena_confirmation' => $this->secret('Confirma la contraseña de acceso'),
            'seguridad' => $this->secret('Contraseña de SEGURIDAD para autorizar operaciones críticas (distinta a la de acceso)'),
            'seguridad_confirmation' => $this->secret('Confirma la contraseña de seguridad'),
        ];

        $v = Validator::make($datos, [
            'correo' => ['required', 'email', 'unique:usuarios,correo'],
            'nombre' => ['required', 'string', 'max:80'],
            'apellido_paterno' => ['required', 'string', 'max:80'],
            'contrasena' => ['required', 'confirmed', Password::min(10)->letters()->numbers()],
            'seguridad' => ['required', 'confirmed', Password::min(10)->letters()->numbers(), 'different:contrasena'],
        ], [], ['contrasena' => 'contraseña de acceso', 'seguridad' => 'contraseña de seguridad']);

        if ($v->fails()) {
            foreach ($v->errors()->all() as $e) {
                $this->error($e);
            }

            return self::FAILURE;
        }

        $usuario = DB::transaction(function () use ($datos) {
            $u = new Usuario(['correo' => $datos['correo']]);
            $u->contrasena = $datos['contrasena'];
            $u->contrasena_seguridad = $datos['seguridad'];
            $u->contrasena_seguridad_definida_en = now();
            $u->estado = 'activa';
            $u->save();
            $u->perfil()->create([
                'nombre' => $datos['nombre'], 'apellido_paterno' => $datos['apellido_paterno'],
                'apellido_materno' => $datos['apellido_materno'] ?: null, 'tipo_perfil' => 'profesional',
            ]);
            $roles = Rol::whereIn('clave', array_filter(['coordinador', $this->option('terapeuta') ? 'terapeuta' : null]))->pluck('id');
            $u->roles()->syncWithPivotValues($roles, ['asignado_en' => now()]);
            Auditoria::registrar('alta_consola', 'personal', 'Coordinador creado desde la consola', $u, null, ['correo' => $u->correo], null, null, $u);

            return $u;
        });

        $this->info("Coordinador creado: {$usuario->correo}. Ya puedes iniciar sesión.");

        return self::SUCCESS;
    }
}