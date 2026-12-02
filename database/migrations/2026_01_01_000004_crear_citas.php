<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Citas, participantes (responsable / co-terapeuta), asistencia e historial de estados.
 * La restricción de exclusión impide empalmes de horario a nivel de base de datos.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('citas', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paciente_id')->constrained('pacientes');
            $table->unsignedSmallInteger('area_clinica_id')->comment('Módulo de la cita');
            $table->foreign('area_clinica_id')->references('id')->on('areas_clinicas');
            $table->timestampTz('inicia_en');
            $table->timestampTz('termina_en');
            $table->integer('duracion_minutos')->storedAs('(EXTRACT(EPOCH FROM (termina_en - inicia_en)) / 60)::integer');
            $table->string('estado', 12)->default('programada');
            $table->boolean('requiere_coterapeuta')->default(false);
            $table->text('observaciones_administrativas')->nullable();
            $table->foreignId('agendada_por')->constrained('usuarios');
            $table->foreignId('reagendada_de_id')->nullable()->unique()->constrained('citas');
            $table->text('motivo_cancelacion')->nullable();
            $table->foreignId('cancelada_por')->nullable()->constrained('usuarios');
            $table->timestampTz('cancelada_en')->nullable();
            $table->timestampTz('completada_en')->nullable();
            $table->timestampsTz();
            $table->index('inicia_en');
            $table->index(['estado', 'inicia_en']);
            $table->unique(['id', 'paciente_id']);
        });
        DB::statement('ALTER TABLE citas ADD CONSTRAINT citas_horario_valido CHECK (termina_en > inicia_en)');
        DB::statement("ALTER TABLE citas ADD CONSTRAINT citas_estado_valido CHECK (estado IN ('programada','en_curso','completada','inasistencia','cancelada','reagendada'))");
        DB::statement("ALTER TABLE citas ADD CONSTRAINT citas_cancelacion_con_motivo CHECK (estado <> 'cancelada' OR motivo_cancelacion IS NOT NULL)");
        DB::statement("ALTER TABLE citas ADD CONSTRAINT citas_paciente_sin_empalme EXCLUDE USING gist (paciente_id WITH =, tstzrange(inicia_en, termina_en, '[)') WITH &&) WHERE (estado NOT IN ('cancelada','reagendada'))");

        Schema::create('participantes_cita', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cita_id')->constrained('citas')->cascadeOnDelete();
            $table->foreignId('usuario_id')->constrained('usuarios');
            $table->string('papel', 12);
            $table->boolean('activo')->default(true)->comment('Mantenido por trigger');
            $table->timestampsTz();
            $table->unique(['cita_id', 'papel']);
            $table->unique(['cita_id', 'usuario_id']);
        });
        DB::statement('ALTER TABLE participantes_cita ADD COLUMN rango_tiempo tstzrange NOT NULL');
        DB::statement("ALTER TABLE participantes_cita ADD CONSTRAINT participantes_papel_valido CHECK (papel IN ('responsable','co_terapeuta'))");
        DB::statement('ALTER TABLE participantes_cita ADD CONSTRAINT participantes_sin_empalme EXCLUDE USING gist (usuario_id WITH =, rango_tiempo WITH &&) WHERE (activo)');

        // Copia horario y vigencia de la cita al participante.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION completar_participante_cita() RETURNS trigger AS $$
            DECLARE c RECORD;
            BEGIN
                SELECT inicia_en, termina_en, estado INTO c FROM citas WHERE id = NEW.cita_id;
                NEW.rango_tiempo := tstzrange(c.inicia_en, c.termina_en, '[)');
                NEW.activo := c.estado NOT IN ('cancelada', 'reagendada');
                RETURN NEW;
            END $$ LANGUAGE plpgsql;

            CREATE TRIGGER trg_participantes_completar
                BEFORE INSERT OR UPDATE ON participantes_cita
                FOR EACH ROW EXECUTE FUNCTION completar_participante_cita();

            CREATE OR REPLACE FUNCTION sincronizar_participantes_cita() RETURNS trigger AS $$
            BEGIN
                UPDATE participantes_cita SET updated_at = now() WHERE cita_id = NEW.id;
                RETURN NEW;
            END $$ LANGUAGE plpgsql;

            CREATE TRIGGER trg_citas_sincronizar
                AFTER UPDATE OF inicia_en, termina_en, estado ON citas
                FOR EACH ROW EXECUTE FUNCTION sincronizar_participantes_cita();
        SQL);

        Schema::create('asistencias_cita', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cita_id')->unique()->constrained('citas');
            $table->boolean('asistio')->comment('Bandera is_attended del MVP');
            $table->foreignId('registrada_por')->constrained('usuarios');
            $table->timestampTz('registrada_en')->useCurrent();
            $table->text('notas')->nullable();
            $table->timestampsTz();
        });

        Schema::create('historial_estados_cita', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cita_id')->constrained('citas');
            $table->string('estado_anterior', 12)->nullable();
            $table->string('estado_nuevo', 12);
            $table->foreignId('cambiado_por')->constrained('usuarios');
            $table->text('motivo')->nullable();
            $table->timestampTz('cambiado_en')->useCurrent();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('historial_estados_cita');
        Schema::dropIfExists('asistencias_cita');
        DB::unprepared('DROP TRIGGER IF EXISTS trg_citas_sincronizar ON citas; DROP FUNCTION IF EXISTS sincronizar_participantes_cita();');
        Schema::dropIfExists('participantes_cita');
        DB::unprepared('DROP FUNCTION IF EXISTS completar_participante_cita();');
        Schema::dropIfExists('citas');
    }
};