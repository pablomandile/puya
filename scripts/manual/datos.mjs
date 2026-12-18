/**
 * Arma desde cero los datos de ejemplo del manual (database/seeders/ManualSeeder.php)
 * en la base `puya_manual`. La de desarrollo no se toca.
 *
 *   npm run manual:datos
 *
 * La contraseña de las cuentas de ejemplo sale al azar en cada corrida y queda en
 * storage/manual-clave (fuera de git) para los scripts de capturas y PDF.
 */
import { execFileSync } from 'node:child_process';
import { randomBytes } from 'node:crypto';
import { writeFileSync } from 'node:fs';
import {
    ARCHIVO_CLAVE,
    artisan,
    BASE_DE_DATOS,
    ROOT,
    verificarEntornoLocal,
} from './entorno.mjs';

// La base se crea con la conexión de siempre (la de desarrollo ya existe), sin tocar sus tablas.
execFileSync(
    'php',
    [
        'artisan',
        'tinker',
        '--execute',
        `DB::statement('CREATE DATABASE IF NOT EXISTS \`${BASE_DE_DATOS}\` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');`,
    ],
    { cwd: ROOT, stdio: 'inherit' },
);

verificarEntornoLocal();

const clave = randomBytes(18).toString('base64url');
writeFileSync(ARCHIVO_CLAVE, clave);

process.stdout.write(
    artisan(
        [
            'migrate:fresh',
            '--seed',
            '--seeder=Database\\Seeders\\ManualSeeder',
            '--force',
        ],
        { MANUAL_CLAVE: clave },
    ),
);
console.log(`Datos de ejemplo listos en ${BASE_DE_DATOS}.`);
