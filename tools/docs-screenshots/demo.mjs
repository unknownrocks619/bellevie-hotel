// The throwaway "demo hotel" used for the screenshots in the admin docs. It never touches the real database:
// everything here runs with DB_DATABASE=bellevie_docs_demo and refuses any other name.
//
//   node tools/docs-screenshots/demo.mjs reset      drop + create the demo database, migrate, seed
//   node tools/docs-screenshots/demo.mjs serve      demo site on http://127.0.0.1:8899 (serve 8900 for another port)
//   node tools/docs-screenshots/demo.mjs artisan …  any artisan command against the demo database
//
// PHP: the "php" on PATH, or set PHP_BIN.
import { spawn, spawnSync } from 'node:child_process';
import { readFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';

export const DEMO_DB = 'bellevie_docs_demo';
export const DEMO_URL = process.env.DOCS_DEMO_URL || 'http://127.0.0.1:8899';
const ROOT = resolve(dirname(fileURLToPath(import.meta.url)), '../..');
const PHP = process.env.PHP_BIN || 'php';

/** Environment variables win over .env, so the demo needs no edit to it. */
export const demoEnv = {
    ...process.env,
    APP_ENV: 'local',
    APP_URL: DEMO_URL,
    DB_DATABASE: DEMO_DB,
    CACHE_STORE: 'database',               // in the demo database: never share the real app's cached settings
    SESSION_DRIVER: 'database',
    SESSION_COOKIE: 'docs_demo_session',
    MAIL_MAILER: 'array',                  // nothing is ever sent
    MAIL_CATCH_ALL: 'false',
    // Some screens show the server's mail settings: never the real ones from .env.
    MAIL_HOST: 'smtp.example.test',
    MAIL_USERNAME: '',
    MAIL_PASSWORD: '',
    MAIL_FROM_ADDRESS: 'hotel@example.test',
    MAIL_FROM_NAME: 'Bellevie Demo Hotel',
    ADMIN_EMAIL: 'demo.owner@example.test',
    ADMIN_PASSWORD: '',
    CLOUDINARY_URL: 'cloudinary://000000000000000:not-a-real-secret@demo',
    CLOUDINARY_API_PUBLIC: '000000000000000',
    CLOUDINARY_API_SECRET: 'not-a-real-secret',
    GOOGLE_SHEETS_CREDENTIALS: '',
    SHEET_SYNC_ENABLED: 'false',
    SHEET_LIVE_ENABLED: 'false',
    DOORCARDS_ENABLED: 'true',             // demo data only, so the Door cards page can be shown
};

function run(args, opts = {}) {
    const r = spawnSync(PHP, args, { cwd: ROOT, env: demoEnv, stdio: 'inherit', ...opts });
    if (r.status !== 0) process.exit(r.status || 1);
    return r;
}

/** Stop unless Laravel itself says it is connected to the demo database (a cached config would ignore the variables above). */
function assertDemoDatabase() {
    const r = spawnSync(PHP, ['artisan', 'tinker', '--execute=echo "DB=".\\Illuminate\\Support\\Facades\\DB::getDatabaseName();'],
        { cwd: ROOT, env: demoEnv, encoding: 'utf8' });
    if (!(r.stdout || '').includes(`DB=${DEMO_DB}`)) {
        console.error(`Refusing to continue: Laravel is not using ${DEMO_DB}.\n${r.stdout}${r.stderr}`);
        process.exit(1);
    }
}

/** Runs fixed SQL statements with PHP's PDO, using the server login from .env (the password is never printed). */
function sql(statements, database = null) {
    const env = Object.fromEntries(readFileSync(resolve(ROOT, '.env'), 'utf8').split(/\r?\n/)
        .filter((l) => /^DB_(HOST|PORT|USERNAME|PASSWORD)=/.test(l))
        .map((l) => { const i = l.indexOf('='); return [l.slice(0, i), l.slice(i + 1).trim().replace(/^"(.*)"$/, '$1')]; }));
    const code = `$p = new PDO('mysql:host='.getenv('H').';port='.getenv('P').(getenv('D') ? ';dbname='.getenv('D') : ''), getenv('U'), getenv('W'));`
        + `$p->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION); foreach (json_decode(getenv('S')) as $s) { $p->exec($s); }`;
    run(['-r', code], { env: { ...demoEnv, H: env.DB_HOST || '127.0.0.1', P: env.DB_PORT || '3306', U: env.DB_USERNAME || 'root',
        W: env.DB_PASSWORD || '', D: database || '', S: JSON.stringify(statements) } });
}

function recreateDatabase() {
    sql([`DROP DATABASE IF EXISTS ${DEMO_DB}`, `CREATE DATABASE ${DEMO_DB} CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci`]);
}

const [cmd, ...rest] = process.argv.slice(2);
if (process.argv[1]?.endsWith('demo.mjs')) {   // not when another script only imports demoEnv
    if (cmd === 'reset') {
        demoEnv.CACHE_STORE = 'array';   // the cache tables are only created once migrate is done
        recreateDatabase();
        assertDemoDatabase();
        run(['artisan', 'migrate', '--force']);
        sql(['CREATE TABLE IF NOT EXISTS cache (`key` varchar(255) primary key, value mediumtext not null, expiration int not null)',
            'CREATE TABLE IF NOT EXISTS cache_locks (`key` varchar(255) primary key, owner varchar(255) not null, expiration int not null)'], DEMO_DB);
        run(['artisan', 'db:seed', '--class=Database\\Seeders\\DocsDemoSeeder', '--force']);
    } else if (cmd === 'serve') {
        assertDemoDatabase();
        // --no-reload: otherwise "artisan serve" drops the variables above and reads .env again.
        const port = rest[0] || '8899';
        const s = spawn(PHP, ['artisan', 'serve', '--host=127.0.0.1', `--port=${port}`, '--no-reload'],
            { cwd: ROOT, env: { ...demoEnv, APP_URL: `http://127.0.0.1:${port}` }, stdio: 'inherit' });
        s.on('exit', (c) => process.exit(c ?? 0));
    } else if (cmd === 'artisan') {
        assertDemoDatabase();
        run(['artisan', ...rest]);
    } else {
        console.error('Usage: node tools/docs-screenshots/demo.mjs reset | serve | artisan <command>');
        process.exit(1);
    }
}
