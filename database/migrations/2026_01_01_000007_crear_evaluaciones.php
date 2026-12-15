<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('catalogo_pruebas', function (Blueprint $table) {
            $table->id();
            $table->string('codigo', 40);
            $table->integer('version')->default(1);
            $table->string('nombre', 160);
            $table->text('descripcion')->nullable();
            $table->text('instrucciones')->nullable();
            $table->unsignedSmallInteger('area_clinica_id')->nullable()->comment('Antes area_evaluacion');
            $table->foreign('area_clinica_id')->references('id')->on('areas_clinicas');
            $table->integer('edad_minima_meses')->nullable();
            $table->integer('edad_maxima_meses')->nullable();
            $table->boolean('activa')->default(false);
            $table->timestampsTz();
            $table->unique(['codigo', 'version']);
        });
        DB::statement('ALTER TABLE catalogo_pruebas ADD CONSTRAINT pruebas_rango_edad CHECK (edad_minima_meses IS NULL OR edad_maxima_meses IS NULL OR edad_minima_meses <= edad_maxima_meses)');

        Schema::create('secciones_prueba', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prueba_id')->constrained('catalogo_pruebas')->cascadeOnDelete();
            $table->integer('posicion');
            $table->string('titulo', 160);
            $table->text('instrucciones')->nullable();
            $table->timestampsTz();
            $table->unique(['prueba_id', 'posicion']);
        });

        Schema::create('preguntas_prueba', function (Blueprint $table) {
            $table->id();
            $table->foreignId('prueba_id')->constrained('catalogo_pruebas')->cascadeOnDelete();
            $table->foreignId('seccion_prueba_id')->nullable()->constrained('secciones_prueba')->nullOnDelete();
            $table->integer('posicion');
            $table->text('enunciado');
            $table->string('tipo_respuesta', 20);
            $table->jsonb('opciones')->nullable();
            $table->jsonb('criterios_calificacion')->nullable()->comment('Solo se carga con criterios proporcionados por la clínica');
            $table->boolean('obligatoria')->default(false);
            $table->timestampsTz();
            $table->unique(['prueba_id', 'posicion']);
        });
        DB::statement("ALTER TABLE preguntas_prueba ADD CONSTRAINT preguntas_prueba_tipo_valido CHECK (tipo_respuesta IN ('texto_corto','texto_largo','opcion_unica','opcion_multiple','si_no','numero','fecha'))");

        Schema::create('evaluaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paciente_id')->constrained('pacientes');
            $table->foreignId('prueba_id')->constrained('catalogo_pruebas');
            $table->foreignId('aplicada_por')->constrained('usuarios');
            $table->foreignId('cita_id')->nullable()->constrained('citas');
            $table->string('estado', 12)->default('pendiente');
            $table->timestampTz('iniciada_en')->nullable();
            $table->timestampTz('finalizada_en')->nullable();
            $table->text('notas_profesionales')->nullable();
            $table->timestampsTz();
            $table->index(['paciente_id', 'created_at']);
        });
        DB::statement("ALTER TABLE evaluaciones ADD CONSTRAINT evaluaciones_estado_valido CHECK (estado IN ('pendiente','en_proceso','finalizada'))");

        Schema::create('respuestas_prueba', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluacion_id')->constrained('evaluaciones')->cascadeOnDelete();
            $table->foreignId('pregunta_prueba_id')->constrained('preguntas_prueba');
            $table->jsonb('respuesta')->nullable();
            $table->timestampsTz();
            $table->unique(['evaluacion_id', 'pregunta_prueba_id']);
        });

        Schema::create('resultados_pruebas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('evaluacion_id')->constrained('evaluaciones');
            $table->string('clave_resultado', 80)->comment('Escala o subescala definida por la prueba');
            $table->decimal('puntaje', 10, 2)->nullable();
            $table->text('interpretacion')->nullable();
            $table->jsonb('detalles')->nullable();
            $table->timestampsTz();
            $table->unique(['evaluacion_id', 'clave_resultado']);
        });

        Schema::create('diagnosticos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paciente_id')->constrained('pacientes');
            $table->foreignId('usuario_id')->constrained('usuarios');
            $table->date('fecha_diagnostico');
            $table->text('conclusion_diagnostica');
            $table->string('area_canalizacion', 160)->nullable();
            $table->text('observaciones')->nullable();
            $table->timestampsTz();
        });

        Schema::create('diagnostico_evaluacion', function (Blueprint $table) {
            $table->foreignId('diagnostico_id')->constrained('diagnosticos')->cascadeOnDelete();
            $table->foreignId('evaluacion_id')->constrained('evaluaciones');
            $table->primary(['diagnostico_id', 'evaluacion_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('diagnostico_evaluacion');
        Schema::dropIfExists('diagnosticos');
        Schema::dropIfExists('resultados_pruebas');
        Schema::dropIfExists('respuestas_prueba');
        Schema::dropIfExists('evaluaciones');
        Schema::dropIfExists('preguntas_prueba');
        Schema::dropIfExists('secciones_prueba');
        Schema::dropIfExists('catalogo_pruebas');
    }
};