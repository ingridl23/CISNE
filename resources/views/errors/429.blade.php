@extends('errors.layout')

@php
    $segundos = (int) ($exception->getHeaders()['Retry-After'] ?? 60);
    $espera = $segundos >= 120 ? ceil($segundos / 60).' minutos' : ($segundos > 60 ? '1 minuto' : "$segundos segundos");
@endphp

@section('titulo', 'Demasiados intentos')

@section('mensaje')
    Hiciste muchos intentos seguidos. Por seguridad, esperá {{ $espera }} y volvé a probar.
@endsection
