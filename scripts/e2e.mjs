import { execFile, spawn } from 'node:child_process';
import { existsSync, rmSync } from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..');
const database = path.join(root, 'storage', 'framework', 'e2e.sqlite');
const manifest = path.join(root, 'storage', 'framework', 'e2e-manifest.json');
const expected = path.resolve(database);

if (path.resolve(database) !== expected || path.basename(database) !== 'e2e.sqlite') {
    console.error('Refusing to run against a database other than storage/framework/e2e.sqlite.');
    process.exit(1);
}

rmSync(database, { force: true });
rmSync(`${database}-journal`, { force: true });

const env = {
    ...process.env,
    APP_ENV: 'local',
    APP_URL: 'http://127.0.0.1:8017',
    DB_CONNECTION: 'sqlite',
    DB_DATABASE: database,
    DB_URL: '',
    DB_HOST: '',
    DB_PORT: '',
    DB_USERNAME: '',
    DB_PASSWORD: '',
    MAIL_MAILER: 'log',
    QUEUE_CONNECTION: 'sync',
    CACHE_STORE: 'file',
    CACHE_PREFIX: 'e2e_scratch',
    SESSION_DRIVER: 'file',
    E2E: '1',
    E2E_BASE_URL: 'http://127.0.0.1:8017',
};

function run(command, args) {
    return new Promise((resolve, reject) => {
        const child = spawn(command, args, { cwd: root, env, stdio: 'inherit' });
        child.on('error', reject);
        child.on('exit', (code) => {
            if (code === 0) {
                resolve();

                return;
            }

            reject(new Error(`${command} exited ${code}`));
        });
    });
}

function killTree(pid) {
    return new Promise((resolve) => {
        if (!pid) {
            resolve();

            return;
        }

        execFile('taskkill', ['/PID', String(pid), '/T', '/F'], () => resolve());
    });
}

async function waitForServer() {
    const deadline = Date.now() + 30_000;

    while (Date.now() < deadline) {
        try {
            const response = await fetch('http://127.0.0.1:8017/up');

            if (response.ok) {
                return;
            }
        } catch {
            // The server is still starting.
        }

        await new Promise((resolve) => setTimeout(resolve, 500));
    }

    throw new Error('The scratch server did not answer /up.');
}

const php = ['-d', 'opcache.enable_cli=0', '-d', 'opcache.jit=0'];
let server;
let exitCode = 1;

try {
    if (!existsSync(path.join(root, 'node_modules', '@playwright', 'test'))) {
        throw new Error('Install Playwright before npm run test:e2e.');
    }

    await run(process.execPath, [path.join(root, 'node_modules', 'playwright', 'cli.js'), 'install', 'chromium']);
    await run('php', [...php, 'artisan', 'migrate:fresh', '--force', '--seeder=Database\\Seeders\\E2eSeeder']);
    console.log(`Scratch database: ${database}`);
    server = spawn('php', [...php, 'artisan', 'serve', '--host=127.0.0.1', '--port=8017'], {
        cwd: root,
        env,
        stdio: 'inherit',
    });
    await waitForServer();
    await run(process.execPath, [path.join(root, 'node_modules', '@playwright', 'test', 'cli.js'), 'test']);
    exitCode = 0;
} catch (error) {
    console.error(error instanceof Error ? error.message : error);
    exitCode = 1;
} finally {
    await killTree(server?.pid);
    rmSync(database, { force: true });
    rmSync(`${database}-journal`, { force: true });
    rmSync(manifest, { force: true });
}

process.exit(exitCode);
