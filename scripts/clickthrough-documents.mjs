/**
 * Documents click-through (docs/20), on the disposable database only.
 * Setup: create, migrate, and seed owlorix_hr_docs_click with scripts/seed-documents-click.php (steps in its header).
 * Serve from web/public:
 *   cd public && DB_DATABASE=owlorix_hr_docs_click php -S 127.0.0.1:8012 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
 * Usage: node scripts/clickthrough-documents.mjs   (a rerun needs a fresh database: it issues and revokes documents)
 */
import puppeteer from 'puppeteer-core';
import fs from 'node:fs';
import path from 'node:path';
import { fileURLToPath } from 'node:url';

const CHROME = 'C:/Program Files/Google/Chrome/Application/chrome.exe';
const BASE = 'http://127.0.0.1:8012';
const PASSWORD = 'Klik-uji-2026';
const OUT = path.join(path.dirname(fileURLToPath(import.meta.url)), 'clickthrough-out');
fs.mkdirSync(OUT, { recursive: true });

const results = [];
const log = (ok, step, detail = '') => {
    results.push({ ok, step, detail });
    console.log(`${ok ? 'PASS' : 'FAIL'}  ${step}${detail ? `: ${detail}` : ''}`);
};
const wait = (ms) => new Promise((r) => setTimeout(r, ms));
const shot = (page, name) => page.screenshot({ path: path.join(OUT, `documents-${name}.png`), fullPage: true });

const browser = await puppeteer.launch({ executablePath: CHROME, headless: 'new', args: ['--font-render-hinting=none'] });

// The verification server may share a Vite dev server with other work in progress. Its client reloads the page
// whenever any file changes, which wipes the editor mid-step. Serve a client without the socket instead; the page
// code itself still comes from the dev server, and production has no such client at all.
const VITE_CLIENT_STUB = `
const sheets = new Map();
export function createHotContext() {
    return { data: {}, accept() {}, acceptExports() {}, dispose() {}, prune() {}, invalidate() {}, on() {}, off() {}, send() {} };
}
export function updateStyle(id, css) {
    let style = sheets.get(id);
    if (!style) {
        style = document.createElement('style');
        style.setAttribute('data-vite-dev-id', id);
        document.head.appendChild(style);
        sheets.set(id, style);
    }
    style.textContent = css;
}
export function removeStyle(id) {
    sheets.get(id)?.remove();
    sheets.delete(id);
}
export function injectQuery(url) {
    return url;
}
export class ErrorOverlay {}
`;
async function withoutHotReload(page) {
    await page.setRequestInterception(true);
    page.on('request', (request) => {
        if (new URL(request.url()).pathname === '/@vite/client') {
            request.respond({ status: 200, contentType: 'text/javascript', headers: { 'Access-Control-Allow-Origin': '*' }, body: VITE_CLIENT_STUB });
        } else {
            request.continue();
        }
    });
}

async function session(label, username, { width = 1280, height = 900, dark = false } = {}) {
    const context = await browser.createBrowserContext();
    const page = await context.newPage();
    await withoutHotReload(page);
    await page.setViewport({ width, height });
    await page.emulateMediaFeatures([{ name: 'prefers-color-scheme', value: dark ? 'dark' : 'light' }]);
    const errors = [];
    page.on('pageerror', (e) => errors.push(String(e)));
    page.on('console', (msg) => {
        if (msg.type() === 'error' && !msg.text().startsWith('Failed to load resource')) errors.push(msg.text());
    });
    page.on('dialog', (d) => d.accept());
    await page.goto(`${BASE}/masuk`, { waitUntil: 'networkidle0' });
    await page.type('input[name="username"]', username);
    await page.type('input[name="password"]', PASSWORD);
    await page.click('button[type="submit"]');
    await page.waitForFunction(() => !location.pathname.startsWith('/masuk'), { timeout: 30000 }).catch(() => {});
    log(!page.url().includes('/masuk'), `${label}: signed in as ${username}`, page.url());
    return { context, page, errors };
}

const go = async (page, url) => {
    const response = await page.goto(`${BASE}${url}`, { waitUntil: 'networkidle0', timeout: 60000 });
    return response?.status() ?? 0;
};
const text = (page) => page.evaluate(() => document.body.innerText);
const has = async (page, wanted) => (await text(page)).includes(wanted);
const until = (page, fn, arg, timeout = 20000) => page.waitForFunction(fn, { timeout, polling: 100 }, arg).then(() => true).catch(() => false);
const untilText = (page, wanted, timeout = 20000) => until(page, (w) => document.body.innerText.includes(w), wanted, timeout);

