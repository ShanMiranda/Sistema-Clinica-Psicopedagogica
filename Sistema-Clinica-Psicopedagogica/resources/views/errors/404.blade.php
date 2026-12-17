@extends('layouts.publico', ['tituloPagina' => 'No encontrado'])
@section('clase_cuerpo', 'con-marca')
@section('contenido')
<main class="registro" style="max-width:640px">
    <div class="registro-tarjeta" style="margin-top:70px;text-align:center">
        <p class="etiqueta">Error 404</p>
        <h2>No encontrado</h2>
        <p class="texto-suave">{{ $exception->getMessage() && 404 == 403 ? $exception->getMessage() : 'El elemento que buscas no existe o ya no está disponible.' }}</p>
        <div class="acciones" style="justify-content:center;margin-top:20px">
            <a href="{{ url()->previous() !== url()->current() ? url()->previous() : url('/') }}" class="btn-borde">‹ Regresar</a>
            <a href="{{ auth()->check() ? route('panel') : route('login') }}" class="btn">Ir al inicio</a>
        </div>
    </div>
</main>
@endsection
