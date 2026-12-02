<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Acceso y control de roles (RBAC).
 * Conserva del diagrama original: Usuario, Roles, Permisos, Rol_Usuario y Rol_Permiso.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Extensiones "trusted": el dueño de la base de datos puede crearlas.
        DB::statement('CREATE EXTENSION IF NOT EXISTS citext');
        DB::statement('CREATE EXTENSION IF NOT EXISTS btree_gist');
        DB::statement('CREATE EXTENSION IF NOT EXISTS pg_trgm');

        Schema::create('usuarios', function (Blueprint $table) {
            $table->id();
            $table->string('correo', 160);
            $table->string('contrasena');
            $table->string('contrasena_seguridad')->nullable()->comment('Hash de la contraseña de seguridad (solo coordinadores)');
            $table->timestampTz('contrasena_seguridad_definida_en')->nullable();
            $table->string('estado', 20)->default('pendiente');
            $table->text('motivo_estado')->nullable();
            $table->foreignId('estado_cambiado_por')->nullable()->constrained('usuarios');
            $table->timestampTz('estado_cambiado_en')->nullable();
            $table->boolean('debe_cambiar_contrasena')->default(false);
            $table->string('color_tema', 20)->nullable();
            $table->timestampTz('ultimo_acceso_en')->nullable();
            $table->rememberToken();
            $table->timestampsTz();
            $table->comment('Credenciales y estado de la cuenta (antes Usuario)');
        });
        DB::statement('ALTER TABLE usuarios ALTER COLUMN correo TYPE citext');
        DB::statement('ALTER TABLE usuarios ADD CONSTRAINT usuarios_correo_unico UNIQUE (correo)');
        DB::statement("ALTER TABLE usuarios ADD CONSTRAINT usuarios_estado_valido CHECK (estado IN ('pendiente','activa','rechazada','suspendida'))");

        Schema::create('roles', function (Blueprint $table) {
            $table->smallIncrements('id');
            $table->string('clave', 40)->unique();
            $table->string('nombre', 80);
            $table->text('descripcion')->nullable();
            $table->boolean('es_clinico')->default(false);
            $table->boolean('es_sistema')->default(true);
            $table->smallInteger('prioridad')->default(100)->comment('Orden para elegir el contexto por defecto');
            $table->timestampsTz();
        });

        Schema::create('permisos', function (Blueprint $table) {
            $table->smallIncrements('id');
            $table->string('clave', 80)->unique();
            $table->string('nombre', 120);
            $table->string('modulo', 40)->index();
            $table->text('descripcion')->nullable();
            $table->timestampsTz();
        });

        Schema::create('rol_usuario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->unsignedSmallInteger('rol_id');
            $table->foreign('rol_id')->references('id')->on('roles');
            $table->foreignId('asignado_por')->nullable()->constrained('usuarios');
            $table->timestampTz('asignado_en')->useCurrent();
            $table->unique(['usuario_id', 'rol_id']);
        });

        Schema::create('rol_permiso', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('rol_id');
            $table->unsignedSmallInteger('permiso_id');
            $table->foreign('rol_id')->references('id')->on('roles')->cascadeOnDelete();
            $table->foreign('permiso_id')->references('id')->on('permisos')->cascadeOnDelete();
            $table->unique(['rol_id', 'permiso_id']);
        });

        // Tabla estándar de Laravel para sesiones en base de datos.
        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('rol_permiso');
        Schema::dropIfExists('rol_usuario');
        Schema::dropIfExists('permisos');
        Schema::dropIfExists('roles');
        Schema::dropIfExists('usuarios');
    }
};