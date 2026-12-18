/**
 * Imprime /manual a public/manual-de-uso/manual-de-uso.pdf con Chromium: A4, marcadores a
 * partir de los títulos y «Página X de Y» en el pie. Lo que se oculta o corta de
 * página lo decide el @media print de resources/views/manual.blade.php.
 *
 *   npm run manual:pdf
 */
import { mkdirSync } from 'node:fs';
import { resolve } from 'node:path';
import { conServidor, ROOT } from './entorno.mjs';
import { abrirNavegador, ir, pestania } from './sesion.mjs';

const CARPETA = resolve(ROOT, 'public/manual-de-uso');
const SALIDA = resolve(CARPETA, 'manual-de-uso.pdf');
mkdirSync(CARPETA, { recursive: true });

const pie = `
    <div style="width:100%; padding:0 15mm; font:8px system-ui, sans-serif; color:#6a6176; display:flex; justify-content:space-between;">
        <span>Manual de uso · Puya</span>
        <span>Página <span class="pageNumber"></span> de <span class="totalPages"></span></span>
    </div>`;

await conServidor(async () => {
    const navegador = await abrirNavegador();

    try {
        const page = await pestania(navegador);
        await ir(page, '/manual');

        // En la página las capturas cargan a medida que se lee (loading="lazy"); para
        // imprimir hacen falta todas, o salen huecos en blanco.
        await page.evaluate(() =>
            document
                .querySelectorAll('img[loading="lazy"]')
                .forEach((img) => (img.loading = 'eager')),
        );
        await page.waitForFunction(() =>
            [...document.images].every(
                (img) => img.complete && img.naturalWidth > 0,
            ),
        );

        await page.emulateMedia({ media: 'print' });

        await page.pdf({
            path: SALIDA,
            format: 'A4',
            printBackground: true,
            outline: true,
            tagged: true,
            displayHeaderFooter: true,
            headerTemplate: '<span></span>',
            footerTemplate: pie,
            margin: {
                top: '16mm',
                right: '15mm',
                bottom: '18mm',
                left: '15mm',
            },
        });
    } finally {
        await navegador.close();
    }
});

console.log('PDF generado en public/manual-de-uso/manual-de-uso.pdf');
