<?php

namespace Tests\Feature;

use App\Support\Normalizacion;
use Tests\TestCase;

class NormalizacionCambiosTest extends TestCase
{
    public function test_normaliza_nombres_sin_modificar_campos_especiales(): void
    {
        $this->assertSame('Juan Carlos Pérez', Normalizacion::texto('JUAN CARLOS PÉREZ'));

        $datos = Normalizacion::normalizarArreglo([
            'nombre' => 'MARÍA JOSE',
            'direccion' => 'CALLE 1',
            'correo' => 'USUARIO@CORREO.COM',
            'curp' => 'pehj000101mdfrnn09',
            'contrasena' => 'ClaveOriginal1',
            'matricula' => 'MAT-2026-001',
        ]);

        $this->assertSame('María Jose', $datos['nombre']);
        $this->assertSame('Calle 1', $datos['direccion']);
        $this->assertSame('USUARIO@CORREO.COM', $datos['correo']);
        $this->assertSame('pehj000101mdfrnn09', $datos['curp']);
        $this->assertSame('ClaveOriginal1', $datos['contrasena']);
        $this->assertSame('MAT-2026-001', $datos['matricula']);
    }

    public function test_codigo_de_prueba_rechaza_15_digitos(): void
    {
        $coord = $this->usuario(['coordinador']);

        $this->actingAs($coord)->post(route('pruebas.store'), [
            'codigo' => '123456789012345',
            'version' => 1,
            'nombre' => 'Prueba de ejemplo',
        ])->assertSessionHasErrors('codigo');
    }

    public function test_codigo_de_prueba_acepta_exactamente_14_digitos(): void
    {
        $coord = $this->usuario(['coordinador']);

        $this->actingAs($coord)->post(route('pruebas.store'), [
            'codigo' => '12345678901234',
            'version' => 1,
            'nombre' => 'Prueba de ejemplo',
        ])->assertSessionHasNoErrors();
    }
}
