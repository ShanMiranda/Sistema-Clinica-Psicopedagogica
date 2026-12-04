<?php

namespace App\Support;

use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Validación y normalización de respuestas para preguntas dinámicas
 * (cuestionario inicial y pruebas). La estructura es la misma en ambos módulos.
 */
class Respuestas
{
    public const TIPOS = [
        'texto_corto' => 'Texto corto', 'texto_largo' => 'Texto largo', 'opcion_unica' => 'Opción única',
        'opcion_multiple' => 'Opción múltiple', 'si_no' => 'Sí / No', 'numero' => 'Número', 'fecha' => 'Fecha',
    ];

    /** @param iterable $preguntas modelos con id, tipo_respuesta, opciones, obligatoria, enunciado */
    public static function validar(iterable $preguntas, array $entrada, bool $exigirObligatorias): array
    {
        $reglas = [];
        $nombres = [];
        foreach ($preguntas as $p) {
            $campo = "respuestas.{$p->id}";
            $req = $exigirObligatorias && $p->obligatoria ? 'required' : 'nullable';
            $opciones = $p->opciones ?? [];
            $reglas[$campo] = match ($p->tipo_respuesta) {
                'texto_corto' => [$req, 'string', 'max:500'],
                'texto_largo' => [$req, 'string', 'max:5000'],
                'opcion_unica' => [$req, 'string'],
                'opcion_multiple' => [$req, 'array'],
                'si_no' => [$req, 'in:si,no'],
                'numero' => [$req, 'numeric'],
                'fecha' => [$req, 'date'],
            };
            if ($p->tipo_respuesta === 'opcion_multiple') {
                $reglas["$campo.*"] = ['string', Rule::in($opciones)];
            }
            if ($p->tipo_respuesta === 'opcion_unica') {
                $reglas[$campo] = [$req, 'string', Rule::in($opciones)];
            }
            $nombres[$campo] = '«'.mb_strimwidth($p->enunciado, 0, 60, '…').'»';
        }

        return Validator::make(['respuestas' => $entrada], $reglas, [], $nombres)->validate()['respuestas'] ?? [];
    }

    /** Convierte el texto «una opción por línea» del formulario en arreglo. */
    public static function opcionesDesdeTexto(?string $texto): ?array
    {
        $lista = collect(preg_split('/\r?\n/', (string) $texto))->map(fn ($l) => trim($l))->filter()->unique()->values()->all();

        return $lista ?: null;
    }

    public static function texto(mixed $respuesta): string
    {
        return match (true) {
            $respuesta === null || $respuesta === '' => '—',
            is_array($respuesta) => implode(', ', $respuesta),
            $respuesta === 'si' => 'Sí',
            $respuesta === 'no' => 'No',
            default => (string) $respuesta,
        };
    }
}