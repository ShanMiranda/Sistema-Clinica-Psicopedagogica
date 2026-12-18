<?php

namespace Tests\Unit;

use App\Services\DosFactores;
use Carbon\Carbon;
use Tests\AppTestCase;

class DosFactoresTest extends AppTestCase
{
    private const SECRETO_RFC = 'GEZDGNBVGY3TQOJQGEZDGNBVGY3TQOJQ'; // "12345678901234567890" en Base32

    public function test_vectores_del_rfc_6238(): void
    {
        $t = new DosFactores;
        $this->assertSame('12345678901234567890', $t->deBase32(self::SECRETO_RFC));
        $this->assertSame(self::SECRETO_RFC, $t->base32('12345678901234567890'));
        foreach ([59 => '287082', 1111111109 => '081804', 1234567890 => '005924', 2000000000 => '279037', 20000000000 => '353130'] as $segundos => $esperado) {
            $this->assertSame($esperado, $t->codigo(self::SECRETO_RFC, intdiv($segundos, 30)), "T={$segundos}");
        }
    }

    public function test_ventana_y_reutilizacion(): void
    {
        $t = new DosFactores;
        $this->travelTo(Carbon::createFromTimestamp(1111111109));
        $paso = $t->pasoActual();
        $this->assertSame($paso, $t->pasoValido(self::SECRETO_RFC, $t->codigo(self::SECRETO_RFC, $paso)));
        $this->assertSame($paso - 1, $t->pasoValido(self::SECRETO_RFC, $t->codigo(self::SECRETO_RFC, $paso - 1)));
        $this->assertNull($t->pasoValido(self::SECRETO_RFC, $t->codigo(self::SECRETO_RFC, $paso - 2)), 'Fuera de la ventana de ±30 s');
        $this->assertNull($t->pasoValido(self::SECRETO_RFC, $t->codigo(self::SECRETO_RFC, $paso), $paso), 'Un código ya usado no se acepta');
        $this->assertNull($t->pasoValido(self::SECRETO_RFC, 'abc123'));
    }

    public function test_secreto_y_enlace(): void
    {
        $t = new DosFactores;
        $s = $t->generarSecreto();
        $this->assertMatchesRegularExpression('/^[A-Z2-7]{32}$/', $s);
        $this->assertSame(20, strlen($t->deBase32($s)));
        $this->assertStringStartsWith('otpauth://totp/'.rawurlencode('Sistema de Gestión Psicopedagógica:root@ejemplo.mx').'?secret='.$s, $t->enlaceOtpauth('root@ejemplo.mx', $s));
    }
}