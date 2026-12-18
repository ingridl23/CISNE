@extends('layouts.guest')

@section('title', 'Confirmar contraseña')

@section('content')

<h2 class="text-xl font-bold mb-4">Confirmá tu contraseña</h2>

<p class="mb-3">Por seguridad, antes de cambiar la verificación en dos pasos ingresá de nuevo tu contraseña.</p>

@if ($errors->any())
    <div class="bg-red-100 text-red-700 p-2 rounded mb-3">
        @foreach ($errors->all() as $error)
            <p>{{ $error }}</p>
        @endforeach
    </div>
@endif

<form method="POST" action="{{ route('password.confirm.store') }}">
    @csrf

    <label for="password" class="block text-sm mb-1">Contraseña</label>
    <input
        id="password"
        type="password"
        name="password"
        autocomplete="current-password"
        class="w-full border p-2 rounded mb-3"
        required
        autofocus
    >

    <button class="w-full bg-emerald-600 text-white p-2 rounded">
        Confirmar
    </button>
</form>

@endsection
