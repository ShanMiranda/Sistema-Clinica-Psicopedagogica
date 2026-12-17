{{-- Barra flotante de navegación (identidad del proyecto anterior). Cada enlace se muestra según permisos; el backend vuelve a validar cada ruta. --}}
@php
    $yo = auth()->user();
    // Grupos: operación general · Coordinación · cuenta. Los permisos no cambian por agrupar.
    $grupos = [
        'Operación' => [
            ['ruta' => 'panel', 'icono' => 'casa', 'texto' => 'Inicio', 'permisos' => ['panel.ver'], 'activo' => 'panel'],
            ['ruta' => 'calendario', 'icono' => 'calendario', 'texto' => 'Calendario', 'permisos' => ['calendario.general', 'calendario.personal'], 'activo' => 'calendario*'],
            ['ruta' => 'pacientes.index', 'icono' => 'pacientes', 'texto' => 'Pacientes', 'permisos' => ['pacientes.ver_todos', 'pacientes.ver_asignados', 'expediente_clinico.ver_participacion'], 'activo' => 'pacientes.*'],
            ['ruta' => 'reportes.index', 'icono' => 'reporte', 'texto' => 'Reportes', 'permisos' => ['bitacora_administrativa.ver', 'reportes.mensual'], 'activo' => 'reportes.*'],
            ['ruta' => 'pruebas.index', 'icono' => 'pruebas', 'texto' => 'Pruebas', 'permisos' => ['evaluaciones.catalogo', 'evaluaciones.aplicar'], 'activo' => 'pruebas.*'],
        ],
        'Coordinación' => [
            ['ruta' => 'personal.index', 'icono' => 'personal', 'texto' => 'Personal', 'permisos' => ['personal.ver'], 'activo' => 'personal.*'],
            ['ruta' => 'solicitudes.index', 'icono' => 'solicitud', 'texto' => 'Solicitudes', 'permisos' => ['solicitudes.revisar'], 'activo' => 'solicitudes.*'],
            ['ruta' => 'autorizaciones.index', 'icono' => 'llave', 'texto' => 'Autorizaciones', 'permisos' => ['autorizaciones.aprobar'], 'activo' => 'autorizaciones.*'],
            ['ruta' => 'auditoria.index', 'icono' => 'auditoria', 'texto' => 'Auditoría', 'permisos' => ['auditoria.ver'], 'activo' => 'auditoria.*'],
            ['ruta' => 'ajustes.index', 'icono' => 'ajustes', 'texto' => 'Ajustes', 'permisos' => ['catalogos.gestionar', 'cuestionario.configurar'], 'activo' => 'ajustes.*'],
        ],
        'Cuenta' => [
            // Quien no aprueba autorizaciones igual consulta las suyas (sin el permiso de aprobar).
            ['ruta' => 'autorizaciones.index', 'icono' => 'llave', 'texto' => 'Autorizaciones', 'permisos' => [], 'sin' => 'autorizaciones.aprobar', 'activo' => 'autorizaciones.*'],
            ['ruta' => 'perfil.show', 'icono' => 'perfil', 'texto' => 'Mi perfil', 'permisos' => [], 'activo' => 'perfil.*'],
        ],
    ];
    // Los filtros «Mis pacientes» y «Mi calendario» viven en Pacientes y Calendario (no hay grupo aparte).
@endphp
@auth
<nav class="barra-rapida" id="barraRapida" aria-label="Navegación principal">
    <div class="barra-enlaces" id="barraEnlaces">
        @foreach ($grupos as $titulo => $enlaces)
            @php $visibles = array_filter($enlaces, fn ($e) => (empty($e['permisos']) || $yo->tieneAlgunPermiso(...$e['permisos'])) && (empty($e['sin']) || ! $yo->tienePermiso($e['sin']))); @endphp
            @continue(empty($visibles))
            @unless ($loop->first)<span class="barra-separador" aria-hidden="true"></span>@endunless
            <div class="barra-grupo" role="group" aria-label="{{ $titulo }}" title="{{ $titulo }}">
                @foreach ($visibles as $e)
                    @php $activo = request()->routeIs($e['activo']); @endphp
                    <a href="{{ route($e['ruta']) }}" class="{{ $activo ? 'activo' : '' }}" @if ($activo) aria-current="page" @endif>
                        <span class="icono"><svg class="ico"><use href="#i-{{ $e['icono'] }}"/></svg></span>
                        <small>{{ $e['texto'] }}</small>
                    </a>
                @endforeach
            </div>
        @endforeach
        <span class="barra-separador"></span>
        <form method="POST" action="{{ route('logout') }}">
            @csrf
            <button type="submit">
                <span class="icono"><svg class="ico"><use href="#i-salir"/></svg></span>
                <small>Cerrar</small>
            </button>
        </form>
    </div>
    <button type="button" class="barra-alternar" id="barraAlternar" aria-controls="barraEnlaces" aria-expanded="true" aria-label="Contraer barra de navegación">›</button>
</nav>
@endauth