async function clickText(page, wanted, selector = 'button, a, label') {
    const handle = await page.evaluateHandle(
        (sel, w) => [...document.querySelectorAll(sel)].find((el) => el.offsetParent !== null && (el.textContent.trim() === w || el.getAttribute('aria-label') === w)),
        selector,
        wanted,
    );
    const el = handle.asElement();
    if (!el) throw new Error(`not found: ${wanted}`);
    await el.click();
}
const dialogOpen = (page) => page.$eval('dialog', (d) => d.open).catch(() => false);
const noSideScroll = (page) => page.evaluate(() => document.documentElement.scrollWidth <= window.innerWidth + 1);
// Ctrl+A rather than a triple click: newer puppeteer sends the triple click as one press, which only moves the caret
async function selectAll(page, el) {
    await el.click();
    await page.keyboard.down('Control');
    await page.keyboard.press('KeyA');
    await page.keyboard.up('Control');
}
async function typeInto(page, selector, value) {
    const el = await page.$(selector);
    await selectAll(page, el);
    await page.keyboard.press('Backspace');
    await el.type(value);
}
const status = async (page, url) => page.evaluate(async (u) => {
    const r = await fetch(u, { credentials: 'same-origin' });
    return { code: r.status, type: r.headers.get('content-type') ?? '' };
}, url);

async function step(name, fn) {
    try {
        await fn();
    } catch (error) {
        log(false, name, String(error).slice(0, 300));
    }
}

// ---------- Superadmin, desktop, light ----------
const sa = await session('Superadmin 1280', 'super.klik');
const p = sa.page;

await step('Pengaturan shows Dokumen, Sistem, Proyek', async () => {
    await go(p, '/pengaturan');
    const body = await text(p);
    log(['Dokumen', 'Sistem', 'Proyek', 'Dokumen terbit', 'Pemagang', 'Template dokumen', 'Pengaturan dokumen'].every((w) => body.includes(w)), 'Pengaturan shows Dokumen, Sistem, Proyek');
    await clickText(p, 'Dokumen terbit', 'a span');
    await until(p, () => location.pathname === '/dokumen');
    log(await has(p, 'Belum ada dokumen yang terbit.'), 'Dokumen terbit opens with the empty state', p.url());
    const tabs = await p.$$eval('nav[aria-label="Bagian dokumen"] a', (els) => els.map((e) => e.textContent.trim()));
    log(tabs.length === 4, 'Superadmin sees four document tabs', tabs.join(', '));
});

await step('Pemagang: internship data dialog', async () => {
    await clickText(p, 'Pemagang', 'nav[aria-label="Bagian dokumen"] a');
    await untilText(p, 'Data magang dipakai');
    log(await has(p, 'Data magang belum diisi'), 'Pemagang lists the intern without data');
    await clickText(p, 'Data magang Magang Belum Lengkap');
    await until(p, () => document.querySelector('dialog')?.open === true);
    await p.keyboard.press('Escape');
    await wait(200);
    log(!(await dialogOpen(p)), 'Escape closes the internship dialog');
    await clickText(p, 'Data magang Magang Belum Lengkap');
    await until(p, () => document.querySelector('dialog')?.open === true);
    await p.click('dialog button[type="submit"]');
    await wait(300);
    log(await dialogOpen(p), 'Empty internship form does not submit (required fields)');
    const inputs = await p.$$('dialog input');
    await inputs[0].type('Politeknik Klik');
    await p.$eval('dialog input[type="date"]', (el) => el.focus());
    await p.keyboard.type('01092026');
    await p.click('dialog button[type="submit"]');
    await untilText(p, 'Data magang Magang Belum Lengkap disimpan.');
    log(await has(p, 'Politeknik Klik'), 'Internship saved and shown in the list');
});

