<?php

namespace Tests\Feature;

use App\Mail\RestablecerContrasena;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\DosFactores;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Tests\TestCase;

class RecuperacionYDosFactoresTest extends TestCase
{
    private const GENERICO = 'Si el correo corresponde a una cuenta activa';

    public function test_envia_el_enlace_solo_a_cuentas_activas_con_el_mismo_mensaje_para_todos(): void
    {
        Mail::fake();
        $activa = $this->usuario(['terapeuta'], ['correo' => 'activa@prueba.mx']);
        $this->usuario(['terapeuta'], ['correo' => 'suspendida@prueba.mx', 'estado' => 'suspendida']);

        foreach (['activa@prueba.mx', 'suspendida@prueba.mx', 'noexiste@prueba.mx'] as $correo) {
            $this->post(route('password.email'), ['correo' => $correo])->assertSessionHas('exito', fn ($m) => str_starts_with($m, self::GENERICO));
        }
        Mail::assertSent(RestablecerContrasena::class, 1);
        Mail::assertSent(RestablecerContrasena::class, fn ($m) => $m->hasTo('activa@prueba.mx'));
        $this->get(route('login'))->assertSee('¿Olvidaste tu contraseña?');
    }

    public function test_root_no_se_recupera_por_correo(): void
    {
        Mail::fake();
        $root = new Usuario(['correo' => 'root@prueba.mx']);
        $root->contrasena = 'Root#Clave2026x';
        $root->estado = 'activa';
        $root->save();
        $root->roles()->attach(Rol::where('clave', 'root')->value('id'), ['asignado_en' => now()]);

        $this->post(route('password.email'), ['correo' => 'root@prueba.mx'])->assertSessionHas('exito');
        Mail::assertNothingSent();
    }

    public function test_restablecer_con_el_token_cambia_la_contrasena_y_cierra_sesiones(): void
    {
        $u = $this->usuario(['terapeuta'], ['correo' => 'rosa@prueba.mx']);
        DB::table('sessions')->insert(['id' => 'abierta', 'user_id' => $u->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
        $token = Password::broker()->createToken($u);

        $this->get(route('password.reset', ['token' => $token, 'correo' => $u->correo]))->assertOk()->assertSee('Nueva contraseña');
        $this->post(route('password.update'), ['token' => $token, 'correo' => $u->correo, 'contrasena' => 'NuevaClave2026', 'contrasena_confirmation' => 'NuevaClave2026'])
            ->assertRedirect(route('login'));
        $this->assertDatabaseMissing('sessions', ['id' => 'abierta']);
        $this->post(route('login.store'), ['correo' => 'rosa@prueba.mx', 'contrasena' => 'NuevaClave2026'])->assertRedirect(route('panel'));
        $this->post(route('logout'));
        $this->post(route('password.update'), ['token' => $token, 'correo' => $u->correo, 'contrasena' => 'OtraClave20260', 'contrasena_confirmation' => 'OtraClave20260'])
            ->assertSessionHasErrors('correo');
    }

    public function test_un_token_invalido_no_consume_el_enlace_valido(): void
    {
        $u = $this->usuario(['terapeuta'], ['correo' => 'token@prueba.mx']);
        $token = Password::broker()->createToken($u);
        $repositorio = Password::broker()->getRepository();

        $this->post(route('password.update'), ['token' => 'falso', 'correo' => $u->correo, 'contrasena' => 'NuevaClave2026', 'contrasena_confirmation' => 'NuevaClave2026'])
            ->assertSessionHasErrors('correo');

        $this->assertTrue($repositorio->exists($u, $token));
    }

    public function test_coordinador_activa_el_segundo_factor_y_se_le_pide_al_entrar(): void
    {
        $t = app(DosFactores::class);
        $coord = $this->usuario(['coordinador'], ['correo' => 'coord@prueba.mx']);
        $this->actingAs($coord)->get(route('perfil.dos_factores'))->assertOk()->assertSee('Paso 1');
        $secreto = session('dos_factores.propuesto');

        $this->post(route('perfil.dos_factores.activar'), ['codigo' => '000000', 'contrasena' => self::CLAVE])->assertSessionHasErrors('codigo');
        $this->post(route('perfil.dos_factores.activar'), ['codigo' => $t->codigo($secreto), 'contrasena' => self::CLAVE])->assertSessionHasNoErrors();
        $this->assertTrue($coord->fresh()->tieneDosFactores());
        $codigos = session('dos_factores.codigos');
        $this->assertCount(8, $codigos);

        $this->post(route('logout'));
        $this->post(route('login.store'), ['correo' => 'coord@prueba.mx', 'contrasena' => self::CLAVE])->assertRedirect(route('login.verificacion'));
        // Un código de recuperación sirve una vez.
        $this->post(route('login.verificar'), ['codigo' => $codigos[0]])->assertRedirect(route('panel'));
        $this->assertCount(7, $coord->fresh()->dos_factores_recuperacion);

        $this->actingAs($this->usuario(['terapeuta']))->get(route('perfil.dos_factores'))->assertForbidden();
    }
}
