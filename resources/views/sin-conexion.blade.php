<!DOCTYPE html>
{{--
    Lo que sirve el service worker cuando no hay conexión y no hay nada guardado
    en el dispositivo (si un admin guardó álbumes, sirve «En este dispositivo»).

    Una vista suelta, con el estilo y el logo embebidos: tiene que verse sin los
    assets compilados, que es justo el caso en el que aparece.
--}}
<html lang="es">
    <head>
        <meta charset="utf-8">
        <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
        <meta name="theme-color" content="#1F1530">
        <title>Sin conexión - Puya</title>
        <style>
            :root { color-scheme: dark; }
            body {
                margin: 0;
                min-height: 100vh;
                display: grid;
                place-items: center;
                background: #1F1530;
                color: #f4eefb;
                font-family: ui-sans-serif, system-ui, sans-serif;
                text-align: center;
                padding: 2rem;
                box-sizing: border-box;
            }
            img { width: 112px; height: 112px; }
            h1 { font-size: 1.375rem; margin: 1.5rem 0 .5rem; font-weight: 600; }
            p { color: #c9bcd9; margin: 0 auto 1.75rem; line-height: 1.6; max-width: 32ch; }
            button {
                background: #F2B544;
                color: #1F1530;
                border: 0;
                border-radius: .5rem;
                padding: .7rem 1.4rem;
                font: inherit;
                font-weight: 600;
                cursor: pointer;
            }
            button:hover { background: #f6c86e; }
        </style>
    </head>
    <body>
        <main>
            {{-- Embebido: sin conexión no se puede pedir la imagen. --}}
            <img src="data:image/png;base64,{{ base64_encode(file_get_contents(public_path('img/logo-256.png'))) }}" alt="Puya">
            <h1>Sin conexión</h1>
            <p>No pudimos llegar a Puya. Cuando vuelva la señal, probá de nuevo.</p>
            <button type="button" onclick="location.reload()">Reintentar</button>
        </main>
    </body>
</html>