await step('Pemagang: scores', async () => {
    await clickText(p, 'Nilai Magang Klik Dengan Nama Panjang Sekali');
    await until(p, () => document.querySelector('dialog')?.open === true);
    const inputs = await p.$$('dialog input[type="number"]');
    const values = ['90', '85', '88', '80', '84', '86'];
    for (let i = 0; i < inputs.length; i++) await inputs[i].type(values[i] ?? '80');
    log(await untilText(p, 'Sangat baik', 3000), 'Scores dialog shows the average and grade while typing');
    await p.click('dialog button[type="submit"]');
    await untilText(p, 'Nilai Magang Klik Dengan Nama Panjang Sekali disimpan.');
    log(await has(p, '85,5 · Sangat baik'), 'Scores saved; list shows 85,5 Sangat baik');
    await shot(p, 'interns-1280');
});

await step('Terbitkan: data check blocks an incomplete template', async () => {
    await go(p, '/dokumen/terbitkan');
    await clickText(p, 'Surat penerimaan magang', 'label span');
    await clickText(p, 'Magang Klik Dengan Nama Panjang Sekali', 'label span');
    log(await untilText(p, 'Belum lengkap'), 'Check reports the acceptance letter as incomplete');
    log(await has(p, 'Nama penanda tangan'), 'Missing list names the signer');
    const disabled = await p.$eval('form button[type="submit"]', (b) => b.disabled);
    log(disabled, 'Issue button stays off while data is missing');
});

await step('Terbitkan: certificate and completion letter', async () => {
    await clickText(p, 'Sertifikat magang', 'label span');
    log(await untilText(p, 'Siap'), 'Certificate check says Siap');
    log(await untilText(p, 'Nomor pertama: 001/SERT-MAG/OCL/'), 'First number shown before issuing');
    await p.click('form button[type="submit"]');
    await until(p, () => location.pathname === '/dokumen');
    log(await untilText(p, '1 dokumen terbit.'), 'Issued; list shows the status message', p.url());
    log(await has(p, 'Baru'), 'The new document is marked Baru');
    await shot(p, 'issued-1280');

    await go(p, '/dokumen/terbitkan');
    await clickText(p, 'Surat keterangan selesai magang', 'label span');
    await clickText(p, 'Magang Klik Dengan Nama Panjang Sekali', 'label span');
    await untilText(p, 'Siap');
    await p.click('form button[type="submit"]');
    await until(p, () => location.pathname === '/dokumen');
    log(await untilText(p, '001/SKM/OCL/'), 'Completion letter issued with its own series number');
});

let verifyUrl = '';
await step('PDF and check page', async () => {
    const links = await p.$$eval('a[href$="/pdf"]', (els) => els.map((e) => e.getAttribute('href')));
    const pdf = await status(p, links[0]);
    log(pdf.code === 200 && pdf.type.includes('application/pdf'), 'Buka PDF answers with a PDF', `${pdf.code} ${pdf.type}`);
    verifyUrl = await p.$eval('a[aria-label^="Buka halaman cek"]', (a) => a.href);
    const guest = await browser.createBrowserContext();
    const vp = await guest.newPage();
    await vp.setViewport({ width: 390, height: 844 });
    await vp.goto(verifyUrl, { waitUntil: 'networkidle0' });
    log(await has(vp, 'Dokumen ini asli dan masih berlaku.'), 'Check page (no sign-in) says the document is valid', verifyUrl);
    log(await noSideScroll(vp), 'Check page fits 390 px');
    await vp.screenshot({ path: path.join(OUT, 'documents-verify-390.png'), fullPage: true });
    await vp.goto(`${BASE}/v/TIDAKADA123`, { waitUntil: 'networkidle0' });
    log(await has(vp, 'Kode ini tidak ditemukan.'), 'Unknown code shows not found');
    await guest.close();
});

await step('Revoke', async () => {
    await clickText(p, `Cabut ${await p.$eval('td span.num', (s) => s.textContent.trim())}`);
    await until(p, () => document.querySelector('dialog')?.open === true);
    await p.click('dialog button[type="submit"]');
    await wait(300);
    log(await dialogOpen(p), 'Revoke needs a reason');
    await p.type('dialog textarea', 'Salah tanggal, diterbitkan ulang.');
    await p.click('dialog button[type="submit"]');
    log(await untilText(p, 'dicabut.'), 'Revoked with a status message');
    log(await has(p, 'Dicabut'), 'Row shows Dicabut');
    const guest = await browser.createBrowserContext();
    const vp = await guest.newPage();
    const revokedLink = await p.$$eval('tr', (rows) => rows.find((r) => r.innerText.includes('Dicabut'))?.querySelector('a[aria-label^="Buka halaman cek"]')?.href);
    await vp.goto(revokedLink, { waitUntil: 'networkidle0' });
    log(await has(vp, 'Dokumen ini sudah dicabut.'), 'Check page shows the revoked state');
    await guest.close();
});

