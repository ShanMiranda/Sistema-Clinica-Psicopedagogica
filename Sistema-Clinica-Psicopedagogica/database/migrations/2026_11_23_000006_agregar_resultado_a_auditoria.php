<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Resultado de cada movimiento: éxito, fallo (p. ej. contraseña o código incorrecto) o denegado.
 * Los registros existentes quedan como «exito» (todo lo registrado antes eran operaciones realizadas,
 * salvo «autorizacion_fallida», que se reclasifica solo en la presentación).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('auditoria_movimientos', function (Blueprint $table) {
            $table->string('resultado', 10)->default('exito')->after('accion');
        });
        DB::statement("ALTER TABLE auditoria_movimientos ADD CONSTRAINT auditoria_resultado_valido CHECK (resultado IN ('exito','fallo','denegado'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE auditoria_movimientos DROP CONSTRAINT IF EXISTS auditoria_resultado_valido');
        Schema::table('auditoria_movimientos', function (Blueprint $table) {
            $table->dropColumn('resultado');
        });
    }
};