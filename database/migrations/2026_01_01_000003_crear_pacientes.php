<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Pacientes, tutores (N:M), asignación Terapeuta_Paciente y cuestionario inicial configurable.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('pacientes', function (Blueprint $table) {
            $table->id();
            $table->string('folio', 20)->unique();
            $table->string('nombre', 80);
            $table->string('apellido_paterno', 80);
            $table->string('apellido_materno', 80)->nullable();
            $table->date('fecha_nacimiento');
            $table->string('sexo', 12)->nullable();
            $table->char('curp', 18)->nullable();
            $table->string('escuela', 160)->nullable();
            $table->string('nivel_escolar', 40)->nullable();
            $table->string('grado_escolar', 40)->nullable();
            $table->text('motivo_consulta')->nullable()->comment('Dato administrativo de recepción');
            $table->text('datos_generales')->nullable()->comment('Datos generales relevantes, no clínicos');
            $table->unsignedSmallInteger('area_clinica_id')->nullable();
            $table->foreign('area_clinica_id')->references('id')->on('areas_clinicas');
            $table->string('estado_expediente', 12)->default('activo');
            $table->text('motivo_estado')->nullable();
            $table->boolean('cuestionario_completado')->default(false)->comment('Bandera is_form_completed del MVP');
            $table->foreignId('registrado_por')->constrained('usuarios');
            $table->timestampsTz();
            $table->softDeletesTz();
        });
        DB::statement("ALTER TABLE pacientes ADD CONSTRAINT pacientes_sexo_valido CHECK (sexo IS NULL OR sexo IN ('masculino','femenino','otro'))");
        DB::statement("ALTER TABLE pacientes ADD CONSTRAINT pacientes_estado_valido CHECK (estado_expediente IN ('activo','suspendido','baja'))");
        DB::statement('ALTER TABLE pacientes ADD CONSTRAINT pacientes_nacimiento_valido CHECK (fecha_nacimiento <= CURRENT_DATE)');
        DB::statement("ALTER TABLE pacientes ADD CONSTRAINT pacientes_curp_formato CHECK (curp IS NULL OR curp ~ '^[A-Z][AEIOUX][A-Z]{2}[0-9]{6}[HMX][A-Z]{5}[A-Z0-9][0-9]$')");
        DB::statement('CREATE UNIQUE INDEX pacientes_curp_unica ON pacientes (curp) WHERE curp IS NOT NULL');
        DB::statement('CREATE INDEX pacientes_identidad ON pacientes (lower(apellido_paterno), lower(nombre), fecha_nacimiento)');
        DB::statement("CREATE INDEX pacientes_nombre_trgm ON pacientes USING gin ((lower(nombre || ' ' || apellido_paterno || ' ' || coalesce(apellido_materno, ''))) gin_trgm_ops)");

        Schema::create('tutores', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 80);
            $table->string('apellido_paterno', 80);
            $table->string('apellido_materno', 80)->nullable();
            $table->string('telefono_celular', 20);
            $table->string('telefono_casa', 20)->nullable();
            $table->string('correo', 160)->nullable()->index();
            $table->text('direccion')->nullable();
            $table->text('contacto_adicional')->nullable();
            $table->timestampsTz();
            $table->softDeletesTz();
        });

        Schema::create('paciente_tutor', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paciente_id')->constrained('pacientes');
            $table->foreignId('tutor_id')->constrained('tutores');
            $table->string('parentesco', 40);
            $table->boolean('es_principal')->default(false);
            $table->boolean('es_contacto_emergencia')->default(true);
            $table->timestampsTz();
            $table->unique(['paciente_id', 'tutor_id']);
        });
        DB::statement('CREATE UNIQUE INDEX paciente_tutor_un_principal ON paciente_tutor (paciente_id) WHERE es_principal');

        Schema::create('terapeuta_paciente', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paciente_id')->constrained('pacientes');
            $table->foreignId('usuario_id')->constrained('usuarios');
            $table->string('origen', 12);
            $table->string('estado', 12)->default('activa');
            $table->foreignId('asignado_por')->nullable()->constrained('usuarios');
            $table->timestampTz('asignado_en')->useCurrent();
            $table->timestampTz('finalizado_en')->nullable();
            $table->timestampsTz();
            $table->comment('Asignación de pacientes a especialistas (antes Terapeuta_Paciente)');
        });
        DB::statement("ALTER TABLE terapeuta_paciente ADD CONSTRAINT asignacion_origen_valido CHECK (origen IN ('cita','registro','manual'))");
        DB::statement("ALTER TABLE terapeuta_paciente ADD CONSTRAINT asignacion_estado_valido CHECK (estado IN ('activa','finalizada'))");
        DB::statement("CREATE UNIQUE INDEX asignacion_activa_unica ON terapeuta_paciente (paciente_id, usuario_id) WHERE estado = 'activa'");

        Schema::create('plantillas_cuestionario', function (Blueprint $table) {
            $table->id();
            $table->string('nombre', 160);
            $table->integer('version')->default(1);
            $table->text('descripcion')->nullable();
            $table->boolean('activa')->default(false);
            $table->foreignId('creada_por')->nullable()->constrained('usuarios');
            $table->timestampsTz();
            $table->unique(['nombre', 'version']);
        });
        DB::statement('CREATE UNIQUE INDEX plantillas_una_activa ON plantillas_cuestionario (nombre) WHERE activa');

        Schema::create('preguntas_cuestionario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('plantilla_id')->constrained('plantillas_cuestionario')->cascadeOnDelete();
            $table->string('seccion', 120)->nullable();
            $table->integer('posicion');
            $table->text('enunciado');
            $table->text('ayuda')->nullable();
            $table->string('tipo_respuesta', 20);
            $table->jsonb('opciones')->nullable();
            $table->boolean('obligatoria')->default(false);
            $table->timestampsTz();
            $table->unique(['plantilla_id', 'posicion']);
        });
        DB::statement("ALTER TABLE preguntas_cuestionario ADD CONSTRAINT preguntas_tipo_valido CHECK (tipo_respuesta IN ('texto_corto','texto_largo','opcion_unica','opcion_multiple','si_no','numero','fecha'))");

        Schema::create('cuestionarios_iniciales', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paciente_id')->constrained('pacientes');
            $table->foreignId('plantilla_id')->constrained('plantillas_cuestionario');
            $table->date('aplicado_en');
            $table->string('informante', 160)->nullable();
            $table->string('estado', 12)->default('borrador');
            $table->foreignId('registrado_por')->constrained('usuarios');
            $table->timestampTz('completado_en')->nullable();
            $table->timestampsTz();
        });
        DB::statement("ALTER TABLE cuestionarios_iniciales ADD CONSTRAINT cuestionarios_estado_valido CHECK (estado IN ('borrador','completado'))");

        Schema::create('respuestas_cuestionario', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cuestionario_inicial_id')->constrained('cuestionarios_iniciales')->cascadeOnDelete();
            $table->foreignId('pregunta_id')->constrained('preguntas_cuestionario');
            $table->jsonb('respuesta')->nullable();
            $table->timestampsTz();
            $table->unique(['cuestionario_inicial_id', 'pregunta_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('respuestas_cuestionario');
        Schema::dropIfExists('cuestionarios_iniciales');
        Schema::dropIfExists('preguntas_cuestionario');
        Schema::dropIfExists('plantillas_cuestionario');
        Schema::dropIfExists('terapeuta_paciente');
        Schema::dropIfExists('paciente_tutor');
        Schema::dropIfExists('tutores');
        Schema::dropIfExists('pacientes');
    }
};