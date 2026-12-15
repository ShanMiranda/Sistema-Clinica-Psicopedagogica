<?php

namespace Tests\Feature;

use App\Models\AuditoriaMovimiento;
use App\Models\Permiso;
use App\Models\Rol;
use App\Models\Usuario;
use App\Services\Agenda;
use App\Services\Auditoria;
use App\Services\DosFactores;
use App\Services\Sistema\Respaldos;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class RootTest extends TestCase
{
    private const CLAVE_ROOT = 'Root#Clave2026x';

    private string $secreto;

    private function root(): Usuario
    {
        $u = new Usuario(['correo' => 'root@prueba.mx']);
        $u->contrasena = self::CLAVE_ROOT;
        $u->estado = 'activa';
        $u->save();
        $u->roles()->attach(Rol::where('clave', 'root')->value('id'), ['asignado_en' => now()]);
        $t = app(DosFactores::class);
        $this->secreto = $t->generarSecreto();
        $t->activar($u, $this->secreto, $t->codigo($this->secreto));
        $this->travel(31)->seconds();

        return $u->fresh();
    }

    private function codigo(): string
    {
        return app(DosFactores::class)->codigo($this->secreto);
    }


    private function entrarComoRoot(bool $confirmar = false): Usuario
    {
        $root = Usuario::where('correo', 'root@prueba.mx')->first() ?? $this->root();
        if (auth()->check()) {
            auth()->logout();
        }
        $this->post(route('login.store'), ['correo' => $root->correo, 'contrasena' => self::CLAVE_ROOT])->assertRedirect(route('login.verificacion'));
        $this->post(route('login.verificar'), ['codigo' => $this->codigo()])->assertRedirect(route('sistema.panel'));
        if ($confirmar) {
            $this->travel(31)->seconds();
            $this->post(route('sistema.confirmar.guardar'), ['contrasena' => self::CLAVE_ROOT, 'codigo' => $this->codigo()])->assertSessionHasNoErrors();
        }

        return $root;
    }

    // ---Base de datos

    public function test_la_base_de_datos_impone_una_sola_cuenta_root_sin_otros_roles(): void
    {
        $root = $this->root();
        $otro = $this->usuario(['terapeuta']);
        $rolRoot = Rol::where('clave', 'root')->value('id');

        $this->assertThrows(fn () => DB::transaction(fn () => $otro->roles()->attach($rolRoot, ['asignado_en' => now()])), QueryException::class, 'Solo puede existir una cuenta Root');
        $this->assertThrows(fn () => DB::transaction(fn () => $root->roles()->attach(Rol::where('clave', 'coordinador')->value('id'), ['asignado_en' => now()])), QueryException::class, 'no puede tener otros roles');
        $this->assertThrows(fn () => DB::transaction(fn () => $root->roles()->detach($rolRoot)), QueryException::class, 'no puede perder su rol');
        $this->assertThrows(fn () => DB::transaction(fn () => $root->delete()), QueryException::class, 'no se puede eliminar');
        $this->assertThrows(fn () => DB::transaction(fn () => $root->forceFill(['estado' => 'suspendida'])->save()), QueryException::class, 'consola del servidor');
        $this->assertThrows(fn () => DB::transaction(fn () => Rol::where('clave', 'coordinador')->first()->permisos()->attach(Permiso::where('clave', 'sistema.panel')->value('id'))), QueryException::class, 'solo pertenecen al rol Root');
        $this->assertThrows(fn () => DB::transaction(fn () => Rol::where('clave', 'root')->first()->permisos()->attach(Permiso::where('clave', 'pacientes.ver_todos')->value('id'))), QueryException::class, 'solo tiene permisos técnicos');

        // El rol Root solo tiene permisos sistema.* y ningún permiso clínico.
        $this->assertSame(10, $root->clavesPermisos()->count());
        $this->assertTrue($root->clavesPermisos()->every(fn ($p) => str_starts_with($p, 'sistema.')));
        $this->assertFalse($root->tienePermiso('expediente_clinico.ver_todos'));
    }

    // --- Acceso

    public function test_root_entra_con_contrasena_y_segundo_factor_y_los_fallos_se_auditan(): void
    {
        $root = $this->root();
        $this->post(route('login.store'), ['correo' => $root->correo, 'contrasena' => 'incorrecta'])->assertSessionHasErrors('correo');
        $this->assertDatabaseHas('auditoria_movimientos', ['accion' => 'login_fallido', 'usuario_id' => $root->id, 'resultado' => 'fallo']);

        $this->post(route('login.store'), ['correo' => $root->correo, 'contrasena' => self::CLAVE_ROOT])->assertRedirect(route('login.verificacion'));
        $this->assertGuest();
        $this->post(route('login.verificar'), ['codigo' => '000000'])->assertSessionHasErrors('codigo');
        $this->assertSame(2, AuditoriaMovimiento::where('accion', 'login_fallido')->count());

        $codigo = $this->codigo();
        $this->post(route('login.verificar'), ['codigo' => $codigo])->assertRedirect(route('sistema.panel'));
        $this->assertAuthenticatedAs($root);
        $this->get(route('sistema.panel'))->assertOk()->assertSee('Consola técnica')->assertSee('Panel técnico');

        $this->post(route('logout'));
        $this->post(route('login.store'), ['correo' => $root->correo, 'contrasena' => self::CLAVE_ROOT]);
        $this->post(route('login.verificar'), ['codigo' => $codigo])->assertSessionHasErrors('codigo');
    }

    public function test_los_fallos_de_otras_cuentas_no_se_auditan(): void
    {
        $this->usuario(['terapeuta'], ['correo' => 'ana@prueba.mx']);
        $this->post(route('login.store'), ['correo' => 'ana@prueba.mx', 'contrasena' => 'incorrecta'])->assertSessionHasErrors();
        $this->assertSame(0, AuditoriaMovimiento::where('accion', 'login_fallido')->count());
    }

    public function test_root_no_entra_a_la_clinica_y_el_coordinador_no_entra_a_la_consola(): void
    {
        $this->entrarComoRoot();
        $this->get(route('panel'))->assertRedirect(route('sistema.panel'));
        $this->get(route('pacientes.index'))->assertRedirect(route('sistema.panel'));
        $this->post(route('pacientes.store'), [])->assertForbidden();
        $this->getJson(route('api.citas', ['desde' => now()->toDateString(), 'hasta' => now()->addDay()->toDateString()]))->assertForbidden();
        $this->post(route('logout'));

        $coord = $this->usuario(['coordinador']);
        $this->actingAs($coord)->get(route('sistema.panel'))->assertForbidden();
        $this->assertDatabaseHas('auditoria_movimientos', ['accion' => 'acceso_denegado', 'usuario_id' => $coord->id, 'resultado' => 'denegado']);
    }

    public function test_root_no_aparece_en_la_clinica(): void
    {
        $root = $this->root();
        $coord = $this->usuario(['coordinador']);
        $this->actingAs($coord)->get(route('personal.index'))->assertOk()->assertDontSee('root@prueba.mx');
        $this->get(route('personal.show', $root->id))->assertNotFound();
        $this->get(route('personal.create'))->assertOk()->assertDontSee('>Root<', false);
        $this->assertFalse(app(Agenda::class)->especialistas()->contains('id', $root->id));
        $this->assertNotContains(Rol::where('clave', 'root')->value('id'), Rol::idsAsignablesPor($coord));
    }

    public function test_solo_root_asigna_el_rol_de_coordinador(): void
    {
        $coord = $this->usuario(['coordinador']);
        $t = $this->usuario(['terapeuta']);
        $idCoord = Rol::where('clave', 'coordinador')->value('id');
        $idTer = Rol::where('clave', 'terapeuta')->value('id');

        $this->actingAs($coord)->put(route('personal.roles', $t), ['roles' => [$idTer, $idCoord]])->assertSessionHasErrors('roles');
        $this->assertFalse($t->fresh()->esCoordinador());
        $this->put(route('personal.roles', $t), ['roles' => [$idTer, Rol::where('clave', 'titular')->value('id')]])->assertSessionHasNoErrors();
        $this->assertTrue($t->fresh()->tieneRol('titular'));
        $this->post(route('logout'));

        $this->entrarComoRoot();
        $this->post(route('sistema.coordinadores.elevar'), ['usuario_id' => $t->id, 'justificacion' => 'Nueva coordinadora de la clínica'])->assertRedirect(route('sistema.confirmar'));
        $this->assertFalse($t->fresh()->esCoordinador());
        $this->travel(31)->seconds();
        $this->post(route('sistema.confirmar.guardar'), ['contrasena' => self::CLAVE_ROOT, 'codigo' => $this->codigo()])->assertSessionHasNoErrors();
        $this->post(route('sistema.coordinadores.elevar'), ['usuario_id' => $t->id, 'justificacion' => 'Nueva coordinadora de la clínica'])->assertSessionHasNoErrors();
        $this->assertTrue($t->fresh()->esCoordinador());
        $this->assertDatabaseHas('auditoria_movimientos', ['modulo' => 'sistema', 'accion' => 'asignar_roles', 'auditable_id' => $t->id]);
    }

    public function test_root_crea_coordinador_con_contrasena_temporal(): void
    {
        $this->usuario(['coordinador']);
        $this->entrarComoRoot(confirmar: true);
        $r = $this->post(route('sistema.coordinadores.store'), ['correo' => 'nueva@prueba.mx', 'nombre' => 'Lucía', 'apellido_paterno' => 'Vega'])->assertSessionHasNoErrors();
        $nueva = Usuario::where('correo', 'nueva@prueba.mx')->firstOrFail();
        $this->assertTrue($nueva->esCoordinador());
        $this->assertTrue($nueva->debe_cambiar_contrasena);
        $this->assertNull($nueva->contrasena_seguridad);
        $temporal = session('sistema.temporal')['contrasena'];
        $this->get(route('sistema.coordinadores'))->assertSee($temporal);
        // La contraseña temporal nunca queda en la auditoría.
        $this->assertSame(0, AuditoriaMovimiento::where('valores_nuevos', 'like', "%{$temporal}%")->count());
    }

    public function test_inactividad_de_15_minutos_cierra_la_sesion_root(): void
    {
        $this->entrarComoRoot();
        $this->travel(16)->minutes();
        $this->get(route('sistema.cuentas'))->assertRedirect(route('login'));
        $this->assertGuest();
    }

    public function test_sesion_unica_para_root(): void
    {
        $root = $this->root();
        DB::table('sessions')->insert(['id' => 'otra-sesion', 'user_id' => $root->id, 'payload' => '', 'last_activity' => now()->getTimestamp()]);
        $this->entrarComoRoot();
        $this->assertDatabaseMissing('sessions', ['id' => 'otra-sesion']);
    }

    // --- Consola sin datos clínicos

    public function test_las_pantallas_de_la_consola_no_muestran_datos_clinicos(): void
    {
        $coord = $this->usuario(['coordinador']);
        $p = $this->paciente($coord, ['nombre' => 'Zacarías', 'apellido_paterno' => 'Confidencial']);
        Auditoria::registrar('consultar', 'bitacora', "Consulta de la bitácora de {$p->nombre_completo}", $p, null, ['objetivo' => 'Dato clínico reservado']);
        Log::error('Fallo al guardar el paciente "Zacarías Confidencial" (Connection: pgsql, SQL: insert into pacientes values (\'Zacarías\'))');

        $this->entrarComoRoot();
        foreach (['sistema.panel', 'sistema.cuentas', 'sistema.coordinadores', 'sistema.roles', 'sistema.auditoria', 'sistema.eventos', 'sistema.estado', 'sistema.respaldos', 'sistema.configuracion', 'sistema.mantenimiento', 'sistema.cuenta'] as $ruta) {
            $this->get(route($ruta))->assertOk()->assertDontSee('Zacarías')->assertDontSee('Dato clínico reservado');
        }
        $this->get(route('sistema.auditoria'))->assertSee('Reservada a la coordinación')->assertSee('Paciente #'.$p->id);
        $this->get(route('sistema.eventos'))->assertSee('Fallo al guardar el paciente');
    }

    public function test_configuracion_global_cierra_el_registro_y_publica_un_aviso(): void
    {
        $this->entrarComoRoot(confirmar: true);
        $this->put(route('sistema.configuracion.guardar'), ['registro_publico_activo' => 0, 'aviso_global' => 'Mantenimiento el sábado a las 20:00', 'respaldos_retencion_dias' => 15, 'root_inactividad_minutos' => 10])
            ->assertSessionHasNoErrors();
        $this->post(route('logout'));

        $this->get(route('registro'))->assertOk()->assertSee('Registro no disponible');
        $this->post(route('registro.store'), $this->datosRegistro())->assertForbidden();
        $this->actingAs($this->usuario(['terapeuta']))->get(route('panel'))->assertSee('Mantenimiento el sábado a las 20:00');
    }

    public function test_respaldo_se_crea_verifica_y_detecta_alteraciones(): void
    {
        $dir = sys_get_temp_dir().'/respaldos-prueba-'.uniqid();
        config(['clinica.respaldos_ruta' => $dir]);
        try {
            $this->entrarComoRoot(confirmar: true);
            $this->post(route('sistema.respaldos.crear'))->assertSessionHas('exito');
            $r = app(Respaldos::class)->listar()[0];
            $this->assertTrue($r['verificacion']['correcto']);
            $this->assertFileExists("{$dir}/{$r['nombre']}/base.dump");
            $this->get(route('sistema.respaldos'))->assertSee($r['nombre'])->assertSee('Correcta');

            file_put_contents("{$dir}/{$r['nombre']}/archivos.tar.gz", 'alterado', FILE_APPEND);
            $this->post(route('sistema.respaldos.verificar', $r['nombre']))->assertSessionHas('error');
            $this->assertFalse(app(Respaldos::class)->describir($r['nombre'])['verificacion']['correcto']);
        } finally {
            File::deleteDirectory($dir);
        }
    }

    public function test_tareas_de_mantenimiento(): void
    {
        $this->entrarComoRoot(confirmar: true);
        DB::table('sessions')->insert(['id' => 'vencida', 'user_id' => null, 'payload' => '', 'last_activity' => now()->subDays(2)->getTimestamp()]);
        $this->post(route('sistema.mantenimiento.ejecutar', 'sesiones'))->assertSessionHas('exito');
        $this->assertDatabaseMissing('sessions', ['id' => 'vencida']);
        $this->post(route('sistema.mantenimiento.ejecutar', 'integridad'))->assertSessionHas('exito', fn ($m) => str_contains($m, 'Verificación terminada'));
        $this->get(route('sistema.mantenimiento'))->assertOk();
        $this->post(route('sistema.mantenimiento.ejecutar', 'inexistente'))->assertNotFound();
        $this->assertSame(2, AuditoriaMovimiento::where('accion', 'mantenimiento')->count());
    }

    // ---Consola del servidor

    public function test_crear_root_desde_la_consola_y_negarse_si_ya_existe(): void
    {
        $t = app(DosFactores::class);
        $this->mock(DosFactores::class, function ($m) use ($t) {
            $m->shouldReceive('generarSecreto')->andReturn('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP');
            $m->shouldReceive('claveLegible')->andReturnUsing(fn ($s) => $t->claveLegible($s));
            $m->shouldReceive('enlaceOtpauth')->andReturnUsing(fn ($c, $s) => $t->enlaceOtpauth($c, $s));
            $m->shouldReceive('pasoValido')->andReturnUsing(fn ($s, $c) => $t->pasoValido($s, $c));
            $m->shouldReceive('activar')->andReturnUsing(fn ($u, $s, $c) => $t->activar($u, $s, $c));
        });
        $this->artisan('clinica:crear-root', ['--correo' => 'tecnico@prueba.mx'])
            ->expectsQuestion('Contraseña (mínimo 12 caracteres, mayúsculas, minúsculas, números y símbolos)', self::CLAVE_ROOT)
            ->expectsQuestion('Confirma la contraseña', self::CLAVE_ROOT)
            ->expectsQuestion('Escribe el código de 6 dígitos que muestra la aplicación', $t->codigo('JBSWY3DPEHPK3PXPJBSWY3DPEHPK3PXP'))
            ->expectsOutputToContain('Cuenta Root creada')
            ->assertSuccessful();
        $root = Usuario::where('correo', 'tecnico@prueba.mx')->firstOrFail();
        $this->assertTrue($root->esRoot());
        $this->assertTrue($root->tieneDosFactores());
        $this->assertCount(8, $root->dos_factores_recuperacion);

        $this->artisan('clinica:crear-root', ['--correo' => 'otro@prueba.mx'])->expectsOutputToContain('Ya existe una cuenta Root')->assertFailed();
    }

    public function test_recuperacion_root_desde_la_consola_bloquea_y_desbloquea(): void
    {
        $root = $this->root();
        $this->artisan('clinica:root-recuperar', ['accion' => 'bloquear'])->expectsQuestion('Justificación (quién la solicita y por qué)', 'corto')->assertFailed();
        $this->artisan('clinica:root-recuperar', ['accion' => 'bloquear', '--justificacion' => 'Sospecha de acceso indebido'])->assertSuccessful();
        $this->assertSame('suspendida', $root->fresh()->estado);
        $this->post(route('login.store'), ['correo' => $root->correo, 'contrasena' => self::CLAVE_ROOT])->assertSessionHas('error');

        $this->artisan('clinica:root-recuperar', ['accion' => 'desbloquear', '--justificacion' => 'Incidente revisado y cerrado'])->assertSuccessful();
        $this->assertSame('activa', $root->fresh()->estado);
        $this->assertDatabaseHas('auditoria_movimientos', ['accion' => 'bloquear_root', 'justificacion' => 'Sospecha de acceso indebido']);
    }
}