<!DOCTYPE html>
<html lang="es">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex">
    <title>@yield('titulo') - CISNE</title>
    <style>
        body {
            margin: 0;
            min-height: 100vh;
            display: flex;
            align-items: center;
            justify-content: center;
            font-family: system-ui, -apple-system, "Segoe UI", Roboto, sans-serif;
            background: #f3f4f6;
            color: #1f2937;
        }

        .caja {
            max-width: 28rem;
            margin: 1rem;
            padding: 2rem;
            background: #fff;
            border-radius: .5rem;
            box-shadow: 0 1px 3px rgba(0, 0, 0, .1);
            text-align: center;
        }

        h1 {
            font-size: 1.4rem;
            margin: 0 0 .75rem;
        }

        p {
            line-height: 1.5;
            color: #4b5563;
        }

        a {
            display: inline-block;
            margin-top: 1rem;
            padding: .6rem 1.2rem;
            background: #10b981;
            color: #fff;
            border-radius: .375rem;
            text-decoration: none;
        }

        a:hover {
            background: #059669;
        }
    </style>
</head>

<body>
    <main class="caja">
        <h1>@yield('titulo')</h1>
        <p>@yield('mensaje')</p>
        <a href="{{ url('/') }}">Volver al inicio</a>
    </main>
</body>

</html>
