#!/usr/bin/env node
/**
 * Servidor aislado para Playwright E2E y Lighthouse CI (T-164, T-165).
 *
 * Usa SQLite en archivo, caché de archivos y el tenant demo del seeder
 * (`demo.fadespace.test`). El navegador resuelve ese dominio a 127.0.0.1
 * mediante `--host-resolver-rules`, de modo que no hace falta tocar el
 * archivo `hosts` del sistema.
 */
import { spawn, spawnSync } from 'node:child_process';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const port = Number(process.env.E2E_PORT || 8123);
const php = process.env.PHP_BINARY || 'php';
const domain = 'demo.fadespace.test';
const database = path.join(root, 'database', 'e2e.sqlite');

fs.mkdirSync(path.dirname(database), { recursive: true });
if (!fs.existsSync(database)) {
    fs.writeFileSync(database, '');
}

if (!fs.existsSync(path.join(root, '.env'))) {
    fs.copyFileSync(path.join(root, '.env.example'), path.join(root, '.env'));
}

const env = {
    ...process.env,
    APP_ENV: process.env.APP_ENV || 'local',
    APP_URL: `http://${domain}:${port}`,
    BCRYPT_ROUNDS: '4',
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: database,
    DB_URL: '',
    CACHE_STORE: 'file',
    CACHE_PREFIX: 'fadespace_e2e',
    SESSION_DRIVER: 'file',
    QUEUE_CONNECTION: 'sync',
    BROADCAST_CONNECTION: 'log',
    MAIL_MAILER: 'array',
    BOOKING_OTP_DEBUG: 'true',
    BOOKING_OTP_CHANNEL: 'log',
    TENANCY_DOMAIN_CACHE_TTL: '0',
};

function run(args) {
    const result = spawnSync(php, args, { cwd: root, env, stdio: 'inherit' });

    if (result.error) {
        console.error(`No se pudo ejecutar PHP (${php}):`, result.error.message);
        process.exit(1);
    }

    if (result.status !== 0) {
        process.exit(result.status ?? 1);
    }
}

run(['artisan', 'migrate:fresh', '--seed', '--force']);
run(['artisan', 'cache:clear']);
run(['artisan', 'view:clear']);

const router = path.join(
    root,
    'vendor',
    'laravel',
    'framework',
    'src',
    'Illuminate',
    'Foundation',
    'resources',
    'server.php',
);

const server = spawn(
    php,
    ['-S', `127.0.0.1:${port}`, '-t', '.', router],
    { cwd: path.join(root, 'public'), env, stdio: 'inherit' },
);

let stopping = false;

function shutdown() {
    if (stopping) {
        return;
    }

    stopping = true;

    if (!server.killed) {
        server.kill();
    }

    setTimeout(() => process.exit(0), 100);
}

process.on('SIGINT', shutdown);
process.on('SIGTERM', shutdown);
process.on('SIGHUP', shutdown);

server.on('exit', (code) => {
    if (!stopping) {
        process.exit(code ?? 1);
    }
});

async function waitForReady() {
    const deadline = Date.now() + 30_000;

    while (Date.now() < deadline) {
        try {
            const response = await fetch(`http://127.0.0.1:${port}/up`);

            if (response.ok) {
                console.log(`E2E server ready on http://${domain}:${port}`);
                return;
            }
        } catch {
            // El servidor todavía está arrancando.
        }

        await new Promise((resolve) => setTimeout(resolve, 250));
    }

    console.error('El servidor E2E no respondió a tiempo.');
    shutdown();
    process.exit(1);
}

await waitForReady();
