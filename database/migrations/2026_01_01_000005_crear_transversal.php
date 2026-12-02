<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Autorizaciones críticas, notificaciones y auditoría (antes Auditoria_movimientos).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('solicitudes_autorizacion', function (Blueprint $table) {
            $table->id();
            $table->uuid('uuid')->unique();
            $table->string('operacion', 60);
            $table->string('objetivo_tipo', 80);
            $table->unsignedBigInteger('objetivo_id');
            $table->jsonb('carga');
            $table->char('carga_hash', 64);
            $table->text('justificacion');
            $table->string('canal', 12);
            $table->string('estado', 12)->default('pendiente');
            $table->foreignId('solicitada_por')->constrained('usuarios');
            $table->unsignedSmallInteger('rol_solicitante_id')->nullable();
            $table->foreign('rol_solicitante_id')->references('id')->on('roles');
            $table->foreignId('decidida_por')->nullable()->constrained('usuarios');
            $table->timestampTz('decidida_en')->nullable();
            $table->text('notas_decision')->nullable();
            $table->timestampTz('expira_en');
            $table->timestampTz('usada_en')->nullable();
            $table->smallInteger('intentos_fallidos')->default(0);
            $table->timestampsTz();
            $table->index(['estado', 'created_at']);
            $table->index(['objetivo_tipo', 'objetivo_id']);
        });
        DB::statement("ALTER TABLE solicitudes_autorizacion ADD CONSTRAINT autorizacion_canal_valido CHECK (canal IN ('presencial','remota'))");
        DB::statement("ALTER TABLE solicitudes_autorizacion ADD CONSTRAINT autorizacion_estado_valido CHECK (estado IN ('pendiente','aprobada','rechazada','usada','expirada','cancelada'))");

        Schema::create('notificaciones', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->constrained('usuarios')->cascadeOnDelete();
            $table->string('tipo', 60);
            $table->string('titulo', 160);
            $table->text('mensaje');
            $table->string('enlace')->nullable();
            $table->string('relacionado_tipo', 80)->nullable();
            $table->unsignedBigInteger('relacionado_id')->nullable();
            $table->timestampTz('leida_en')->nullable();
            $table->timestampTz('created_at')->useCurrent();
        });
        DB::statement('CREATE INDEX notificaciones_bandeja ON notificaciones (usuario_id, leida_en, created_at DESC)');

        Schema::create('auditoria_movimientos', function (Blueprint $table) {
            $table->id();
            $table->foreignId('usuario_id')->nullable()->constrained('usuarios');
            $table->unsignedSmallInteger('rol_id')->nullable()->comment('Rol utilizado (contexto activo)');
            $table->foreign('rol_id')->references('id')->on('roles');
            $table->string('accion', 40);
            $table->string('modulo', 40);
            $table->string('auditable_tipo', 80)->nullable();
            $table->unsignedBigInteger('auditable_id')->nullable();
            $table->text('descripcion');
            $table->jsonb('valores_anteriores')->nullable();
            $table->jsonb('valores_nuevos')->nullable();
            $table->text('justificacion')->nullable();
            $table->foreignId('solicitud_autorizacion_id')->nullable()->constrained('solicitudes_autorizacion');
            $table->ipAddress('ip')->nullable();
            $table->string('agente_usuario')->nullable();
            $table->timestampTz('created_at')->useCurrent();
            $table->index(['auditable_tipo', 'auditable_id']);
            $table->index(['usuario_id', 'created_at']);
            $table->index(['modulo', 'created_at']);
            $table->index('created_at');
        });

        // Registros inmutables: la auditoría (y otros históricos) solo admite inserciones.
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION impedir_modificacion_historico() RETURNS trigger AS $$
            BEGIN
                RAISE EXCEPTION 'La tabla % es de solo inserción: no se permite %', TG_TABLE_NAME, TG_OP
                    USING ERRCODE = 'insufficient_privilege';
            END $$ LANGUAGE plpgsql;

            CREATE TRIGGER trg_auditoria_inmutable BEFORE UPDATE OR DELETE ON auditoria_movimientos
                FOR EACH ROW EXECUTE FUNCTION impedir_modificacion_historico();
            CREATE TRIGGER trg_historial_citas_inmutable BEFORE UPDATE OR DELETE ON historial_estados_cita
                FOR EACH ROW EXECUTE FUNCTION impedir_modificacion_historico();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER IF EXISTS trg_historial_citas_inmutable ON historial_estados_cita;');
        Schema::dropIfExists('auditoria_movimientos');
        Schema::dropIfExists('notificaciones');
        Schema::dropIfExists('solicitudes_autorizacion');
        DB::unprepared('DROP FUNCTION IF EXISTS impedir_modificacion_historico() CASCADE;');
    }
};