<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        $personal = DB::table('perfiles_personal')->where('sexo', 'otro')->pluck('id')->all();
        $pacientes = DB::table('pacientes')->where('sexo', 'otro')->pluck('folio')->all();
        if ($personal || $pacientes) {
            throw new RuntimeException(
                'No se puede restringir el sexo: existen registros con el valor «otro». '
                .($personal ? 'Perfiles de personal (id): '.implode(', ', $personal).'. ' : '')
                .($pacientes ? 'Pacientes (folio): '.implode(', ', $pacientes).'. ' : '')
                .'Corrige esos registros (femenino o masculino) y vuelve a ejecutar php artisan migrate.'
            );
        }

        DB::statement('ALTER TABLE perfiles_personal DROP CONSTRAINT perfiles_sexo_valido');
        DB::statement("ALTER TABLE perfiles_personal ADD CONSTRAINT perfiles_sexo_valido CHECK (sexo IS NULL OR sexo IN ('masculino','femenino'))");
        DB::statement('ALTER TABLE pacientes DROP CONSTRAINT pacientes_sexo_valido');
        DB::statement("ALTER TABLE pacientes ADD CONSTRAINT pacientes_sexo_valido CHECK (sexo IS NULL OR sexo IN ('masculino','femenino'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE perfiles_personal DROP CONSTRAINT perfiles_sexo_valido');
        DB::statement("ALTER TABLE perfiles_personal ADD CONSTRAINT perfiles_sexo_valido CHECK (sexo IS NULL OR sexo IN ('masculino','femenino','otro'))");
        DB::statement('ALTER TABLE pacientes DROP CONSTRAINT pacientes_sexo_valido');
        DB::statement("ALTER TABLE pacientes ADD CONSTRAINT pacientes_sexo_valido CHECK (sexo IS NULL OR sexo IN ('masculino','femenino','otro'))");
    }
};