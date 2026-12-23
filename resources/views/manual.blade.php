@php
    /*
     * El índice: se dibuja dos veces con la misma lista, en la columna fija de la
     * pantalla y como página propia en el PDF. Cada id es el ancla de su título.
     */
    $indice = [
        ['primeros-pasos', 'Primeros pasos', [
            ['que-es', 'Qué es Puya'],
            ['crear-cuenta', 'Crear tu cuenta'],
            ['confirmar-email', 'Confirmar el email'],
            ['espera', 'La espera y tus lugares'],
            ['entrar', 'Entrar y salir'],
            ['donde-estas', '¿Dónde estás hoy?'],
            ['olvide', 'Si te olvidaste la contraseña'],
        ]],
        ['pantalla', 'La pantalla', [
            ['barra-lateral', 'La barra lateral'],
            ['barra-reproduccion', 'La barra de reproducción'],
            ['celular', 'En el celular'],
        ]],
        ['escuchar', 'Escuchar', [
            ['biblioteca', 'Álbumes, intérpretes y canciones'],
            ['buscar', 'Buscar'],
            ['reproducir', 'Reproducir'],
            ['nube-escuchar', 'Lo que está en la nube'],
            ['informacion', 'La información de un tema'],
        ]],
        ['playlists', 'Playlists', [
            ['playlist-crear', 'Crear una playlist'],
            ['playlist-agregar', 'Agregar temas'],
            ['playlist-varios', 'Elegir varios temas'],
            ['playlist-ordenar', 'Ordenar y quitar'],
            ['deshacer', 'Deshacer y rehacer'],
            ['pausas', 'Pausas y notas'],
            ['dividir', 'Dividir un tema en partes'],
            ['grupos', 'Grupos'],
            ['tilde', 'Tu tilde'],
            ['gris', 'Temas en gris'],
            ['quien-ve', 'Quién ve una playlist'],
            ['carpetas', 'Carpetas'],
        ]],
        ['scripts', 'Scripts', [
            ['script-armar', 'Armar un script'],
            ['script-escribir', 'Comentarios y notas'],
            ['script-exportar', 'PDF y texto'],
        ]],
        ['respaldo', 'Exportar e importar', []],
        ['bloqueo', 'Bloqueo de pantalla', [
            ['bloqueo-poner', 'Cómo se bloquea'],
            ['bloqueo-que', 'Qué pasa mientras está bloqueada'],
            ['bloqueo-sacar', 'Cómo se desbloquea'],
            ['bloqueo-limites', 'Lo que el bloqueo no puede frenar'],
        ]],
        ['instalar', 'Instalar Puya como app', []],
        ['atajos', 'Atajos de teclado', []],
        ['editores', 'Para editores', []],
        ['admins', 'Para administradores', [
            ['admin-cuentas', 'Aprobar cuentas y roles'],
            ['admin-lugares', 'Lugares'],
            ['admin-habilitar', 'Habilitar desde cada álbum, playlist, carpeta o script'],
            ['admin-subir', 'Subir un CD'],
            ['admin-album', 'Editar un álbum y sus temas'],
            ['admin-nube', 'La nube'],
            ['admin-descargas', 'Descargas'],
            ['admin-offline', 'Escuchar sin conexión'],
            ['admin-actividad', 'Actividad'],
            ['admin-estadisticas', 'Estadísticas'],
            ['admin-backups', 'Backups'],
        ]],
        ['problemas', 'Si algo no anda', []],
    ];
