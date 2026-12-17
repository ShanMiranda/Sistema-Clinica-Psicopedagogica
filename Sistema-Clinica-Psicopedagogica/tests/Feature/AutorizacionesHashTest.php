<?php

namespace Tests\Unit;

use App\Services\Autorizaciones;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class AutorizacionesHashTest extends TestCase
{
    private Autorizaciones $autorizaciones;

    protected function setUp(): void
    {
        $this->autorizaciones = new Autorizaciones;
    }

    #[Test]
    public function el_orden_de_las_llaves_no_cambia_la_huella(): void
    {
        $a = ['nombre' => 'Ana', 'curp' => 'X', 'detalle' => ['b' => 2, 'a' => 1]];
        $b = ['detalle' => ['a' => 1, 'b' => 2], 'curp' => 'X', 'nombre' => 'Ana'];

        $this->assertSame($this->autorizaciones->hash($a), $this->autorizaciones->hash($b));
    }

    #[Test]
    public function cualquier_cambio_de_valor_cambia_la_huella(): void
    {
        $original = ['nombre' => 'Ana', 'fecha' => '2026-11-23'];
        $alterada = ['nombre' => 'Ana', 'fecha' => '2026-11-24'];

        $this->assertNotSame($this->autorizaciones->hash($original), $this->autorizaciones->hash($alterada));
    }

    #[Test]
    public function el_orden_de_las_listas_si_importa(): void
    {
        $this->assertNotSame($this->autorizaciones->hash(['ids' => [1, 2]]), $this->autorizaciones->hash(['ids' => [2, 1]]));
    }

    #[Test]
    public function la_huella_es_sha256_en_hexadecimal_y_respeta_acentos(): void
    {
        $huella = $this->autorizaciones->hash(['nombre' => 'Begoña Ñúñez']);

        $this->assertMatchesRegularExpression('/^[0-9a-f]{64}$/', $huella);
        $this->assertSame(hash('sha256', '{"nombre":"Begoña Ñúñez"}'), $huella);
    }
}