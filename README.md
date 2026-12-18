<p align="center">
  <img src="public/img/logo-256.png" alt="Puya" width="128">
</p>

<h1 align="center">Puya</h1>

<p align="center">
  La biblioteca de música de la editorial Tarpa: los CDs de la editorial,<br>
  playlists para las ceremonias y guiones para imprimir, en el navegador y en el celular.
</p>

---

El nombre viene de la **puya**, las oraciones cantadas del budismo tradicional. El logo es una flor de loto con dos manos unidas en oración.

Puya es una **app interna**. Tarpa tiene los derechos de sus CDs y los pone a disposición de los centros y anexos donde se usan: cada persona escucha lo que la editorial habilitó para su lugar. El diseño se inspira en el clásico reproductor de escritorio: la biblioteca a la izquierda, la reproducción arriba y el contenido en el centro. En el celular, el reproductor baja a una barra fija y se abre a pantalla completa.

Para quien la usa está el **[manual de uso](https://puya.bambudev.com.ar/manual)**, con capturas y en PDF: se abre desde «Manual de uso» en la barra lateral y desde las pantallas de ingreso.

## Índice

- [Qué se puede hacer](#qué-se-puede-hacer)
- [Cuentas, roles y lugares](#cuentas-roles-y-lugares)
- [Escuchar](#escuchar)
- [Playlists](#playlists)
- [Scripts](#scripts)
- [Bloqueo de pantalla](#bloqueo-de-pantalla)
- [Administración](#administración)
- [Sin conexión e instalación](#sin-conexión-e-instalación)
- [Atajos](#atajos)
- [Para desarrollar](#para-desarrollar)

## Qué se puede hacer

|                                |                                                                                                                                                                                 |
| ------------------------------ | ------------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| 🎵 **Escuchar**                | Álbumes, intérpretes y canciones, con buscador. Repetir el tema o la lista, sin aleatorio. La música sigue sonando al navegar por la app.                                       |
| 📋 **Armar playlists**         | Arrastrar temas o álbumes enteros, reordenar, agregar **pausas** de silencio con una nota («Tiempo para acomodar el micrófono») y elegir qué temas sonar con un tilde personal. |
| 📝 **Armar scripts**           | Convertir playlists en un guion de texto, con un comentario por tema y notas, para imprimir o mandar en PDF.                                                                    |
| 🔒 **Bloquear la pantalla**    | Un candado contra los toques accidentales durante una ceremonia. Se desbloquea deslizando.                                                                                      |
| 📍 **Ver solo lo de tu lugar** | Cada centro o anexo ve lo que la editorial habilitó para ese lugar.                                                                                                             |
| 📱 **Usarla como app**         | Se instala en el celular o la compu. Los admins guardan álbumes para escucharlos sin conexión.                                                                                  |

## Cuentas, roles y lugares

### Entrar

- **Con Google** o **con email y contraseña**. Hay «¿Olvidaste tu contraseña?».
- Quien se registra con email **confirma su dirección** con un link que le llega por correo.
- Al registrarse, cada persona elige **sus lugares**: los centros y anexos donde participa.
- Toda cuenta nueva queda **en espera** hasta que un admin la aprueba. Mientras espera, la persona todavía puede corregir sus lugares.

### Roles

| Rol             | Qué puede hacer                                                                                                                                                               |
| --------------- | ----------------------------------------------------------------------------------------------------------------------------------------------------------------------------- |
| **Coordinador** | Escucha lo habilitado para sus lugares. Arma sus propias playlists y scripts.                                                                                                 |
| **Editor**      | Lo mismo, y además edita las playlists y los scripts de otras personas que puede ver.                                                                                         |
| **Admin**       | Todo: sube y edita CDs, administra la nube, aprueba cuentas, define lugares y decide qué se ve en cada uno. También descarga MP3 y guarda álbumes para escuchar sin conexión. |

### Lugares

Un **lugar** es un **Centro** o un **Anexo**, y una persona puede estar en varios.

- **Nada se ve hasta que un admin lo habilita.** Los álbumes, las playlists y los scripts se habilitan por lugar, y cada persona ve la suma de lo habilitado en todos sus lugares.
- Lo que no está habilitado para vos no aparece en ningún listado, y su dirección da «no encontrado».
- **Lo que arma un coordinador o un editor es privado** al principio: lo ven solo esa persona y los admins. Lleva la etiqueta 🔒 **«Solo vos y los admins»** hasta que un admin lo habilita en algún lugar. Desde ese momento dice **«Se ve en: …»**.
- **Habilitar una playlist o un script habilita también los álbumes de sus temas** en esos mismos lugares. Si no, sus temas no se podrían escuchar.
- Si después alguien suma a la playlist un tema de un álbum que ese lugar no ve, el tema aparece **en gris** y se saltea. El admin recibe un aviso con un botón **«Habilitar también esos álbumes»**. Si el tema lo suma un admin, su álbum se habilita solo.
- Sacar una playlist de un lugar **no** saca sus álbumes, porque pueden estar habilitados por otro motivo.

## Escuchar

- **Biblioteca:** la grilla de **Álbumes**, la lista de **Intérpretes** y la de **Canciones**. **Buscar** encuentra álbumes y canciones por título, intérprete o compositor.
- **Un solo reproductor para toda la app:** la música no se corta al cambiar de página.
    - En la compu, los controles, el volumen y el visor van en la barra de arriba.
    - En el celular hay una barra abajo que se abre a pantalla completa, con la carátula grande y la barra para adelantar.
- **Repetir:** se puede repetir el tema o la lista, o no repetir. **No hay modo aleatorio**, a propósito: en una ceremonia el orden importa.
- **Controles del sistema:** el título, la carátula y los botones aparecen en la pantalla de bloqueo del celular, en los auriculares y en las teclas multimedia (Media Session).
- **Doble clic** en un tema lo reproduce, como en el reproductor de escritorio. El clic simple solo lo selecciona.
- **Lo que está en la nube suena igual.** Un álbum importado de OneDrive se trae al servidor la primera vez que se reproduce (aparece «Trayendo de la nube…»). Mientras suena un tema, el siguiente se va trayendo de fondo, así no hay espera entre temas.
- **La información de cada tema:** se ven todas las etiquetas del MP3, como título, intérprete, compositor, año y género.

## Playlists

Las crea cualquiera con el **+** de la barra lateral. Una playlist nueva es privada hasta que un admin la habilita. Ver [Lugares](#lugares).

- **Agregar temas:**
    - arrastrando canciones (una o varias) o un álbum entero sobre la playlist en la barra lateral, o sobre la playlist abierta;
    - también con el menú «Agregar a playlist».
    - Antes de agregar se muestra una confirmación, que avisa si algún tema ya estaba.
- **Elegir varios temas:**
    - en la compu, con <kbd>Ctrl</kbd>/<kbd>⌘</kbd> + clic y <kbd>Shift</kbd> + clic;
    - en el celular, **manteniendo apretado** un tema para entrar en modo selección.
- **Reordenar:** arrastrando las filas.
- **Pausas:** el **+** entre dos temas agrega un silencio del tiempo que elijas, sin archivo. Puede llevar una **nota**, como «Tiempo para acomodar el micrófono».
    - Durante la pausa, el reproductor muestra la cuenta regresiva, la nota y qué sigue.
    - Una pausa sigue corriendo aunque el celular tenga la pantalla apagada.
- **El tilde de cada tema es personal:** destildar un tema hace que se saltee **solo para vos**. A las demás personas que escuchan la misma playlist no les cambia nada. Si lo destildás mientras suena la lista, se saltea cuando le toque.
- **Temas en gris:** son de álbumes que tus lugares no ven. Se muestran pero no suenan.
- **Quién la edita:** la puede editar su dueño, un admin o un editor que la vea.

## Scripts

Un **script** es un guion en texto armado a partir de una o varias playlists: un bloque por playlist, con un comentario por tema y notas al principio y al final. Sirve para llevar impreso a una ceremonia o para mandar.

- **Cómo se arma:** desde una playlist, con **«Armar script»**, o con el **+** de la barra lateral. También se le pueden sumar playlists arrastrándolas sobre el script.
- **Se guarda solo** mientras escribís.
- **Se exporta en PDF** o se descarga como texto (`.txt`).
- **Quién lo ve y lo edita:** las mismas reglas que una playlist. Lo ven su dueño, los admins y los lugares donde está habilitado; lo editan su dueño, un admin o un editor que lo ve.

## Bloqueo de pantalla

Pensado para las ceremonias: el celular o la compu quedan sonando sobre una mesa, y un toque o una tecla sin querer no deberían pausar, saltar de tema ni cambiar de página.

### Cómo se bloquea

- **El candado 🔒** está en la barra de arriba, en la compu y en el celular.
- **En el celular** hay también un candado arriba a la derecha del **reproductor a pantalla completa**, que es la pantalla que suele quedar a la vista. Al bloquear desde ahí, el reproductor grande queda abierto debajo del candado.

### Qué pasa mientras está bloqueada

- **La app queda a la vista, oscurecida.** Encima aparecen el candado, el texto «Pantalla bloqueada» y el deslizador.
- **No responde ningún toque ni clic:**
    - ni los botones, ni los links, ni la barra lateral;
    - tampoco el menú contextual, la rueda del mouse ni el zoom con dos dedos.
- **El teclado de la página tampoco hace nada:** ni la barra espaciadora (pausa), ni Tab, Enter, Escape o <kbd>/</kbd> (buscar).
    - <kbd>Tab</kbd> solo lleva el foco a la manija del deslizador.
- **La música sigue sonando** y las pausas siguen su cuenta.
- **La pantalla no se apaga sola.** Usa el _Wake Lock_ del navegador. Si salís de la pestaña y volvés, se vuelve a pedir solo.
    - En los navegadores que no lo soportan, el bloqueo anda igual pero la pantalla se apaga como siempre.
- **Los controles físicos siguen andando:** auriculares, teclas multimedia y los botones del reproductor en la pantalla de bloqueo del celular. Son gestos deliberados.
- **Recargar la página saca el bloqueo**, porque recargar también es un gesto deliberado.

### Cómo se desbloquea

- **Deslizando la manija hasta el final** del riel «Deslizá para desbloquear». Funciona igual con el **mouse**, con el **dedo** y con un **lápiz**.
- **Un toque o un clic suelto no hace nada.**
- **Si soltás antes de llegar al final** (más o menos el 85 % del recorrido), la manija vuelve al principio.
- **Con el teclado:** con el foco en la manija, cada <kbd>→</kbd> la avanza un 10 %, y hacen falta **diez seguidas**.
    - Si parás dos segundos, vuelve a cero.
    - <kbd>←</kbd> la retrocede y <kbd>Inicio</kbd> la manda al principio.

### Lo que el bloqueo no puede frenar

Una página web no controla lo que está fuera de ella:

- el gesto o el botón de «atrás» del sistema;
- la barra de direcciones del navegador;
- cambiar de app.

Para una ceremonia, lo más seguro es **instalar Puya como app** (sin barra del navegador) y, si el celular lo permite, usar la **fijación de pantalla** del sistema.

## Administración

Todo esto está en la sección **Administración** de la barra lateral y es solo para admins.

### Subir CD

- **Se arrastran los MP3** de un CD. Puya lee sus etiquetas y su carátula, y arma el álbum.
- **Los temas de un compilado** que se arrastran juntos quedan en el mismo álbum.
- **Después de subir** se pueden corregir el título, el intérprete, el año, el género y la carátula, y la información de cada tema.
- **Las correcciones se guardan solo en la base de datos:** el archivo MP3 no se toca.

### Nube

- **Se conectan carpetas de OneDrive** (cualquier remoto de [rclone](https://rclone.org)) como **fuentes**.
- **Se exploran y se importan CDs enteros:** el álbum aparece enseguida con sus etiquetas y su carátula, sin bajar todo el audio.
- **Cada tema se trae al servidor la primera vez que alguien lo escucha.**
    - Desde la página del álbum, un admin puede **«Traer al servidor»** el álbum entero por adelantado.
    - O puede **«Liberar del servidor»**, para recuperar espacio: el álbum sigue disponible desde la nube.

### Usuarios

- **Aviso por mail:** cuando una cuenta ya se puede aprobar (entró con Google o confirmó su email), les llega un mail a los admins aprobados y a `ADMIN_EMAILS`, con un botón a la lista de pendientes.
- **Aprobar o rechazar** las cuentas en espera. Para aprobar, la persona tiene que haber confirmado su email.
- **Cambiar el rol** de una persona: Coordinador, Editor o Admin.
- **Corregir los lugares** de cada persona.

### Lugares

- **Crear centros y anexos.** De cada lugar se ve cuántas personas, álbumes, playlists y scripts tiene.
- **El detalle de un lugar** tiene pestañas (**Álbumes**, **Playlists**, **Scripts** y **Personas**), con buscador y «Todas / Ninguna» para habilitar muchos de una vez.
- **También se habilita desde cada álbum, playlist o script,** con el botón **«Lugares»** de su página.

### Descargas

- **Los admins pueden descargar** un tema en MP3 o el álbum completo en ZIP.

## Sin conexión e instalación

- **Puya es una PWA:** se instala desde el navegador («Instalar app» o «Agregar a pantalla de inicio») y abre como una app, sin la barra del navegador.
- **Los admins pueden guardar álbumes** con **«Guardar en el dispositivo»** para escucharlos sin conexión.
    - Lo guardado vive en ese navegador: lo que bajaste en el celular no está en la compu.
    - La página **En este dispositivo** lista todo lo guardado, y abre sin conexión.
- **Un tema que está solo en la nube** se copia al servidor por un momento, el dispositivo lo baja, y la copia se borra enseguida: no ocupa lugar en el servidor.
- **Sin conexión**, la app avisa con una franja arriba y deja escuchar lo guardado.

## Atajos

| Tecla                                                        | Qué hace                                                          |
| ------------------------------------------------------------ | ----------------------------------------------------------------- |
| <kbd>Espacio</kbd>                                           | Pausa y sigue (fuera de los campos de texto)                      |
| <kbd>/</kbd>                                                 | Ir al buscador                                                    |
| Doble clic                                                   | Reproducir un tema                                                |
| <kbd>Ctrl</kbd>/<kbd>⌘</kbd> + clic, <kbd>Shift</kbd> + clic | Elegir varios temas                                               |
| <kbd>Esc</kbd>                                               | Soltar la selección, o cerrar el reproductor grande en el celular |

## Para desarrollar

### Stack

- **Backend:** [Laravel 13](https://laravel.com), con [Fortify](https://laravel.com/docs/fortify) (registro, contraseñas, confirmación de email) y [Socialite](https://laravel.com/docs/socialite) (Google).
- **Frontend:** [Inertia 3](https://inertiajs.com), [Vue 3](https://vuejs.org) con TypeScript, [Tailwind CSS 4](https://tailwindcss.com) y componentes de [shadcn-vue](https://www.shadcn-vue.com) / [reka-ui](https://reka-ui.com).
    - Las rutas del backend se usan desde el frontend con [Wayfinder](https://github.com/laravel/wayfinder).
- **Base de datos:** **MySQL** en todos los entornos (local, tests, CI y producción).
- **Audio:**
    - [getID3](https://github.com/JamesHeinrich/getID3) lee las etiquetas y las carátulas;
    - [rclone](https://rclone.org) conecta la nube;
    - el streaming sale con `Range` / `206 Partial Content`, para poder adelantar;
    - un service worker sirve el audio sin conexión.
- **PDF:** [laravel-dompdf](https://github.com/barryvdh/laravel-dompdf).
- **Tests y calidad:** [Pest](https://pestphp.com), PHPStan/Larastan, Pint, `vp` (lint y formato) y `vue-tsc`.

### Instalación local

Requisitos: PHP 8.4, Composer, Node 22+, MySQL 8 y, si vas a usar la nube, rclone.

```bash
composer install
npm install

cp .env.example .env
php artisan key:generate
# Completá DB_* en el .env, y si querés entrar con Google, GOOGLE_CLIENT_ID / GOOGLE_CLIENT_SECRET.
# ADMIN_EMAILS: los emails (separados por coma) que entran como admin una vez confirmados.

php artisan migrate
composer dev        # servidor, cola y Vite juntos
```

Con `MAIL_MAILER=log`, los mails de confirmación y de contraseña quedan en `storage/logs/laravel.log`.

### Variables propias de Puya

| Variable                                                          | Para qué                                                                                                     |
| ----------------------------------------------------------------- | ------------------------------------------------------------------------------------------------------------ |
| `ADMIN_EMAILS`                                                    | Emails que se vuelven admin al confirmar el email o al entrar con Google                                     |
| `GOOGLE_CLIENT_ID`, `GOOGLE_CLIENT_SECRET`, `GOOGLE_REDIRECT_URI` | Ingreso con Google                                                                                           |
| `RCLONE_BIN`                                                      | Ruta al binario de rclone. Si no está, se busca `bin/rclone` y después el `PATH`                             |
| `PUYA_BYTES_CABECERA`                                             | Cuánto se lee del principio de un MP3 de la nube para sacar sus etiquetas y su carátula (1,5 MB por defecto) |

### Verificar

```bash
php artisan test               # Pest
vendor/bin/phpstan analyse     # PHPStan / Larastan
vendor/bin/pint --test         # estilo PHP
npx vp check --fix             # lint y formato del frontend
npm run types:check            # TypeScript
npm run build                  # build de producción
```

El CI de GitHub Actions corre los tests en cada push a `main` y en cada pull request.

### El manual de uso

`/manual` es una vista Blade sola (`resources/views/manual.blade.php`), pública y sin Inertia. Sus capturas y el PDF son archivos estáticos en `public/manual-de-uso/`, que se commitean. Se regeneran en local con Playwright:

```bash
npm run manual            # los tres pasos de abajo, en orden
npm run manual:datos      # base aparte puya_manual con datos inventados (ManualSeeder)
npm run manual:capturas   # las capturas, en la compu y en el celular
npm run manual:pdf        # imprime /manual a public/manual-de-uso/manual-de-uso.pdf
```

Los datos de ejemplo van a su propia base y a `storage/app/manual`: la base de desarrollo no se toca. Las cuentas de ejemplo usan una clave al azar, guardada en `storage/manual-clave` (fuera de git). Si se suma una figura al manual sin regenerar, `tests/Feature/ManualTest.php` falla.

### Dónde está cada cosa

|                                                 |                                                                                          |
| ----------------------------------------------- | ---------------------------------------------------------------------------------------- |
| `app/Models/Concerns/SeHabilitaEnLugares.php`   | Quién ve qué: el scope `visiblesPara` de álbumes, playlists y scripts                    |
| `app/Lugares/`                                  | Habilitar en lugares y la cascada a los álbumes                                          |
| `app/Policies/`                                 | Quién edita qué                                                                          |
| `app/Actions/Fortify/`                          | Registro y cambio de contraseña                                                          |
| `resources/js/composables/useReproductor.ts`    | El reproductor: la cola, las pausas, la nube y Media Session                             |
| `resources/js/composables/useOffline.ts`        | Lo guardado para escuchar sin conexión                                                   |
| `resources/js/components/BloqueoDePantalla.vue` | El bloqueo de pantalla y su deslizador                                                   |
| `scripts/manual/`                               | Los scripts de Playwright del manual de uso                                              |
| `resources/marca/`                              | El logo original. `php resources/marca/generar-iconos.php` regenera el logo y los íconos |

### Producción

- **El servidor no tiene Node:** el frontend se compila en local y se sube `public/build`.
- **Después de un deploy** se corren `migrate --force`, `config:cache`, `route:cache` y `view:cache`.
- **`storage/app/private/audio` es la única copia de los MP3** subidos a mano. Nunca se pisa en un deploy, y conviene que la editorial guarde los originales.
- **Una fuente de nube de tipo «carpeta local»** está prohibida en producción.

---

<p align="center"><sub>Hecho para la editorial Tarpa.</sub></p>
