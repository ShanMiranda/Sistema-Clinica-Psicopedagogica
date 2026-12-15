<?php

namespace Tests\Unit;

use App\Support\Respuestas;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\AppTestCase;

class RespuestasTest extends AppTestCase
{
    private function pregunta(int $id, string $tipo, bool $obligatoria = false, ?array $opciones = null): object
    {
        return (object) ['id' => $id, 'tipo_respuesta' => $tipo, 'obligatoria' => $obligatoria, 'opciones' => $opciones, 'enunciado' => "Pregunta $id"];
    }

    #[Test]
    public function convierte_el_texto_de_opciones_en_lista_sin_vacios_ni_duplicados(): void
    {
        $this->assertSame(['Sí', 'No', 'A veces'], Respuestas::opcionesDesdeTexto("Sí\r\n\n No \nA veces\nSí"));
        $this->assertNull(Respuestas::opcionesDesdeTexto("  \n "));
    }

    #[Test]
    public function presenta_las_respuestas_como_texto_legible(): void
    {
        $this->assertSame('Sí', Respuestas::texto('si'));
        $this->assertSame('No', Respuestas::texto('no'));
        $this->assertSame('—', Respuestas::texto(null));
        $this->assertSame('Lectura, Escritura', Respuestas::texto(['Lectura', 'Escritura']));
    }

    #[Test]
    public function acepta_respuestas_validas_de_cada_tipo(): void
    {
        $preguntas = [
            $this->pregunta(1, 'texto_corto', true), $this->pregunta(2, 'si_no', true), $this->pregunta(3, 'numero'),
            $this->pregunta(4, 'fecha'), $this->pregunta(5, 'opcion_unica', true, ['A', 'B']), $this->pregunta(6, 'opcion_multiple', false, ['X', 'Y', 'Z']),
        ];
        $entrada = [1 => 'Texto', 2 => 'si', 3 => '7', 4 => '2026-11-23', 5 => 'B', 6 => ['X', 'Z']];

        $this->assertSame($entrada, Respuestas::validar($preguntas, $entrada, true));
    }

    #[Test]
    public function rechaza_opciones_que_no_existen(): void
    {
        $this->expectException(ValidationException::class);
        Respuestas::validar([$this->pregunta(1, 'opcion_unica', false, ['A', 'B'])], [1 => 'C'], false);
    }

    #[Test]
    public function exige_las_obligatorias_solo_al_completar(): void
    {
        $preguntas = [$this->pregunta(1, 'texto_corto', true)];

        // Un borrador puede guardarse incompleto.
        $this->assertSame([], Respuestas::validar($preguntas, [], false));

        // Al completar, la pregunta obligatoria es exigida.
        $this->expectException(ValidationException::class);
        Respuestas::validar($preguntas, [], true);
    }
}