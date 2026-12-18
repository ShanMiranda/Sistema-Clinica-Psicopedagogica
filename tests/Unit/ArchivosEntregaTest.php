<?php

namespace Tests\Unit;

use App\Http\Middleware\CabecerasSeguridad;
use App\Services\Archivos;
use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpException;

class ArchivosEntregaTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake(Archivos::DISCO);
    }

    public function test_entrega_pdf_privado_en_linea_con_los_bytes_y_encabezados_correctos(): void
    {
        $ruta = 'personal/documento.pdf';
        $bytes = "%PDF-1.4\ncontenido de prueba\n%%EOF";
        Storage::disk(Archivos::DISCO)->put($ruta, $bytes);
        $request = Request::create('/documentos/1', 'GET');
        $request->setUserResolver(static fn ($guard = null) => new \stdClass());
        $response = (new CabecerasSeguridad())->handle(
            $request,
            static fn () => Archivos::entregar($ruta, 'CURP.pdf', 'application/pdf'),
        );
        $response->prepare($request);

        ob_start();
        $response->sendContent();
        $contenido = ob_get_clean();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('application/pdf', $response->headers->get('Content-Type'));
        $this->assertSame('inline; filename="CURP.pdf"', $response->headers->get('Content-Disposition'));
        $this->assertSame((string) strlen($bytes), $response->headers->get('Content-Length'));
        $this->assertSame($bytes, $contenido);
        $this->assertSame('no-store, private', $response->headers->get('Cache-Control'));
        $this->assertSame('SAMEORIGIN', $response->headers->get('X-Frame-Options'));
    }

    public function test_conserva_la_descarga_como_adjunto(): void
    {
        $ruta = 'personal/documento.pdf';
        $bytes = "%PDF-1.4\ncontenido de prueba\n%%EOF";
        Storage::disk(Archivos::DISCO)->put($ruta, $bytes);
        $request = Request::create('/documentos/1', 'GET');
        $request->setUserResolver(static fn ($guard = null) => new \stdClass());
        $response = (new CabecerasSeguridad())->handle(
            $request,
            static fn () => Archivos::entregar($ruta, 'CURP.pdf', 'application/pdf', true),
        );
        $response->prepare($request);

        ob_start();
        $response->sendContent();
        $contenido = ob_get_clean();

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('attachment; filename="CURP.pdf"', $response->headers->get('Content-Disposition'));
        $this->assertSame('DENY', $response->headers->get('X-Frame-Options'));
        $this->assertSame($bytes, $contenido);
    }

    public function test_no_entrega_un_archivo_que_no_existe(): void
    {
        try {
            Archivos::entregar('personal/inexistente.pdf', 'CURP.pdf', 'application/pdf');
            $this->fail('Se esperaba un error 404 para el archivo inexistente.');
        } catch (HttpException $exception) {
            $this->assertSame(404, $exception->getStatusCode());
        }
    }

    public function test_rechaza_archivos_que_no_contienen_un_pdf_real(): void
    {
        $archivo = UploadedFile::fake()->createWithContent('documento.pdf', 'esto no es un PDF');

        $this->expectException(ValidationException::class);

        Archivos::guardar($archivo, 'personal', ['application/pdf']);
    }
}