await step('Filters', async () => {
    await p.select('form[role="search"] select:nth-of-type(2)', 'revoked').catch(async () => {
        const selects = await p.$$('form[role="search"] select');
        await selects[1].select('revoked');
    });
    await until(p, () => location.search.includes('status=revoked'));
    const rows = await p.$$eval('tbody tr', (r) => r.length);
    log(rows === 1, 'Status filter narrows to the revoked document', `${rows} rows`);
    await typeInto(p, 'input[type="search"]', 'tidak ada');
    log(await untilText(p, 'Tidak ada dokumen yang cocok.'), 'Search without results shows the filtered empty state');
    await clickText(p, 'Hapus saringan');
    await until(p, () => location.search === '');
    log((await p.$$eval('tbody tr', (r) => r.length)) === 2, 'Hapus saringan brings both documents back');
});

await step('Templates list and new template', async () => {
    await go(p, '/admin/dokumen/template');
    const body = await text(p);
    log(body.includes('Sertifikat magang') && body.includes('Lembar penilaian magang'), 'Template list shows the built-in templates');
    log(body.includes('Penanda tangan belum diisi'), 'Templates without signer are flagged');
    await clickText(p, 'Template baru');
    await until(p, () => document.querySelector('dialog')?.open === true);
    await p.type('dialog input', 'Surat keterangan kerja');
    await p.click('dialog button[type="submit"]');
    await until(p, () => /\/admin\/dokumen\/template\/\d+$/.test(location.pathname), null, 30000);
    log(await untilText(p, 'Pengaturan template'), 'New template opens in the editor', p.url());
});

await step('Editor: add, type, insert data, drag, undo, keys', async () => {
    const count = () => p.$$eval('[data-element]', (els) => els.length);
    await clickText(p, 'Teks', 'button');
    await until(p, () => document.querySelectorAll('[data-element]').length === 1);
    log(await has(p, 'Isi teks'), 'Adding Teks selects it and opens its panel');
    await typeInto(p, 'aside textarea', 'Yang bertanda tangan menerangkan bahwa ');
    await p.$eval('aside textarea', (t) => t.setSelectionRange(t.value.length, t.value.length));
    const insert = await p.$$eval('aside select', (els) => els.findIndex((s) => s.options[0]?.textContent === 'Pilih data untuk disisipkan'));
    const selects = await p.$$('aside select');
    await selects[insert].select('person.name');
    await wait(200);
    const content = await p.$eval('aside textarea', (t) => t.value);
    log(content.endsWith('{{person.name}}'), 'Sisipkan data adds {{person.name}} at the cursor', content);
    log(await until(p, () => document.querySelector('[role="application"]')?.innerText.includes('[Nama lengkap]'), null, 5000), 'Canvas shows the data name in brackets');

    const box = await (await p.$('[data-element]')).boundingBox();
    const xBefore = await p.$eval('aside input[type="number"]', (i) => Number(i.value));
    await p.mouse.move(box.x + box.width / 2, box.y + box.height / 2);
    await p.mouse.down();
    await p.mouse.move(box.x + box.width / 2 + 40, box.y + box.height / 2 + 30, { steps: 8 });
    await p.mouse.up();
    await wait(200);
    const xAfter = await p.$eval('aside input[type="number"]', (i) => Number(i.value));
    log(xAfter !== xBefore, 'Dragging moves the element', `${xBefore} -> ${xAfter}`);
    await clickText(p, 'Urungkan');
    await wait(200);
    const xUndo = await p.$eval('aside input[type="number"]', (i) => Number(i.value));
    log(xUndo === xBefore, 'Urungkan puts it back in one step', `${xUndo}`);

    await p.focus('[role="application"]');
    await p.keyboard.press('ArrowRight');
    await wait(150);
    const xKey = await p.$eval('aside input[type="number"]', (i) => Number(i.value));
    log(Math.abs(xKey - xBefore - 1) < 0.01, 'Arrow key moves 1 mm', `${xKey}`);
    await p.keyboard.down('Control');
    await p.keyboard.press('KeyD');
    await p.keyboard.up('Control');
    await wait(150);
    log((await count()) === 2, 'Ctrl+D duplicates');
    await p.keyboard.press('Delete');
    await wait(150);
    log((await count()) === 1, 'Delete removes the selected element');
    await p.keyboard.press('Escape');
    await wait(150);
    log(await has(p, 'Pengaturan template'), 'Escape returns to the template settings');

    for (const label of ['Kop surat', 'Tanda tangan', 'Kode QR', 'Baris data', 'Garis', 'Kotak']) await clickText(p, label, 'button');
    await wait(300);
    log((await count()) === 7, 'Kop surat, Tanda tangan, Kode QR, Baris data, Garis, Kotak added', `${await count()} elements`);
});

