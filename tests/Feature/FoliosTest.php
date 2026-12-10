<?php

namespace Tests\Feature;

use App\Services\Folios;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FoliosTest extends TestCase
{
    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    #[Test]
    public function el_primer_folio_del_anio_es_0001(): void
    {
        Carbon::setTestNow('2026-03-10 10:00');

        $this->assertSame('JP-2026-0001', DB::transaction(fn () => Folios::siguientePaciente()));
    }

    #[Test]
    public function el_folio_es_consecutivo_e_incluye_expedientes_dados_de_baja(): void
    {
        Carbon::setTestNow('2026-03-10 10:00');
        $actor = $this->usuario(['administrativo']);
        $primero = $this->paciente($actor);
        $segundo = $this->paciente($actor);
        $segundo->delete(); // baja lógica: su folio no debe reutilizarse

        $this->assertSame('JP-2026-0001', $primero->folio);
        $this->assertSame('JP-2026-0002', $segundo->folio);
        $this->assertSame('JP-2026-0003', DB::transaction(fn () => Folios::siguientePaciente()));
    }

    #[Test]
    public function cada_anio_reinicia_la_numeracion(): void
    {
        Carbon::setTestNow('2026-12-31 18:00');
        $this->paciente($this->usuario(['administrativo']));

        Carbon::setTestNow('2027-01-02 09:00');
        $this->assertSame('JP-2027-0001', DB::transaction(fn () => Folios::siguientePaciente()));
    }
}