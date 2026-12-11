<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Actualización 2026-12 (§ 9): plan de intervención en PDF por paciente, con versiones.
 * Solo agrega una tabla nueva: no modifica datos existentes y se revierte con down().
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('planes_intervencion', function (Blueprint $table) {
            $table->id();
            $table->foreignId('paciente_id')->constrained('pacientes');
            $table->unsignedInteger('version');
            $table->string('ruta', 255);
            $table->string('nombre_original', 255);
            $table->string('tipo_mime', 40);
            $table->unsignedBigInteger('tamano_bytes');
            $table->char('sha256', 64);
            $table->foreignId('subido_por')->constrained('usuarios');
            $table->boolean('vigente')->default(true);
            $table->text('nota')->nullable();
            $table->timestampTz('reemplazado_en')->nullable();
            $table->timestampsTz();
            $table->unique(['paciente_id', 'version']);
        });

        // Un solo plan vigente por paciente; las versiones anteriores se conservan como historial.
        DB::statement('CREATE UNIQUE INDEX planes_intervencion_vigente_unico ON planes_intervencion (paciente_id) WHERE vigente');
        DB::statement("ALTER TABLE planes_intervencion ADD CONSTRAINT planes_intervencion_pdf CHECK (tipo_mime = 'application/pdf')");
        DB::statement('ALTER TABLE planes_intervencion ADD CONSTRAINT planes_intervencion_tamano CHECK (tamano_bytes > 0)');
    }

    public function down(): void
    {
        Schema::dropIfExists('planes_intervencion');
    }
};
