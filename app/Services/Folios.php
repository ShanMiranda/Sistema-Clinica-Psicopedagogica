<?php

namespace App\Services;

use App\Models\Paciente;
use Illuminate\Support\Facades\DB;

/** Folio consecutivo por año para expedientes: JP-2026-0001. */
class Folios
{
    public static function siguientePaciente(): string
    {
        // Bloqueo transaccional para que dos registros simultáneos no obtengan el mismo folio.
        DB::select('SELECT pg_advisory_xact_lock(?)', [740001]);
        $anio = now()->year;
        $prefijo = "JP-{$anio}-";
        $ultimo = Paciente::withTrashed()->where('folio', 'like', $prefijo.'%')->orderByDesc('folio')->value('folio');
        $n = $ultimo ? ((int) substr($ultimo, strlen($prefijo))) + 1 : 1;

        return $prefijo.str_pad((string) $n, 4, '0', STR_PAD_LEFT);
    }
}