<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Personal: perfiles (antes Terapeuta), contactos de emergencia, solicitudes de registro,
 * expediente documental, cursos, áreas clínicas y configuración.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('areas_clinicas', function (Blueprint $table) {
            $table->smallIncrements('id');
            $table->string('nombre', 80)->unique();
            $table->string('color', 7)->nullable();
            $table->boolean('activa')->default(true);
            $table->timestampsTz();
        });

        Schema::create('perfiles_personal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->unique()->constrained('usuarios')->cascadeOnDelete();
            $table->string('nombre', 80);
            $table->string('apellido_paterno', 80);
            $table->string('apellido_materno', 80)->nullable();
            $table->date('fecha_nacimiento')->nullable();
            $table->string('sexo', 12)->nullable();
            $table->char('curp', 18)->nullable()->unique();
            $table->string('telefono', 20)->nullable();
            $table->text('direccion')->nullable();
            $table->string('foto_ruta')->nullable();
            $table->string('licenciatura', 120)->nullable();
            $table->string('matricula', 40)->nullable();
            $table->smallInteger('semestre')->nullable();
            $table->string('modalidad', 20)->nullable();
            $table->string('tipo_perfil', 20)->nullable();
            $table->text('antecedentes')->nullable();
            $table->timestampsTz();
            $table->comment('Datos personales y profesionales de cualquier colaborador (antes Terapeuta)');
        });
        DB::statement("ALTER TABLE perfiles_personal ADD CONSTRAINT perfiles_sexo_valido CHECK (sexo IS NULL OR sexo IN ('masculino','femenino','otro'))");
        DB::statement("ALTER TABLE perfiles_personal ADD CONSTRAINT perfiles_curp_formato CHECK (curp IS NULL OR curp ~ '^[A-Z][AEIOUX][A-Z]{2}[0-9]{6}[HMX][A-Z]{5}[A-Z0-9][0-9]$')");
        DB::statement('ALTER TABLE perfiles_personal ADD CONSTRAINT perfiles_semestre_valido CHECK (semestre IS NULL OR semestre BETWEEN 1 AND 14)');
        DB::statement("ALTER TABLE perfiles_personal ADD CONSTRAINT perfiles_modalidad_valida CHECK (modalidad IS NULL OR modalidad IN ('matutino','vespertino'))");
        DB::statement("ALTER TABLE perfiles_personal ADD CONSTRAINT perfiles_tipo_valido CHECK (tipo_perfil IS NULL OR tipo_perfil IN ('profesional','practicante'))");
        DB::statement('ALTER TABLE perfiles_personal ADD CONSTRAINT perfiles_nacimiento_pasado CHECK (fecha_nacimiento IS NULL OR fecha_nacimiento < CURRENT_DATE)');

        Schema::create('contactos_emergencia_personal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('perfil_personal_id')->constrained('perfiles_personal')->cascadeOnDelete();
            $table->string('nombre', 80);
            $table->string('apellido_paterno', 80)->nullable();
            $table->string('apellido_materno', 80)->nullable();
            $table->string('telefono', 20);
            $table->string('parentesco', 40);
            $table->timestampsTz();
            $table->comment('Antes Contacto_emergencia (ahora 1:N)');
        });

        Schema::create('perfil_area_clinica', function (Blueprint $table) {
            $table->foreignId('perfil_personal_id')->constrained('perfiles_personal')->cascadeOnDelete();
            $table->unsignedSmallInteger('area_clinica_id');
            $table->foreign('area_clinica_id')->references('id')->on('areas_clinicas');
            $table->primary(['perfil_personal_id', 'area_clinica_id']);
        });

        Schema::create('solicitudes_registro', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->unsignedSmallInteger('rol_solicitado_id');
            $table->foreign('rol_solicitado_id')->references('id')->on('roles');
            $table->string('estado', 12)->default('pendiente');
            $table->timestampTz('enviada_en')->useCurrent();
            $table->foreignId('revisada_por')->nullable()->constrained('usuarios');
            $table->timestampTz('revisada_en')->nullable();
            $table->text('motivo_rechazo')->nullable();
            $table->text('notas_revision')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE solicitudes_registro ADD CONSTRAINT solicitudes_estado_valido CHECK (estado IN ('pendiente','aprobada','rechazada'))");
        DB::statement("ALTER TABLE solicitudes_registro ADD CONSTRAINT solicitudes_rechazo_con_motivo CHECK (estado <> 'rechazada' OR motivo_rechazo IS NOT NULL)");
        DB::statement("CREATE UNIQUE INDEX solicitudes_una_pendiente ON solicitudes_registro (usuario_id) WHERE estado = 'pendiente'");

        Schema::create('documentos_personal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('perfil_personal_id')->constrained('perfiles_personal');
            $table->foreignId('solicitud_registro_id')->nullable()->constrained('solicitudes_registro');
            $table->string('tipo', 30);
            $table->string('ruta')->unique();
            $table->string('nombre_original');
            $table->string('tipo_mime', 60);
            $table->integer('tamano_bytes');
            $table->char('sha256', 64);
            $table->foreignId('subido_por')->constrained('usuarios');
            $table->timestampsTz();
            $table->softDeletesTz();
        });
        DB::statement("ALTER TABLE documentos_personal ADD CONSTRAINT documentos_tipo_valido CHECK (tipo IN ('ine','curp','cv','historial_academico','comprobante_domicilio','constancia_curso'))");
        DB::statement("ALTER TABLE documentos_personal ADD CONSTRAINT documentos_solo_pdf CHECK (tipo_mime = 'application/pdf')");
        DB::statement('ALTER TABLE documentos_personal ADD CONSTRAINT documentos_tamano CHECK (tamano_bytes > 0 AND tamano_bytes <= 5242880)');
        DB::statement("CREATE UNIQUE INDEX documentos_uno_vigente_por_tipo ON documentos_personal (perfil_personal_id, tipo) WHERE tipo <> 'constancia_curso' AND deleted_at IS NULL");

        Schema::create('cursos_personal', function (Blueprint $table) {
            $table->id();
            $table->foreignId('perfil_personal_id')->constrained('perfiles_personal')->cascadeOnDelete();
            $table->string('nombre', 160);
            $table->string('institucion', 160)->nullable();
            $table->date('fecha_conclusion')->nullable();
            $table->foreignId('documento_personal_id')->nullable()->constrained('documentos_personal')->nullOnDelete();
            $table->timestampsTz();
        });

        Schema::create('configuraciones', function (Blueprint $table) {
            $table->string('clave', 80)->primary();
            $table->jsonb('valor');
            $table->string('descripcion')->nullable();
            $table->foreignId('actualizado_por')->nullable()->constrained('usuarios');
            $table->timestampTz('updated_at')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('configuraciones');
        Schema::dropIfExists('cursos_personal');
        Schema::dropIfExists('documentos_personal');
        Schema::dropIfExists('solicitudes_registro');
        Schema::dropIfExists('perfil_area_clinica');
        Schema::dropIfExists('contactos_emergencia_personal');
        Schema::dropIfExists('perfiles_personal');
        Schema::dropIfExists('areas_clinicas');
    }
};