await step('Editor: template settings, validation, save, preview', async () => {
    await p.keyboard.press('Escape');
    await p.focus('[role="application"]');
    await p.keyboard.press('Escape');
    await untilText(p, 'Pengaturan template');
    const field = async (label) =>
        p.evaluateHandle((l) => [...document.querySelectorAll('aside label')].find((x) => x.textContent.trim() === l)?.control, label).then((h) => h.asElement());
    const format = await field('Format nomor');
    await selectAll(p, format);
    await p.keyboard.type('{n}/SALAH');
    await (await field('Nama')).type('Budi Uji');
    await (await field('Jabatan')).type('Direktur');
    log(await has(p, 'Belum disimpan'), 'Status says Belum disimpan after a change');
    await clickText(p, 'Simpan');
    log(await untilText(p, 'Format nomor harus memuat {n} dan {tahun}'), 'Bad number format is refused with the reason');
    const format2 = await field('Format nomor');
    await selectAll(p, format2);
    await p.keyboard.type('{n:3}/{seri}/{kode}/{romawi}/{tahun}');
    log(await untilText(p, 'Nomor berikutnya: 001/SKK/OCL/'), 'Next number preview follows the format');
    await clickText(p, 'Simpan');
    log(await untilText(p, 'Template disimpan.'), 'Saved');
    log(await untilText(p, 'Tersimpan'), 'Status says Tersimpan');
    const preview = await p.$eval('a[href*="/pratinjau"]', (a) => a.getAttribute('href'));
    const pdf = await status(p, preview);
    log(pdf.code === 200 && pdf.type.includes('application/pdf'), 'Pratinjau PDF answers with a PDF', `${pdf.code}`);
    log(sa.errors.length === 0, 'No console errors so far', sa.errors.join(' | ').slice(0, 300));
    await shot(p, 'editor-new-1280');
});

await step('Editor: built-in certificate with sample person', async () => {
    await go(p, '/admin/dokumen/template');
    await clickText(p, 'Ubah template Sertifikat magang');
    await untilText(p, 'Pengaturan template');
    await wait(800);
    const overflowing = await p.$$eval('[data-element].outline-dashed', (els) => els.length);
    log(overflowing === 0, 'No text box overflows on the certificate', `${overflowing}`);
    const sample = await p.$$('select');
    const idx = await p.$$eval('select', (els) => els.findIndex((s) => s.options[0]?.textContent === 'Nama data, tanpa orang'));
    const person = await p.$$eval('select', (els, i) => [...els[i].options].find((o) => o.textContent.includes('Magang Klik'))?.value, idx);
    await sample[idx].select(person);
    log(await until(p, () => document.querySelector('[role="application"]')?.innerText.includes('Magang Klik Dengan Nama Panjang Sekali'), null, 10000), 'Sample person fills the canvas');
    await shot(p, 'editor-certificate-1280');
});

await step('Pengaturan dokumen: recipient download', async () => {
    await go(p, '/admin/dokumen/pengaturan');
    log(await has(p, 'PT Uji Klik Animasi'), 'Letterhead sample shows the legal name');
    await clickText(p, 'Penerima boleh mengunduh dokumennya sendiri', 'label span');
    await clickText(p, 'Simpan pengaturan');
    log(await untilText(p, 'Pengaturan dokumen disimpan.'), 'Settings saved');
});

