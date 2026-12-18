<?php

use App\Http\Controllers\AjustesController;
use App\Http\Controllers\Api\CalendarioApiController;
use App\Http\Controllers\AuditoriaController;
use App\Http\Controllers\Auth\CuentaController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\RecuperacionController;
use App\Http\Controllers\Auth\RegistroController;
use App\Http\Controllers\AutorizacionController;
use App\Http\Controllers\BitacoraController;
use App\Http\Controllers\CalendarioController;
use App\Http\Controllers\CitaController;
use App\Http\Controllers\ContactoEmergenciaController;
use App\Http\Controllers\CuestionarioController;
use App\Http\Controllers\DocumentoPersonalController;
use App\Http\Controllers\DosFactoresController;
use App\Http\Controllers\EvaluacionController;
use App\Http\Controllers\NotificacionController;
use App\Http\Controllers\PacienteController;
use App\Http\Controllers\PanelController;
use App\Http\Controllers\PerfilController;
use App\Http\Controllers\PersonalController;
use App\Http\Controllers\PlanIntervencionController;
use App\Http\Controllers\PruebaController;
use App\Http\Controllers\ReporteController;
use App\Http\Controllers\Sistema;
use App\Http\Controllers\SolicitudRegistroController;
use App\Http\Controllers\TutorController;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| Rutas públicas
|--------------------------------------------------------------------------
*/
Route::view('/', 'inicio')->name('inicio');

Route::middleware('guest')->group(function () {
    Route::get('/login', [LoginController::class, 'create'])->name('login');
    Route::post('/login', [LoginController::class, 'store'])->middleware('throttle:10,1')->name('login.store');
    Route::get('/login/verificacion', [LoginController::class, 'verificacion'])->name('login.verificacion');
    Route::post('/login/verificacion', [LoginController::class, 'verificar'])->middleware('throttle:10,1')->name('login.verificar');
    Route::get('/registro', [RegistroController::class, 'create'])->middleware('registro.abierto')->name('registro');
    Route::post('/registro', [RegistroController::class, 'store'])->middleware(['throttle:5,10', 'registro.abierto'])->name('registro.store');
    Route::get('/registro/enviado', [RegistroController::class, 'enviado'])->name('registro.enviado');

    // Recuperación de la contraseña de acceso por correo (solo cuentas activas; Root no)
    Route::get('/recuperar-contrasena', [RecuperacionController::class, 'create'])->name('password.request');
    Route::post('/recuperar-contrasena', [RecuperacionController::class, 'enviar'])->middleware('throttle:5,10')->name('password.email');
    Route::get('/restablecer-contrasena/{token}', [RecuperacionController::class, 'editar'])->name('password.reset');
    Route::post('/restablecer-contrasena', [RecuperacionController::class, 'restablecer'])->middleware('throttle:10,10')->name('password.update');
});

Route::post('/logout', [LoginController::class, 'destroy'])->middleware('auth')->name('logout');

