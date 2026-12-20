/*
 | Ambil tangkapan layar bukti per test case.
 |
 | Cara pakai:
 |   node tools/bukti-tc.mjs --spec=storage/app/bukti-spec.json --token=...
 |
 | Berkas spesifikasi berisi daftar objek:
 |   { "id": "TC_PRIM_PCR_001", "as": null, "url": "/katalog?q=Netflix",
 |     "actions": ["__t.set('[placeholder=\"Cari Produk\"]','Netflix')"],
 |     "clip": null, "wait": 1200 }
 |
 | --as mengikuti akun pada aplikasi; --only membatasi id yang dijalankan.
 */

import { spawn } from 'node:child_process';
import { existsSync, mkdirSync, readFileSync, writeFileSync, rmSync } from 'node:fs';
import { resolve } from 'node:path';

const CHROME_CANDIDATES = [
    'C:/Program Files/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Google/Chrome/Application/chrome.exe',
    'C:/Program Files (x86)/Microsoft/Edge/Application/msedge.exe',
    'C:/Program Files/Microsoft/Edge/Application/msedge.exe',
];
const PORT = 9333;

function parseArgs(argv) {
    const out = { spec: null, token: null, base: 'http://127.0.0.1:8000', width: 1440, outdir: 'storage/app/bukti-tc-png', profile: 'storage/app/chrome-profile', only: null, stepWait: 900 };

    for (const arg of argv) {
        if (!arg.startsWith('--')) continue;
        const [k, ...rest] = arg.slice(2).split('=');
        const v = rest.join('=');
        if (k === 'only') out.only = v.split(',');
        else if (k in out) out[k] = k === 'width' || k === 'stepWait' ? Number(v) : v;
    }

    return out;
}

function findChrome() {
    const found = CHROME_CANDIDATES.find((p) => existsSync(p));
    if (!found) throw new Error('Chrome tidak ditemukan.');
    return found;
}

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function waitForPort(timeoutMs = 30000) {
    const deadline = Date.now() + timeoutMs;
    while (Date.now() < deadline) {
        try {
            const r = await fetch(`http://127.0.0.1:${PORT}/json/version`);
            if (r.ok) return await r.json();
        } catch {
            // belum siap
        }
        await sleep(300);
    }
    throw new Error('Chrome tidak merespons.');
}

class Cdp {
    constructor(socket) {
        this.socket = socket;
        this.nextId = 1;
        this.pending = new Map();
        this.listeners = [];
        socket.addEventListener('message', (event) => {
            const msg = JSON.parse(event.data);
            if (msg.id) {
                const waiter = this.pending.get(msg.id);
                if (!waiter) return;
                this.pending.delete(msg.id);
                if (msg.error) waiter.reject(new Error(msg.error.message));
                else waiter.resolve(msg.result);
                return;
            }
            if (msg.method) this.listeners.forEach((fn) => fn(msg));
        });
    }

    static async attach(url) {
        const socket = new WebSocket(url);
        await new Promise((res, rej) => {
            socket.addEventListener('open', res, { once: true });
            socket.addEventListener('error', () => rej(new Error('gagal membuka WebSocket CDP')), { once: true });
        });
        return new Cdp(socket);
    }

    send(method, params = {}) {
        const id = this.nextId++;
        return new Promise((res, rej) => {
            this.pending.set(id, { resolve: res, reject: rej });
            this.socket.send(JSON.stringify({ id, method, params }));
        });
    }

    once(method, timeoutMs = 12000) {
        return new Promise((res) => {
            const timer = setTimeout(() => res(false), timeoutMs);
            const fn = (msg) => {
                if (msg.method === method) {
                    clearTimeout(timer);
                    this.listeners = this.listeners.filter((f) => f !== fn);
                    res(true);
                }
            };
            this.listeners.push(fn);
        });
    }

    close() { this.socket.close(); }
}

async function openTab(target) {
    const r = await fetch(`http://127.0.0.1:${PORT}/json/new?${encodeURIComponent(target)}`, { method: 'PUT' });
    return await r.json();
}

async function closeTab(id) {
    try { await fetch(`http://127.0.0.1:${PORT}/json/close/${id}`); } catch { /* abaikan */ }
}

async function signIn(baseUrl, email, token) {
    if (!token) throw new Error('token rute bantuan belum diberikan (--token=...)');
    const url = `${baseUrl}/_dev/login?token=${encodeURIComponent(token)}&email=${encodeURIComponent(email)}`;
    const response = await fetch(url, { redirect: 'manual' });
    const cookies = (response.headers.getSetCookie?.() ?? []).map((c) => c.split(';')[0]).join('; ');
    if (!cookies) throw new Error('rute bantuan tidak mengembalikan cookie (email/token salah?)');
    return cookies;
}

