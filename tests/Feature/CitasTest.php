<?php

namespace Tests\Feature;

use App\Models\Cita;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class CitasTest extends TestCase
{
    private function payload($p, $resp, array $extra = []): array
    {
        return array_merge([
            'paciente_id' => $p->id, 'area_clinica_id' => $this->area(), 'fecha' => now()->addDays(3)->toDateString(),
            'hora_inicio' => '10:00', 'hora_fin' => '11:00', 'responsable_id' => $resp->id,
        ], $extra);
    }

    public function test_administrativo_agenda_y_terapeuta_queda_asignado_y_notificado(): void
    {
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['terapeuta']);
        $p = $this->paciente($admin);
        $this->actingAs($admin)->postJson(route('citas.store'), $this->payload($p, $t))->assertCreated();

        $this->assertDatabaseHas('terapeuta_paciente', ['paciente_id' => $p->id, 'usuario_id' => $t->id, 'estado' => 'activa']);
        $this->assertDatabaseHas('notificaciones', ['usuario_id' => $t->id, 'tipo' => 'cita.asignada']);
        $this->assertDatabaseHas('historial_estados_cita', ['estado_nuevo' => 'programada']);
    }

    public function test_no_permite_empalmes_de_terapeuta_coterapeuta_ni_paciente(): void
    {
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['terapeuta']);
        $t2 = $this->usuario(['terapeuta']);
        $co = $this->usuario(['co_terapeuta']);
        $p1 = $this->paciente($admin);
        $p2 = $this->paciente($admin);
        $p3 = $this->paciente($admin);
        $this->actingAs($admin)->postJson(route('citas.store'), $this->payload($p1, $t, ['coterapeuta_id' => $co->id, 'requiere_coterapeuta' => true]))->assertCreated();

        // Mismo responsable a la misma hora
        $this->postJson(route('citas.store'), $this->payload($p2, $t, ['hora_inicio' => '10:30', 'hora_fin' => '11:30']))->assertJsonValidationErrors('responsable_id');
        // El co-terapeuta ya está ocupado (aunque ahora sería co-terapeuta de otra cita)
        $this->postJson(route('citas.store'), $this->payload($p2, $t2, ['coterapeuta_id' => $co->id, 'requiere_coterapeuta' => true]))->assertJsonValidationErrors('coterapeuta_id');
        // El paciente ya tiene cita
        $this->postJson(route('citas.store'), $this->payload($p1, $t2))->assertJsonValidationErrors('paciente_id');
        // Horario contiguo sí se permite
        $this->postJson(route('citas.store'), $this->payload($p3, $t, ['hora_inicio' => '11:00', 'hora_fin' => '12:00']))->assertCreated();
    }

    public function test_la_base_de_datos_impide_empalmes_aunque_se_omita_la_aplicacion(): void
    {
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['terapeuta']);
        $c1 = $this->cita($admin, $this->paciente($admin), $t);
        $c2 = $this->cita($admin, $this->paciente($admin), $this->usuario(['terapeuta']), null, $c1->inicia_en->copy()->addHours(3));

        $this->expectException(QueryException::class);
        DB::table('participantes_cita')->insert(['cita_id' => $c2->id, 'usuario_id' => $t->id, 'papel' => 'co_terapeuta', 'rango_tiempo' => '[2000-01-01,2000-01-02)', 'created_at' => now(), 'updated_at' => now()]);
        // rango_tiempo lo recalcula el trigger con el horario real de la cita: aquí no hay empalme…
        DB::table('citas')->where('id', $c2->id)->update(['inicia_en' => $c1->inicia_en, 'termina_en' => $c1->termina_en]); // …y aquí sí
    }

    public function test_valida_horarios_invalidos_y_pasados(): void
    {
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['terapeuta']);
        $p = $this->paciente($admin);
        $this->actingAs($admin)->postJson(route('citas.store'), $this->payload($p, $t, ['hora_inicio' => '11:00', 'hora_fin' => '10:00']))->assertJsonValidationErrors('hora_fin');
        $this->postJson(route('citas.store'), $this->payload($p, $t, ['hora_fin' => '10:30']))->assertJsonValidationErrors('hora_fin');
        $this->postJson(route('citas.store'), $this->payload($p, $t, ['hora_fin' => '12:00']))->assertJsonValidationErrors('hora_fin');
        $this->postJson(route('citas.store'), $this->payload($p, $t, ['fecha' => now()->subDay()->toDateString()]))->assertJsonValidationErrors('fecha');
        $this->postJson(route('citas.store'), $this->payload($p, $t, ['fecha' => today()->addMonthsNoOverflow(3)->addDay()->toDateString()]))->assertJsonValidationErrors('fecha');
    }

    public function test_fecha_limite_y_duracion_de_agenda(): void
    {
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['terapeuta']);
        $p = $this->paciente($admin);
        $this->actingAs($admin)->postJson(route('citas.store'), $this->payload($p, $t, [
            'fecha' => today()->addMonthsNoOverflow(3)->toDateString(),
        ]))->assertCreated();

        $this->get(route('calendario'))->assertOk()
            ->assertSee('max="'.today()->addMonthsNoOverflow(3)->toDateString().'"', false)
            ->assertSee('id="agFin"', false)
            ->assertSee('readonly', false);
    }

    public function test_coterapeuta_no_puede_ser_responsable(): void
    {
        $admin = $this->usuario(['administrativo']);
        $co = $this->usuario(['co_terapeuta']);
        $this->actingAs($admin)->postJson(route('citas.store'), $this->payload($this->paciente($admin), $co))->assertJsonValidationErrors('responsable_id');
    }

    public function test_reagendar_conserva_la_cita_original(): void
    {
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['terapeuta']);
        $c = $this->cita($admin, $this->paciente($admin), $t);
        $this->actingAs($admin)->post(route('citas.reagendar', $c), [
            'area_clinica_id' => $this->area(), 'fecha' => now()->addDays(5)->toDateString(), 'hora_inicio' => '12:00', 'hora_fin' => '13:00',
            'responsable_id' => $t->id, 'motivo' => 'A petición del tutor',
        ])->assertRedirect();

        $this->assertSame('reagendada', $c->fresh()->estado);
        $nueva = Cita::where('reagendada_de_id', $c->id)->first();
        $this->assertSame('programada', $nueva->estado);
        // El horario original quedó libre
        $this->cita($admin, $this->paciente($admin), $t, null, $c->inicia_en);
        $this->assertSame(3, Cita::count());
    }

    public function test_asistencia_e_inasistencia(): void
    {
        $this->travelTo(now()->setTime(12, 0));
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['terapeuta']);
        $c1 = $this->cita($admin, $this->paciente($admin), $t, null, now()->subMinutes(10), historica: true);
        $c2 = $this->cita($admin, $this->paciente($admin), $this->usuario(['terapeuta']), null, now()->subMinutes(20), historica: true);
        $futura = $this->cita($admin, $this->paciente($admin), $t);

        $coord = $this->usuario(['coordinador']);

        $this->actingAs($admin)->post(route('citas.asistencia', $c1), ['asistio' => 1])->assertForbidden();
        // El responsable registra la de su propia cita; el Coordinador, la de cualquiera.
        $this->actingAs($t)->post(route('citas.asistencia', $c1), ['asistio' => 1])->assertSessionHasNoErrors();
        $this->actingAs($coord)->post(route('citas.asistencia', $c2), ['asistio' => 0])->assertSessionHasNoErrors();
        $this->assertSame('en_curso', $c1->fresh()->estado);
        $this->assertSame('inasistencia', $c2->fresh()->estado);
        $this->actingAs($coord)->post(route('citas.asistencia', $futura), ['asistio' => 1])->assertSessionHasErrors('asistencia');
        // Un especialista que no es responsable de la cita no registra su asistencia.
        $this->actingAs($t)->post(route('citas.asistencia', $c2), ['asistio' => 1])->assertForbidden();
    }

    public function test_citas_pasadas_no_se_modifican_sin_autorizacion(): void
    {
        // Hora fija: una cita de una hora creada «hace unas horas» no debe cruzar la medianoche.
        $this->travelTo(now()->setTime(12, 0));
        $admin = $this->usuario(['administrativo']);
        $t = $this->usuario(['terapeuta']);
        $c = $this->cita($admin, $this->paciente($admin), $t, null, now()->subDay(), historica: true);
        $this->actingAs($admin)->put(route('citas.update', $c), ['area_clinica_id' => $this->area(1), 'responsable_id' => $t->id])->assertForbidden();
        $this->post(route('citas.reagendar', $c->fresh()), [])->assertSessionHasErrors();
    }

    public function test_terapeutas_consultan_el_calendario_general_pero_no_agendan(): void
    {
        $t = $this->usuario(['titular']);
        $this->actingAs($t)->get('/calendario')->assertOk();
        $this->getJson(route('api.citas', ['desde' => now()->startOfMonth()->toIso8601String(), 'hasta' => now()->endOfMonth()->toIso8601String()]))->assertOk();
        $this->getJson(route('api.disponibilidad', ['inicio' => now()->toIso8601String(), 'fin' => now()->addHour()->toIso8601String()]))->assertForbidden();
    }
}
