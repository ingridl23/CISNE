@extends('layouts.guest')

@section('title', 'Verificación en dos pasos')

@section('content')

<h2 class="text-xl font-bold mb-4">Verificación en dos pasos</h2>

@if ($errors->any())
    <div class="bg-red-100 text-red-700 p-2 rounded mb-3">
        @foreach ($errors->all() as $error)
            <p>{{ $error }}</p>
        @endforeach
    </div>
@endif

<p class="mb-3">Abrí la app de autenticación de tu celular e ingresá el código de 6 dígitos que muestra para CISNE.</p>

<form method="POST" action="{{ route('two-factor.login.store') }}">
    @csrf

    <label for="code" class="block text-sm mb-1">Código</label>
    <input
        id="code"
        type="text"
        name="code"
        inputmode="numeric"
        autocomplete="one-time-code"
        pattern="[0-9 ]*"
        maxlength="7"
        class="w-full border p-2 rounded mb-3"
        autofocus
    >

    <button class="w-full bg-emerald-600 text-white p-2 rounded">
        Ingresar
    </button>
</form>

<details class="mt-4">
    <summary class="text-sm cursor-pointer">¿No tenés el celular? Usá un código de recuperación</summary>

    <form method="POST" action="{{ route('two-factor.login.store') }}" class="mt-3">
        @csrf

        <label for="recovery_code" class="block text-sm mb-1">Código de recuperación</label>
        <input
            id="recovery_code"
            type="text"
            name="recovery_code"
            autocomplete="off"
            class="w-full border p-2 rounded mb-3"
        >

        <p class="text-sm mb-3">Cada código de recuperación sirve una sola vez.</p>

        <button class="w-full bg-emerald-600 text-white p-2 rounded">
            Ingresar con código de recuperación
        </button>
    </form>
</details>

@endsection
