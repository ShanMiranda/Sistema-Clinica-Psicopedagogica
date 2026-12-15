<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class AccesoTest extends TestCase
{
    public function test_usuario_activo_inicia_sesion(): void
    {
        $u = $this->usuario(['terapeuta'], ['correo' => 'activa@prueba.mx']);
        $this->post('/login', ['correo' => 'activa@prueba.mx', 'contrasena' => self::CLAVE])->assertRedirect(route('panel'));
        $this->assertAuthenticatedAs($u);
        $this->assertDatabaseHas('auditoria_movimientos', ['usuario_id' => $u->id, 'accion' => 'login']);
    }

    public function test_cuentas_pendientes_y_suspendidas_no_inician_sesion(): void
    {
        $this->usuario(['terapeuta'], ['correo' => 'pend@prueba.mx', 'estado' => 'pendiente']);
        $this->usuario(['terapeuta'], ['correo' => 'susp@prueba.mx', 'estado' => 'suspendida']);

        $this->post('/login', ['correo' => 'pend@prueba.mx', 'contrasena' => self::CLAVE])->assertSessionHas('error');
        $this->post('/login', ['correo' => 'susp@prueba.mx', 'contrasena' => self::CLAVE])->assertSessionHas('error');
        $this->assertGuest();
    }

    public function test_contrasena_incorrecta_no_autentica(): void
    {
        $this->usuario(['terapeuta'], ['correo' => 'x@prueba.mx']);
        $this->post('/login', ['correo' => 'x@prueba.mx', 'contrasena' => 'otra'])->assertSessionHasErrors('correo');
        $this->assertGuest();
    }

    public function test_suspension_surte_efecto_en_la_siguiente_peticion(): void
    {
        $u = $this->usuario(['terapeuta']);
        $this->actingAs($u)->get('/panel')->assertOk();
        DB::table('usuarios')->where('id', $u->id)->update(['estado' => 'suspendida']);
        $this->actingAs($u->fresh())->get('/panel')->assertRedirect(route('login'));
    }

    public function test_coordinador_sin_contrasena_de_seguridad_debe_definirla(): void
    {
        $c = $this->usuario(['coordinador']);
        $c->forceFill(['contrasena_seguridad' => null])->save();
        $this->actingAs($c->fresh())->get('/panel')->assertRedirect(route('cuenta.seguridad'));
    }

    public function test_invitado_es_redirigido_al_login(): void
    {
        $this->get('/panel')->assertRedirect(route('login'));
        $this->get('/pacientes')->assertRedirect(route('login'));
    }

    public function test_paginas_autenticadas_envian_cabeceras_de_seguridad(): void
    {
        $r = $this->actingAs($this->usuario(['terapeuta']))->get('/panel');
        $r->assertHeader('X-Frame-Options', 'DENY');
        $this->assertStringContainsString("script-src 'self'", $r->headers->get('Content-Security-Policy'));
        $this->assertStringContainsString('no-store', $r->headers->get('Cache-Control'));
        // H-09: la CSP coincide con DENY. H-05: sin dominios de fuentes externos.
        $this->assertStringContainsString("frame-ancestors 'none'", $r->headers->get('Content-Security-Policy'));
        $this->assertStringNotContainsString('fonts.g', $r->headers->get('Content-Security-Policy'));
        $r->assertDontSee('fonts.googleapis.com')->assertSee('css/fuentes.css', false);
        // H-04: las URL que usa app.js vienen de route().
        $r->assertSee('<meta name="url-notificaciones-resumen" content="'.route('notificaciones.resumen').'">', false);
        $this->assertFileExists(public_path('fonts/dm-sans-latin-400-normal.woff2'));
    }
}