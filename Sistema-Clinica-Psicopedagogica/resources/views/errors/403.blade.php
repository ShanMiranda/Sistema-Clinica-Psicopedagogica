@extends('layouts.publico', ['tituloPagina' => 'Acceso no autorizado'])
@section('clase_cuerpo', 'con-marca')
@section('contenido')
<main class="registro" style="max-width:640px">
    <div class="registro-tarjeta" style="margin-top:70px;text-align:center">
        <p class="etiqueta">Error 403</p>
        <h2>Acceso no autorizado</h2>
        <p class="texto-suave">{{ $exception->getMessage() && 403 == 403 ? __($exception->getMessage()) : 'No tienes permiso para consultar esta información o realizar esta acción.' }}</p>
        <div class="acciones" style="justify-content:center;margin-top:20px">
            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}" class="btn-borde">‹ Regresar</a>
            <a href="{{ auth()->check() ? route('panel') : route('login') }}" class="btn">Ir al inicio</a>
        </div>
    </div>
</main>
@endsection