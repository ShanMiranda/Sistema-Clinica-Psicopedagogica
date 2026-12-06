{{-- Barra flotante de navegación (identidad del proyecto anterior). Cada enlace se muestra según permisos; el backend vuelve a validar cada ruta. --}}
@php
    $yo = auth()->user();
    // Grupos: operación general · Coordinación · Mi práctica clínica · cuenta. Los permisos no cambian por agrupar.
    $grupos = [
        'Operación' => [
            ['ruta' => 'panel', 'icono' => 'casa', 'texto' => 'Inicio', 'permisos' => ['panel.ver'], 'activo' => 'panel'],
            ['ruta' => 'calendario', 'icono' => 'calendario', 'texto' => 'Calendario', 'permisos' => ['calendario.general'], 'activo' => 'calendario*', 'exacto' => true],
            ['ruta' => 'pacientes.index', 'icono' => 'pacientes', 'texto' => 'Pacientes', 'permisos' => ['pacientes.ver_todos', 'pacientes.ver_asignados', 'expediente_clinico.ver_participacion'], 'activo' => 'pacientes.*', 'exacto' => true],
            ['ruta' => 'reportes.index', 'icono' => 'reporte', 'texto' => 'Reportes', 'permisos' => ['bitacora_administrativa.ver', 'reportes.mensual'], 'activo' => 'reportes.*'],
        ],
        'Coordinación' => [
            ['ruta' => 'personal.index', 'icono' => 'personal', 'texto' => 'Personal', 'permisos' => ['personal.ver'], 'activo' => 'personal.*'],
            ['ruta' => 'solicitudes.index', 'icono' => 'solicitud', 'texto' => 'Solicitudes', 'permisos' => ['solicitudes.revisar'], 'activo' => 'solicitudes.*'],
            ['ruta' => 'pruebas.index', 'icono' => 'pruebas', 'texto' => 'Pruebas', 'permisos' => ['evaluaciones.catalogo'], 'activo' => 'pruebas.*'],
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
    // «Mi práctica clínica» solo se separa cuando la persona también coordina (p. ej. Coordinador que atiende casos);
    // para Titular/Terapeuta/Co-terapeuta el calendario y el directorio ya muestran solo lo propio.
    $hayPractica = $yo && $yo->tienePermiso('personal.ver') && $yo->tienePracticaClinica();
    if ($hayPractica) {
        $practica = [['ruta' => 'calendario', 'parametros' => ['ambito' => 'mias'], 'icono' => 'calendario', 'texto' => 'Mi agenda', 'permisos' => ['calendario.general'], 'activo' => 'calendario*', 'consulta' => ['ambito' => 'mias']]];
        if ($yo->puedeSerResponsable()) {
            $practica[] = ['ruta' => 'pacientes.index', 'parametros' => ['asignados' => 1], 'icono' => 'pacientes', 'texto' => 'Mis pacientes', 'permisos' => [], 'activo' => 'pacientes.index', 'consulta' => ['asignados' => '1']];
        }
        $grupos = array_slice($grupos, 0, 2, true) + ['Mi práctica clínica' => $practica] + array_slice($grupos, 2, null, true);
    }
    // Un enlace con «consulta» solo se marca activo si la URL trae esos parámetros; los «exactos», solo si no los trae.
    $esActivo = function (array $e) use ($hayPractica) {
        if (! request()->routeIs($e['activo'])) {
            return false;
        }
        if (isset($e['consulta'])) {
            return collect($e['consulta'])->every(fn ($v, $k) => (string) request()->query($k) === (string) $v);
        }
        if (! empty($e['exacto']) && $hayPractica) {
            return request()->query('ambito') !== 'mias' && ! request()->boolean('asignados');
        }

        return true;
    };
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
                    @php $activo = $esActivo($e); @endphp
                    <a href="{{ route($e['ruta'], $e['parametros'] ?? []) }}" class="{{ $activo ? 'activo' : '' }}" @if ($activo) aria-current="page" @endif>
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