const PRELUDE = `
window.__t = {
  click(teks) {
    const els = [...document.querySelectorAll('button, a, [role="button"]')];
    const el = els.find((e) => e.offsetParent !== null && e.textContent.trim().toLowerCase().includes(teks.toLowerCase()));
    if (!el) return 'no-click:' + teks;
    el.scrollIntoView({ block: 'center' });
    el.click();
    return 'clicked:' + teks;
  },
  set(selector, value) {
    const el = document.querySelector(selector);
    if (!el) return 'no-input:' + selector;
    el.focus();
    const proto = Object.getPrototypeOf(el);
    const desc = Object.getOwnPropertyDescriptor(proto, 'value');
    if (desc && desc.set) desc.set.call(el, value); else el.value = value;
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
    return 'set:' + selector;
  },
  byPlaceholder(placeholder, value) {
    const el = [...document.querySelectorAll('input, textarea')].find((i) => i.placeholder === placeholder);
    if (!el) return 'no-input:' + placeholder;
    el.focus();
    const proto = Object.getPrototypeOf(el);
    const desc = Object.getOwnPropertyDescriptor(proto, 'value');
    if (desc && desc.set) desc.set.call(el, value); else el.value = value;
    el.dispatchEvent(new Event('input', { bubbles: true }));
    el.dispatchEvent(new Event('change', { bubbles: true }));
    return 'set-placeholder:' + placeholder;
  },
  choose(selector, text) {
    const el = document.querySelector(selector);
    if (!el) return 'no-select:' + selector;
    const opt = [...el.options].find((o) => o.textContent.trim().toLowerCase().includes(text.toLowerCase()));
    if (!opt) return 'no-option:' + text;
    el.value = opt.value;
    el.dispatchEvent(new Event('change', { bubbles: true }));
    el.dispatchEvent(new Event('input', { bubbles: true }));
    return 'chosen:' + text;
  },
  clickAttr(prefix) {
    const el = [...document.querySelectorAll('button')].find((b) => (b.getAttribute('wire:click') || '').startsWith(prefix));
    if (!el) return 'no-attr:' + prefix;
    el.click();
    return 'clicked-attr:' + prefix;
  }
};

`;

