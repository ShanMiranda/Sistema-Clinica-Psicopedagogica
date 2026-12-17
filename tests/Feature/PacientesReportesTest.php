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
            'tutores' => [['nombre' => 'Jorge', 'apellido_paterno' => 'Reyes', 'parentesco' => 'Padre', 'telefono_celular' => '5598765432', 'es_principal' => 1]],
        ], $extra);
    }

    public function test_formulario_de_paciente_muestra_placeholders_de_identidad_y_tutores(): void
    {
        $admin = $this->usuario(['administrativo']);

        $this->actingAs($admin)->get(route('pacientes.create'))->assertOk()
            ->assertSee('placeholder="Nombre(s) del paciente"', false)
            ->assertSee('placeholder="18 caracteres (opcional)"', false)
            ->assertSee('placeholder="10 dígitos"', false)
            ->assertSee('placeholder="Ej. Madre o tutor legal"', false);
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

    public function test_paciente_debe_tener_entre_tres_meses_y_setenta_anos(): void
    {
        $admin = $this->usuario(['administrativo']);
        $this->actingAs($admin);

        foreach ([
            ['nombre' => 'Yolanda', 'apellido_paterno' => 'Serrano', 'apellido_materno' => 'Paz', 'fecha_nacimiento' => today()->subYearsNoOverflow(70)->toDateString(), 'tutores' => []],
            ['nombre' => 'Hector', 'apellido_paterno' => 'Villaseñor', 'apellido_materno' => 'Flores', 'fecha_nacimiento' => today()->subMonthsNoOverflow(3)->toDateString(), 'tutores' => [['nombre' => 'Sara', 'apellido_paterno' => 'Villaseñor', 'parentesco' => 'Madre', 'telefono_celular' => '5587654321', 'es_principal' => 1]]],
        ] as $registro) {
            $this->post(route('pacientes.store'), $this->datos($registro))->assertSessionHasNoErrors();
        }

        $this->post(route('pacientes.store'), $this->datos([
            'nombre' => 'Paciente demasiado mayor',
            'fecha_nacimiento' => today()->subYearsNoOverflow(70)->subDay()->toDateString(),
        ]))->assertSessionHasErrors('fecha_nacimiento');

        $this->post(route('pacientes.store'), $this->datos([
            'nombre' => 'Paciente demasiado pequeno',
            'fecha_nacimiento' => today()->subMonthsNoOverflow(3)->addDay()->toDateString(),
        ]))->assertSessionHasErrors('fecha_nacimiento');
    }

    public function test_la_correcion_autorizada_tambien_respeta_el_rango_de_edad(): void
    {
        $admin = $this->usuario(['administrativo']);
        $paciente = $this->paciente($admin);

        $this->actingAs($admin)->post(route('pacientes.identidad', $paciente), [
            'campos' => [
                'nombre' => $paciente->nombre,
                'apellido_paterno' => $paciente->apellido_paterno,
                'apellido_materno' => $paciente->apellido_materno,
                'fecha_nacimiento' => today()->subYearsNoOverflow(70)->subDay()->toDateString(),
                'curp' => null,
            ],
        ])->assertSessionHasErrors('campos.fecha_nacimiento');
    }

    public function test_terapeuta_que_registra_queda_asignado(): void
    {
        $t = $this->usuario(['terapeuta']);
        $this->actingAs($t)->post(route('pacientes.store'), $this->datos())->assertRedirect();
        $this->assertDatabaseHas('terapeuta_paciente', ['usuario_id' => $t->id, 'origen' => 'registro']);
    }

    public function test_terapeuta_no_puede_registrarse_a_si_mismo_como_paciente(): void
    {
        $terapeuta = $this->usuario(['terapeuta'], ['nombre' => 'Mariana']);
        $terapeuta->perfil->forceFill([
            'apellido_paterno' => 'Gomez',
            'apellido_materno' => 'Salas',
            'fecha_nacimiento' => '1998-04-12',
            'curp' => 'GOSM980412MDFMLR06',
        ])->save();
        $datos = $this->datos([
            'nombre' => 'Mariana',
            'apellido_paterno' => 'Gomez',
            'apellido_materno' => 'Salas',
            'fecha_nacimiento' => '1998-04-12',
            'sexo' => 'femenino',
            'curp' => 'GOSM980412MDFMLR06',
        ]);

        $this->actingAs($terapeuta)->post(route('pacientes.store'), $datos)->assertSessionHasErrors('nombre');

        $datos['curp'] = null;
        $this->post(route('pacientes.store'), $datos)->assertSessionHasErrors('nombre');
        $this->assertSame(0, Paciente::count());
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
