<?php

namespace App\Support;

use App\Models\AreaClinica;
use App\Models\AuditoriaMovimiento;
use App\Models\Cita;
use App\Models\Paciente;
use App\Models\Usuario;
use Carbon\Carbon;

/**
 * Traduce los registros técnicos de la auditoría a un lenguaje legible para la coordinación:
 * nombres de módulos y acciones, nombres de campos y valores «antes → después».
 * No modifica lo almacenado (la tabla es inmutable); solo cambia la presentación.
 */
class EtiquetasAuditoria
{
    public const MODULOS = [
        'acceso' => 'Accesos',
        'autorizaciones' => 'Autorizaciones',
        'bitacora' => 'Bitácora clínica',
        'catalogos' => 'Catálogos y ajustes',
        'citas' => 'Citas',
        'cuestionario' => 'Cuestionario inicial',
        'evaluaciones' => 'Evaluaciones',
        'pacientes' => 'Pacientes',
        'perfil' => 'Mi perfil',
        'personal' => 'Personal',
        'reportes' => 'Reportes',
        'sistema' => 'Consola técnica',
    ];

    public const ACCIONES = [
        'acceso_denegado' => 'Acceso denegado',
        'acceso_excepcional' => 'Intervención técnica excepcional',
        'activar' => 'Activar',
        'activar_dos_factores' => 'Activar segundo factor',
        'avisar_coordinadores' => 'Aviso a coordinadores',
        'bloquear_root' => 'Bloquear cuenta Root',
        'cambiar_seguridad' => 'Cambiar contraseña de seguridad',
        'cerrar_sesiones' => 'Cerrar sesiones',
        'confirmar_identidad' => 'Reconfirmar identidad',
        'crear_coordinador' => 'Crear coordinador',
        'crear_respaldo' => 'Crear respaldo',
        'crear_root' => 'Crear cuenta Root',
        'definir_seguridad' => 'Definir contraseña de seguridad',
        'depurar_respaldos' => 'Depurar respaldos',
        'desactivar_dos_factores' => 'Desactivar segundo factor',
        'desbloquear_root' => 'Desbloquear cuenta Root',
        'login_fallido' => 'Inicio de sesión fallido',
        'mantenimiento' => 'Mantenimiento',
        'actualizar_configuracion' => 'Actualizar configuración global',
        'recuperar_root' => 'Recuperar cuenta Root',
        'regenerar_codigos' => 'Regenerar códigos de recuperación',
        'restablecer_por_correo' => 'Restablecer contraseña por correo',
        'restablecer_seguridad' => 'Restablecer contraseña de seguridad',
        'restaurar_respaldo' => 'Restaurar respaldo',
        'solicitar_restablecimiento' => 'Solicitar restablecimiento',
        'usar_codigo_recuperacion' => 'Usar código de recuperación',
        'verificar_respaldo' => 'Verificar respaldo',
        'actualizar' => 'Actualizar',
        'actualizar_tutor' => 'Actualizar tutor',
        'agregar_evidencia' => 'Agregar evidencia',
        'agregar_pregunta' => 'Agregar pregunta',
        'agregar_tutor' => 'Agregar tutor',
        'vincular_tutor' => 'Vincular tutor registrado',
        'alta_consola' => 'Alta desde consola',
        'alta_directa' => 'Alta directa',
        'aprobar_autorizacion' => 'Aprobar autorización',
        'aprobar_documento' => 'Aprobar documento',
        'aprobar_solicitud' => 'Aprobar solicitud de registro',
        'asignar' => 'Asignar paciente',
        'asignar_roles' => 'Asignar roles',
        'asignar_coordinador' => 'Asignar el rol de Coordinador',
        'subir_plan' => 'Subir plan de intervención',
        'sustituir_plan' => 'Sustituir plan de intervención',
        'consultar_plan' => 'Consultar plan de intervención',
        'retirar_coordinador' => 'Retirar el rol de Coordinador',
        'confirmacion_fallida' => 'Contraseña de seguridad incorrecta al cambiar Coordinador',
        'asistencia' => 'Registrar asistencia',
        'autorizacion_fallida' => 'Autorización fallida',
        'cambiar_contexto' => 'Cambiar rol en uso',
        'cambiar_contrasena' => 'Cambiar contraseña',
        'cambiar_estado' => 'Cambiar estado',
        'cancelar' => 'Cancelar',
        'cancelar_autorizacion' => 'Cancelar solicitud',
        'cargar_documento' => 'Cargar documento',
        'consultar' => 'Consultar',
        'consultar_documento' => 'Consultar documento',
        'correccion_critica' => 'Corrección autorizada',
        'correccion_directa' => 'Corrección directa',
        'corregir' => 'Corregir',
        'crear' => 'Crear',
        'desvincular_tutor' => 'Desvincular tutor',
        'eliminar' => 'Eliminar',
        'eliminar_evidencia' => 'Eliminar evidencia',
        'finalizar_asignacion' => 'Finalizar asignación',
        'generar_reporte' => 'Generar reporte',
        'login' => 'Inicio de sesión',
        'logout' => 'Cierre de sesión',
        'nueva_version' => 'Nueva versión',
        'observar' => 'Agregar observación',
        'reactivar' => 'Reactivar',
        'rechazar_autorizacion' => 'Rechazar autorización',
        'rechazar_documento' => 'Rechazar documento',
        'rechazar_solicitud' => 'Rechazar solicitud de registro',
        'restablecer_contrasena' => 'Restablecer contraseña',
        'resultado' => 'Registrar resultado',
        'solicitar_autorizacion' => 'Solicitar autorización',
        'solicitar_registro' => 'Solicitar registro',
        'suspender' => 'Suspender',
        'sustituir_documento' => 'Sustituir documento',
    ];