@endphp
<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <title>Manual de uso · Puya</title>
    <link rel="icon" href="/favicon.ico?v=2" sizes="any">
    <style>
        :root {
            --texto: #22192e;
            --suave: #6a6176;
            --borde: #e4dfe9;
            --fondo: #ffffff;
            --fondo-alt: #f7f4f9;
            --marca: #1f1530;
            --acento: #9b3d68;
            --acento-claro: #f6e9ef;
            --aviso: #7a4f00;
            --aviso-fondo: #fff6e0;
            --aviso-borde: #f0d48a;
        }

        * { box-sizing: border-box; }

        body {
            margin: 0;
            background: var(--fondo);
            color: var(--texto);
            font: 16px/1.6 system-ui, -apple-system, "Segoe UI", Roboto, Helvetica, Arial, sans-serif;
        }

        a { color: var(--acento); }

        .layout {
            display: grid;
            grid-template-columns: 270px minmax(0, 1fr);
            min-height: 100vh;
        }

        /* --- Índice lateral --- */
        .indice {
            position: sticky;
            top: 0;
            align-self: start;
            max-height: 100vh;
            overflow-y: auto;
            padding: 24px 20px;
            border-right: 1px solid var(--borde);
            background: var(--fondo-alt);
            font-size: 14px;
        }

        .indice .logo { display: flex; align-items: center; gap: 10px; margin-bottom: 18px; color: var(--marca); font-weight: 700; font-size: 18px; text-decoration: none; }
        .indice .logo img { width: 34px; height: 34px; }
        .indice summary { cursor: pointer; font-weight: 600; list-style: none; }
        .indice summary::-webkit-details-marker { display: none; }
        .indice ol { margin: 0; padding: 0; list-style: none; }
        .indice > details > ol { margin-top: 12px; }
        .indice li { margin: 2px 0; }
        .indice li ol { margin: 2px 0 8px 12px; }
        .indice a { display: block; padding: 3px 8px; border-radius: 6px; color: var(--texto); text-decoration: none; }
        .indice li ol a { color: var(--suave); }
        .indice a:hover { background: var(--acento-claro); color: var(--acento); }

        /* --- Contenido --- */
        main { width: 100%; max-width: 880px; padding: 24px 40px 80px; }

        .barra { display: flex; flex-wrap: wrap; justify-content: flex-end; gap: 12px; margin-bottom: 24px; font-size: 14px; }

        .boton {
            display: inline-flex; align-items: center; gap: 6px; padding: 8px 14px;
            border: 1px solid var(--marca); border-radius: 8px; background: var(--marca);
            color: #fff; font-weight: 600; text-decoration: none;
        }
        .boton--secundario { background: transparent; color: var(--marca); }

        .portada { display: flex; align-items: center; gap: 24px; padding: 8px 0 28px; border-bottom: 1px solid var(--borde); margin-bottom: 24px; }
        .portada img { width: 96px; height: 96px; flex-shrink: 0; }
        .portada p { margin: 0; color: var(--suave); }
        .portada .marca { font-size: 14px; font-weight: 600; letter-spacing: .06em; text-transform: uppercase; color: var(--acento); }
        .portada h1 { margin: 4px 0 8px; font-size: 36px; line-height: 1.15; color: var(--marca); }

        h2 { margin: 56px 0 12px; padding-bottom: 8px; border-bottom: 2px solid var(--acento-claro); font-size: 28px; line-height: 1.25; color: var(--marca); }
        h3 { margin: 32px 0 8px; font-size: 20px; }
        h2, h3 { scroll-margin-top: 16px; }

        p, ul, ol { margin: 0 0 12px; }
        li { margin: 4px 0; }

        .boton-ui {
            display: inline-block; padding: 0 6px; border: 1px solid var(--borde); border-radius: 4px;
            background: var(--fondo-alt); font-size: .92em; font-weight: 600; white-space: nowrap;
        }

        kbd {
            display: inline-block; min-width: 1.6em; padding: 0 5px; border: 1px solid var(--borde); border-bottom-width: 2px;
            border-radius: 4px; background: #fff; font: 600 .85em/1.5 ui-monospace, monospace; text-align: center;
        }

        .etiqueta {
            display: inline-block; margin-left: 8px; padding: 1px 8px; border-radius: 999px; vertical-align: middle;
            background: var(--acento-claro); color: var(--acento); font-size: 12px; font-weight: 700; letter-spacing: .04em; text-transform: uppercase;
        }

        .nota, .aviso { margin: 16px 0; padding: 12px 16px; border: 1px solid; border-radius: 8px; break-inside: avoid; }
        .nota { border-color: #e7c7d6; background: var(--acento-claro); }
        .aviso { border-color: var(--aviso-borde); background: var(--aviso-fondo); color: var(--aviso); }
        .nota > :last-child, .aviso > :last-child { margin-bottom: 0; }

        figure { margin: 20px 0 24px; break-inside: avoid; }
        figure img { display: block; max-width: 100%; height: auto; border: 1px solid var(--borde); border-radius: 8px; box-shadow: 0 1px 4px rgba(0,0,0,.06); }
        figure.movil img { max-width: 300px; border-radius: 18px; }
        figcaption { margin-top: 6px; color: var(--suave); font-size: 14px; }

        /* Dos capturas del celular, una al lado de la otra. */
        .par { display: flex; flex-wrap: wrap; gap: 20px; align-items: flex-start; }
        .par figure { flex: 1 1 260px; max-width: 300px; margin: 12px 0; }

        table { width: 100%; margin: 12px 0 20px; border-collapse: collapse; font-size: 15px; }
        th, td { padding: 8px 10px; border-bottom: 1px solid var(--borde); text-align: left; vertical-align: top; }
        th { background: var(--fondo-alt); font-weight: 600; }
        tr { break-inside: avoid; }

        .indice-impreso { display: none; }

        /* --- Celular: el índice pasa arriba y se despliega al tocarlo --- */
        @media (max-width: 900px) {
            .layout { display: block; }
            .indice { position: static; max-height: none; border-right: 0; border-bottom: 1px solid var(--borde); padding: 12px 16px; }
            .indice .logo { margin-bottom: 8px; }
            .indice summary::after { content: " ▾"; color: var(--suave); }
            .indice details[open] summary::after { content: " ▴"; }
            main { padding: 20px 16px 64px; }
            .portada { gap: 16px; }
            .portada img { width: 64px; height: 64px; }
            .portada h1 { font-size: 28px; }
            h2 { font-size: 24px; }
            figure.movil img, .par figure { max-width: 100%; }
            table, thead, tbody, tr, th, td { display: block; }
            thead { display: none; }
            tr { padding: 8px 0; border-bottom: 1px solid var(--borde); }
            td { padding: 2px 0; border: 0; }
            td:first-child { font-weight: 600; }
        }

        @media (min-width: 901px) {
            .indice summary { pointer-events: none; }
        }

        /* --- PDF / impresión --- */
        @page { size: A4; margin: 16mm 15mm 18mm; }

        @media print {
            body { font-size: 11.5pt; line-height: 1.5; }
            .layout { display: block; }
            .indice, .barra { display: none; }
            main { max-width: none; padding: 0; }
            a { color: inherit; text-decoration: none; }

            .portada { flex-direction: column; align-items: flex-start; justify-content: center; min-height: 240mm; border: 0; break-after: page; }
            .portada img { width: 120px; height: 120px; }
            .portada h1 { font-size: 34pt; }

            .indice-impreso { display: block; break-after: page; }
            .indice-impreso h2 { break-before: auto; margin-top: 0; }
            .indice-impreso ol { padding-left: 30px; }
            .indice-impreso > ol > li { margin: 6px 0; font-weight: 600; }
            .indice-impreso li ol { font-weight: 400; }

            .capitulo { break-before: page; }
            /* Con margin-top: 0 Chromium duplica el título en los marcadores del PDF. */
            h2 { margin-top: 2mm; font-size: 22pt; }
            h3 { font-size: 15pt; }
            h2, h3 { break-after: avoid; }
            figure img { box-shadow: none; max-height: 200mm; width: auto; }
            figure.movil img, .par figure img { max-height: 120mm; }
            figure { margin: 10px 0 14px; }
        }
    </style>
</head>
<body>
<div class="layout">
    <aside class="indice">
        <a class="logo" href="{{ url('/') }}"><img src="/img/logo-256.png" alt="">Puya</a>
        <details id="indice-desplegable" open>
            <summary>Índice</summary>
            <ol>
                @foreach ($indice as [$id, $titulo, $hijos])
                    <li>
                        <a href="#{{ $id }}">{{ $titulo }}</a>
                        @if ($hijos)
                            <ol>
                                @foreach ($hijos as [$hid, $htitulo])
                                    <li><a href="#{{ $hid }}">{{ $htitulo }}</a></li>
                                @endforeach
                            </ol>
                        @endif
                    </li>
                @endforeach
            </ol>
        </details>
    </aside>

    <main>
        <div class="barra">
            <a href="{{ url('/') }}" class="boton boton--secundario">Ir a Puya</a>
            @if ($pdf)
                <a href="{{ $pdf }}" class="boton" download="{{ \App\Http\Controllers\ManualController::NOMBRE_PDF }}" data-test="descargar-pdf">Descargar PDF</a>
            @endif
        </div>

        <header class="portada">
            <img src="/img/logo-256.png" alt="">
            <div>
                <p class="marca">Puya · Editorial Tarpa</p>
                <h1>Manual de uso</h1>
                <p>Cómo escuchar, armar playlists y scripts, y administrar la biblioteca de música.</p>
                <p>Actualizado en diciembre de 2026.</p>
            </div>
        </header>

        <nav class="indice-impreso" aria-hidden="true">
            <h2>Índice</h2>
            <ol>
                @foreach ($indice as [$id, $titulo, $hijos])
                    <li>
                        <a href="#{{ $id }}">{{ $titulo }}</a>
                        @if ($hijos)
                            <ol>
                                @foreach ($hijos as [$hid, $htitulo])
                                    <li><a href="#{{ $hid }}">{{ $htitulo }}</a></li>
                                @endforeach
                            </ol>
                        @endif
                    </li>
                @endforeach
            </ol>
        </nav>


        {{-- ============================================================ --}}
        <div class="capitulo">
            <h2 id="primeros-pasos">Primeros pasos</h2>

            <div class="nota">
                <p>
                    Las capturas de este manual usan <strong>datos de ejemplo inventados</strong>: los discos, las personas y los
                    lugares no existen. En tu Puya vas a ver los de la editorial.
                </p>
            </div>

            <h3 id="que-es">Qué es Puya</h3>
            <p>
                Puya es la biblioteca de música de la editorial Tarpa: los CDs de la editorial, playlists para las ceremonias y
                guiones para imprimir, en el navegador de la compu y en el celular. El nombre viene de la <em>puya</em>, las
                oraciones cantadas del budismo tradicional.
            </p>
            <p>
                Es una app interna: cada persona escucha lo que la editorial habilitó para su <strong>lugar</strong> (un centro o
                un anexo). Una persona puede ir a varios lugares, y <strong>tiene un rol en cada uno</strong>: al entrar dice
                <a href="#donde-estas">dónde está</a> y usa Puya con el rol de ese lugar. Hay tres roles:
            </p>
            <table>
                <thead><tr><th>Rol</th><th>Qué puede hacer en el lugar donde está</th></tr></thead>
                <tbody>
                    <tr><td>Coordinador</td><td>Escucha lo habilitado ahí y arma sus propias playlists y scripts.</td></tr>
                    <tr><td>Editor</td><td>Lo mismo, y además edita las playlists y los scripts de otras personas que se ven ahí, y guarda álbumes para escuchar sin conexión.</td></tr>
                    <tr><td>Admin</td><td>Lo mismo que un editor, y además decide qué se ve en su centro y quién va: aprueba cuentas, suma o saca personas y les cambia el rol. También sube CDs y corrige los álbumes que se ven en su centro.</td></tr>
                </tbody>
            </table>
            <p>
                En un <strong>anexo todos son coordinadores</strong>: quien es admin o editor en un centro, en un anexo es
                coordinador. Aparte está el <strong>superadmin</strong>, que ve todo sin importar el lugar y hace lo de toda la
                editorial: maneja la nube, crea los lugares, descarga los MP3 y bloquea cuentas.
            </p>

            <h3 id="crear-cuenta">Crear tu cuenta</h3>
            <p>Se puede entrar con una cuenta de Google o con un email y una contraseña.</p>
            <ol>
                <li>Abrí Puya y tocá <span class="boton-ui">Creá una</span>, abajo del formulario para entrar.</li>
                <li>Completá tu nombre y apellido, tu email y una contraseña (dos veces).</li>
                <li>En <strong>«¿A qué lugares vas?»</strong>, tildá los centros y anexos donde participás. Podés elegir varios.</li>
                <li>Tocá <span class="boton-ui">Crear cuenta</span>.</li>
            </ol>
            <p>Si preferís usar tu cuenta de Google, tocá <span class="boton-ui">Continuar con Google</span> en la pantalla de entrada: no hace falta crear una contraseña.</p>
            <x-manual-figura archivo="registro" pie="El formulario para crear una cuenta, con la lista de lugares." />

            <h3 id="confirmar-email">Confirmar el email</h3>
            <p>
                Si te registraste con email, te llega un correo con un enlace para confirmar que la dirección es tuya. Abrilo y
                listo. Si no llegó, buscalo en «Correo no deseado» o tocá <span class="boton-ui">Mandármelo de nuevo</span>.
            </p>
            <x-manual-figura archivo="confirmar-email" pie="Hasta confirmar el email, Puya muestra esta pantalla." />

            <h3 id="espera">La espera y tus lugares</h3>
            <p>
                Toda cuenta nueva queda <strong>en revisión</strong> hasta que un administrador la aprueba. Mientras tanto podés
                corregir tus lugares y guardarlos con <span class="boton-ui">Guardar mis lugares</span>. Cuando te avisen que ya
                estás habilitado, tocá <span class="boton-ui">Ya me habilitaron</span>.
            </p>
            <x-manual-figura archivo="espera" pie="La cuenta en revisión: se pueden corregir los lugares mientras tanto." />

            <h3 id="entrar">Entrar y salir</h3>
            <p>
                Escribí tu email y tu contraseña y tocá <span class="boton-ui">Entrar</span>, o usá el botón de Google. Con
                <strong>Recordarme en este dispositivo</strong> tildado, la sesión queda abierta aunque cierres el navegador.
                Después de varios intentos fallidos seguidos, Puya pide esperar un minuto antes de probar de nuevo.
            </p>
            <x-manual-figura archivo="login" pie="La pantalla para entrar." />
            <p>
                Para salir, tocá tu nombre, abajo en la barra lateral, y <span class="boton-ui">Cerrar sesión</span>. Puya borra
                de ese navegador lo que estaba mostrando: el botón «atrás» ya no vuelve a mostrar tus playlists. Conviene
                hacerlo siempre en una compu compartida. Los álbumes guardados para <a href="#admin-offline">escuchar sin
                conexión</a> quedan en el dispositivo.
            </p>

            <h3 id="donde-estas">¿Dónde estás hoy?</h3>
            <p>
                Si vas a más de un lugar, al entrar Puya pregunta <strong>«¿Dónde estás hoy?»</strong>. Elegí el centro o el
                anexo donde estás: vas a ver lo habilitado ahí (más lo tuyo) y vas a tener el rol de ese lugar. Si vas a un solo
                lugar, entrás directo.
            </p>
            <p>
                Arriba en la barra lateral se ve dónde estás y con qué rol. Tocalo para cambiar de lugar cuando quieras.
            </p>
            <x-manual-figura archivo="donde-estas" pie="«¿Dónde estás hoy?»: cada lugar con el rol que tenés ahí." />

            <h3 id="olvide">Si te olvidaste la contraseña</h3>
            <p>
                En la pantalla para entrar, tocá <span class="boton-ui">¿Te la olvidaste?</span>, escribí tu email y te llega un
                enlace para elegir una nueva. Sirve también si siempre entraste con Google y ahora querés una contraseña.
            </p>
            <p>
                Por seguridad, Puya responde lo mismo aunque ese email no tenga cuenta. Si el enlace no te llega, revisá que sea
                el email con el que te registraste y buscalo en «Correo no deseado». Elegir la contraseña nueva cierra la sesión
                en los demás dispositivos.
            </p>
            <x-manual-figura archivo="olvide-clave" pie="Pedir el enlace para una contraseña nueva." />
        </div>

        {{-- ============================================================ --}}
        <div class="capitulo">
            <h2 id="pantalla">La pantalla</h2>
            <p>
                Puya se inspira en el clásico reproductor de música de escritorio: la biblioteca a la izquierda, la reproducción
                arriba y el contenido en el centro.
            </p>
            <x-manual-figura archivo="biblioteca" pie="La biblioteca, con la barra lateral a la izquierda y la de reproducción arriba." />

            <h3 id="barra-lateral">La barra lateral</h3>
            <table>
                <thead><tr><th>Parte</th><th>Qué tiene</th></tr></thead>
                <tbody>
                    <tr><td>Biblioteca</td><td><strong>Álbumes</strong>, <strong>Intérpretes</strong> y <strong>Canciones</strong>.</td></tr>
                    <tr><td>Playlists</td><td>Las tuyas arriba y, en «De otros», las de otras personas que podés ver. Primero van las <a href="#carpetas">carpetas</a>, que se abren con la flechita. Debajo, los <a href="#grupos">grupos</a>. El <span class="boton-ui">+</span> crea una playlist, un grupo o una carpeta.</td></tr>
                    <tr><td>Scripts</td><td>Los guiones que podés ver. El <span class="boton-ui">+</span> crea uno nuevo.</td></tr>
                    <tr><td>Arriba</td><td>Dónde estás y con qué rol. Si vas a varios lugares, tocalo para cambiar.</td></tr>
                    <tr><td>Administración</td><td>Según tu rol donde estás: <strong>En este dispositivo</strong> (editores y admins), <strong>Usuarios</strong>, <strong>Subir CD</strong> y lo que se ve en tu centro (admins). El superadmin tiene además Nube y Lugares.</td></tr>
                    <tr><td>Abajo</td><td><strong>Manual de uso</strong> (este manual), <strong>Instalar app</strong> si se puede, y tu nombre, con la configuración y <strong>Cerrar sesión</strong>.</td></tr>
                </tbody>
            </table>
            <p>El botón <span class="boton-ui">☰</span> de arriba a la izquierda la esconde y la vuelve a mostrar.</p>

            <h3 id="barra-reproduccion">La barra de reproducción</h3>
            <p>En la compu, arriba de todo, de izquierda a derecha:</p>
            <ul>
                <li><strong>Anterior, reproducir o pausar, siguiente.</strong></li>
                <li><strong>El volumen</strong> y el botón para silenciar.</li>
                <li><strong>El visor</strong>: qué suena, el intérprete y el álbum, con la barra para adelantar o volver.</li>
                <li><strong>Repetir</strong>: cada toque cambia entre no repetir, repetir la lista y repetir el tema.</li>
                <li><strong>El candado</strong>, que <a href="#bloqueo">bloquea la pantalla</a>.</li>
                <li><strong>Buscar</strong>.</li>
            </ul>
            <x-manual-figura archivo="album-sonando" pie="Un álbum sonando: el visor muestra el tema y cuánto lleva." />

            <h3 id="celular">En el celular</h3>
            <p>
                La barra lateral se abre con <span class="boton-ui">☰</span>. Mientras algo suena, el reproductor baja a una barra
                fija al pie de la pantalla, con el tema, pausa y siguiente. Al tocarla se abre a <strong>pantalla completa</strong>,
                con la carátula grande, la barra para adelantar, repetir y el candado.
            </p>
            <div class="par">
                <x-manual-figura archivo="biblioteca-movil" movil pie="La biblioteca en el celular." />
                <x-manual-figura archivo="movil-album" movil pie="Un álbum sonando: el reproductor queda abajo." />
                <x-manual-figura archivo="movil-reproductor" movil pie="El reproductor a pantalla completa." />
            </div>
        </div>

        {{-- ============================================================ --}}
        <div class="capitulo">
            <h2 id="escuchar">Escuchar</h2>

            <h3 id="biblioteca">Álbumes, intérpretes y canciones</h3>
            <ul>
                <li><strong>Álbumes</strong>: la grilla de carátulas. Tocá una para abrir el álbum.</li>
                <li><strong>Intérpretes</strong>: la lista de quienes cantan o tocan, cada uno con sus álbumes.</li>
                <li><strong>Canciones</strong>: todos los temas en una tabla. Tocá el título de una columna para ordenar por ella.</li>
            </ul>
            <p>Sólo aparece lo que está habilitado en el lugar donde estás.</p>
            <x-manual-figura archivo="interpretes" pie="Intérpretes: a la izquierda la lista, a la derecha sus álbumes." />
            <x-manual-figura archivo="canciones" pie="Canciones: todos los temas que podés escuchar." />

            <h3 id="buscar">Buscar</h3>
            <p>
                Escribí en <strong>Buscar</strong> (arriba a la derecha, o la lupa en el celular). Encuentra álbumes y canciones por
                título, intérprete o compositor. En la compu, la tecla <kbd>/</kbd> lleva directo al buscador.
            </p>
            <x-manual-figura archivo="buscar" pie="Los resultados de buscar «luna»." />

            <h3 id="reproducir">Reproducir</h3>
            <ul>
                <li>En un álbum o una playlist, <span class="boton-ui">Reproducir</span> empieza desde el primer tema.</li>
                <li>En la compu, <strong>doble clic</strong> en un tema lo reproduce. El clic simple sólo lo elige.</li>
                <li>En el celular, un toque en un tema lo reproduce.</li>
                <li>La música <strong>sigue sonando al navegar</strong> por Puya: podés buscar otra cosa sin cortarla.</li>
                <li>No hay modo aleatorio, a propósito: en una ceremonia el orden importa.</li>
                <li>
                    Los <strong>controles del sistema</strong> también funcionan: la pantalla de bloqueo del celular, los botones
                    de los auriculares y las teclas multimedia del teclado.
                </li>
                <li>
                    Puya anota qué temas se escuchan, cuánto tiempo y desde qué lugar, y qué días entra cada persona. Lo usa
                    solo el superadmin, para las <a href="#admin-estadisticas">estadísticas de uso</a>.
                </li>
            </ul>

            <h3 id="nube-escuchar">Lo que está en la nube</h3>
            <p>
                Algunos CDs están guardados en la nube de la editorial y no en el servidor de Puya. Suenan igual: la primera vez
                que alguien los escucha, Puya los trae (aparece <strong>«Trayendo de la nube…»</strong> unos segundos). Mientras
                suena un tema, el siguiente se va trayendo de fondo, así no hay espera entre temas.
            </p>

            <h3 id="informacion">La información de un tema</h3>
            <p>
                En un álbum, el botón <span class="boton-ui">ⓘ</span> de cada tema muestra todos sus datos: álbum, intérprete,
                compositor, año, género, número de pista, duración y los datos técnicos del archivo.
            </p>
            <x-manual-figura archivo="info-pista" pie="La información completa de un tema." />
        </div>

        {{-- ============================================================ --}}
        <div class="capitulo">
            <h2 id="playlists">Playlists</h2>
            <p>Una playlist es una lista de temas en el orden que vos elijas, con pausas si hacen falta. Cualquiera puede armar las suyas.</p>
            <x-manual-figura archivo="playlist-ceremonia" pie="Una playlist con pausas, cada una con su nota, y un tema dividido en dos partes." />

            <h3 id="playlist-crear">Crear una playlist</h3>
            <p>
                Tocá el <span class="boton-ui">+</span> al lado de «Playlists» en la barra lateral, elegí
                <span class="boton-ui">Nueva playlist</span> y escribí el nombre. La playlist nueva aparece en la barra, lista
                para sumarle temas.
            </p>

            <h3 id="playlist-agregar">Agregar temas</h3>
            <ul>
                <li><strong>Arrastrando</strong>: un tema, varios elegidos o la carátula de un álbum entero, hasta la playlist en la barra lateral o hasta la playlist abierta.</li>
                <li><strong>Con el menú</strong>: el botón <span class="boton-ui">Agregar a playlist</span> de un álbum o el ícono de cada tema.</li>
            </ul>
            <p>
                Antes de agregar, Puya pregunta. Si algún tema ya estaba en la playlist, lo avisa: si confirmás, se agrega igual.
                Los temas nuevos van al final.
            </p>
            <x-manual-figura archivo="arrastrar-confirmar" pie="La confirmación al soltar un tema sobre una playlist." />

            <h3 id="playlist-varios">Elegir varios temas</h3>
            <ul>
                <li>En la compu: <kbd>Ctrl</kbd> + clic (o <kbd>⌘</kbd> en Mac) suma o saca un tema; <kbd>Shift</kbd> + clic elige todos los que hay en el medio.</li>
                <li>
                    En el celular: <strong>mantené apretado</strong> un tema hasta que aparezcan los círculos, y tocá los demás.
                    Abajo aparece una barra con cuántos elegiste, <span class="boton-ui">Todas</span> y
                    <span class="boton-ui">Agregar a playlist</span>. La <span class="boton-ui">✕</span> sale de la selección.
                </li>
                <li>La tecla <kbd>Esc</kbd> suelta la selección.</li>
            </ul>
            <x-manual-figura archivo="movil-seleccion" movil pie="Dos temas elegidos en el celular, con la barra de selección abajo." />

            <p>
                En la compu, la casilla <span class="boton-ui">Fijar encabezado</span> (arriba a la derecha) deja la portada, el
                título, los botones y los títulos de las columnas arriba mientras bajás por la lista. Se recuerda en ese
                navegador para todas las playlists. En el celular no aparece, porque taparía casi toda la pantalla.
            </p>

            <h3 id="playlist-ordenar">Ordenar y quitar</h3>
            <p>
                Arrastrá un tema desde su manija <span class="boton-ui">⋮⋮</span> para cambiarlo de lugar. La
                <span class="boton-ui">✕</span> al final de la fila lo quita de la playlist (el tema sigue en la biblioteca).
                <span class="boton-ui">Editar</span> cambia el nombre y la descripción, y <span class="boton-ui">Borrar playlist</span>
                la borra para siempre.
            </p>
            <p>
                <span class="boton-ui">Duplicar</span> hace una copia a tu nombre, con los mismos temas, pausas y notas, que se
                llama como la original con «copia» al final (si ya tenés una, «copia 2»). Sirve para armar una variante sin
                tocar la original. Cualquiera que vea la playlist la puede duplicar. Si podés editar su carpeta, la copia queda
                en esa carpeta; si no, queda suelta y la ven solo vos y el superadmin hasta que un admin la habilite.
            </p>

            <p>
                Para <strong>copiar parte de una playlist a otra</strong>, elegí las filas: en la compu, con un clic (Ctrl o
                Shift para varias); en el celular, manteniendo apretada una. Pueden ser temas, pausas o partes. Abajo aparece
                <span class="boton-ui">Agregar a playlist</span>: se copian al final de la otra playlist (o de una nueva) tal
                cual, con las pausas, sus notas y los tramos de las partes. La original no cambia.
            </p>

            <h3 id="deshacer">Deshacer y rehacer</h3>
            <p>
                Si podés editar la playlist, al lado de <span class="boton-ui">Editar</span> están
                <span class="boton-ui">↶</span> (deshacer) y <span class="boton-ui">↷</span> (rehacer). Deshacer vuelve atrás el
                último cambio: un tema agregado o quitado, el orden, una pausa, un tema dividido o unido, un grupo insertado o
                desagrupado, el nombre. Se puede
                apretar varias veces seguidas, y rehacer lo vuelve a poner. Dejando el mouse encima, el botón dice qué cambio
                deshace, quién lo hizo y cuándo. En la compu también andan <kbd>Ctrl</kbd> + <kbd>Z</kbd> y
                <kbd>Ctrl</kbd> + <kbd>Shift</kbd> + <kbd>Z</kbd> (o <kbd>Ctrl</kbd> + <kbd>Y</kbd>).
            </p>
            <p>
                El historial es de la playlist, no de cada persona: si otra persona la cambió después que vos, deshacer vuelve
                atrás primero su cambio. Se recuerdan los últimos 50 cambios. Si hacés un cambio nuevo después de deshacer, lo que
                se podía rehacer se pierde. Tu tilde no entra en el historial: es tuya y no cambia la playlist. Un tema quitado
                vuelve con su tilde como estaba.
            </p>

            <h3 id="pausas">Pausas y notas</h3>
            <p>
                Una <strong>pausa</strong> es un silencio del tiempo que elijas, por ejemplo para que alguien hable o para
                acomodar el sonido. Se agrega con <span class="boton-ui">Agregar pausa</span> o con el <span class="boton-ui">+</span>
                que aparece entre dos temas.
            </p>
            <ul>
                <li>Tocá la píldora de la pausa para cambiar su duración: hay atajos (5 s, 10 s, 15 s, 30 s, 1 min, 2 min) o minutos y segundos a mano, de 1 segundo a 1 hora.</li>
                <li>Puede llevar una <strong>nota</strong>, como «Tiempo para acomodar el micrófono», que se ve al lado de la píldora y en el reproductor mientras dura la pausa.</li>
                <li>Durante la pausa, el reproductor muestra la cuenta regresiva y qué tema sigue.</li>
                <li>La pausa sigue corriendo aunque el celular tenga la pantalla apagada.</li>
            </ul>
            <x-manual-figura archivo="pausa-editor" pie="La duración y la nota de una pausa." />

            <h3 id="dividir">Dividir un tema en partes</h3>
            <p>
                A veces hace falta un silencio <strong>en el medio</strong> de un tema, por ejemplo en una meditación guiada larga.
                Para eso, el tema se corta en partes y entre las partes se pone una pausa. El archivo no se toca: en el álbum y en
                las otras playlists el tema sigue entero.
            </p>
            <ul>
                <li>Pasá el mouse por el tema y tocá la <strong>tijera</strong> (en el celular está siempre a la vista).</li>
                <li>Escribí dónde cortar, en minutos y segundos (por ejemplo 12:30), o, si el tema está sonando, tocá <span class="boton-ui">Usar el momento que está sonando</span>. Después, <span class="boton-ui">Dividir</span>.</li>
                <li>Quedan dos filas, «Parte 1» y «Parte 2», cada una con su tramo. Entre las dos, agregá la pausa con el <span class="boton-ui">+</span> de siempre.</li>
                <li>Una parte se puede volver a dividir, en tres partes o más.</li>
                <li>Tocá la píldora de una parte para cambiar <strong>dónde empieza y dónde termina</strong>, en el tiempo del tema entero. Desde ahí también se pueden <strong>unir</strong> dos partes seguidas.</li>
                <li>Mientras suena una parte, la barra del reproductor muestra solo ese tramo, y al llegar al final pasa a lo que sigue.</li>
                <li>Al copiar la playlist a un script, las partes se copian con su tramo.</li>
            </ul>
            <x-manual-figura archivo="dividir-tema" pie="Un tema en dos partes, con una pausa en el medio, y la tijera para cortar otro." />

            <h3 id="grupos">Grupos</h3>
            <p>
                Un <strong>grupo</strong> es como una playlist, pero para insertarlo en otras: una apertura que se repite en cada
                sesión, una secuencia de cantos con sus pausas, lo que se arma una vez y se usa muchas. Se ve aparte en la barra
                lateral, en «Grupos», y tiene dueño y lugares como cualquier playlist.
            </p>
            <ul>
                <li><strong>Crear uno:</strong> con el <span class="boton-ui">+</span> de Playlists, <span class="boton-ui">Nuevo grupo</span>.
                    O desde una playlist: <a href="#playlist-varios">elegí las filas</a> (temas, pausas y partes), tocá
                    <span class="boton-ui">Agregar a playlist</span> y después <span class="boton-ui">Nuevo grupo…</span>.</li>
                <li><strong>Insertarlo:</strong> en la playlist, <span class="boton-ui">Insertar grupo</span> y elegí cuál. O desde el
                    grupo, <span class="boton-ui">Insertar en…</span> y elegí la playlist. Va al final; después lo arrastrás a su lugar.</li>
                <li><strong>Se copia:</strong> si después cambiás el grupo, las playlists donde ya lo insertaste no cambian. Borrar el grupo
                    tampoco las toca.</li>
                <li>Adentro de la playlist queda como un <strong>bloque</strong> con su nombre, y lo suyo va con sangría. La manija del
                    nombre mueve el bloque entero.</li>
                <li>Un tema o una pausa que arrastrás adentro del bloque pasa a ser parte de él; arrastrado afuera, sale. Una pausa
                    o un corte que hacés adentro quedan adentro.</li>
                <li><span class="boton-ui">Desagrupar</span>, al lado del nombre, deshace el bloque: lo que tenía queda en su lugar,
                    suelto. La <span class="boton-ui">×</span> del bloque lo quita entero, con todo lo suyo.</li>
                <li>Un clic en el nombre elige todo lo del bloque (por ejemplo, para copiarlo a otra playlist, donde va suelto). Su
                    casilla desmarca o marca todo el bloque, solo para vos, como <a href="#tilde">tu tilde</a>.</li>
                <li>Un grupo puede tener otros grupos adentro: quedan bloques adentro de bloques.</li>
            </ul>
            <x-manual-figura archivo="grupo-bloque" pie="«Apertura del retiro», un grupo insertado al principio de la sesión 2." />

            <h3 id="tilde">Tu tilde</h3>
            <p>
                Cada tema tiene un tilde a la izquierda. Destildarlo hace que ese tema <strong>se saltee sólo para vos</strong>: a
                las demás personas que escuchan la misma playlist no les cambia nada. Si lo destildás mientras suena la lista, se
                saltea cuando le toque. El tilde del encabezado marca o desmarca todos.
            </p>

            <h3 id="gris">Temas en gris</h3>
            <p>
                Si un tema aparece en gris, es de un álbum que tus lugares no tienen habilitado: se ve, pero no suena, y la playlist
                lo saltea. Si hace falta, pedile a un admin que habilite ese álbum.
            </p>
            <x-manual-figura archivo="playlist-coordinador" pie="La misma playlist vista por un coordinador: un tema destildado y el último en gris." />

            <h3 id="quien-ve">Quién ve una playlist</h3>
            <p>
                Una playlist que armás vos la ven <strong>sólo vos y el superadmin</strong>, hasta que un admin la habilita
                en algún lugar. Mientras tanto, tiene la etiqueta <strong>«Solo vos y el superadmin»</strong> y un candadito en la barra
                lateral. Cuando un admin la habilita, la etiqueta pasa a decir <strong>«Se ve en: …»</strong> con los lugares.
            </p>
            <x-manual-figura archivo="playlist-privada" pie="Una playlist privada, con su etiqueta." />
            <p>
                La playlist la puede cambiar quien la armó, el superadmin, o un admin o un <a href="#editores">editor</a> del
                lugar donde se ve. Una playlist
                que está adentro de una <a href="#carpetas">carpeta</a> no se habilita sola: se ve donde se ve su carpeta.
            </p>

            <h3 id="carpetas">Carpetas</h3>
            <p>
                Una <strong>carpeta</strong> agrupa playlists: por ejemplo, «Retiro de enero» con «Sesión 1», «Sesión 2», etc.
                Cada sesión es una playlist común, con sus temas, sus pausas y tu tilde. La carpeta no tiene temas propios y no
                se reproduce: es la lista para entrar a cada sesión. No hay carpetas dentro de carpetas.
            </p>
            <x-manual-figura archivo="nueva-carpeta-menu" pie="El + de Playlists: una playlist o una carpeta nueva." />
            <ul>
                <li><strong>Crear una carpeta</strong>: el <span class="boton-ui">+</span> al lado de «Playlists» → <span class="boton-ui">Nueva carpeta</span>. Se abre su página.</li>
                <li><strong>Una sesión nueva adentro</strong>: en la página de la carpeta, <span class="boton-ui">Nueva playlist adentro</span>.</li>
                <li>
                    <strong>Pasar una playlist que ya existe</strong>: en la compu, arrastrala en la barra lateral hasta la carpeta.
                    También sirven <span class="boton-ui">Agregar una playlist…</span>, en la página de la carpeta, o
                    <span class="boton-ui">Carpeta…</span> → la carpeta, en la página de la playlist.
                </li>
                <li>
                    <strong>Sacarla</strong>: el ícono de la carpeta con un menos, al lado de cada playlist en la página de la
                    carpeta, o <span class="boton-ui">Carpeta…</span> → <span class="boton-ui">Sacar de la carpeta</span>. La
                    playlist no se borra: queda suelta y la ven sólo su dueño y el superadmin, hasta que un admin la habilite.
                </li>
                <li>
                    <strong>Renombrar o borrar</strong> la carpeta, desde su página. Borrarla <strong>no borra sus playlists</strong>:
                    quedan sueltas, y las ven sólo sus dueños y el superadmin hasta que un admin las habilite.
                </li>
            </ul>
            <p>
                En la barra lateral, la flechita abre y cierra la carpeta, y Puya recuerda cuáles dejaste abiertas. Dentro de
                una sesión, arriba del título está el nombre de la carpeta, que lleva de vuelta a ella.
            </p>
            <x-manual-figura archivo="carpeta-sesion" pie="Una sesión del retiro: la carpeta abierta en la barra y su nombre arriba del título." />
            <x-manual-figura archivo="carpeta" pie="La página de una carpeta, con sus sesiones y las herramientas para armarla." />
            <p>
                Quién ve una carpeta sigue las mismas reglas que una playlist: al principio, sólo vos y el superadmin (con el
                candadito en la barra); cuando un admin la habilita en un lugar, se ven ahí la carpeta y todas sus playlists. La
                cambia quien la armó, el superadmin, o un admin o un editor del lugar donde se ve. Para pasar una playlist a una carpeta hay que poder cambiar
                las dos.
            </p>
        </div>

        {{-- ============================================================ --}}
        <div class="capitulo">
            <h2 id="scripts">Scripts</h2>
            <p>
                Un <strong>script</strong> es un guion en texto armado a partir de una o varias playlists: los temas en orden, con
                un comentario por tema y notas al principio y al final. Sirve para llevar impreso a una ceremonia o para mandarlo.
            </p>
            <x-manual-figura archivo="script" pie="Un script con notas y comentarios entre los temas." />

            <h3 id="script-armar">Armar un script</h3>
            <ul>
                <li>Desde una playlist, con <span class="boton-ui">Armar script</span>: el script nuevo copia el nombre y los temas de la playlist.</li>
                <li>Con el <span class="boton-ui">+</span> al lado de «Scripts» en la barra lateral: elegís el nombre y después le sumás playlists.</li>
                <li>Para sumarle otra playlist, arrastrala desde la barra lateral hasta el script, o usá <span class="boton-ui">Agregar playlist</span>. Sirve también una playlist que está adentro de una carpeta.</li>
            </ul>
            <x-manual-figura archivo="nuevo-script" pie="El nombre de un script nuevo." />

            <h3 id="script-escribir">Comentarios y notas</h3>
            <p>
                Escribí directamente en el script: las notas del principio, un comentario debajo de cada tema y las notas finales.
                <strong>Se guarda solo</strong> mientras escribís. Copiar un tema al script no lo ata a la playlist: si después cambia
                la playlist, el script queda como estaba.
            </p>

            <h3 id="script-exportar">PDF y texto</h3>
            <p>
                <span class="boton-ui">Exportar PDF</span> baja el script listo para imprimir, y <span class="boton-ui">Descargar .txt</span>
                en texto simple, para pegarlo en un mensaje. Quién lo ve y quién lo edita sigue las mismas reglas que una playlist.
                <span class="boton-ui">Exportar</span> lo baja como archivo de Puya, para <a href="#respaldo">cargarlo de nuevo</a>.
            </p>
        </div>

        {{-- ============================================================ --}}
        <div class="capitulo">
            <h2 id="respaldo">Exportar e importar</h2>
            <p>
                Tus playlists, carpetas, grupos y scripts se pueden guardar en un archivo (un <code>.json</code>) y volver a
                cargar cuando quieras: para tener una copia propia, o para pasarle a alguien una sesión armada. El archivo
                guarda qué temas van y en qué orden, con sus pausas, partes y grupos; la música no viaja, queda en Puya.
            </p>
            <ul>
                <li><strong>Todo lo tuyo:</strong> en el menú de tu nombre (abajo en la barra lateral),
                    <span class="boton-ui">Exportar e importar</span> y después <span class="boton-ui">Exportar todo lo mío</span>.
                    Entran tus carpetas con lo que tienen adentro, tus playlists, tus grupos y tus scripts.</li>
                <li><strong>Una sola cosa:</strong> el botón <span class="boton-ui">Exportar</span> de una playlist, un grupo, una
                    carpeta (con sus playlists) o un script. Sirve con cualquiera que veas, aunque no sea tuya.</li>
                <li><strong>Importar:</strong> en la misma página, <span class="boton-ui">Elegir archivo…</span>. Aparece lo que
                    trae, con una casilla para cada cosa; destildá lo que no quieras y tocá <span class="boton-ui">Importar</span>.</li>
            </ul>
            <p>
                Lo importado entra como <strong>copias nuevas, tuyas y privadas</strong>, con los mismos nombres: no cambia nada de
                lo que ya hay, ni siquiera si importás algo que ya existe. Los temas que no tenés habilitados en tus lugares (o que
                ya no están en el catálogo) quedan afuera, y el aviso dice cuántos.
            </p>
            <x-manual-figura archivo="importar" pie="Importar: lo que trae el archivo, con una casilla para cada cosa." />
        </div>

        {{-- ============================================================ --}}
        <div class="capitulo">
            <h2 id="bloqueo">Bloqueo de pantalla</h2>
            <p>
                Pensado para las ceremonias: el celular o la compu quedan sonando sobre una mesa, y un toque o una tecla sin querer
                no deberían pausar, saltar de tema ni cambiar de página.
            </p>

            <h3 id="bloqueo-poner">Cómo se bloquea</h3>
            <ul>
                <li>Tocá <strong>el candado</strong> de la barra de arriba, en la compu o en el celular.</li>
                <li>
                    En el celular hay también un candado arriba a la derecha del <strong>reproductor a pantalla completa</strong>,
                    que es la pantalla que suele quedar a la vista. Al bloquear desde ahí, el reproductor grande queda abierto
                    debajo del candado.
                </li>
            </ul>
            <x-manual-figura archivo="bloqueo-compu" pie="La pantalla bloqueada en la compu: la app se ve oscurecida." />

            <h3 id="bloqueo-que">Qué pasa mientras está bloqueada</h3>
            <ul>
                <li><strong>La app queda a la vista, oscurecida</strong>, con el candado, «Pantalla bloqueada» y el deslizador.</li>
                <li><strong>No responde ningún toque ni clic</strong>: ni los botones, ni los enlaces, ni la barra lateral; tampoco el menú del botón derecho, la rueda del mouse ni el zoom con dos dedos.</li>
                <li><strong>El teclado tampoco hace nada</strong>: ni la barra espaciadora, ni <kbd>Tab</kbd>, <kbd>Enter</kbd>, <kbd>Esc</kbd> o <kbd>/</kbd>. <kbd>Tab</kbd> sólo lleva a la manija del deslizador.</li>
                <li><strong>La música sigue sonando</strong> y las pausas siguen su cuenta.</li>
                <li><strong>La pantalla no se apaga sola</strong> mientras está bloqueada. Si el navegador no lo permite, el bloqueo anda igual, pero la pantalla se apaga como siempre.</li>
                <li><strong>Los controles físicos siguen andando</strong>: auriculares, teclas multimedia y los botones de la pantalla de bloqueo del celular.</li>
                <li><strong>Recargar la página saca el bloqueo.</strong></li>
            </ul>
            <x-manual-figura archivo="bloqueo-movil" movil pie="Bloqueado desde el reproductor a pantalla completa del celular." />

            <h3 id="bloqueo-sacar">Cómo se desbloquea</h3>
            <ul>
                <li><strong>Deslizá la manija hasta el final</strong> del riel «Deslizá para desbloquear», con el dedo, con el mouse o con un lápiz.</li>
                <li><strong>Un toque o un clic suelto no hace nada.</strong></li>
                <li><strong>Si soltás antes del final</strong>, la manija vuelve al principio.</li>
                <li>
                    <strong>Con el teclado</strong>: con la manija elegida, cada <kbd>→</kbd> la avanza un poco y hacen falta diez
                    seguidas. Si parás dos segundos, vuelve a cero. <kbd>←</kbd> la retrocede.
                </li>
            </ul>
            <x-manual-figura archivo="bloqueo-deslizando" pie="Deslizando para desbloquear: si se suelta ahora, la manija vuelve." />

            <h3 id="bloqueo-limites">Lo que el bloqueo no puede frenar</h3>
            <p>
                Una página web no controla lo que está fuera de ella: el gesto o el botón de «atrás» del sistema, la barra de
                direcciones del navegador o cambiar de app.
            </p>
            <div class="aviso">
                <p>
                    Para una ceremonia, lo más seguro es <a href="#instalar">instalar Puya como app</a> (así no hay barra del
                    navegador) y, si tu celular lo permite, usar la <strong>fijación de pantalla</strong> del sistema.
                </p>
            </div>
        </div>

        {{-- ============================================================ --}}
        <div class="capitulo">
            <h2 id="instalar">Instalar Puya como app</h2>
            <p>
                Instalada, Puya abre desde un ícono propio, a pantalla completa y sin la barra del navegador. Si tu navegador lo
                permite, la barra lateral tiene <span class="boton-ui">Instalar app</span>. Si no:
            </p>
            <table>
                <thead><tr><th>Dónde</th><th>Cómo</th></tr></thead>
                <tbody>
                    <tr><td>Android (Chrome)</td><td>Menú del navegador (los tres puntos) → <strong>Instalar app</strong> o <strong>Agregar a la pantalla principal</strong>.</td></tr>
                    <tr><td>iPhone o iPad (Safari)</td><td>Botón <strong>Compartir</strong> → <strong>Agregar a inicio</strong> → <strong>Agregar</strong>.</td></tr>
                    <tr><td>Compu (Chrome o Edge)</td><td>El ícono de instalar a la derecha de la barra de direcciones, o el menú → <strong>Instalar Puya</strong>.</td></tr>
                </tbody>
            </table>
        </div>

        {{-- ============================================================ --}}
        <div class="capitulo">
            <h2 id="atajos">Atajos de teclado</h2>
            <table>
                <thead><tr><th>Tecla</th><th>Qué hace</th></tr></thead>
                <tbody>
                    <tr><td><kbd>Espacio</kbd></td><td>Pausa y sigue (fuera de los campos de texto).</td></tr>
                    <tr><td><kbd>/</kbd></td><td>Va al buscador.</td></tr>
                    <tr><td>Doble clic</td><td>Reproduce un tema.</td></tr>
                    <tr><td><kbd>Ctrl</kbd> o <kbd>⌘</kbd> + clic</td><td>Suma o saca un tema de la selección.</td></tr>
                    <tr><td><kbd>Shift</kbd> + clic</td><td>Elige todos los temas entre el último elegido y este.</td></tr>
                    <tr><td><kbd>Esc</kbd></td><td>Suelta la selección, o cierra el reproductor grande en el celular.</td></tr>
                    <tr><td><kbd>Ctrl</kbd> + <kbd>Z</kbd></td><td>En una playlist que podés editar, deshace el último cambio.</td></tr>
                    <tr><td><kbd>Ctrl</kbd> + <kbd>Shift</kbd> + <kbd>Z</kbd> o <kbd>Ctrl</kbd> + <kbd>Y</kbd></td><td>Lo vuelve a hacer.</td></tr>
                </tbody>
            </table>
        </div>

        {{-- ============================================================ --}}
        <div class="capitulo">
            <h2 id="editores">Para editores <span class="etiqueta">Editores</span></h2>
            <p>
                Un editor hace todo lo que hace un coordinador y, además, <strong>edita las playlists y los scripts de otras
                personas</strong> que se ven en el lugar donde está: agrega y quita temas, los ordena, cambia las pausas y escribe los comentarios.
                También arma las carpetas de otros que ve: les cambia el nombre y les pasa o les saca playlists.
            </p>
            <ul>
                <li>Se es editor en un centro: en otro lugar puede tener otro rol, y en un anexo es coordinador.</li>
                <li>Sólo puede editar lo que ve: lo habilitado en el lugar donde está, más lo suyo.</li>
                <li>No puede habilitar nada en ningún lugar: eso lo hace un admin.</li>
                <li>Puede <a href="#admin-offline">guardar álbumes para escuchar sin conexión</a>.</li>
                <li>Si agrega a una playlist un tema de un álbum que algún lugar no ve, para ese lugar el tema queda en gris hasta que un admin habilite el álbum. Lo mismo si pasa a una carpeta habilitada una playlist con temas de álbumes que ese lugar no ve.</li>
            </ul>
        </div>

        {{-- ============================================================ --}}
        <div class="capitulo">
            <h2 id="admins">Para administradores <span class="etiqueta">Admins</span></h2>
            <p>
                Todo esto está en <strong>Administración</strong>, en la barra lateral. Hay dos clases de administradores:
            </p>
            <ul>
                <li>
                    El <strong>admin de un centro</strong>, mientras está en su centro: aprueba las cuentas de quienes pidieron
                    su centro, suma o saca personas, les cambia el rol ahí y decide qué se ve en su centro. También sube CDs
                    y corrige o borra los álbumes que se ven ahí. No toca otros lugares.
                    Si va a un anexo, ahí es coordinador.
                </li>
                <li>
                    El <strong>superadmin</strong>: todo lo anterior en todos los lugares, y además maneja la nube,
                    crea los lugares, descarga los MP3, trae álbumes al servidor y bloquea cuentas. Ve todo, esté donde esté.
                </li>
            </ul>

            <h3 id="admin-cuentas">Aprobar cuentas y roles</h3>
            <p>
                Cuando alguien crea una cuenta, <strong>les llega un mail</strong> a los superadmins y a los admins de los centros
                que eligió, con su nombre, su email, los lugares
                que eligió y un botón para revisarla. Llega cuando la cuenta ya se puede aprobar: al entrar con Google, o cuando
                confirma su email.
            </p>
            <p>
                En <strong>Usuarios</strong> están las cuentas, con pestañas para ver las pendientes, las aprobadas y las
                bloqueadas. El superadmin ve todas; el admin de un centro, las de su centro.
            </p>
            <ul>
                <li><span class="boton-ui">Aprobar</span> habilita una cuenta en espera. Para aprobar, la persona tiene que haber confirmado su email: si no, dice <strong>«Email sin confirmar»</strong>.</li>
                <li>El botón con el ícono de lugar muestra y corrige <strong>los lugares</strong> de cada persona. Quien entra a un lugar, entra como coordinador.</li>
                <li>Debajo de cada persona están sus lugares, con un desplegable para el <strong>rol en cada centro</strong>: Coordinador, Editor o Admin. En los anexos no hay desplegable: son todos coordinadores.</li>
                <li>El admin de un centro tiene <span class="boton-ui">Sacar del Centro</span>, que le quita a esa persona el acceso a su centro (sus otros lugares no cambian).</li>
                <li>Sólo el superadmin tiene <span class="boton-ui">Rechazar</span> y <span class="boton-ui">Bloquear</span>, que cortan el acceso a toda la cuenta, y <span class="boton-ui">Hacer superadmin</span>.</li>
            </ul>
            <x-manual-figura archivo="usuarios" pie="Usuarios: dos cuentas esperando aprobación, una sin confirmar el email." />
            <x-manual-figura archivo="usuario-lugares" pie="Corregir los lugares de una persona." />

            <h3 id="admin-lugares">Lugares</h3>
            <p>
                Un lugar es un <strong>Centro</strong> o un <strong>Anexo</strong>. Cada persona ve lo habilitado en el lugar
                donde está, más lo que armó. <strong>Los álbumes nuevos se habilitan solos en todos los centros</strong> (un
                centro nuevo arranca viendo todos los álbumes); en los anexos, y para playlists, scripts y carpetas, lo
                habilita un admin. Un admin puede sacar un álbum de un centro si ahí no corresponde.
            </p>
            <p>
                El superadmin ve todos en <strong>Lugares</strong>. El admin de un centro ve el suyo en <strong>Qué se ve
                en…</strong>, con las mismas pestañas, pero no lo puede renombrar ni borrar.
            </p>
            <ul>
                <li><span class="boton-ui">Nuevo lugar</span> crea uno, con su nombre y su tipo. Si un centro pasa a ser anexo, todos los de ahí quedan como coordinadores.</li>
                <li>
                    <span class="boton-ui">Editar</span>, dentro del lugar, cambia el nombre y el tipo, y le pone un
                    <strong>logo</strong> para reconocerlo de un vistazo: aparece en la lista de lugares y en las casillas
                    para elegirlos (también en el registro). Puede ser cuadrado o apaisado: se muestra con su forma, sin recortarlo. Conviene que tenga fondo transparente. Sin logo,
                    se muestra un pin.
                </li>
                <li>
                    Al abrir un lugar hay pestañas para <strong>Álbumes</strong>, <strong>Carpetas</strong>, <strong>Playlists</strong>,
                    <strong>Scripts</strong> y <strong>Personas</strong>. Tildá lo que tiene que verse ahí (con el buscador y
                    <span class="boton-ui">Todas</span> / <span class="boton-ui">Ninguna</span> para ir más rápido) y guardá.
                </li>
                <li>
                    <strong>Una carpeta se habilita entera</strong>: con ella se ven todas sus playlists. Por eso la pestaña
                    Playlists muestra sólo las que no están en ninguna carpeta.
                </li>
                <li>
                    <strong>Sumar una carpeta, una playlist o un script a un lugar habilita también los álbumes de sus temas</strong>
                    ahí: si no, sus temas no se podrían escuchar. Sólo se habilita lo que se acaba de sumar: volver a guardar lo
                    mismo no cambia nada. Si después le faltan álbumes, se completan desde <a href="#admin-habilitar">«¿Dónde se ve?»</a>.
                </li>
                <li>Sacar algo de un lugar <strong>no</strong> saca sus álbumes, porque pueden estar habilitados por otro motivo.</li>
            </ul>
            <x-manual-figura archivo="lugares" pie="La lista de lugares, con cuántas personas, álbumes, carpetas, playlists y scripts tiene cada uno." />
            <x-manual-figura archivo="lugar-detalle" pie="Lo que se ve en un lugar, por pestañas." />
            <x-manual-figura archivo="editar-lugar" pie="Editar un lugar: el logo, el nombre y el tipo." />

            <h3 id="admin-habilitar">Habilitar desde cada álbum, playlist, carpeta o script</h3>
            <p>
                En la página de un álbum, una playlist, una carpeta o un script, el botón <span class="boton-ui">Lugares</span> abre
                <strong>«¿Dónde se ve?»</strong> con los lugares para tildar: el superadmin, todos; el admin de un centro, sólo el
                suyo. Una playlist que está adentro de una carpeta no tiene ese botón: se habilita la carpeta.
            </p>
            <p>
                Si a una playlist habilitada (o a una de una carpeta habilitada) le suman después un tema de un álbum que alguno de
                sus lugares no ve, el diálogo lo avisa y ofrece <span class="boton-ui">Habilitar también esos álbumes</span>. Si el
                tema lo suma un admin, su álbum se habilita solo (si es admin de un centro, sólo en su centro). Lo mismo al pasar
                una playlist a una carpeta habilitada.
            </p>
            <x-manual-figura archivo="donde-se-ve" pie="«¿Dónde se ve?» de una playlist, con el aviso de un álbum que falta." />

            <h3 id="admin-subir">Subir un CD</h3>
            <ol>
                <li>En <strong>Subir CD</strong>, arrastrá todos los MP3 de un CD a la zona punteada (o tocala para elegirlos).</li>
                <li>Puya lee sus etiquetas (álbum, intérprete, año, número de pista) y la carátula, y arma el álbum solo.</li>
                <li>Los temas de un compilado que se suben juntos quedan en el mismo álbum.</li>
                <li>El álbum nuevo queda habilitado en todos los centros. Al terminar, revisalo y habilitalo en los anexos que corresponda.</li>
            </ol>
            <x-manual-figura archivo="subir" pie="Subir CD: se sueltan los MP3 en la zona punteada." />

            <h3 id="admin-album">Editar un álbum y sus temas</h3>
            <p>
                En la página de un álbum, <span class="boton-ui">Editar</span> corrige el título, el intérprete, el año, el género
                y la carátula. En cada tema, <span class="boton-ui">ⓘ</span> → <span class="boton-ui">Corregir datos</span> corrige
                los suyos. Las correcciones se guardan sólo en Puya: el archivo MP3 no se toca.
            </p>
            <p>
                El admin de un centro corrige los álbumes que se ven en su centro. Borrar un álbum o un tema se lo saca a
                todos, así que sólo puede borrar los que se ven únicamente en su centro; los demás, el superadmin.
            </p>
            <x-manual-figura archivo="album-admin" pie="Un álbum de la nube, con las herramientas de admin." />
            <x-manual-figura archivo="editar-album" pie="Editar los datos y la carátula de un álbum." />

            <h3 id="admin-nube">La nube</h3>
            <p>
                Los CDs pueden quedar guardados en la nube de la editorial (OneDrive) en vez de en el servidor. En
                <strong>Nube</strong> se conectan las carpetas y se importan los CDs.
            </p>
            <ol>
                <li>En «Conectar una nube», poné un nombre y la carpeta (por ejemplo <code>onedrive:Tarpa</code>) y tocá <span class="boton-ui">Conectar</span>. <span class="boton-ui">Probar</span> verifica que se pueda leer.</li>
                <li><span class="boton-ui">Explorar</span> recorre las carpetas: tildá las de los CDs (o <strong>Elegir todas las que faltan</strong>) e importalas. Las ya importadas dicen <strong>«En la biblioteca»</strong>.</li>
                <li>El álbum aparece enseguida con sus datos y su carátula, sin bajar todo el audio, y se ve en todos los centros.</li>
            </ol>
            <p>
                Cada tema se trae al servidor la primera vez que alguien lo escucha. Desde la página del álbum,
                <span class="boton-ui">Traer al servidor</span> lo trae entero por adelantado (conviene antes de una ceremonia), y
                <span class="boton-ui">Liberar del servidor</span> recupera el espacio: el álbum sigue en la nube y en la biblioteca.
            </p>
            <x-manual-figura archivo="nube" pie="Nube: una carpeta conectada y el formulario para conectar otra." />
            <x-manual-figura archivo="nube-explorar" pie="Explorar la nube: un CD ya importado y otro para importar." />

            <h3 id="admin-descargas">Descargas</h3>
            <p>
                Sólo el superadmin puede bajar un tema en MP3 (el ícono de descarga de cada tema) o el álbum entero con
                <span class="boton-ui">Descargar álbum (ZIP)</span>.
            </p>

            <h3 id="admin-offline">Escuchar sin conexión</h3>
            <p>
                Los editores y los admins del lugar donde están (y el superadmin) pueden guardar álbumes en el dispositivo.
                <span class="boton-ui">Guardar en el dispositivo</span>, en la página de un álbum, lo guarda en ese navegador para
                escucharlo sin internet. Lo guardado vive en ese dispositivo: lo que bajaste en el celular no está en la compu.
                <strong>En este dispositivo</strong>, en la barra lateral, lista todo lo guardado y abre aunque no haya conexión.
                <span class="boton-ui">Quitar del dispositivo</span> libera el espacio. Cerrar sesión no lo borra.
            </p>
            <p>
                Un tema que está sólo en la nube se copia al servidor por un momento, el dispositivo lo baja y la copia se borra
                enseguida: no ocupa lugar en el servidor.
            </p>

            <h3 id="admin-actividad">Actividad <span class="etiqueta">Superadmin</span></h3>
            <p>
                <strong>Actividad</strong>, en la barra lateral, es el registro de quién cambió qué y cuándo: playlists,
                carpetas, scripts, álbumes y temas, lugares, usuarios, la nube y los backups. Lo más nuevo va arriba, agrupado por día. Se
                filtra por persona (el menú, o un clic en un nombre) y por tipo. Desde <strong>Usuarios</strong>, el botón
                <span class="boton-ui">Actividad</span> de cada persona muestra solo lo suyo.
            </p>
            <p>
                Cada línea nombra lo que se tocó como se llamaba en ese momento: si después se borró o se renombró, se sigue
                entendiendo (lo que todavía existe se abre con un clic). Lo que se guarda solo mientras se escribe, como las
                notas de un script, se anota una vez por rato, no por cada letra. Subir un CD deja una línea por álbum que va
                contando los temas. Escuchar, tildar y bajar no se registran.
            </p>

            <h3 id="admin-estadisticas">Estadísticas <span class="etiqueta">Superadmin</span></h3>
            <p>
                <strong>Estadísticas</strong>, en la barra lateral, muestra el uso de Puya por persona y por lugar: cuántas
                personas entraron, cuánto tiempo se escuchó, cuántas reproducciones y cuántos cambios hubo. Se elige el período
                (7, 30 o 90 días, un año o todo) y se filtra por lugar o por persona; un clic en un lugar o en un nombre de las
                tablas filtra por ese lugar o esa persona.
            </p>
            <ul>
                <li><strong>Por lugar</strong>: cuántas de sus personas entraron en el período («3 de 8»), el tiempo escuchado,
                    las reproducciones y los cambios. El lugar es desde donde estaba cada persona en ese momento; lo del
                    superadmin cuenta como «Sin lugar».</li>
                <li><strong>Por persona</strong>: el último acceso, cuántos días distintos entró, el tiempo y las reproducciones.
                    Aparecen también las que no entraron nunca, al final. Los cambios llevan a su <a href="#admin-actividad">Actividad</a>.</li>
                <li><strong>Lo más escuchado</strong>: los diez temas, álbumes y playlists con más reproducciones.</li>
            </ul>
            <p>
                Una <strong>reproducción</strong> es un tema escuchado por lo menos 30 segundos. El tiempo cuenta lo que sonó de
                verdad: adelantar no suma, y un tema salteado enseguida suma sus segundos pero no es una reproducción. Lo que se
                escucha sin conexión no se registra. Los datos empiezan el día en que se agregaron las estadísticas: lo de antes
                no se guardaba.
            </p>

            <h3 id="admin-backups">Backups <span class="etiqueta">Superadmin</span></h3>
            <p>
                <strong>Backups</strong>, en la barra lateral, guarda copias de todas las playlists, carpetas, grupos y scripts de
                Puya, de todas las personas, con sus dueños y sus lugares. No copia la música: esa queda donde está.
            </p>
            <ul>
                <li><strong>Automáticos:</strong> de entrada, uno cada 10 días, de madrugada, y se guardan los últimos 10 (los más
                    viejos se borran solos). Las dos cosas se cambian en la misma página, y se pueden apagar.</li>
                <li><span class="boton-ui">Hacer un backup ahora</span> guarda uno en el momento, por ejemplo antes de un cambio
                    grande. Cuenta entre los que se guardan.</li>
                <li>Cada backup se puede <strong>descargar</strong>, para tenerlo fuera de Puya, y volver a cargar con
                    <span class="boton-ui">Subir un backup</span>.</li>
            </ul>
            <p>
                <span class="boton-ui">Restaurar…</span> muestra todo lo que tiene el backup y cómo está cada cosa hoy:
                <em>Igual</em>, <em>Cambió</em> o <em>Ya no está</em>. Vienen tildadas las que cambiaron o se borraron; elegí cuáles
                volver atrás y tocá <span class="boton-ui">Restaurar</span>.
            </p>
            <ul>
                <li>Lo elegido vuelve a como estaba ese día. Lo borrado reaparece, con su mismo dueño, sus lugares y, si era de una
                    carpeta, en su carpeta.</li>
                <li>Lo que se creó después del backup <strong>no se toca</strong>: no aparece en la lista.</li>
                <li>Antes de restaurar, Puya guarda solo un backup de cómo estaba todo («Antes de restaurar»), por si hay que volver.</li>
                <li>En una playlist, la restauración queda en <a href="#deshacer">Deshacer</a> como un cambio más.</li>
                <li>Un tema que después se borró del catálogo no puede volver: el aviso dice cuántos faltaron.</li>
            </ul>
            <x-manual-figura archivo="restaurar" pie="Restaurar: una playlist cambió y otra ya no está; las dos vienen tildadas." />
        </div>

        {{-- ============================================================ --}}
        <div class="capitulo">
            <h2 id="problemas">Si algo no anda</h2>
            <table>
                <thead><tr><th>Lo que pasa</th><th>Qué hacer</th></tr></thead>
                <tbody>
                    <tr><td>No veo ningún álbum.</td><td>El lugar donde estás todavía no tiene nada habilitado, o no elegiste ninguno. Fijate arriba en la barra lateral dónde estás, y pedile a un admin que revise tus lugares y lo habilitado en ellos.</td></tr>
                    <tr><td>Ayer veía algo que hoy no veo.</td><td>Puede ser de otro de tus lugares: cambiá de lugar desde arriba en la barra lateral.</td></tr>
                    <tr><td>No me aparece Administración (y soy admin).</td><td>Sos admin en un centro: fijate que estés en ese centro. En un anexo todos son coordinadores.</td></tr>
                    <tr><td>Un tema aparece en gris.</td><td>Es de un álbum que tus lugares no ven. Un admin lo puede habilitar.</td></tr>
                    <tr><td>Una playlist o una carpeta mía dice «Solo vos y el superadmin».</td><td>Es privada hasta que un admin la habilite en algún lugar. Si la playlist está en una carpeta, se habilita la carpeta.</td></tr>
                    <tr><td>Saqué una playlist de una carpeta y los demás ya no la ven.</td><td>Al salir de la carpeta queda privada: pedile a un admin que la habilite, o volvé a ponerla en la carpeta.</td></tr>
                    <tr><td>No me llegó el mail de confirmación.</td><td>Buscalo en «Correo no deseado» o tocá «Mandármelo de nuevo».</td></tr>
                    <tr><td>No me deja entrar.</td><td>Revisá el email y la contraseña, o usá «¿Te la olvidaste?». Después de varios intentos fallidos, esperá un minuto. Si tu cuenta está en revisión, esperá a que un admin la apruebe.</td></tr>
                    <tr><td>Un tema tarda en empezar.</td><td>Está en la nube y Puya lo está trayendo («Trayendo de la nube…»). Para una ceremonia, el superadmin puede traer el álbum al servidor antes.</td></tr>
                    <tr><td>La pantalla se apaga durante la ceremonia.</td><td>Bloqueala con el candado: mientras está bloqueada no se apaga sola.</td></tr>
                    <tr><td>Una parte no arranca o no termina donde quería.</td><td>Tocá su píldora («Parte 1 · 0:00–12:30») y corregí el desde y el hasta: son tiempos del tema entero, no de la parte.</td></tr>
                    <tr><td>Toqué algo sin querer y se cortó.</td><td>Para la próxima, usá el <a href="#bloqueo">bloqueo de pantalla</a>.</td></tr>
                </tbody>
            </table>
        </div>
    </main>
</div>

<script>
    // En el celular el índice arranca plegado, y se pliega solo al elegir un capítulo.
    (function () {
        var indice = document.getElementById('indice-desplegable');
        var celular = window.matchMedia('(max-width: 900px)');
        function ajustar() { indice.open = !celular.matches; }
        ajustar();
        celular.addEventListener('change', ajustar);
        indice.addEventListener('click', function (e) {
            if (e.target.closest('a') && celular.matches) indice.open = false;
        });
    })();
</script>
</body>
</html>
