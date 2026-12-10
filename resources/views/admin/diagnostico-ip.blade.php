@extends('admin.layouts')

@section('title', 'Diagnóstico de IP')

@section('panel-content')
    <h2 class="text-2xl font-bold text-gray-700 mb-6">Diagnóstico de IP</h2>

    <div class="p-4 rounded mb-6 {{ $diagnostico['estado'] === 'ok' ? 'bg-emerald-50 border border-emerald-300' : 'bg-yellow-50 border border-yellow-300' }}">
        <p class="font-semibold">{{ $diagnostico['estado'] === 'ok' ? '✅' : '⚠️' }} {{ $diagnostico['titulo'] }}</p>
        <p class="text-sm text-gray-700 mt-1">{{ $diagnostico['detalle'] }}</p>
    </div>

    <table class="w-full border-collapse text-sm">
        <tbody>
            <tr class="border-b">
                <th class="p-2 text-left w-64">IP que usa el sitio (tu IP)</th>
                <td class="p-2 font-mono">{{ $detectada }}</td>
            </tr>
            <tr class="border-b">
                <th class="p-2 text-left">IP de la conexión</th>
                <td class="p-2 font-mono">{{ $conexion }}</td>
            </tr>
            <tr class="border-b">
                <th class="p-2 text-left">TRUSTED_PROXIES</th>
                <td class="p-2 font-mono">{{ $proxiesConfigurados !== '' ? $proxiesConfigurados : '(vacío)' }}</td>
            </tr>
            @forelse ($headers as $nombre => $valor)
                <tr class="border-b">
                    <th class="p-2 text-left">{{ $nombre }}</th>
                    <td class="p-2 font-mono break-all">{{ $valor }}</td>
                </tr>
            @empty
                <tr class="border-b">
                    <th class="p-2 text-left">Headers de proxy</th>
                    <td class="p-2 text-gray-500">ninguno</td>
                </tr>
            @endforelse
        </tbody>
    </table>

    <p class="text-sm text-gray-500 mt-6">
        Para comprobarlo, buscá "cuál es mi IP" en Google: tiene que coincidir con "IP que usa el sitio".
    </p>
@endsection
