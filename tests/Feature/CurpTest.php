<?php

namespace Tests\Unit;

use App\Support\Curp;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\TestCase;

class CurpTest extends TestCase
{
    #[Test]
    public function normaliza_espacios_guiones_y_minusculas(): void
    {
        $this->assertSame('GOSM980412MDFMLR06', Curp::normalizar(' gosm 980412-mdfmlr06 '));
        $this->assertNull(Curp::normalizar('   '));
        $this->assertNull(Curp::normalizar(null));
    }

    #[Test]
    public function calcula_el_digito_verificador_de_renapo(): void
    {
        $this->assertSame(6, Curp::digitoVerificador('GOSM980412MDFMLR0'));
    }

    #[Test]
    public function acepta_una_curp_estructuralmente_valida(): void
    {
        $this->assertTrue(Curp::esValida('GOSM980412MDFMLR06', '1998-04-12', 'femenino'));
    }

    #[Test]
    public function acepta_la_letra_x_de_sexo_con_cualquier_sexo_capturado(): void
    {
        $curp = 'GOSM980412XDFMLR0';
        $curp .= Curp::digitoVerificador($curp);

        $this->assertTrue(Curp::esValida($curp, '1998-04-12', 'femenino'));
        $this->assertTrue(Curp::esValida($curp, '1998-04-12', 'masculino'));
    }

    #[Test]
    public function la_posicion_17_define_el_siglo(): void
    {
        $this->assertSame('1998-04-12', Curp::fecha('GOSM980412MDFMLR06')->format('Y-m-d'));
        $this->assertSame('2012-04-12', Curp::fecha('GOSM120412MDFMLRA0')->format('Y-m-d'));
    }

    /** @return array<string, array{string, string}> */
    public static function invalidas(): array
    {
        return [
            'longitud' => ['GOSM980412MDFMLR0', '18 caracteres'],
            'segunda letra no vocal' => ['GBSM980412MDFMLR06', 'estructura'],
            'sexo inexistente' => ['GOSM980412QDFMLR06', 'estructura'],
            'dígito verificador' => ['GOSM980412MDFMLR09', 'dígito verificador'],
            'entidad inexistente' => ['GOSM980412MZZMLR06', 'entidad'],
            'fecha imposible' => ['GOSM980231MDFMLR06', 'no es una fecha real'],
            'vocal en consonantes' => ['GOSM980412MDFALR06', 'consonantes'],
        ];
    }

    #[Test]
    #[DataProvider('invalidas')]
    public function rechaza_curp_con_errores_y_explica_el_motivo(string $curp, string $motivo): void
    {
        $errores = Curp::errores($curp);

        $this->assertNotEmpty($errores);
        $this->assertStringContainsString($motivo, implode(' ', $errores));
    }

    #[Test]
    public function detecta_diferencias_con_la_fecha_y_el_sexo_capturados(): void
    {
        $this->assertStringContainsString('fecha', implode(' ', Curp::errores('GOSM980412MDFMLR06', '1998-04-13')));
        $this->assertStringContainsString('sexo', implode(' ', Curp::errores('GOSM980412MDFMLR06', null, 'masculino')));
    }
}