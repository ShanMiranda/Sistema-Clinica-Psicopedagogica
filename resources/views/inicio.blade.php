@extends('layouts.publico', ['tituloPagina' => 'Inicio'])
@section('clase_cuerpo', 'con-marca')
@section('contenido')
<main class="inicio">
    <header class="inicio-cabecera">
        <div class="inicio-logo"><img src="{{ asset('img/logo.jpg') }}" alt="Logotipo de la Clínica Psicopedagógica Jean Piaget"></div>
        <div>
            <h1>JEAN PIAGET</h1>
            <p>CLÍNICA PSICOPEDAGÓGICA</p>
        </div>
    </header>

    <section class="inicio-cuerpo">
        <div class="inicio-tarjeta">
            <div><strong>Acompañamiento psicopedagógico</strong>Expedientes, citas e intervenciones en un solo lugar.</div>
        </div>
        <div class="circulo" aria-label="Acceso a la plataforma">
            @php($posiciones = [[30, 12], [64, 9], [88, 33], [88, 66], [65, 91], [33, 91], [10, 66], [10, 34]])
            @foreach ($posiciones as $i => [$x, $y])
                <img src="{{ asset('img/inicio-'.($i + 1).'.png') }}" alt="" class="icono-orbita" style="left: {{ $x }}%; top: {{ $y }}%">
            @endforeach
            <div class="anillo">
                <a href="{{ auth()->check() ? route('panel') : route('login') }}" class="boton-iniciar">{{ auth()->check() ? 'Continuar' : 'Iniciar' }}</a>
            </div>
        </div>
        <div class="inicio-tarjeta">
            <div><strong>Evaluación y seguimiento</strong>Bitácoras clínicas, historial y reportes del equipo.</div>
        </div>
    </section>

    <footer class="inicio-pie">
        <span>Clínica Psicopedagógica Jean Piaget</span>
        <span>Plataforma de uso exclusivo para personal autorizado</span>
        @guest<a href="{{ route('registro') }}">¿Eres especialista? Solicita tu registro</a>@endguest
    </footer>
</main>
@endsection