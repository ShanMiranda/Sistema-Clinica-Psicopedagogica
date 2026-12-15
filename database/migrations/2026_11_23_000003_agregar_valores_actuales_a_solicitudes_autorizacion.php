<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('solicitudes_autorizacion', function (Blueprint $table) {
            $table->jsonb('valores_actuales')->nullable()->after('carga_hash')
                ->comment('Valores del registro al momento de la solicitud (sin contenido clínico)');
        });
    }

    public function down(): void
    {
        Schema::table('solicitudes_autorizacion', function (Blueprint $table) {
            $table->dropColumn('valores_actuales');
        });
    }
};