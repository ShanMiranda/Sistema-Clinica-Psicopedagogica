<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('configuraciones', function (Blueprint $table) {
            $table->string('ambito', 10)->default('operativo')->after('descripcion');
        });
        DB::statement("ALTER TABLE configuraciones ADD CONSTRAINT configuraciones_ambito_valido CHECK (ambito IN ('operativo','sistema'))");
    }

    public function down(): void
    {
        DB::table('configuraciones')->where('ambito', 'sistema')->delete();
        DB::statement('ALTER TABLE configuraciones DROP CONSTRAINT IF EXISTS configuraciones_ambito_valido');
        Schema::table('configuraciones', function (Blueprint $table) {
            $table->dropColumn('ambito');
        });
    }
};