async function runSpec(spec, options, cookies, cdpStats) {
    const tab = await openTab('about:blank');
    const cdp = await Cdp.attach(tab.webSocketDebuggerUrl);
    const log = [];

    cdp.listeners.push((msg) => {
        if (msg.method === 'Page.javascriptDialogOpening') {
            cdp.send('Page.handleJavaScriptDialog', { accept: true }).catch(() => {});
        }
    });

    try {
        await cdp.send('Page.enable');
        await cdp.send('Runtime.enable');
        await cdp.send('Network.enable');
        await cdp.send('Network.clearBrowserCookies');

        // Paksa tampilan terang: Chrome headless mengikuti mode gelap sistem,
        // sedangkan bukti pengujian harus memakai tema terang.
        await cdp.send('Emulation.setEmulatedMedia', {
            features: [{ name: 'prefers-color-scheme', value: 'light' }],
        });

        await cdp.send('Page.addScriptToEvaluateOnNewDocument', {
            source: "try { localStorage.setItem('flux.appearance', 'light'); } catch (e) {}",
        });

        const url = new URL(spec.url, options.base);
        let cookie = null;

        if (spec.as) {
            if (!cookies[spec.as]) cookies[spec.as] = await signIn(options.base, spec.as, options.token);
            cookie = cookies[spec.as];
        }

        if (cookie) {
            for (const pair of cookie.split('; ')) {
                const i = pair.indexOf('=');
                if (i <= 0) continue;
                await cdp.send('Network.setCookie', { name: pair.slice(0, i), value: pair.slice(i + 1), domain: url.hostname, path: '/' });
            }
        }

        const lebar = spec.width ?? options.width;
        await cdp.send('Emulation.setDeviceMetricsOverride', { width: lebar, height: 1000, deviceScaleFactor: 1, mobile: false });
        await cdp.send('Page.navigate', { url: url.href });
        await cdp.once('Page.loadEventFired', 15000);
        await sleep(spec.wait ?? 1300);

        // Pastikan kelas tema gelap tidak tertinggal pada elemen html.
        await cdp.send('Runtime.evaluate', { expression: "document.documentElement.classList.remove('dark'); document.documentElement.style.colorScheme = 'light';" });

        const pre = await cdp.send('Runtime.evaluate', { expression: PRELUDE, returnByValue: true });
        if (pre?.exceptionDetails) log.push('prelude-error:' + JSON.stringify(pre.exceptionDetails.text));

        for (const action of spec.actions ?? []) {
            const r = await cdp.send('Runtime.evaluate', { expression: action, returnByValue: true, awaitPromise: true });
            const val = r?.result?.value ?? (r?.exceptionDetails ? 'ERR:' + r.exceptionDetails.text : '');
            log.push(String(val));
            await sleep(spec.stepWait ?? options.stepWait);
        }

        // Simpan teks halaman untuk audit isi bukti.
        try {
            const isiHalaman = await cdp.send('Runtime.evaluate', { expression: 'document.body ? document.body.innerText : ""', returnByValue: true });
            const folderTeks = resolve(options.outdir, '..', 'bukti-tc-txt');
            mkdirSync(folderTeks, { recursive: true });
            writeFileSync(resolve(folderTeks, `${spec.id}.txt`), isiHalaman?.result?.value ?? '');
        } catch { /* abaikan */ }

        // Ukur tinggi dokumen lalu sesuaikan viewport agar full page tertangkap.
        const metrics = await cdp.send('Page.getLayoutMetrics');
        const size = metrics.cssContentSize ?? metrics.contentSize;
        const height = Math.ceil(size.height);

        if (!spec.viewport) {
            await cdp.send('Emulation.setDeviceMetricsOverride', { width: lebar, height, deviceScaleFactor: 1, mobile: false });
            await sleep(400);
        }

        let params = { format: 'png', fromSurface: true };

        if (!spec.viewport) {
            params.captureBeyondViewport = true;
        }

        if (spec.clip) {
            const rect = await cdp.send('Runtime.evaluate', {
                expression: `(() => { const el = document.querySelector(${JSON.stringify(spec.clip)}); if (!el) return null; el.scrollIntoView({block:'center'}); const r = el.getBoundingClientRect(); return { x: r.x + window.scrollX, y: r.y + window.scrollY, w: r.width, h: r.height }; })()`,
                returnByValue: true,
            });
            const box = rect?.result?.value;
            if (!box) { log.push('clip-not-found'); } else {
                params.clip = { x: Math.max(0, box.x - 8), y: Math.max(0, box.y - 8), width: box.w + 16, height: box.h + 16, scale: 1 };
            }
        }

        if (spec.clipText) {
            const rect = await cdp.send('Runtime.evaluate', {
                expression: `(() => {
                    const cari = ${JSON.stringify(String(spec.clipText).toLowerCase())};
                    const semua = [...document.querySelectorAll('h1,h2,h3,h4,p,a,span,button,th,td,label')];
                    const el = semua.find((e) => e.textContent.trim().toLowerCase().includes(cari));
                    if (!el) return null;
                    let target = (${spec.clipParent ? 'el.closest(' + JSON.stringify(spec.clipParent) + ')' : 'null'}) || el.closest('section') || el.closest('div.prim-container') || el.parentElement;
                    target.scrollIntoView({ block: 'start' });
                    const r = target.getBoundingClientRect();
                    return { x: r.x + window.scrollX, y: r.y + window.scrollY, w: r.width, h: r.height };
                })()`,
                returnByValue: true,
            });
            const box = rect?.result?.value;
            if (!box) { log.push('clip-text-not-found'); } else {
                params.clip = { x: Math.max(0, box.x - 8), y: Math.max(0, box.y - 8), width: box.w + 16, height: box.h + 16, scale: 1 };
            }
        }

        const shot = await cdp.send('Page.captureScreenshot', params);
        mkdirSync(options.outdir, { recursive: true });
        writeFileSync(resolve(options.outdir, `${spec.id}.png`), Buffer.from(shot.data, 'base64'));
        cdpStats.ok++;
        console.log(`OK   ${spec.id}  ${log.join(' | ')}`);
    } catch (error) {
        cdpStats.gagal++;
        console.error(`GAGAL ${spec.id} — ${error.message}  [${log.join(' | ')}]`);
    } finally {
        cdp.close();
        await closeTab(tab.id);
    }
}

async function main() {
    const options = parseArgs(process.argv.slice(2));

    if (!options.spec) { console.error('--spec wajib diisi'); process.exit(1); }

    const specs = JSON.parse(readFileSync(options.spec, 'utf8')).filter((s) => !options.only || options.only.some((x) => s.id.includes(x)));
    console.log(`Menjalankan ${specs.length} spesifikasi.`);

    const profile = resolve(options.profile);
    mkdirSync(profile, { recursive: true });

    const child = spawn(findChrome(), [
        `--remote-debugging-port=${PORT}`,
        `--user-data-dir=${profile}`,
        '--no-first-run', '--no-default-browser-check', '--disable-gpu', '--hide-scrollbars',
        '--force-device-scale-factor=1', '--headless=new', 'about:blank',
    ], { stdio: 'ignore', detached: false });

    await waitForPort();
    const cookies = {};
    const stats = { ok: 0, gagal: 0 };

    for (const spec of specs) {
        await runSpec(spec, options, cookies, stats);
    }

    child.kill();
    console.log(`Selesai: ${stats.ok} berhasil, ${stats.gagal} gagal.`);
}

main().catch((e) => { console.error(e.message); process.exit(1); });
