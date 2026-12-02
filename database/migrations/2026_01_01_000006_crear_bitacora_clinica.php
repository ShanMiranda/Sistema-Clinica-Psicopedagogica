<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Bitácora clínica: fusiona Registros_Historial + Reporte_Bitácora del diagrama original.
 * El historial de seguimiento es la consulta cronológica de esta tabla.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('bitacoras_clinicas', function (Blueprint $table) {
            $table->id();
            $table->unsignedBigInteger('cita_id')->unique();
            $table->unsignedBigInteger('paciente_id');
            $table->foreign(['cita_id', 'paciente_id'])->references(['id', 'paciente_id'])->on('citas');
            $table->foreign('paciente_id')->references('id')->on('pacientes');
            $table->foreignId('autor_id')->constrained('usuarios');
            $table->text('objetivo')->nullable();
            $table->text('descripcion_actividad')->nullable();
            $table->text('observaciones')->nullable();
            $table->time('hora_inicio')->nullable();
            $table->time('hora_termino')->nullable();
            $table->string('estado', 12)->default('borrador');
            $table->integer('version')->default(1);
            $table->timestampTz('registrada_en')->nullable();
            $table->timestampsTz();
            $table->index(['paciente_id', 'registrada_en']);
        });
        DB::statement("ALTER TABLE bitacoras_clinicas ADD CONSTRAINT bitacora_estado_valido CHECK (estado IN ('borrador','registrada'))");
        DB::statement('ALTER TABLE bitacoras_clinicas ADD CONSTRAINT bitacora_horas_validas CHECK (hora_inicio IS NULL OR hora_termino IS NULL OR hora_termino > hora_inicio)');
        DB::statement("ALTER TABLE bitacoras_clinicas ADD CONSTRAINT bitacora_registrada_completa CHECK (estado = 'borrador' OR (objetivo IS NOT NULL AND descripcion_actividad IS NOT NULL AND observaciones IS NOT NULL AND hora_inicio IS NOT NULL AND hora_termino IS NOT NULL))");

        Schema::create('versiones_bitacora', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bitacora_clinica_id')->constrained('bitacoras_clinicas');
            $table->integer('version');
            $table->text('objetivo');
            $table->text('descripcion_actividad');
            $table->text('observaciones');
            $table->time('hora_inicio');
            $table->time('hora_termino');
            $table->foreignId('editada_por')->constrained('usuarios');
            $table->text('justificacion');
            $table->foreignId('solicitud_autorizacion_id')->nullable()->constrained('solicitudes_autorizacion');
            $table->timestampTz('created_at')->useCurrent();
            $table->unique(['bitacora_clinica_id', 'version']);
        });

        Schema::create('evidencias_bitacora', function (Blueprint $table) {
            $table->id();
            $table->foreignId('bitacora_clinica_id')->constrained('bitacoras_clinicas');
            $table->string('ruta')->unique();
            $table->string('nombre_original');
            $table->string('tipo_mime', 20);
            $table->integer('tamano_bytes');
            $table->char('sha256', 64);
            $table->foreignId('subida_por')->constrained('usuarios');
            $table->foreignId('eliminada_por')->nullable()->constrained('usuarios');
            $table->timestampsTz();
            $table->softDeletesTz();
        });
        DB::statement("ALTER TABLE evidencias_bitacora ADD CONSTRAINT evidencias_tipo_imagen CHECK (tipo_mime IN ('image/jpeg','image/png'))");
        DB::statement('ALTER TABLE evidencias_bitacora ADD CONSTRAINT evidencias_tamano CHECK (tamano_bytes > 0 AND tamano_bytes <= 5242880)');

        Schema::create('observaciones_sesion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('cita_id')->constrained('citas');
            $table->foreignId('autor_id')->constrained('usuarios');
            $table->text('contenido');
            $table->timestampsTz();
            $table->comment('Aportaciones del co-terapeuta (no modifican la bitácora del responsable)');
        });

        DB::unprepared(<<<'SQL'
            CREATE TRIGGER trg_versiones_bitacora_inmutable BEFORE UPDATE OR DELETE ON versiones_bitacora
                FOR EACH ROW EXECUTE FUNCTION impedir_modificacion_historico();

            -- Una cita solo puede quedar "completada" con asistencia confirmada y bitácora registrada.
            CREATE OR REPLACE FUNCTION validar_cita_completada() RETURNS trigger AS $$
            BEGIN
                IF NEW.estado = 'completada' AND (TG_OP = 'INSERT' OR OLD.estado IS DISTINCT FROM 'completada') THEN
                    IF NOT EXISTS (SELECT 1 FROM asistencias_cita WHERE cita_id = NEW.id AND asistio) THEN
                        RAISE EXCEPTION 'La cita % no tiene asistencia confirmada', NEW.id USING ERRCODE = 'check_violation';
                    END IF;
                    IF NOT EXISTS (SELECT 1 FROM bitacoras_clinicas WHERE cita_id = NEW.id AND estado = 'registrada') THEN
                        RAISE EXCEPTION 'La cita % no tiene bitácora registrada', NEW.id USING ERRCODE = 'check_violation';
                    END IF;
                END IF;
                RETURN NEW;
            END $$ LANGUAGE plpgsql;

            CREATE TRIGGER trg_citas_validar_completada BEFORE INSERT OR UPDATE OF estado ON citas
                FOR EACH ROW EXECUTE FUNCTION validar_cita_completada();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_citas_validar_completada ON citas; DROP FUNCTION IF EXISTS validar_cita_completada();');
        Schema::dropIfExists('observaciones_sesion');
        Schema::dropIfExists('evidencias_bitacora');
        Schema::dropIfExists('versiones_bitacora');
        Schema::dropIfExists('bitacoras_clinicas');
    }
};