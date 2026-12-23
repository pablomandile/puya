/**
 * Saca las capturas del manual (public/manual-de-uso/capturas/*.jpg) recorriendo Puya con
 * los datos de ejemplo (npm run manual:datos). SÓLO NAVEGA Y ABRE DIÁLOGOS: no
 * toca ningún botón de guardar, crear ni borrar.
 *
 *   npm run manual:capturas
 *
 * Los nombres tienen que coincidir con los <x-manual-figura archivo="..."> de
 * resources/views/manual.blade.php (tests/Feature/ManualTest.php lo comprueba).
 */
import { mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { BASE, conServidor, ROOT } from './entorno.mjs';
import {
    abrirNavegador,
    CELULAR,
    entrar,
    ids,
    ir,
    pestania,
} from './sesion.mjs';

const OUT = resolve(ROOT, 'public/manual-de-uso/capturas');
mkdirSync(OUT, { recursive: true });

const hechas = [];
const esperar = (page, ms) => page.waitForTimeout(ms);

async function guardar(objetivo, nombre, opciones = {}) {
    await objetivo.screenshot({
        path: resolve(OUT, `${nombre}.jpg`),
        type: 'jpeg',
        quality: 82,
        ...opciones,
    });
    hechas.push(nombre);
}

async function pantalla(page, path, nombre, opciones = {}) {
    await ir(page, path);
    await guardar(page, nombre, opciones);
}

/** Pone a sonar lo que tenga la página (un álbum o una playlist) y espera a que arranque. */
async function aSonar(page, boton) {
    await page.click(`[data-test="${boton}"]`);
    await page.waitForFunction(() => {
        const b = document.querySelector(
            '[data-test="play"], [data-test="play-movil"]',
        );
        return b?.getAttribute('aria-label') === 'Pausa';
    });
    await esperar(page, 1500);
}

/** Mantener apretado con el dedo: un pointerdown táctil que no se suelta enseguida. */
async function mantenerApretado(page, selector) {
    await page
        .locator(selector)
        .first()
        .evaluate((el) => {
            const caja = el.getBoundingClientRect();
            const datos = {
                bubbles: true,
                pointerType: 'touch',
                isPrimary: true,
                pointerId: 7,
                clientX: caja.x + 40,
                clientY: caja.y + caja.height / 2,
            };
            el.dispatchEvent(new PointerEvent('pointerdown', datos));
            setTimeout(
                () => el.dispatchEvent(new PointerEvent('pointerup', datos)),
                700,
            );
        });
    await esperar(page, 1000);
}

/** Arrastra (con eventos sintéticos) y suelta sobre el destino, como el mouse. */
async function arrastrar(page, origen, destino) {
    await page.evaluate(
        ([o, d]) => {
            const desde = document.querySelector(o);
            const hacia = document.querySelector(d);
            const dt = new DataTransfer();
            desde.dispatchEvent(
                new DragEvent('dragstart', {
                    bubbles: true,
                    cancelable: true,
                    dataTransfer: dt,
                }),
            );
            hacia.dispatchEvent(
                new DragEvent('dragover', {
                    bubbles: true,
                    cancelable: true,
                    dataTransfer: dt,
                }),
            );
            hacia.dispatchEvent(
                new DragEvent('drop', {
                    bubbles: true,
                    cancelable: true,
                    dataTransfer: dt,
                }),
            );
            desde.dispatchEvent(
                new DragEvent('dragend', { bubbles: true, dataTransfer: dt }),
            );
        },
        [origen, destino],
    );
    await esperar(page, 600);
}

await conServidor(async () => {
    const id = ids();
    const album = (t) => `/albums/${id.albums[t]}`;
    const playlist = (n) => `/playlists/${id.playlists[n]}`;
    const navegador = await abrirNavegador();

    try {
        // ---------- Entrar ----------
        const visita = await pestania(navegador);
        await pantalla(visita, '/login', 'login');
        await pantalla(visita, '/registro', 'registro', { fullPage: true });
        await pantalla(visita, '/olvide-mi-clave', 'olvide-clave');

        const sofia = await pestania(navegador);
        await entrar(sofia, 'sin-confirmar');
        await guardar(sofia, 'confirmar-email');

        const julian = await pestania(navegador);
        await entrar(julian, 'pendiente');
        // Entrar redirige a la espera: se vuelve a cargar para esperar los logos.
        await pantalla(julian, '/espera', 'espera', { fullPage: true });

        // ---------- ¿Dónde estás? Lucía va al Centro (editora) y a un Anexo ----------
        const lucia = await pestania(navegador);
        await entrar(lucia, 'editor');
        await pantalla(lucia, '/lugar', 'donde-estas');
        await lucia.close();

        // ---------- Lo de todos, como coordinador ----------
        const marcos = await pestania(navegador);
        await entrar(marcos, 'coordinador');
        await pantalla(marcos, '/', 'biblioteca');
        await pantalla(marcos, '/interpretes', 'interpretes');
        await pantalla(marcos, '/canciones', 'canciones');
        await pantalla(marcos, '/buscar?q=luna', 'buscar');

        await ir(marcos, album('Cantos del amanecer'));
        await aSonar(marcos, 'reproducir-album');
        await guardar(marcos, 'album-sonando');

        // La playlist de la ceremonia, vista por Marcos: un tema en gris y uno destildado.
        await ir(marcos, playlist('Ceremonia del domingo'));
        await guardar(marcos, 'playlist-coordinador');
        // La suya, privada.
        await ir(marcos, playlist('Mi práctica de la semana'));
        await guardar(marcos, 'playlist-privada');

        // El bloqueo, en la compu, con la música sonando: puesto y con la manija a mitad de camino.
        await ir(marcos, album('Cantos del amanecer'));
        await aSonar(marcos, 'reproducir-album');
        await marcos.click('[data-test="bloquear"]');
        await esperar(marcos, 500);
        await guardar(marcos, 'bloqueo-compu');
        const manija = await marcos
            .locator('[data-test="desbloquear"]')
            .boundingBox();
        await marcos.mouse.move(
            manija.x + manija.width / 2,
            manija.y + manija.height / 2,
        );
        await marcos.mouse.down();
        await marcos.mouse.move(manija.x + 140, manija.y + manija.height / 2, {
            steps: 8,
        });
        await esperar(marcos, 200);
        await guardar(marcos, 'bloqueo-deslizando');
        await marcos.mouse.up();
        await esperar(marcos, 400);

        // Una sesión adentro de la carpeta del retiro: la miga y la carpeta abierta en la barra.
        await ir(marcos, playlist('Sesión 1'));
        await guardar(marcos, 'carpeta-sesion');

        // El script, como lo ve Marcos.
        await pantalla(
            marcos,
            `/scripts/${id.scripts['Guion de la ceremonia del domingo']}`,
            'script',
            { fullPage: true },
        );

        // Elegir el nombre de un script nuevo (sin crearlo).
        await marcos.click('[data-test="nuevo-script"]');
        await esperar(marcos, 400);
        await guardar(marcos, 'nuevo-script');
        await marcos.keyboard.press('Escape');

        // ---------- En el celular ----------
        const celu = await pestania(navegador, CELULAR);
        await entrar(celu, 'coordinador');
        await pantalla(celu, '/', 'biblioteca-movil');
        await ir(celu, album('Oraciones para meditar'));
        await aSonar(celu, 'reproducir-album');
        await guardar(celu, 'movil-album');
        await celu.click('[data-test="expandir-reproductor"]');
        await esperar(celu, 600);
        await guardar(celu, 'movil-reproductor');
        await celu.click('[data-test="bloquear-movil"]');
        await esperar(celu, 600);
        await guardar(celu, 'bloqueo-movil');
        // Desbloquear deslizando con el dedo, para seguir.
        const m = await celu.locator('[data-test="desbloquear"]').boundingBox();
        const riel = await celu
            .locator('[data-test="desbloquear"]')
            .evaluate((el) => el.parentElement.getBoundingClientRect().width);
        const cdp = await celu.context().newCDPSession(celu);
        const punto = (x) => [{ x, y: m.y + m.height / 2 }];
        await cdp.send('Input.dispatchTouchEvent', {
            type: 'touchStart',
            touchPoints: punto(m.x + 20),
        });
        for (let i = 1; i <= 10; i++)
            await cdp.send('Input.dispatchTouchEvent', {
                type: 'touchMove',
                touchPoints: punto(m.x + 20 + (riel * i) / 10),
            });
        await cdp.send('Input.dispatchTouchEvent', {
            type: 'touchEnd',
            touchPoints: [],
        });
        await esperar(celu, 600);
        await celu.click('[data-test="cerrar-reproductor"]');
        await esperar(celu, 400);

        // Elegir varios: mantener apretado un tema y tocar otro.
        await ir(celu, album('Cantos del amanecer'));
        await mantenerApretado(celu, '[data-test^="pista-"]');
        await celu.locator('[data-test^="pista-"]').nth(2).click();
        await esperar(celu, 300);
        await guardar(celu, 'movil-seleccion');

        // ---------- Como admin ----------
        const ana = await pestania(navegador);
        await entrar(ana, 'admin');
        await ir(ana, playlist('Ceremonia del domingo'));
        await guardar(ana, 'playlist-ceremonia', { fullPage: true });

        // Una pausa: el editor de su duración y su nota (se cierra sin guardar).
        await ana
            .locator('[data-test^="pildora"], [data-test="pildora"]')
            .first()
            .click();
        await esperar(ana, 400);
        await guardar(ana, 'pausa-editor');
        await ana.keyboard.press('Escape');
        await esperar(ana, 300);

        // Un tema dividido en dos (con la pausa del medio) y la tijera abierta en otro.
        const ultimo = ana.locator('tr[data-test^="item-"]').last();
        await ultimo.hover();
        await ultimo.locator('[data-test^="dividir-"]').click();
        await esperar(ana, 400);
        await guardar(ana, 'dividir-tema');
        await ana.keyboard.press('Escape');
        await esperar(ana, 300);

        // Un grupo insertado: el bloque con su nombre y «Desagrupar».
        await ir(ana, playlist('Sesión 2'));
        await guardar(ana, 'grupo-bloque');
        await ir(ana, playlist('Ceremonia del domingo'));

        // ¿Dónde se ve? Con el aviso de los álbumes que faltan.
        await ana.click('[data-test="boton-lugares"]');
        await esperar(ana, 500);
        await guardar(ana, 'donde-se-ve');
        await ana.keyboard.press('Escape');
        await esperar(ana, 300);

        // Arrastrar un tema a una playlist: la confirmación (se cancela).
        await ir(ana, album('Mantras para el camino'));
        const fila = await ana
            .locator('[data-test^="pista-"]')
            .nth(3)
            .getAttribute('data-test');
        await arrastrar(
            ana,
            `[data-test="${fila}"]`,
            `[data-test="playlist-${id.playlists['Meditación de la tarde']}"]`,
        );
        await guardar(ana, 'arrastrar-confirmar');
        await ana.keyboard.press('Escape');
        await esperar(ana, 300);

        // La carpeta del retiro, con sus herramientas, y el menú «+» de Playlists.
        await ir(ana, `/carpetas/${id.carpetas['Retiro de ejemplo']}`);
        await guardar(ana, 'carpeta');
        await ana.click('[data-test="nueva-playlist"]');
        await esperar(ana, 400);
        await guardar(ana, 'nueva-carpeta-menu');
        await ana.keyboard.press('Escape');
        await esperar(ana, 300);

        // El álbum, con las herramientas de admin, y sus diálogos.
        await ir(ana, album('Canciones de la luna'));
        await guardar(ana, 'album-admin');
        await ana.getByRole('button', { name: 'Editar', exact: true }).click();
        await esperar(ana, 500);
        await guardar(ana, 'editar-album');
        await ana.keyboard.press('Escape');
        await esperar(ana, 300);
        await ana
            .locator('button[aria-label^="Información de"]')
            .first()
            .click();
        await esperar(ana, 500);
        await guardar(ana, 'info-pista');
        await ana.keyboard.press('Escape');

        await pantalla(ana, '/admin/subir', 'subir');
        // La fuente de ejemplo es una carpeta de esta compu: en la captura se muestra como
        // se vería la de verdad, un remoto de OneDrive.
        await ir(ana, '/admin/nube');
        await ana.evaluate(() => {
            for (const el of document.querySelectorAll('main *')) {
                if (
                    el.children.length === 0 &&
                    el.textContent.includes('nube-de-ejemplo')
                )
                    el.textContent = 'onedrive:Tarpa/CDs';
            }
            // El nombre de otro proyecto del servidor no va en un manual público.
            const walker = document.createTreeWalker(
                document.querySelector('main'),
                NodeFilter.SHOW_TEXT,
            );
            while (walker.nextNode()) {
                const t = walker.currentNode;
                t.textContent = t.textContent.replace(
                    /\s*\(es la misma de dharmify\)/,
                    '',
                );
            }
        });
        await guardar(ana, 'nube');
        await pantalla(
            ana,
            `/admin/nube/${id.fuentes['OneDrive de ejemplo']}/explorar`,
            'nube-explorar',
        );

        await pantalla(ana, '/admin/usuarios', 'usuarios', { fullPage: true });
        await ana.click(
            `[data-test="lugares-usuario-${id.usuarios['julian@ejemplo.test']}"]`,
        );
        await esperar(ana, 400);
        await guardar(ana, 'usuario-lugares');
        await ana.keyboard.press('Escape');

        await pantalla(ana, '/admin/lugares', 'lugares');
        await pantalla(
            ana,
            `/admin/lugares/${id.lugares['Centro Ejemplo']}`,
            'lugar-detalle',
        );
        await ana.click('[data-test="editar-lugar"]');
        await ana.waitForSelector('[data-test="subir-logo"]');
        await ana.waitForTimeout(300);
        await guardar(ana, 'editar-lugar');
        await ana.keyboard.press('Escape');

        // ---------- Backups: el de ejemplo trae una playlist que cambió y una borrada ----------
        await ir(ana, '/admin/backups');
        await ana.locator('[data-test^="restaurar-backup-"]').first().click();
        await ana.waitForSelector('[data-test="elegir-del-archivo"]');
        await ana.setViewportSize({ width: 1280, height: 1320 });
        await esperar(ana, 300);
        await guardar(ana, 'restaurar');
        await ana.setViewportSize({ width: 1280, height: 860 });

        // ---------- Importar: Lucía elige un archivo que exportó (no importa nada) ----------
        const luciaImporta = await pestania(navegador);
        await entrar(luciaImporta, 'editor');
        await Promise.all([
            luciaImporta.waitForURL((u) => u.pathname !== '/lugar'),
            luciaImporta.getByText('Centro Ejemplo').click(),
        ]);
        const exportado = await luciaImporta.request.get(
            `${BASE}/respaldo/exportar`,
        );
        await ir(luciaImporta, '/respaldo');
        await luciaImporta.setInputFiles('[data-test="archivo-importar"]', {
            name: 'Puya - Todo lo de Lucía Editora.json',
            mimeType: 'application/json',
            buffer: await exportado.body(),
        });
        await luciaImporta.waitForSelector('[data-test="elegir-del-archivo"]');
        await luciaImporta.setViewportSize({ width: 1280, height: 1060 });
        await esperar(luciaImporta, 300);
        await guardar(luciaImporta, 'importar');
        await luciaImporta.close();
    } finally {
        await navegador.close();
    }
});

console.log(
    `${hechas.length} capturas en public/manual-de-uso/capturas: ${hechas.join(', ')}`,
);