    /** Acciones del módulo de accesos que se muestran en la pestaña «Accesos». */
    public const MODULO_ACCESOS = 'acceso';

    public const CAMPOS = [
        'apellido_materno' => 'Apellido materno',
        'apellido_paterno' => 'Apellido paterno',
        'area_clinica_id' => 'Área clínica',
        'asistio' => 'Asistió',
        'citas' => 'Citas',
        'correo' => 'Correo',
        'curp' => 'CURP',
        'descripcion_actividad' => 'Descripción de la actividad',
        'direccion' => 'Dirección',
        'estado' => 'Estado',
        'estado_expediente' => 'Estado del expediente',
        'fecha_nacimiento' => 'Fecha de nacimiento',
        'folio' => 'Folio',
        'hora_inicio' => 'Hora de inicio',
        'hora_termino' => 'Hora de término',
        'inicia_en' => 'Inicio',
        'termina_en' => 'Término',
        'mes' => 'Mes',
        'nombre' => 'Nombre',
        'objetivo' => 'Objetivo',
        'observaciones' => 'Observaciones',
        'registro_tardio' => 'Registrada después del horario',
        'responsable_id' => 'Responsable',
        'coterapeuta_id' => 'Co-terapeuta',
        'roles' => 'Roles',
        'sexo' => 'Sexo',
        'telefono' => 'Teléfono',
        'tutores' => 'Tutores',
        'tutor_id' => 'Tutor',
        'parentesco' => 'Parentesco',
        'expedientes_afectados' => 'Expedientes afectados',
        'version' => 'Versión',
    ];

    public static function modulo(?string $clave): string
    {
        return self::MODULOS[$clave] ?? self::legible($clave);
    }

    public static function accion(?string $clave): string
    {
        return self::ACCIONES[$clave] ?? self::legible($clave);
    }

    public static function campo(string $clave): string
    {
        return self::CAMPOS[$clave] ?? self::legible($clave);
    }

    public static function justificacion(?string $valor): ?string
    {
        if (! $valor) {
            return null;
        }

        $valor = trim(preg_replace('/\s+/u', ' ', $valor));
        $primero = mb_strtoupper(mb_substr($valor, 0, 1, 'UTF-8'), 'UTF-8');

        return $primero.mb_strtolower(mb_substr($valor, 1, null, 'UTF-8'), 'UTF-8');
    }





    public static function cambios(AuditoriaMovimiento $m): array
    {
        $antes = $m->valores_anteriores ?? [];
        $despues = $m->valores_nuevos ?? [];
        $claves = array_values(array_unique(array_merge(array_keys($antes), array_keys($despues))));

        return array_values(array_filter(array_map(function ($k) use ($antes, $despues, $m) {
            if (self::esCampoTecnico($k)
                || (array_key_exists($k, $antes) && self::esValorTecnico($antes[$k]))
                || (array_key_exists($k, $despues) && self::esValorTecnico($despues[$k]))) {
                return null;
            }

            return [
                'campo' => self::campo($k),
                'antes' => array_key_exists($k, $antes) ? self::valor($k, $antes[$k], $m->modulo) : null,
                'despues' => array_key_exists($k, $despues) ? self::valor($k, $despues[$k], $m->modulo) : null,
            ];
        }, $claves)));
    }

