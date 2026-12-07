@extends('layouts.publico', ['tituloPagina' => 'La sesión expiró'])
@section('clase_cuerpo', 'con-marca')
@section('contenido')
<main class="registro" style="max-width:640px">
    <div class="registro-tarjeta" style="margin-top:70px;text-align:center">
        <p class="etiqueta">Error 419</p>
        <h2>La sesión expiró</h2>
        <p class="texto-suave">{{ $exception->getMessage() && 419 == 403 ? $exception->getMessage() : 'Por seguridad tu sesión expiró. Vuelve a cargar la página e inténtalo de nuevo.' }}</p>
        <div class="acciones" style="justify-content:center;margin-top:20px">
            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}" class="btn-borde">‹ Regresar</a>
            <a href="{{ auth()->check() ? route('panel') : route('login') }}" class="btn">Ir al inicio</a>
        </div>
    </div>
</main>
@endsection