<?php

namespace Tests\Feature;

use App\Models\Paciente;
use App\Models\Tutor;
use App\Services\Pacientes;
use Tests\TestCase;

class TutoresCompartidosTest extends TestCase
{
    private function tutor(): array
    {
        return ['nombre' => 'Laura', 'apellido_paterno' => 'García', 'parentesco' => 'Madre', 'telefono_celular' => '55 1234-5678', 'es_principal' => 1, 'es_contacto_emergencia' => 1];
    }

    private function datosPaciente(array $extra = []): array
    {
        return array_merge(['nombre' => 'Hermano', 'apellido_paterno' => 'García', 'fecha_nacimiento' => '2016-03-01', 'sexo' => 'masculino',
            'area_clinica_id' => $this->area(), 'confirmar_no_duplicado' => 1], $extra);
    }

    public function test_buscar_y_vincular_tutor_existente_al_registrar_un_hermano(): void
    {
        $admin = $this->usuario(['administrativo']);
        $p1 = $this->paciente($admin, ['nombre' => 'Primera', 'apellido_paterno' => 'García']);
        $p1->tutores()->detach();
        app(Pacientes::class)->agregarTutor($p1, $this->tutor(), $admin);
        $laura = Tutor::where('nombre', 'Laura')->firstOrFail();

        $this->actingAs($admin)->getJson(route('tutores.buscar', ['q' => '1234-56']))->assertOk()
            ->assertJsonPath('tutores.0.id', $laura->id)->assertJsonPath('tutores.0.pacientes.0', "{$p1->nombre_completo} ({$p1->folio})");

        $this->post(route('pacientes.store'), $this->datosPaciente(['tutores' => [['tutor_id' => $laura->id, 'parentesco' => 'Madre', 'es_principal' => 1, 'es_contacto_emergencia' => 1]]]))
            ->assertSessionHasNoErrors()->assertRedirect();
        $hermano = Paciente::where('nombre', 'Hermano')->firstOrFail();
        $this->assertSame([$laura->id], $hermano->tutores->pluck('id')->all());
        $this->assertSame(1, Tutor::where('nombre', 'Laura')->count());
    }

    public function test_un_tutor_identico_no_se_duplica(): void
    {
        $admin = $this->usuario(['administrativo']);
        $p1 = $this->paciente($admin);
        app(Pacientes::class)->agregarTutor($p1, $this->tutor(), $admin);

        $this->actingAs($admin)->post(route('pacientes.store'), $this->datosPaciente(['tutores' => [$this->tutor() + ['telefono_celular' => '5512345678']]]))
            ->assertSessionHasErrors('tutores.0.nombre');
        $this->assertSame(1, Tutor::where('nombre', 'Laura')->count());
    }

    public function test_vincular_desde_el_expediente_y_no_ver_tutores_ajenos(): void
    {
        $t1 = $this->usuario(['terapeuta']);
        $t2 = $this->usuario(['terapeuta']);
        $p1 = $this->paciente($t1);
        $ajeno = $this->paciente($t2);
        $tutorAjeno = $ajeno->tutores->first();

        $this->actingAs($t1)->getJson(route('tutores.buscar', ['q' => $tutorAjeno->nombre]))->assertOk()->assertJsonCount(0, 'tutores');
        $this->post(route('tutores.vincular', $p1), ['tutor_id' => $tutorAjeno->id, 'parentesco' => 'Padre'])->assertSessionHasErrors('tutor_id');

        $p2 = $this->paciente($t1);
        $propio = $p1->tutores->first();
        $this->post(route('tutores.vincular', $p2), ['tutor_id' => $propio->id, 'parentesco' => 'Abuela', 'es_contacto_emergencia' => 1])->assertSessionHasNoErrors();
        $this->assertTrue($p2->tutores()->whereKey($propio->id)->exists());
        $this->assertSame('Abuela', $p2->tutores()->whereKey($propio->id)->first()->pivot->parentesco);
        $this->post(route('tutores.vincular', $p2), ['tutor_id' => $propio->id, 'parentesco' => 'Abuela'])->assertSessionHasErrors('tutor_id');
    }

    public function test_cambiar_datos_de_un_tutor_compartido_exige_confirmacion(): void
    {
        $admin = $this->usuario(['administrativo']);
        $p1 = $this->paciente($admin);
        $p2 = $this->paciente($admin);
        $tutor = $p1->tutores->first();
        $this->actingAs($admin)->post(route('tutores.vincular', $p2), ['tutor_id' => $tutor->id, 'parentesco' => 'Madre']);

        $datos = ['nombre' => $tutor->nombre, 'apellido_paterno' => $tutor->apellido_paterno, 'parentesco' => 'Madre', 'telefono_celular' => '5598765432'];
        $this->get(route('pacientes.show', [$p1, 'pestana' => 'tutores']))->assertSee('vinculado a 2 expedientes');
        $this->put(route('tutores.update', [$p1, $tutor]), $datos)->assertSessionHasErrors('confirmar_compartido');
        $this->assertNotSame('5598765432', $tutor->fresh()->telefono_celular);
        $this->put(route('tutores.update', [$p1, $tutor]), $datos + ['confirmar_compartido' => 1])->assertSessionHasNoErrors();
        $this->assertSame('5598765432', $tutor->fresh()->telefono_celular);
        $this->assertDatabaseHas('auditoria_movimientos', ['accion' => 'actualizar_tutor']);
    }
}