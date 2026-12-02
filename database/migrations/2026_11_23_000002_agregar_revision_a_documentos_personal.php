<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisión de documentos del personal: el colaborador puede cargar sus documentos pendientes
 * desde «Mi perfil» y quedan «en revisión» hasta que el coordinador los aprueba o rechaza.
 
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('documentos_personal', function (Blueprint $table) {
            $table->string('estado_revision', 12)->default('aprobado')->comment('en_revision | aprobado | rechazado');
            $table->foreignId('revisado_por')->nullable()->constrained('usuarios');
            $table->timestampTz('revisado_en')->nullable();
            $table->text('motivo_rechazo')->nullable()->comment('Obligatorio si el documento se rechaza');
        });
        DB::statement("ALTER TABLE documentos_personal ADD CONSTRAINT documentos_estado_revision_valido CHECK (estado_revision IN ('en_revision','aprobado','rechazado'))");
        DB::statement("ALTER TABLE documentos_personal ADD CONSTRAINT documentos_rechazo_con_motivo CHECK (estado_revision <> 'rechazado' OR motivo_rechazo IS NOT NULL)");
        DB::statement('CREATE INDEX documentos_por_revisar ON documentos_personal (perfil_personal_id) WHERE estado_revision = \'en_revision\' AND deleted_at IS NULL');

        // Antes: un solo documento vigente por tipo. Ahora un documento enviado para revisión convive con el vigente
        // hasta que se aprueba; por eso la unicidad se aplica por separado a los aprobados y a los que están en revisión.
        DB::statement('DROP INDEX documentos_uno_vigente_por_tipo');
        DB::statement("CREATE UNIQUE INDEX documentos_uno_vigente_por_tipo ON documentos_personal (perfil_personal_id, tipo)
            WHERE deleted_at IS NULL AND tipo <> 'constancia_curso' AND estado_revision = 'aprobado'");
        DB::statement("CREATE UNIQUE INDEX documentos_uno_en_revision_por_tipo ON documentos_personal (perfil_personal_id, tipo)
            WHERE deleted_at IS NULL AND tipo <> 'constancia_curso' AND estado_revision = 'en_revision'");

        DB::statement("UPDATE documentos_personal d SET estado_revision = 'en_revision'
            FROM solicitudes_registro s WHERE d.solicitud_registro_id = s.id AND s.estado = 'pendiente'");
        DB::statement("UPDATE documentos_personal d SET estado_revision = 'rechazado', motivo_rechazo = 'Solicitud de registro rechazada: ' || COALESCE(s.motivo_rechazo, 'sin motivo registrado'),
            revisado_por = s.revisada_por, revisado_en = s.revisada_en
            FROM solicitudes_registro s WHERE d.solicitud_registro_id = s.id AND s.estado = 'rechazada'");
        DB::statement("UPDATE documentos_personal d SET revisado_por = s.revisada_por, revisado_en = s.revisada_en
            FROM solicitudes_registro s WHERE d.solicitud_registro_id = s.id AND s.estado = 'aprobada'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS documentos_por_revisar');
        DB::statement('DROP INDEX IF EXISTS documentos_uno_en_revision_por_tipo');
        DB::statement('DROP INDEX IF EXISTS documentos_uno_vigente_por_tipo');
        DB::statement("CREATE UNIQUE INDEX documentos_uno_vigente_por_tipo ON documentos_personal (perfil_personal_id, tipo) WHERE deleted_at IS NULL AND tipo <> 'constancia_curso'");
        DB::statement('ALTER TABLE documentos_personal DROP CONSTRAINT IF EXISTS documentos_rechazo_con_motivo');
        DB::statement('ALTER TABLE documentos_personal DROP CONSTRAINT IF EXISTS documentos_estado_revision_valido');
        Schema::table('documentos_personal', function (Blueprint $table) {
            $table->dropConstrainedForeignId('revisado_por');
            $table->dropColumn(['estado_revision', 'revisado_en', 'motivo_rechazo']);
        });
    }
};
