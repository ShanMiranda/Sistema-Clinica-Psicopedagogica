<?php

namespace Tests\Feature;

use App\Models\Paciente;
use Tests\TestCase;

class PacientesReportesTest extends TestCase
{
    private function datos(array $extra = []): array
    {
        return array_merge([
            'nombre' => 'Valentina', 'apellido_paterno' => 'Reyes', 'apellido_materno' => 'Luna', 'fecha_nacimiento' => '2016-09-02',
            'tutores' => [['nombre' => 'Jorge', 'apellido_paterno' => 'Reyes', 'parentesco' => 'Padre', 'telefono_celular' => '559876543', 'es_principal' => 1]],
        ], $extra);
    }

    public function test_registro_con_folio_tutor_y_deteccion_de_duplicados(): void
    {
        $admin = $this->usuario(['administrativo']);
        $this->actingAs($admin)->post(route('pacientes.store'), $this->datos())->assertRedirect();
        $p = Paciente::first();
        $this->assertSame('JP-'.now()->year.'-0001', $p->folio);
        $this->assertSame(1, $p->tutores()->count());
        $this->assertTrue((bool) $p->tutores()->first()->pivot->es_principal);

        $this->post(route('pacientes.store'), $this->datos(['apellido_materno' => 'Lunaa']))->assertSessionHasErrors('duplicado');
        $this->post(route('pacientes.store'), $this->datos(['apellido_materno' => 'Lunaa', 'confirmar_no_duplicado' => 1]))->assertSessionHasErrors('tutores.0.nombre');
        $tutor = $p->tutores()->first();
        $this->post(route('pacientes.store'), $this->datos(['apellido_materno' => 'Lunaa', 'confirmar_no_duplicado' => 1,
            'tutores' => [['tutor_id' => $tutor->id, 'parentesco' => 'Padre', 'es_principal' => 1]]]))->assertSessionHasNoErrors();
        $this->assertSame('JP-'.now()->year.'-0002', Paciente::latest('id')->first()->folio);
    }

    public function test_menor_de_edad_requiere_tutor(): void
    {
        $admin = $this->usuario(['administrativo']);
        $this->actingAs($admin)->post(route('pacientes.store'), $this->datos(['tutores' => []]))->assertSessionHasErrors('tutores');
    }

    public function test_los_telefonos_del_paciente_rechazan_mas_de_10_digitos(): void
    {
        $admin = $this->usuario(['administrativo']);
        $datos = $this->datos();
        $datos['tutores'][0]['telefono_celular'] = '5512345678';

        $this->actingAs($admin)->post(route('pacientes.store'), $datos)
            ->assertSessionHasErrors('tutores.0.telefono_celular');
    }

    public function test_terapeuta_que_registra_queda_asignado(): void
    {
        $t = $this->usuario(['terapeuta']);
        $this->actingAs($t)->post(route('pacientes.store'), $this->datos())->assertRedirect();
        $this->assertDatabaseHas('terapeuta_paciente', ['usuario_id' => $t->id, 'origen' => 'registro']);
    }

    public function test_reporte_mensual_pdf_solo_del_mes_y_sin_datos_clinicos(): void
    {
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['terapeuta']);
        $p = $this->paciente($admin, ['nombre' => 'Regina']);
        $this->cita($admin, $p, $t, null, now()->startOfMonth()->addDays(1)->setTime(9, 0), historica: true);
        $this->cita($admin, $p, $t, null, now()->subMonthNoOverflow()->startOfMonth()->addDays(3)->setTime(9, 0), historica: true);

        $r = $this->actingAs($admin)->get(route('reportes.index', ['mes' => now()->format('Y-m')]))->assertOk();
        $this->assertSame(1, $r->viewData('totales')['programadas']);
        $pdf = $this->get(route('reportes.pdf', ['mes' => now()->format('Y-m')]))->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->actingAs($t)->get(route('reportes.pdf'))->assertForbidden();
    }

    public function test_notificaciones_se_generan_por_eventos_y_se_marcan_leidas(): void
    {
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['terapeuta']);
        $this->cita($admin, $this->paciente($admin), $t);
        $this->actingAs($t)->getJson(route('notificaciones.resumen'))->assertJson(['no_leidas' => 1]);
        $this->post(route('notificaciones.leer_todas'));
        $this->getJson(route('notificaciones.resumen'))->assertJson(['no_leidas' => 0]);
    }
}