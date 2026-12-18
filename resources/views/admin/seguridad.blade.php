@extends('admin.layouts')

@section('title', 'Seguridad')

@section('panel-content')
    <h2 class="text-2xl font-bold text-gray-700 mb-6">Verificación en dos pasos</h2>

    @if (session('aviso'))
        <div class="p-4 rounded mb-6 bg-yellow-50 border border-yellow-300">{{ session('aviso') }}</div>
    @endif

    <p class="text-gray-700 mb-6">
        Además de la contraseña, para entrar al panel se pide un código de 6 dígitos que genera una app
        en tu celular (Google Authenticator, Microsoft Authenticator o similar). Así, aunque alguien
        consiga tu contraseña, no puede entrar sin tu celular.
    </p>

    {{-- ============ 1. Sin 2FA ============ --}}
    @if (! $activo && ! $pendiente)
        <div class="p-4 rounded mb-6 bg-yellow-50 border border-yellow-300">
            <p class="font-semibold">⚠️ La verificación en dos pasos está desactivada.</p>
        </div>

        <form method="POST" action="{{ route('two-factor.enable') }}">
            @csrf
            <button class="bg-emerald-600 text-white px-4 py-2 rounded">Activar</button>
        </form>
    @endif

    {{-- ============ 2. Activando: escanear el QR y confirmar ============ --}}
    @if ($pendiente)
        <ol class="list-decimal ml-6 space-y-2 mb-6 text-gray-700">
            <li>Instalá en tu celular una app de autenticación (Google Authenticator o Microsoft Authenticator).</li>
            <li>En la app, agregá una cuenta nueva y escaneá este código QR.</li>
            <li>Escribí abajo el código de 6 dígitos que te muestra la app.</li>
        </ol>

        <div class="inline-block bg-white p-4 border rounded mb-4" id="qr-2fa">
            {!! $qr !!}
        </div>

        <p class="text-sm text-gray-600 mb-6">
            ¿No podés escanear? Cargá esta clave a mano en la app:
            <span class="font-mono break-all">{{ $clave }}</span>
        </p>

        @if ($errors->confirmTwoFactorAuthentication->any())
            <div class="bg-red-100 text-red-700 p-2 rounded mb-3">
                @foreach ($errors->confirmTwoFactorAuthentication->all() as $error)
                    <p>{{ $error }}</p>
                @endforeach
            </div>
        @endif

        <form method="POST" action="{{ route('two-factor.confirm') }}" class="mb-6">
            @csrf
            <label for="code" class="block text-sm mb-1">Código de la app</label>
            <input id="code" type="text" name="code" inputmode="numeric" autocomplete="one-time-code"
                maxlength="7" class="border p-2 rounded mr-2" required autofocus>
            <button class="bg-emerald-600 text-white px-4 py-2 rounded">Confirmar y activar</button>
        </form>

        <form method="POST" action="{{ route('two-factor.disable') }}">
            @csrf
            @method('DELETE')
            <button class="text-sm text-gray-600 underline">Cancelar</button>
        </form>
    @endif

    {{-- ============ 3. Activo ============ --}}
    @if ($activo)
        <div class="p-4 rounded mb-6 bg-emerald-50 border border-emerald-300">
            <p class="font-semibold">✅ La verificación en dos pasos está activa.</p>
            @if ($activadoEl)
                <p class="text-sm text-gray-700 mt-1">Desde el {{ $activadoEl->format('d/m/Y') }}.</p>
            @endif
        </div>

        @if ($codigos)
            <div class="p-4 rounded mb-6 bg-white border border-gray-300">
                <p class="font-semibold mb-2">Guardá estos códigos de recuperación</p>
                <p class="text-sm text-gray-700 mb-3">
                    Si perdés el celular, cada uno te deja entrar una vez. Anotalos en papel o guardalos
                    en un lugar seguro: <strong>no se vuelven a mostrar</strong>.
                </p>
                <ul class="font-mono grid grid-cols-2 gap-1" id="codigos-recuperacion">
                    @foreach ($codigos as $codigo)
                        <li>{{ $codigo }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="flex gap-3">
            <form method="POST" action="{{ route('two-factor.regenerate-recovery-codes') }}">
                @csrf
                <button class="bg-gray-200 px-4 py-2 rounded">Generar códigos de recuperación nuevos</button>
            </form>

            @unless (config('seguridad.admin_2fa_obligatorio'))
                <form method="POST" action="{{ route('two-factor.disable') }}">
                    @csrf
                    @method('DELETE')
                    <button class="bg-red-600 text-white px-4 py-2 rounded">Desactivar</button>
                </form>
            @endunless
        </div>
    @endif
@endsection
