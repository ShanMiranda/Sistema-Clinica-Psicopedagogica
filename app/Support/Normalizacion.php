<?php

namespace App\Support;

class Normalizacion
{
    private const EXCLUIDOS = [
        'correo', 'email', 'contrasena', 'password', 'curp', 'matricula',
        'codigo', 'folio', 'telefono', 'celular', 'codigo_postal', 'ruta',
        'sha256', 'hash',
        'rol_solicitado', 'sexo', 'situacion_academica', 'modalidad', 'tipo_perfil',
        'estado', 'estado_expediente', 'estado_cita', 'area_clinica_id', 'tipo',
        'clave', 'version', 'responsable_id', 'coterapeuta_id', 'paciente_id',
        'usuario_id', 'tutor_id', 'periodo', 'nivel_escolar', 'grado_escolar',
        'modo', 'tipo_autorizacion', 'accion', 'rol',
    ];

    public static function texto(string $texto): string
    {
        $texto = mb_strtolower(trim(preg_replace('/\s+/u', ' ', $texto)), 'UTF-8');

        return preg_replace_callback(
            '/(^|[\s\-\'’])([\p{L}])/u',
            fn (array $m) => $m[1].mb_strtoupper($m[2], 'UTF-8'),
            $texto
        ) ?? $texto;
    }

    public static function claveExcluida(string $clave): bool
    {
        $clave = mb_strtolower(preg_replace('/[^a-z0-9_]/', '', mb_strtolower($clave, 'UTF-8')), 'UTF-8');

        return in_array($clave, self::EXCLUIDOS, true)
            || str_ends_with($clave, '_correo')
            || str_ends_with($clave, '_curp')
            || str_ends_with($clave, '_telefono')
            || str_ends_with($clave, '_celular')
            || str_ends_with($clave, '_matricula')
            || str_ends_with($clave, '_codigo')
            || str_ends_with($clave, '_folio');
    }

    public static function normalizarArreglo(array $datos): array
    {
        foreach ($datos as $clave => $valor) {
            if (is_array($valor)) {
                $datos[$clave] = self::normalizarArreglo($valor);
            } elseif (is_string($valor) && ! self::claveExcluida((string) $clave)) {
                $datos[$clave] = self::texto($valor);
            }
        }

        return $datos;
    }
}
