// Takes the screenshots used by the admin docs, from the demo hotel (never the real database).
// Needs: the demo site running (node tools/docs-screenshots/demo.mjs serve) and Chrome or Edge. No npm packages.
//
//   node tools/docs-screenshots/capture.mjs            all shots
//   node tools/docs-screenshots/capture.mjs sheet      only tools/docs-screenshots/shots/sheet*.json
//   node tools/docs-screenshots/capture.mjs --id=sheet-overview,leads-list
//
// Output: resources/docs/screenshots/<id>.webp. Shot files are described in README.md next to this script.
import { spawn } from 'node:child_process';
import { existsSync, mkdirSync, mkdtempSync, readdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { dirname, join, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { DEMO_URL } from './demo.mjs';

const HERE = dirname(fileURLToPath(import.meta.url));
const OUT = resolve(HERE, '../../resources/docs/screenshots');

// Throwaway accounts of DocsDemoSeeder (localhost demo database only).
const USERS = { owner: 'demo.owner@example.test', frontdesk: 'front.desk@example.test', store: 'store@example.test' };
const PASSWORD = 'DocsDemo!2026';

const CHROME = [process.env.CHROME_BIN, 'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe', 'C:/Program Files/Microsoft/Edge/Application/msedge.exe',
    '/usr/bin/google-chrome', '/usr/bin/chromium'].find((p) => p && existsSync(p));

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

function loadShots(args) {
    const only = args.find((a) => a.startsWith('--id='))?.slice(5).split(',');
    const prefixes = args.filter((a) => !a.startsWith('--'));
    const dir = join(HERE, 'shots');
    const shots = [];
    for (const file of readdirSync(dir).filter((f) => f.endsWith('.json')).sort()) {
        if (prefixes.length && !prefixes.some((p) => file.startsWith(p))) continue;
        for (const s of JSON.parse(readFileSync(join(dir, file), 'utf8'))) shots.push({ ...s, file });
    }
    return only ? shots.filter((s) => only.includes(s.id)) : shots;
}

async function launch() {
    if (!CHROME) throw new Error('Chrome or Edge not found: set CHROME_BIN.');
    const profile = mkdtempSync(join(tmpdir(), 'docs-shots-'));
    const proc = spawn(CHROME, ['--headless=new', '--remote-debugging-port=0', `--user-data-dir=${profile}`,
        '--no-first-run', '--no-default-browser-check', '--disable-gpu', '--hide-scrollbars', '--lang=en-GB', 'about:blank'], { stdio: 'ignore' });
    const portFile = join(profile, 'DevToolsActivePort');
    for (let i = 0; i < 100 && !existsSync(portFile); i++) await sleep(100);
    await sleep(200);
    const port = readFileSync(portFile, 'utf8').split('\n')[0].trim();
    let page;
    for (let i = 0; i < 50 && !page; i++) {
        page = (await (await fetch(`http://127.0.0.1:${port}/json/list`)).json()).find((t) => t.type === 'page');
        if (!page) await sleep(100);
    }
    const ws = new WebSocket(page.webSocketDebuggerUrl);
    await new Promise((res, rej) => { ws.onopen = res; ws.onerror = rej; });
    let next = 0;
    const waiting = new Map();
    ws.onmessage = (e) => {
        const m = JSON.parse(e.data);
        if (m.id && waiting.has(m.id)) {
            const { res, rej } = waiting.get(m.id);
            waiting.delete(m.id);
            m.error ? rej(new Error(m.error.message)) : res(m.result);
        } else if (m.method === 'Page.javascriptDialogOpening') {
            send('Page.handleJavaScriptDialog', { accept: false });   // never confirm anything
        }
    };
    const send = (method, params = {}) => new Promise((res, rej) => {
        const id = ++next;
        waiting.set(id, { res, rej });
        ws.send(JSON.stringify({ id, method, params }));
    });
    await send('Page.enable');
    await send('Runtime.enable');
    await send('Network.enable');
    // The demo must never reach a real file store. Job photos are private files there, so a shot draws stand-ins itself.
    await send('Network.setBlockedURLs', { urls: ['*cloudinary.com*', '*/admin/engineering/jobs/*/photos/*'] });
    const close = async () => {
        ws.close();
        proc.kill();
        await sleep(500);
        try { rmSync(profile, { recursive: true, force: true }); } catch { /* Chrome may still hold a file */ }
    };
    return { send, close };
}

async function evaluate(cdp, expression) {
    const r = await cdp.send('Runtime.evaluate', { expression, awaitPromise: true, returnByValue: true });
    if (r.exceptionDetails) throw new Error(r.exceptionDetails.exception?.description || r.exceptionDetails.text);
    return r.result.value;
}

// Finds an element by CSS selector, or "text=Label" (smallest visible button / link / heading … with that text).
// "css >> text=Label" searches inside css. Defined in the page before every use.
const FIND = `window.__find = (sel) => {
    const visible = (el) => { const r = el.getBoundingClientRect(); const s = getComputedStyle(el); return r.width > 0 && r.height > 0 && s.visibility !== 'hidden' && s.opacity !== '0'; };
    let root = document, text = null;
    if (sel.includes('>> text=')) { const [a, b] = sel.split('>> text='); root = document.querySelector(a.trim()); text = b.trim(); }
    else if (sel.startsWith('text=')) text = sel.slice(5).trim();
    if (text === null) return Array.from(document.querySelectorAll(sel)).find(visible) || null;
    if (!root) return null;
    const norm = (s) => s.replace(/\\s+/g, ' ').trim().toLowerCase();
    const want = norm(text);
    const all = Array.from(root.querySelectorAll('button, a, [role=button], [role=tab], label, th, h1, h2, h3, h4, h5, h6, legend, summary, span, div, td, li')).filter(visible);
    const exact = all.filter((el) => norm(el.textContent) === want);
    const pool = exact.length ? exact : all.filter((el) => norm(el.textContent).includes(want));
    const area = (el) => { const r = el.getBoundingClientRect(); return r.width * r.height; };
    const rank = (el) => (['BUTTON', 'A', 'LABEL', 'TH', 'SUMMARY'].includes(el.tagName) ? 0 : 1);
    return pool.sort((a, b) => rank(a) - rank(b) || area(a) - area(b))[0] || null;
};`;

async function waitFor(cdp, sel, ms = 20000) {
    const until = Date.now() + ms;
    while (Date.now() < until) {
        await evaluate(cdp, FIND);
        if (await evaluate(cdp, `!!__find(${JSON.stringify(sel)})`)) return;
        await sleep(150);
    }
    throw new Error(`not found: ${sel}`);
}

async function settle(cdp) {
    for (let i = 0; i < 300; i++) {
        if (await evaluate(cdp, `document.readyState === 'complete'`).catch(() => false)) break;
        await sleep(100);
    }
    await evaluate(cdp, `document.fonts.ready.then(() => true)`);
    await sleep(600);
}

async function goto(cdp, url) {
    await cdp.send('Page.navigate', { url: url.startsWith('http') ? url : DEMO_URL + url });
    await sleep(250);
    await settle(cdp);
}

async function signIn(cdp, who) {
    await cdp.send('Network.clearBrowserCookies');
    await goto(cdp, '/admin/login');
    await evaluate(cdp, `(() => { document.getElementById('login').value = ${JSON.stringify(USERS[who])};
        document.getElementById('password').value = ${JSON.stringify(PASSWORD)}; document.querySelector('form button[type=submit]').click(); return true; })()`);
    await sleep(800);
    await settle(cdp);
    if (await evaluate(cdp, `location.pathname.endsWith('/admin/login')`)) throw new Error(`could not sign in as ${who}`);
}

/** Red outline and a number on each marked element, so the article can point at them. */
const MARK = `window.__mark = (items) => {
    items.forEach(({ sel, n }) => {
        const el = __find(sel);
        const r = el.getBoundingClientRect(), x = r.left + scrollX, y = r.top + scrollY;
        const host = el.closest('.modal.show, .offcanvas.show') ? document.body : document.body;
        const box = document.createElement('div');
        box.style.cssText = 'position:absolute;pointer-events:none;z-index:2147483646;border:3px solid #E11D48;border-radius:8px;box-sizing:border-box;'
            + 'left:' + Math.max(0, x - 4) + 'px;top:' + Math.max(0, y - 4) + 'px;width:' + (r.width + 8) + 'px;height:' + (r.height + 8) + 'px';
        const dot = document.createElement('div');
        dot.textContent = n;
        dot.style.cssText = 'position:absolute;pointer-events:none;z-index:2147483647;width:24px;height:24px;border-radius:50%;background:#E11D48;color:#fff;'
            + 'font:700 13px/24px Arial,sans-serif;text-align:center;box-shadow:0 0 0 2px #fff;left:' + Math.max(2, x - 16) + 'px;top:' + Math.max(2, y - 16) + 'px';
        host.appendChild(box); host.appendChild(dot);
    });
    return true;
};`;

async function take(cdp, shot) {
    const width = shot.width || 1366, height = shot.height || 820;
    await cdp.send('Emulation.setDeviceMetricsOverride', { width, height, deviceScaleFactor: 1, mobile: width < 700 });
    // Start from a blank page: an address that differs only by #hash wouldn't reload, keeping the last shot's pop-ups and marks.
    await cdp.send('Page.navigate', { url: 'about:blank' });
    await sleep(150);
    await goto(cdp, shot.url);
    const status = await evaluate(cdp, `document.title`);
    if (/Server Error|Not Found|Whoops/i.test(status)) throw new Error(`page error: ${status}`);
    for (const step of shot.do || []) {
        if (step.click) {
            await waitFor(cdp, step.click);
            await evaluate(cdp, `__find(${JSON.stringify(step.click)}).click(), true`);
        } else if (step.type) {
            await waitFor(cdp, step.type);
            await evaluate(cdp, `(() => { const el = __find(${JSON.stringify(step.type)}); el.focus(); el.value = ${JSON.stringify(step.value ?? '')};
                el.dispatchEvent(new Event('input', { bubbles: true })); el.dispatchEvent(new Event('change', { bubbles: true })); return true; })()`);
        } else if (step.scroll) {
            await waitFor(cdp, step.scroll);
            await evaluate(cdp, `(() => { document.documentElement.style.scrollBehavior = 'auto'; const r = __find(${JSON.stringify(step.scroll)}).getBoundingClientRect();
                window.scrollTo({ top: r.top + scrollY - ${step.offset ?? 130}, behavior: 'instant' }); return true; })()`);
        } else if (step.upload) {
            const r = await cdp.send('Runtime.evaluate', { expression: `document.querySelector(${JSON.stringify(step.upload)})` });
            await cdp.send('DOM.setFileInputFiles', { objectId: r.result.objectId, files: [resolve(HERE, step.file)] });
        } else if (step.wait) {
            await waitFor(cdp, step.wait);
        } else if (step.js) {
            await evaluate(cdp, step.js);
        } else if (step.sleep) {
            await sleep(step.sleep);
        }
        await sleep(350);
    }
    await settle(cdp);
    await evaluate(cdp, FIND + MARK);
    const marks = (shot.marks || []).map((sel, i) => ({ sel, n: i + 1 }));
    for (const m of marks) await waitFor(cdp, m.sel, 2000);

    let clip;
    if (shot.clip) {
        await waitFor(cdp, shot.clip);
        clip = await evaluate(cdp, `(() => { const r = __find(${JSON.stringify(shot.clip)}).getBoundingClientRect(), p = 20;
            return { x: Math.max(0, r.left + scrollX - p), y: Math.max(0, r.top + scrollY - p), width: r.width + 2 * p, height: r.height + 2 * p }; })()`);
    } else if (shot.full) {
        const h = await evaluate(cdp, `Math.min(${shot.maxHeight || 2200}, document.documentElement.scrollHeight)`);
        clip = { x: 0, y: 0, width, height: h };
    } else {
        const top = await evaluate(cdp, `scrollY`);
        clip = { x: 0, y: top, width, height };
    }
    await evaluate(cdp, `__mark(${JSON.stringify(marks)})`);
    const img = await cdp.send('Page.captureScreenshot', { format: 'webp', quality: 82, captureBeyondViewport: true, clip: { ...clip, scale: 1 } });
    writeFileSync(join(OUT, `${shot.id}.webp`), Buffer.from(img.data, 'base64'));
}

async function main() {
    const shots = loadShots(process.argv.slice(2));
    if (!shots.length) { console.error('No shots matched.'); process.exit(1); }
    mkdirSync(OUT, { recursive: true });
    const cdp = await launch();
    const failed = [];
    let user = null;
    try {
        for (const shot of shots) {
            const who = shot.user || 'owner';
            try {
                if (who === 'guest') { await cdp.send('Network.clearBrowserCookies'); user = 'guest'; }   // signed out: the sign-in screens
                else if (who !== user) { await signIn(cdp, who); user = who; }
                await take(cdp, shot);
                console.log(`ok    ${shot.id}`);
            } catch (e) {
                failed.push(shot.id);
                console.log(`FAIL  ${shot.id} (${shot.file}): ${e.message}`);
            }
        }
    } finally {
        await cdp.close();
    }
    console.log(`${shots.length - failed.length} of ${shots.length} taken.`);
    if (failed.length) process.exit(1);
}

export { launch, evaluate, goto, signIn };

if (process.argv[1]?.endsWith('capture.mjs')) await main();
