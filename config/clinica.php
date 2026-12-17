<?php

/*
|--------------------------------------------------------------------------
| Configuración del dominio de la clínica
|--------------------------------------------------------------------------
| Este archivo es la FUENTE ÚNICA del catálogo inicial de roles y permisos.
| El seeder lo vuelca a la base de datos; a partir de ahí la autorización se
| evalúa contra las tablas roles / permisos / rol_permiso, por lo que agregar
| un rol o permiso nuevo no requiere tocar controladores ni vistas.
*/

return [

    'nombre' => 'Clínica Psicopedagógica',

    'permisos' => [
        // clave => [módulo, nombre]
        'panel.ver' => ['panel', 'Ver panel principal'],

        'personal.ver' => ['personal', 'Consultar colaboradores'],
        'personal.gestionar' => ['personal', 'Dar de alta y editar colaboradores'],
        'personal.suspender' => ['personal', 'Suspender y reactivar cuentas'],
        'personal.roles' => ['personal', 'Asignar y retirar roles'],
        'personal.documentos.ver' => ['personal', 'Consultar expediente documental del personal'],
        'personal.documentos.gestionar' => ['personal', 'Incorporar, aprobar y rechazar documentos del personal'],
        'solicitudes.revisar' => ['personal', 'Revisar solicitudes de registro'],

        'pacientes.ver_todos' => ['pacientes', 'Consultar todos los pacientes (datos administrativos)'],
        'pacientes.ver_asignados' => ['pacientes', 'Consultar pacientes asignados'],
        'pacientes.crear' => ['pacientes', 'Registrar pacientes y tutores'],
        'pacientes.editar' => ['pacientes', 'Editar datos generales de pacientes'],
        'pacientes.suspender' => ['pacientes', 'Suspender o dar de baja expedientes'],
        'pacientes.asignaciones' => ['pacientes', 'Asignar pacientes a especialistas'],

        'expediente_clinico.ver_todos' => ['clinico', 'Supervisar información clínica de todos los pacientes'],
        'expediente_clinico.ver_asignados' => ['clinico', 'Consultar información clínica de pacientes asignados'],
        'expediente_clinico.ver_participacion' => ['clinico', 'Consultar información de las sesiones en las que participa'],
        'cuestionario.registrar' => ['clinico', 'Registrar cuestionario psicopedagógico inicial'],
        'cuestionario.configurar' => ['clinico', 'Configurar el cuestionario inicial'],
        'bitacora.registrar' => ['clinico', 'Registrar y corregir bitácoras como responsable'],
        'bitacora.observar' => ['clinico', 'Agregar observaciones a sesiones en las que participa'],
        'evaluaciones.aplicar' => ['clinico', 'Aplicar evaluaciones y registrar diagnósticos'],
        'evaluaciones.catalogo' => ['clinico', 'Administrar el catálogo de instrumentos de evaluación'],

        'calendario.general' => ['citas', 'Consultar el calendario general'],
        'calendario.personal' => ['citas', 'Consultar únicamente el calendario personal'],
        'citas.disponibilidad' => ['citas', 'Consultar disponibilidad de especialistas'],
        'citas.agendar' => ['citas', 'Agendar citas'],
        'citas.reagendar' => ['citas', 'Reagendar y modificar citas'],
        'citas.cancelar' => ['citas', 'Cancelar citas'],
        'citas.asistencia' => ['citas', 'Registrar asistencia o inasistencia'],

        'bitacora_administrativa.ver' => ['reportes', 'Consultar el concentrado mensual de citas'],
        'reportes.mensual' => ['reportes', 'Generar y descargar el informe mensual en PDF'],

        'auditoria.ver' => ['supervision', 'Consultar la auditoría general'],
        'autorizaciones.aprobar' => ['supervision', 'Aprobar operaciones críticas'],
        'catalogos.gestionar' => ['supervision', 'Administrar áreas clínicas y ajustes'],

        // Permisos técnicos: SOLO el rol Root (un trigger de la base de datos lo impone).
        // Ninguno da acceso a información clínica.
        'sistema.panel' => ['sistema', 'Ver el panel técnico'],
        'sistema.cuentas' => ['sistema', 'Consultar cuentas y cambiar su estado con justificación'],
        'sistema.coordinadores' => ['sistema', 'Crear coordinadores y asignar el rol de Coordinador'],
        'sistema.roles' => ['sistema', 'Consultar la matriz de roles y permisos'],
        'sistema.auditoria' => ['sistema', 'Consultar la auditoría técnica (sin contenido clínico)'],
        'sistema.eventos' => ['sistema', 'Consultar errores y eventos del sistema'],
        'sistema.estado' => ['sistema', 'Consultar el estado del servidor y la base de datos'],
        'sistema.respaldos' => ['sistema', 'Generar y verificar respaldos'],
        'sistema.configuracion' => ['sistema', 'Modificar la configuración global'],
        'sistema.mantenimiento' => ['sistema', 'Ejecutar tareas de mantenimiento'],
    ],

    'roles' => [
        // Cuenta técnica única: no atiende pacientes ni ve datos clínicos. Se crea solo con
        // «php artisan clinica:crear-root»; ningún formulario puede asignar este rol.
        'root' => [
            'nombre' => 'Root',
            'descripcion' => 'Cuenta técnica única del equipo de sistemas: consola técnica, sin acceso a información clínica.',
            'es_clinico' => false,
            'prioridad' => 1,
            'permisos' => [
                'sistema.panel', 'sistema.cuentas', 'sistema.coordinadores', 'sistema.roles', 'sistema.auditoria',
                'sistema.eventos', 'sistema.estado', 'sistema.respaldos', 'sistema.configuracion', 'sistema.mantenimiento',
            ],
        ],
        'coordinador' => [
            'nombre' => 'Coordinador',
            'descripcion' => 'Máximo nivel de privilegios: personal, supervisión, auditoría y autorizaciones.',
            'es_clinico' => false,
            'prioridad' => 10,
            'permisos' => [
                'panel.ver', 'personal.ver', 'personal.gestionar', 'personal.suspender', 'personal.roles',
                'personal.documentos.ver', 'personal.documentos.gestionar', 'solicitudes.revisar',
                'pacientes.ver_todos', 'pacientes.crear', 'pacientes.editar', 'pacientes.suspender', 'pacientes.asignaciones',
                'expediente_clinico.ver_todos', 'cuestionario.registrar', 'cuestionario.configurar', 'evaluaciones.catalogo',
                'bitacora.registrar', 'bitacora.observar',
                'calendario.general', 'citas.disponibilidad', 'citas.agendar', 'citas.reagendar', 'citas.cancelar', 'citas.asistencia',
                'bitacora_administrativa.ver', 'reportes.mensual',
                'auditoria.ver', 'autorizaciones.aprobar', 'catalogos.gestionar',
            ],
        ],
        'administrativo' => [
            'nombre' => 'Administrativo',
            'descripcion' => 'Gestión operativa: agenda de pacientes, asignación de citas y plan mensual. Sin acceso clínico.',
            'es_clinico' => false,
            'prioridad' => 20,
            'permisos' => [
                'panel.ver', 'pacientes.ver_todos', 'pacientes.crear', 'pacientes.editar',
                'calendario.general', 'citas.disponibilidad', 'citas.agendar', 'citas.reagendar', 'citas.cancelar',
                'bitacora_administrativa.ver', 'reportes.mensual',
            ],
        ],
        'titular' => [
            'nombre' => 'Titular',
            'descripcion' => 'Especialista que dirige evaluación y terapia y supervisa el seguimiento de sus pacientes.',
            'es_clinico' => true,
            'prioridad' => 30,
            'permisos' => [
                'panel.ver', 'pacientes.ver_asignados', 'pacientes.crear', 'pacientes.editar',
                'expediente_clinico.ver_asignados', 'cuestionario.registrar',
                'bitacora.registrar', 'bitacora.observar', 'evaluaciones.aplicar', 'calendario.personal',
            ],
        ],
        'terapeuta' => [
            'nombre' => 'Terapeuta',
            'descripcion' => 'Especialista que atiende a sus pacientes asignados y realiza intervenciones.',
            'es_clinico' => true,
            'prioridad' => 40,
            'permisos' => [
                'panel.ver', 'pacientes.ver_asignados', 'pacientes.crear', 'pacientes.editar',
                'expediente_clinico.ver_asignados', 'cuestionario.registrar',
                'bitacora.registrar', 'bitacora.observar', 'evaluaciones.aplicar', 'calendario.personal',
            ],
        ],
        'co_terapeuta' => [
            'nombre' => 'Co-terapeuta',
            'descripcion' => 'Especialista auxiliar que participa en intervenciones junto con un responsable.',
            'es_clinico' => true,
            'prioridad' => 50,
            'permisos' => [
                'panel.ver', 'expediente_clinico.ver_participacion', 'bitacora.observar', 'calendario.personal',
            ],
        ],
    ],

    // Roles que nunca aparecen en formularios de la clínica (ni en asignación de roles ni en registro).
    'roles_tecnicos' => ['root'],

    'roles_reservados_root' => ['coordinador'],

    // Roles que un especialista puede solicitar en el registro público.
    'roles_registrables' => ['titular', 'terapeuta', 'co_terapeuta'],

    // Roles que pueden ser responsables de una cita (y registrar su bitácora).
    // El Coordinador también puede atender pacientes propios: «quien es responsable, registra».
    'roles_responsables' => ['titular', 'terapeuta', 'coordinador'],

    'areas_clinicas' => [
        ['nombre' => 'Neuropsicopedagogía', 'color' => '#9A78C4'],
        ['nombre' => 'Lenguaje', 'color' => '#5FA8C9'],
        ['nombre' => 'Aprendizaje', 'color' => '#5FAE8E'],
    ],

    'configuraciones' => [
        'duracion_sesion_minutos' => [60, 'Duración predeterminada de una sesión (minutos)'],
        'intervalo_calendario_minutos' => [15, 'Intervalo para elegir la hora de las citas (minutos)'],
        'horas_correccion_bitacora' => [48, 'Plazo para corregir una bitácora sin autorización (horas)'],
        // Sin efecto práctico (la autorización presencial se usa en el acto); no se muestra en Ajustes.
        'minutos_autorizacion_presencial' => [10, 'Registro interno: vigencia de una autorización presencial (minutos)'],
        'horas_autorizacion_remota' => [24, 'Plazo para resolver una solicitud remota (horas)'],
    ],

    // Carpeta de respaldos (por omisión storage/app/respaldos). Conviene que sea un disco distinto o montado.
    'respaldos_ruta' => env('CLINICA_RESPALDOS_RUTA'),

    // Configuración global (ámbito «sistema»): solo la modifica Root desde la consola técnica.
    'configuraciones_sistema' => [
        'registro_publico_activo' => [true, 'Permitir el registro público de especialistas'],
        'aviso_global' => ['', 'Aviso visible para todo el personal (vacío = sin aviso)'],
        'respaldos_retencion_dias' => [30, 'Días que se conservan los respaldos'],
        'root_inactividad_minutos' => [15, 'Minutos de inactividad tras los que se cierra la sesión Root'],
    ],

    'documentos_requeridos' => [
        'ine' => 'INE',
        'curp' => 'CURP',
        'cv' => 'Currículum vitae',
        'historial_academico' => 'Historial académico',
        'comprobante_domicilio' => 'Comprobante de domicilio',
        'constancia_curso' => 'Constancias de cursos',
    ],

    'limites' => [
        'documento_kb' => 5120,
        'evidencia_kb' => 5120,
        'evidencias_por_bitacora' => 5,
        'foto_kb' => 2048,
        'plan_intervencion_kb' => 10240,
    ],

    'paletas' => [
        'morado' => ['#9A78C4', '#7E5FA8', '#E8C7DE', '#F0E0EF', '#F6F0FA', '#DED2E7'],
        'azul' => ['#5FA8C9', '#41849F', '#C7E2EE', '#E2F1F7', '#F2F8FB', '#CFE3EC'],
        'verde' => ['#5FAE8E', '#438B6E', '#C9E6DA', '#E3F3EC', '#F3FAF7', '#CFE5DB'],
        'rosa' => ['#D98C98', '#B86A77', '#F3D3D8', '#FAE8EB', '#FDF5F6', '#EDD5D9'],
        'lila' => ['#8F82B8', '#706399', '#D9D3EC', '#ECE8F6', '#F7F5FB', '#DCD7EA'],
        'violeta' => ['#7059A3', '#574284', '#D3C9E8', '#E9E3F4', '#F5F2FA', '#D8D0E8'],
        'cafe' => ['#A87B5D', '#865D42', '#E8D5C7', '#F4EAE2', '#FBF7F3', '#E6D8CD'],
        'turquesa' => ['#2BAFAF', '#1E8A8A', '#BFE7E7', '#DFF3F3', '#F1FAFA', '#C7E5E5'],
    ],
];