    public static function esDetalleTecnico(?string $valor): bool
    {
        if (! $valor) {
            return false;
        }

        return str_contains($valor, '<?php')
            || str_contains($valor, '->')
            || str_contains($valor, '::')
            || str_contains($valor, '=>')
            || preg_match('/(?:SQLSTATE|PDOException|Stack trace|Illuminate\\\\|Symfony\\\\|App\\\\Models\\\\|App\\\\Services\\\\)/i', $valor) === 1
            || preg_match('/\b(?:SELECT\s+.+\s+FROM|INSERT\s+INTO|UPDATE\s+.+\s+SET|DELETE\s+FROM|ALTER\s+TABLE|DROP\s+TABLE)\b/i', $valor) === 1
            || preg_match('/(?:[A-Z]:\\\\|\/(?:var|home|srv|workspace)\/)[^\s]*/i', $valor) === 1
            || (in_array(substr(ltrim($valor), 0, 1), ['{', '['], true) && json_decode($valor) !== null);
    }

    private static function esCampoTecnico(string $campo): bool
    {
        return preg_match('/(?:^|_)(?:auditable|bytes|class|connection|exception|file|hash|ip|line|password|payload|path|query|route|secret|sql|stack|token|trace|user_agent)(?:_|$)/i', $campo) === 1;
    }

    private static function esValorTecnico(mixed $valor): bool
    {
        if (is_array($valor)) {
            return ! array_is_list($valor) || (bool) array_filter($valor, 'is_array');
        }

        return is_string($valor) && self::esDetalleTecnico($valor);
    }

    public static function valor(string $campo, mixed $v, ?string $modulo = null): string
    {
        if ($v === null || $v === '') {
            return '—';
        }
        if (is_bool($v)) {
            return $v ? 'Sí' : 'No';
        }
        if (is_array($v)) {
            return array_is_list($v) && ! array_filter($v, 'is_array')
                ? implode(', ', array_map(fn ($x) => (string) $x, $v))
                : json_encode($v, JSON_UNESCAPED_UNICODE);
        }
        if ($campo === 'estado') {
            $catalogo = match ($modulo) {
                'citas' => Cita::ESTADOS,
                'personal', 'acceso' => Usuario::ESTADOS,
                'pacientes' => Paciente::ESTADOS,
                default => [],
            };

            return $catalogo[$v] ?? (string) $v;
        }
        if ($campo === 'estado_expediente') {
            return Paciente::ESTADOS[$v] ?? (string) $v;
        }
        // Fechas sin hora (nacimiento, etc.): se muestran tal cual, sin conversión de zona horaria.
        if (is_string($v) && str_starts_with($campo, 'fecha') && preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $f)) {
            return "{$f[3]}/{$f[2]}/{$f[1]}";
        }
        if (in_array($campo, ['area_clinica_id'], true) && is_numeric($v)) {
            return AreaClinica::find($v)?->nombre ?? "#{$v}";
        }
        if (in_array($campo, ['responsable_id', 'coterapeuta_id', 'usuario_id'], true) && is_numeric($v)) {
            return Usuario::find($v)?->nombre_completo ?? "#{$v}";
        }
        if (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}(:\d{2})?)/', $v, $m)) {
            try {
                $f = Carbon::parse($v)->timezone(config('app.timezone'));

                return isset($m[1]) ? $f->format('d/m/Y H:i') : $f->format('d/m/Y');
            } catch (\Throwable) {
                return $v;
            }
        }
        if (is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v)) {
            return Carbon::parse($v)->format('d/m/Y');
        }

        return (string) $v;
    }

   
    public static function dispositivo(?string $agente): string
    {
        if (! $agente) {
            return '—';
        }
        $navegador = match (true) {
            str_contains($agente, 'Edg/') => 'Edge',
            str_contains($agente, 'OPR/') => 'Opera',
            str_contains($agente, 'Firefox/') => 'Firefox',
            str_contains($agente, 'Chrome/') => 'Chrome',
            str_contains($agente, 'Safari/') => 'Safari',
            default => 'Otro navegador',
        };
        $sistema = match (true) {
            str_contains($agente, 'Android') => 'Android',
            str_contains($agente, 'iPhone') || str_contains($agente, 'iPad') => 'iOS',
            str_contains($agente, 'Windows') => 'Windows',
            str_contains($agente, 'Mac OS') => 'macOS',
            str_contains($agente, 'Linux') => 'Linux',
            default => 'sistema desconocido',
        };

        return "{$navegador} · {$sistema}";
    }

    private static function legible(?string $clave): string
    {
        return $clave ? ucfirst(str_replace(['_', '.'], ' ', $clave)) : '—';
    }
}