// ---------- Mobile and dark ----------
for (const [label, opts] of [
    ['Superadmin 390', { width: 390, height: 844 }],
    ['Superadmin 1280 dark', { width: 1280, height: 900, dark: true }],
]) {
    const s = await session(label, 'super.klik', opts);
    if (opts.dark) {
        // The theme follows the account preference (light by default), not the OS setting, so save Gelap first
        await s.page.evaluate(async () => {
            const token = decodeURIComponent(document.cookie.split('; ').find((c) => c.startsWith('XSRF-TOKEN='))?.split('=')[1] ?? '');
            await fetch('/preferensi', {
                method: 'PATCH',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/json', Accept: 'application/json', 'X-Requested-With': 'XMLHttpRequest', 'X-XSRF-TOKEN': token },
                body: JSON.stringify({ theme: 'dark' }),
            });
        });
        await go(s.page, '/dokumen');
        log(await s.page.evaluate(() => document.documentElement.dataset.theme === 'dark'), `${label}: account theme is dark`);
    }
    for (const url of ['/dokumen', '/dokumen/pemagang', '/dokumen/terbitkan', '/admin/dokumen/template', '/admin/dokumen/pengaturan', '/admin/dokumen/template/1']) {
        await step(`${label} ${url}`, async () => {
            const code = await go(s.page, url);
            log(code === 200 && (await noSideScroll(s.page)), `${label}: ${url} loads without sideways scroll`, `${code}`);
            if (opts.dark) {
                // From md up the shell scrolls inside; a taller document means something escaped it (empty band below)
                const tall = await s.page.evaluate(() => document.scrollingElement.scrollHeight - window.innerHeight);
                log(tall <= 1, `${label}: ${url} stays inside the shell`, `${tall}px extra`);
                await shot(s.page, `dark${url.replace(/\W+/g, '-')}`);
            }
        });
    }
    await shot(s.page, `editor-${label.replace(/\W+/g, '-')}`);
    await go(s.page, '/dokumen');
    await shot(s.page, `index-${label.replace(/\W+/g, '-')}`);
    log(s.errors.length === 0, `${label}: no console errors`, s.errors.join(' | ').slice(0, 300));
    await s.context.close();
}

// ---------- Other roles ----------
await step('Intern: Dokumen saya', async () => {
    const s = await session('Intern 390', 'magang.klik', { width: 390, height: 844 });
    await go(s.page, '/dokumen-saya');
    const body = await text(s.page);
    log(body.includes('Sertifikat magang') && body.includes('Surat keterangan selesai magang'), 'Dokumen saya lists both documents');
    log(body.includes('Dokumen ini sudah dicabut dan tidak bisa diunduh.'), 'The revoked one says it cannot be downloaded');
    const links = await s.page.$$eval('a[href$="/pdf"]', (els) => els.map((e) => e.getAttribute('href')));
    const pdf = await status(s.page, links[0]);
    log(links.length === 1 && pdf.code === 200, 'Intern can open the valid one only', `${links.length} link(s), ${pdf.code}`);
    log((await go(s.page, '/dokumen')) === 403, 'Intern gets 403 on Dokumen terbit');
    log(await noSideScroll(s.page), 'Dokumen saya fits 390 px');
    await s.context.close();
});

await step('Project Director', async () => {
    const s = await session('Project Director 1280', 'pd.klik');
    await go(s.page, '/dokumen');
    const tabs = await s.page.$$eval('nav[aria-label="Bagian dokumen"] a', (els) => els.map((e) => e.textContent.trim()));
    log(tabs.join(',') === 'Terbitan,Pemagang', 'Project Director sees Terbitan and Pemagang', tabs.join(', '));
    log((await go(s.page, '/admin/dokumen/template')) === 403, 'Project Director gets 403 on templates');
    log((await go(s.page, '/admin/dokumen/pengaturan')) === 403, 'Project Director gets 403 on document settings');
    await s.context.close();
});

await step('Employee', async () => {
    const s = await session('Employee 1280', 'karyawan.klik');
    log((await go(s.page, '/dokumen')) === 403, 'Employee gets 403 on Dokumen terbit');
    log((await go(s.page, '/dokumen-saya')) === 200 && (await has(s.page, 'Belum ada dokumen untukmu.')), 'Employee Dokumen saya shows the empty state');
    await s.context.close();
});

log(sa.errors.length === 0, 'Superadmin session: no console errors', sa.errors.join(' | ').slice(0, 400));
await browser.close();
const failed = results.filter((r) => !r.ok);
console.log(`\n${results.length - failed.length}/${results.length} passed`);
process.exit(failed.length ? 1 : 0);
