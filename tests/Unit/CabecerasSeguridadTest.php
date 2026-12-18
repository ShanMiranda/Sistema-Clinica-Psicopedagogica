<?php

namespace Tests\Unit;

use App\Http\Middleware\CabecerasSeguridad;
use Illuminate\Http\Request;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Response;

class CabecerasSeguridadTest extends TestCase
{
    public function test_permite_incrustar_solo_pdf_en_linea_en_el_mismo_origen(): void
    {
        $respuesta = $this->respuestaConCabeceras('application/pdf', 'inline; filename="documento.pdf"');

        $this->assertSame('SAMEORIGIN', $respuesta->headers->get('X-Frame-Options'));
        $this->assertStringContainsString("frame-ancestors 'self'", $respuesta->headers->get('Content-Security-Policy'));
        $this->assertSame('nosniff', $respuesta->headers->get('X-Content-Type-Options'));
    }

    public function test_mantiene_bloqueado_el_enmarcado_de_adjuntos_y_otras_respuestas(): void
    {
        foreach ([
            ['application/pdf', 'attachment; filename="documento.pdf"'],
            ['text/html', 'inline'],
            ['application/octet-stream', 'inline'],
        ] as [$tipo, $disposicion]) {
            $respuesta = $this->respuestaConCabeceras($tipo, $disposicion);

            $this->assertSame('DENY', $respuesta->headers->get('X-Frame-Options'));
            $this->assertStringContainsString("frame-ancestors 'none'", $respuesta->headers->get('Content-Security-Policy'));
        }
    }

    private function respuestaConCabeceras(string $tipo, string $disposicion): Response
    {
        $request = Request::create('/documentos/1', 'GET');
        $response = new Response('%PDF-1.4 synthetic', 200, [
            'Content-Type' => $tipo,
            'Content-Disposition' => $disposicion,
        ]);

        return (new CabecerasSeguridad())->handle($request, static fn () => $response);
    }
}