/*
|--------------------------------------------------------------------------
| Rutas autenticadas (cuenta activa). Cada grupo valida permisos en backend.
|--------------------------------------------------------------------------
*/
Route::middleware(['auth', 'cuenta.activa', 'clinica'])->group(function () {

    // Pasos de seguridad obligatorios
    Route::get('/cuenta/contrasena', [CuentaController::class, 'contrasena'])->name('cuenta.contrasena');
    Route::post('/cuenta/contrasena', [CuentaController::class, 'guardarContrasena'])->name('cuenta.contrasena.guardar');
    Route::get('/cuenta/seguridad', [CuentaController::class, 'seguridad'])->name('cuenta.seguridad');
    Route::post('/cuenta/seguridad', [CuentaController::class, 'guardarSeguridad'])->name('cuenta.seguridad.guardar');

    Route::get('/panel', PanelController::class)->middleware('permiso:panel.ver')->name('panel');
    Route::post('/contexto', [PanelController::class, 'cambiarContexto'])->name('contexto.cambiar');

    // Mi perfil
    Route::get('/perfil', [PerfilController::class, 'show'])->name('perfil.show');
    Route::put('/perfil', [PerfilController::class, 'update'])->name('perfil.update');
    Route::post('/perfil/tema', [PerfilController::class, 'tema'])->name('perfil.tema');
    Route::post('/perfil/foto', [PerfilController::class, 'guardarFoto'])->name('perfil.foto.guardar');
    Route::delete('/perfil/foto', [PerfilController::class, 'eliminarFoto'])->name('perfil.foto.eliminar');
    Route::post('/perfil/documentos', [DocumentoPersonalController::class, 'storePropio'])->name('perfil.documentos.store');
    Route::post('/perfil/datos-personales', [PerfilController::class, 'solicitarCorreccion'])->name('perfil.datos.solicitar');
    Route::get('/perfil/dos-factores', [DosFactoresController::class, 'show'])->name('perfil.dos_factores');
    Route::post('/perfil/dos-factores/activar', [DosFactoresController::class, 'activar'])->middleware('throttle:6,1')->name('perfil.dos_factores.activar');
    Route::post('/perfil/dos-factores/desactivar', [DosFactoresController::class, 'desactivar'])->middleware('throttle:6,1')->name('perfil.dos_factores.desactivar');
    Route::post('/perfil/dos-factores/codigos', [DosFactoresController::class, 'codigos'])->middleware('throttle:6,1')->name('perfil.dos_factores.codigos');
    // Contactos de emergencia: el propio colaborador o la coordinación (se autoriza en el controlador).
    Route::post('/personal/{usuario}/contactos-emergencia', [ContactoEmergenciaController::class, 'store'])->name('contactos.store');
    Route::put('/contactos-emergencia/{contacto}', [ContactoEmergenciaController::class, 'update'])->name('contactos.update');
    Route::delete('/contactos-emergencia/{contacto}', [ContactoEmergenciaController::class, 'destroy'])->name('contactos.destroy');
    Route::get('/personal/{usuario}/foto', [PerfilController::class, 'foto'])->name('perfil.foto');

    // Notificaciones
    Route::get('/notificaciones', [NotificacionController::class, 'index'])->name('notificaciones.index');
    Route::get('/notificaciones/resumen', [NotificacionController::class, 'resumen'])->name('notificaciones.resumen');
    Route::post('/notificaciones/leer-todas', [NotificacionController::class, 'leerTodas'])->name('notificaciones.leer_todas');
    Route::post('/notificaciones/{notificacion}/abrir', [NotificacionController::class, 'abrir'])->name('notificaciones.abrir');

    // Personal y solicitudes (Coordinador)
    Route::middleware('permiso:personal.ver')->group(function () {
        Route::get('/personal', [PersonalController::class, 'index'])->name('personal.index');
        Route::get('/personal/nuevo', [PersonalController::class, 'create'])->middleware('permiso:personal.gestionar')->name('personal.create');
        Route::post('/personal', [PersonalController::class, 'store'])->middleware('permiso:personal.gestionar')->name('personal.store');
        Route::get('/personal/{usuario}', [PersonalController::class, 'show'])->name('personal.show');
        Route::get('/personal/{usuario}/editar', [PersonalController::class, 'edit'])->middleware('permiso:personal.gestionar')->name('personal.edit');
        Route::put('/personal/{usuario}', [PersonalController::class, 'update'])->middleware('permiso:personal.gestionar')->name('personal.update');
        Route::post('/personal/{usuario}/identidad', [PersonalController::class, 'identidad'])->middleware('permiso:personal.gestionar')->name('personal.identidad');
        Route::put('/personal/{usuario}/roles', [PersonalController::class, 'roles'])->middleware('permiso:personal.roles')->name('personal.roles');
        Route::post('/personal/{usuario}/suspender', [PersonalController::class, 'suspender'])->middleware('permiso:personal.suspender')->name('personal.suspender');
        Route::post('/personal/{usuario}/reactivar', [PersonalController::class, 'reactivar'])->middleware('permiso:personal.suspender')->name('personal.reactivar');
        Route::post('/personal/{usuario}/restablecer', [PersonalController::class, 'restablecer'])->middleware('permiso:personal.gestionar')->name('personal.restablecer');
        Route::post('/personal/{usuario}/documentos', [DocumentoPersonalController::class, 'store'])->middleware('permiso:personal.documentos.gestionar')->name('documentos.store');
        Route::post('/personal/{usuario}/documentos/aprobar-lote', [DocumentoPersonalController::class, 'aprobarLote'])->middleware('permiso:personal.documentos.gestionar')->name('documentos.aprobar-lote');
        Route::post('/documentos/{documento}/aprobar', [DocumentoPersonalController::class, 'aprobar'])->middleware('permiso:personal.documentos.gestionar')->name('documentos.aprobar');
        Route::post('/documentos/{documento}/rechazar', [DocumentoPersonalController::class, 'rechazar'])->middleware('permiso:personal.documentos.gestionar')->name('documentos.rechazar');
        Route::post('/documentos/{documento}/cancelar-aprobacion', [DocumentoPersonalController::class, 'cancelarAprobacion'])->middleware('permiso:personal.documentos.gestionar')->name('documentos.cancelar-aprobacion');
    });
    Route::get('/documentos/{documento}', [DocumentoPersonalController::class, 'show'])->name('documentos.show');

    Route::middleware('permiso:solicitudes.revisar')->group(function () {
        Route::get('/solicitudes', [SolicitudRegistroController::class, 'index'])->name('solicitudes.index');
        Route::get('/solicitudes/{solicitud}', [SolicitudRegistroController::class, 'show'])->name('solicitudes.show');
        Route::post('/solicitudes/{solicitud}/aprobar', [SolicitudRegistroController::class, 'aprobar'])->name('solicitudes.aprobar');
        Route::post('/solicitudes/{solicitud}/rechazar', [SolicitudRegistroController::class, 'rechazar'])->name('solicitudes.rechazar');
    });

    // Pacientes, tutores y expediente
    Route::get('/pacientes', [PacienteController::class, 'index'])->middleware('permiso:pacientes.ver_todos|pacientes.ver_asignados|expediente_clinico.ver_participacion')->name('pacientes.index');
    Route::get('/pacientes/nuevo', [PacienteController::class, 'create'])->middleware('permiso:pacientes.crear')->name('pacientes.create');
    Route::post('/pacientes', [PacienteController::class, 'store'])->middleware('permiso:pacientes.crear')->name('pacientes.store');
    Route::get('/pacientes/duplicados', [PacienteController::class, 'duplicados'])->middleware('permiso:pacientes.crear')->name('pacientes.duplicados');
    Route::get('/pacientes/{paciente}', [PacienteController::class, 'show'])->withTrashed()->name('pacientes.show');
    Route::get('/pacientes/{paciente}/editar', [PacienteController::class, 'edit'])->name('pacientes.edit');
    Route::put('/pacientes/{paciente}', [PacienteController::class, 'update'])->name('pacientes.update');
    Route::post('/pacientes/{paciente}/identidad', [PacienteController::class, 'identidad'])->name('pacientes.identidad');
    Route::post('/pacientes/{paciente}/estado', [PacienteController::class, 'estado'])->withTrashed()->name('pacientes.estado');
    Route::post('/pacientes/{paciente}/asignaciones', [PacienteController::class, 'asignar'])->name('pacientes.asignar');
    Route::post('/asignaciones/{asignacion}/finalizar', [PacienteController::class, 'finalizarAsignacion'])->name('asignaciones.finalizar');
    Route::get('/pacientes/{paciente}/seguimiento', [BitacoraController::class, 'seguimiento'])->withTrashed()->name('pacientes.seguimiento');

    Route::get('/tutores/buscar', [TutorController::class, 'buscar'])->middleware('permiso:pacientes.crear|pacientes.editar')->name('tutores.buscar');
    Route::post('/pacientes/{paciente}/tutores', [TutorController::class, 'store'])->name('tutores.store');
    Route::post('/pacientes/{paciente}/tutores/vincular', [TutorController::class, 'vincular'])->name('tutores.vincular');
    Route::put('/pacientes/{paciente}/tutores/{tutor}', [TutorController::class, 'update'])->name('tutores.update');
    Route::delete('/pacientes/{paciente}/tutores/{tutor}', [TutorController::class, 'destroy'])->name('tutores.destroy');

    // Cuestionario psicopedagógico inicial
    Route::post('/pacientes/{paciente}/plan-intervencion', [PlanIntervencionController::class, 'store'])->name('planes.store');
    Route::get('/pacientes/{paciente}/plan-intervencion/{plan}', [PlanIntervencionController::class, 'ver'])->name('planes.ver');
    Route::get('/pacientes/{paciente}/cuestionario/nuevo', [CuestionarioController::class, 'create'])->name('cuestionarios.create');
    Route::post('/pacientes/{paciente}/cuestionario', [CuestionarioController::class, 'store'])->name('cuestionarios.store');
    Route::get('/cuestionarios/{cuestionario}', [CuestionarioController::class, 'show'])->name('cuestionarios.show');
    Route::get('/cuestionarios/{cuestionario}/editar', [CuestionarioController::class, 'edit'])->name('cuestionarios.edit');
    Route::put('/cuestionarios/{cuestionario}', [CuestionarioController::class, 'update'])->name('cuestionarios.update');

    // Calendario y citas
    Route::middleware('permiso:calendario.general')->group(function () {
        Route::get('/calendario', CalendarioController::class)->name('calendario');
        Route::get('/api/calendario/citas', [CalendarioApiController::class, 'citas'])->name('api.citas');
        Route::get('/api/calendario/citas/{cita}', [CalendarioApiController::class, 'cita'])->name('api.cita');
    });
    Route::middleware('permiso:citas.disponibilidad')->group(function () {
        Route::get('/api/disponibilidad', [CalendarioApiController::class, 'disponibilidad'])->name('api.disponibilidad');
        Route::get('/api/disponibilidad/dia', [CalendarioApiController::class, 'disponibilidadDia'])->name('api.disponibilidad.dia');
        Route::get('/api/pacientes/buscar', [CalendarioApiController::class, 'buscarPacientes'])->name('api.pacientes.buscar');
    });
    Route::post('/citas', [CitaController::class, 'store'])->middleware('permiso:citas.agendar')->name('citas.store');
    Route::get('/citas/{cita}', [CitaController::class, 'show'])->name('citas.show');
    Route::put('/citas/{cita}', [CitaController::class, 'update'])->name('citas.update');
    Route::post('/citas/{cita}/reagendar', [CitaController::class, 'reagendar'])->name('citas.reagendar');
    Route::post('/citas/{cita}/cancelar', [CitaController::class, 'cancelar'])->name('citas.cancelar');
    Route::post('/citas/{cita}/asistencia', [CitaController::class, 'asistencia'])->name('citas.asistencia');
    Route::get('/citas/{cita}/corregir', [CitaController::class, 'corregirForm'])->name('citas.corregir');
    Route::post('/citas/{cita}/corregir', [CitaController::class, 'corregir'])->name('citas.corregir.guardar');

    // Intervenciones y bitácora clínica
    Route::get('/citas/{cita}/bitacora', [BitacoraController::class, 'show'])->name('bitacoras.show');
    Route::post('/citas/{cita}/bitacora', [BitacoraController::class, 'store'])->name('bitacoras.store');
    Route::get('/citas/{cita}/bitacora/corregir', [BitacoraController::class, 'corregirForm'])->name('bitacoras.corregir');
    Route::post('/citas/{cita}/bitacora/corregir', [BitacoraController::class, 'corregir'])->name('bitacoras.corregir.guardar');
    Route::post('/citas/{cita}/bitacora/evidencias', [BitacoraController::class, 'agregarEvidencias'])->name('bitacoras.evidencias');
    Route::post('/citas/{cita}/observaciones', [BitacoraController::class, 'observar'])->name('bitacoras.observar');
    Route::get('/evidencias/{evidencia}', [BitacoraController::class, 'evidencia'])->name('evidencias.show');
    Route::delete('/evidencias/{evidencia}', [BitacoraController::class, 'eliminarEvidencia'])->name('evidencias.destroy');

    // Evaluaciones psicopedagógicas (estructura para la segunda etapa)
    Route::get('/pacientes/{paciente}/evaluaciones/nueva', [EvaluacionController::class, 'create'])->name('evaluaciones.create');
    Route::post('/pacientes/{paciente}/evaluaciones', [EvaluacionController::class, 'store'])->name('evaluaciones.store');
    Route::get('/evaluaciones/{evaluacion}', [EvaluacionController::class, 'show'])->name('evaluaciones.show');
    Route::put('/evaluaciones/{evaluacion}', [EvaluacionController::class, 'update'])->name('evaluaciones.update');
    Route::post('/evaluaciones/{evaluacion}/resultados', [EvaluacionController::class, 'resultado'])->name('evaluaciones.resultado');
    Route::get('/pacientes/{paciente}/diagnosticos/nuevo', [EvaluacionController::class, 'diagnosticoCreate'])->name('diagnosticos.create');
    Route::post('/pacientes/{paciente}/diagnosticos', [EvaluacionController::class, 'diagnosticoStore'])->name('diagnosticos.store');

    // Consulta del catálogo: administración y especialistas (quien solo aplica ve las pruebas activas).
    Route::middleware('permiso:evaluaciones.catalogo|evaluaciones.aplicar')->group(function () {
        Route::get('/pruebas', [PruebaController::class, 'index'])->name('pruebas.index');
        Route::get('/pruebas/{prueba}', [PruebaController::class, 'show'])->name('pruebas.show');
    });

    // Gestión del catálogo: solo quien lo administra.
    Route::middleware('permiso:evaluaciones.catalogo')->group(function () {
        Route::post('/pruebas', [PruebaController::class, 'store'])->name('pruebas.store');
        Route::put('/pruebas/{prueba}', [PruebaController::class, 'update'])->name('pruebas.update');
        Route::post('/pruebas/{prueba}/activar', [PruebaController::class, 'activar'])->name('pruebas.activar');
        Route::post('/pruebas/{prueba}/suspender', [PruebaController::class, 'suspender'])->name('pruebas.suspender');
        Route::delete('/pruebas/{prueba}', [PruebaController::class, 'destroy'])->name('pruebas.destroy');
        Route::post('/pruebas/{prueba}/preguntas', [PruebaController::class, 'pregunta'])->name('pruebas.preguntas.store');
        Route::delete('/pruebas/{prueba}/preguntas/{pregunta}', [PruebaController::class, 'eliminarPregunta'])->name('pruebas.preguntas.destroy');
    });

    // Reportes y bitácora administrativa
    Route::middleware('permiso:bitacora_administrativa.ver|reportes.mensual')->group(function () {
        Route::get('/reportes', [ReporteController::class, 'index'])->name('reportes.index');
        Route::get('/reportes/mensual.pdf', [ReporteController::class, 'pdf'])->middleware('permiso:reportes.mensual')->name('reportes.pdf');
    });

    // Autorizaciones críticas
    Route::get('/autorizaciones', [AutorizacionController::class, 'index'])->name('autorizaciones.index');
    Route::get('/autorizaciones/{solicitud}', [AutorizacionController::class, 'show'])->name('autorizaciones.show');
    Route::post('/autorizaciones/{solicitud}/aprobar', [AutorizacionController::class, 'aprobar'])->middleware('permiso:autorizaciones.aprobar')->name('autorizaciones.aprobar');
    Route::post('/autorizaciones/{solicitud}/rechazar', [AutorizacionController::class, 'rechazar'])->middleware('permiso:autorizaciones.aprobar')->name('autorizaciones.rechazar');
    Route::post('/autorizaciones/{solicitud}/ejecutar', [AutorizacionController::class, 'ejecutar'])->name('autorizaciones.ejecutar');
    Route::post('/autorizaciones/{solicitud}/cancelar', [AutorizacionController::class, 'cancelar'])->name('autorizaciones.cancelar');

    // Auditoría
    Route::get('/auditoria', [AuditoriaController::class, 'index'])->middleware('permiso:auditoria.ver')->name('auditoria.index');

    // Ajustes: áreas, parámetros y cuestionario
    Route::middleware('permiso:catalogos.gestionar|cuestionario.configurar')->group(function () {
        Route::get('/ajustes', [AjustesController::class, 'index'])->name('ajustes.index');
        Route::post('/ajustes/areas', [AjustesController::class, 'guardarArea'])->middleware('permiso:catalogos.gestionar')->name('ajustes.areas');
        Route::put('/ajustes/areas/{area}', [AjustesController::class, 'actualizarArea'])->middleware('permiso:catalogos.gestionar')->name('ajustes.areas.update');
        Route::put('/ajustes/parametros', [AjustesController::class, 'parametros'])->middleware('permiso:catalogos.gestionar')->name('ajustes.parametros');
        Route::middleware('permiso:cuestionario.configurar')->group(function () {
            Route::post('/ajustes/cuestionarios', [AjustesController::class, 'crearPlantilla'])->name('ajustes.plantillas.store');
            Route::get('/ajustes/cuestionarios/{plantilla}', [AjustesController::class, 'plantilla'])->name('ajustes.plantillas.show');
            Route::post('/ajustes/cuestionarios/{plantilla}/preguntas', [AjustesController::class, 'pregunta'])->name('ajustes.plantillas.preguntas');
            Route::delete('/ajustes/cuestionarios/{plantilla}/preguntas/{pregunta}', [AjustesController::class, 'eliminarPregunta'])->name('ajustes.plantillas.preguntas.destroy');
            Route::post('/ajustes/cuestionarios/{plantilla}/activar', [AjustesController::class, 'activarPlantilla'])->name('ajustes.plantillas.activar');
            Route::post('/ajustes/cuestionarios/{plantilla}/version', [AjustesController::class, 'nuevaVersion'])->name('ajustes.plantillas.version');
            Route::put('/ajustes/cuestionarios/{plantilla}', [AjustesController::class, 'actualizarPlantilla'])->name('ajustes.plantillas.update');
            Route::post('/ajustes/cuestionarios/{plantilla}/suspender', [AjustesController::class, 'suspenderPlantilla'])->name('ajustes.plantillas.suspender');
            Route::delete('/ajustes/cuestionarios/{plantilla}', [AjustesController::class, 'eliminarPlantilla'])->name('ajustes.plantillas.destroy');
        });
    });
});

