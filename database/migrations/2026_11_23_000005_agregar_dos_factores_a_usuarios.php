<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->text('dos_factores_secreto')->nullable()->after('contrasena_seguridad_definida_en')
                ->comment('Secreto TOTP cifrado con la APP_KEY');
            $table->timestampTz('dos_factores_activado_en')->nullable()->after('dos_factores_secreto');
            $table->jsonb('dos_factores_recuperacion')->nullable()->after('dos_factores_activado_en')
                ->comment('Hashes SHA-256 de los códigos de recuperación aún no usados');
            $table->bigInteger('dos_factores_ultimo_paso')->nullable()->after('dos_factores_recuperacion')
                ->comment('Último intervalo TOTP aceptado (impide reutilizar un código)');
        });
    }

    public function down(): void
    {
        Schema::table('usuarios', function (Blueprint $table) {
            $table->dropColumn(['dos_factores_secreto', 'dos_factores_activado_en', 'dos_factores_recuperacion', 'dos_factores_ultimo_paso']);
        });
    }
};