/*
|--------------------------------------------------------------------------
| Consola técnica (cuenta Root). Grupo separado de la clínica: requiere ser Root, haber verificado
| el segundo factor y no exceder la inactividad. Las acciones críticas piden reconfirmar identidad.
| Ninguna de estas rutas muestra información clínica.
|--------------------------------------------------------------------------
*/
Route::prefix('sistema')->name('sistema.')->middleware(['auth', 'cuenta.activa', 'root'])->group(function () {
    Route::get('/', [Sistema\PanelController::class, 'index'])->middleware('permiso:sistema.panel')->name('panel');

    Route::get('/confirmar', [Sistema\CuentaController::class, 'confirmar'])->name('confirmar');
    Route::post('/confirmar', [Sistema\CuentaController::class, 'confirmarGuardar'])->middleware('throttle:6,1')->name('confirmar.guardar');
    Route::get('/mi-cuenta', [Sistema\CuentaController::class, 'show'])->name('cuenta');
    Route::post('/mi-cuenta/contrasena', [Sistema\CuentaController::class, 'contrasena'])->middleware('root.confirmar')->name('cuenta.contrasena');
    Route::post('/mi-cuenta/codigos', [Sistema\CuentaController::class, 'codigos'])->middleware('root.confirmar')->name('cuenta.codigos');

    Route::middleware('permiso:sistema.cuentas')->group(function () {
        Route::get('/cuentas', [Sistema\CuentasController::class, 'index'])->name('cuentas');
        Route::post('/cuentas/{cuenta}/estado', [Sistema\CuentasController::class, 'estado'])->middleware('root.confirmar')->name('cuentas.estado');
        Route::post('/cuentas/{cuenta}/sesiones', [Sistema\CuentasController::class, 'cerrarSesiones'])->middleware('root.confirmar')->name('cuentas.sesiones');
    });

    Route::middleware('permiso:sistema.coordinadores')->group(function () {
        Route::get('/coordinadores', [Sistema\CoordinadoresController::class, 'index'])->name('coordinadores');
        Route::post('/coordinadores', [Sistema\CoordinadoresController::class, 'store'])->middleware('root.confirmar')->name('coordinadores.store');
        Route::post('/coordinadores/elevar', [Sistema\CoordinadoresController::class, 'elevar'])->middleware('root.confirmar')->name('coordinadores.elevar');
        Route::post('/coordinadores/{cuenta}/retirar', [Sistema\CoordinadoresController::class, 'retirar'])->middleware('root.confirmar')->name('coordinadores.retirar');
        Route::post('/coordinadores/{cuenta}/acceso', [Sistema\CoordinadoresController::class, 'restablecerAcceso'])->middleware('root.confirmar')->name('coordinadores.acceso');
        Route::post('/coordinadores/{cuenta}/seguridad', [Sistema\CoordinadoresController::class, 'restablecerSeguridad'])->middleware('root.confirmar')->name('coordinadores.seguridad');
        Route::post('/coordinadores/{cuenta}/dos-factores', [Sistema\CoordinadoresController::class, 'quitarDosFactores'])->middleware('root.confirmar')->name('coordinadores.dos_factores');
        Route::post('/coordinadores/aviso', [Sistema\CoordinadoresController::class, 'notificar'])->name('coordinadores.aviso');
    });

    Route::get('/roles', [Sistema\SupervisionController::class, 'roles'])->middleware('permiso:sistema.roles')->name('roles');
    Route::get('/auditoria', [Sistema\SupervisionController::class, 'auditoria'])->middleware('permiso:sistema.auditoria')->name('auditoria');
    Route::get('/eventos', [Sistema\SupervisionController::class, 'eventos'])->middleware('permiso:sistema.eventos')->name('eventos');
    Route::get('/estado', [Sistema\SupervisionController::class, 'estado'])->middleware('permiso:sistema.estado')->name('estado');

    Route::middleware('permiso:sistema.respaldos')->group(function () {
        Route::get('/respaldos', [Sistema\OperacionController::class, 'respaldos'])->name('respaldos');
        Route::post('/respaldos', [Sistema\OperacionController::class, 'crearRespaldo'])->middleware('root.confirmar')->name('respaldos.crear');
        Route::post('/respaldos/{nombre}/verificar', [Sistema\OperacionController::class, 'verificarRespaldo'])->where('nombre', '\d{8}-\d{6}')->name('respaldos.verificar');
    });
    Route::get('/configuracion', [Sistema\OperacionController::class, 'configuracion'])->middleware('permiso:sistema.configuracion')->name('configuracion');
    Route::put('/configuracion', [Sistema\OperacionController::class, 'guardarConfiguracion'])->middleware(['permiso:sistema.configuracion', 'root.confirmar'])->name('configuracion.guardar');
    Route::get('/mantenimiento', [Sistema\OperacionController::class, 'mantenimiento'])->middleware('permiso:sistema.mantenimiento')->name('mantenimiento');
    Route::post('/mantenimiento/{tarea}', [Sistema\OperacionController::class, 'ejecutar'])->middleware(['permiso:sistema.mantenimiento', 'root.confirmar'])->name('mantenimiento.ejecutar');
});
