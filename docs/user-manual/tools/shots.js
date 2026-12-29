// Captures the user-manual screenshots into ../images from the running local site, signed in
// as the seeded admin (ADMIN_EMAIL / ADMIN_PASSWORD from the project's .env).
//
// Usage (from this folder):  node shots.js [onlyName]
//   onlyName  recapture only the shots whose name contains this text, e.g. 22-document.
//             Separate several with commas (27-,33-) so one sign-in covers them all.
//
// Environment:
//   MANUAL_BASE_URL  site to capture (default: APP_URL from .env)
//   CHROME_PATH      Chrome or Edge executable (default: the standard Windows Chrome path)
//   MANUAL_MASK      personal data to hide, as "find=>replace" pairs separated by "|", e.g.
//                    "Jane Q. Real=>Staff User|jane@real.com=>staff.user@example.com".
//                    A replaced name's two-letter avatar initials are replaced too.
const puppeteer = require('puppeteer-core');
const fs = require('fs');
const path = require('path');

const repoDir = path.resolve(__dirname, '../../..');
const outDir = path.resolve(__dirname, '../images');
const only = process.argv[2]?.split(',').filter(Boolean);
const env = fs.readFileSync(path.join(repoDir, '.env'), 'utf8');
const envVal = (k) => (env.match(new RegExp('^' + k + '=(.*)$', 'm')) || [])[1]?.replace(/^"|"$/g, '').trim();
const EMAIL = envVal('ADMIN_EMAIL') || 'inventory.system.admin@example.com';
const PASSWORD = envVal('ADMIN_PASSWORD') || 'password';
const BASE = (process.env.MANUAL_BASE_URL || envVal('APP_URL') || 'http://localhost').replace(/\/$/, '');
const CHROME = process.env.CHROME_PATH || 'C:/Program Files/Google/Chrome/Application/chrome.exe';

/** @type {Array<[string, string]>} Pairs of [text to hide, replacement]. */
const MASKS = (process.env.MANUAL_MASK || '')
    .split('|')
    .filter((pair) => pair.includes('=>'))
    .map((pair) => pair.split('=>').map((v) => v.trim()));

/** First and last initials of a name, as the app's avatars show them. */
function avatarInitials(name) {
    const words = name.split(/\s+/).filter((w) => /^[A-Za-z]/.test(w));
    return (words[0][0] + words[words.length - 1][0]).toUpperCase();
}
const INITIAL_SWAPS = MASKS.filter(([from]) => !from.includes('@')).map(([from, to]) => [avatarInitials(from), avatarInitials(to)]);

const sleep = (ms) => new Promise((r) => setTimeout(r, ms));

async function clickText(page, text, selector = 'button, a') {
    const ok = await page.evaluate((text, selector) => {
        const els = [...document.querySelectorAll(selector)].filter((e) => e.offsetParent !== null);
        const el = els.find((e) => e.textContent.trim() === text) || els.find((e) => e.textContent.trim().startsWith(text));
        if (!el) return false;
        el.scrollIntoView({ block: 'center' });
        el.click();
        return true;
    }, text, selector);
    if (!ok) throw new Error('No clickable element with text: ' + text);
    await sleep(1800);
}

/** Removes local dev overlays and hides the personal data listed in MANUAL_MASK. */
async function mask(page) {
    await page.evaluate((masks, initialSwaps) => {
        const escapeRegex = (v) => v.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
        const swaps = masks.map(([from, to]) => [new RegExp(escapeRegex(from), 'gi'), to]);
        // Remove local dev overlays (Debugbar, Blaze profiler, Herd badge).
        document.querySelectorAll('.phpdebugbar, [class*=phpdebugbar], #herd-ai-host, #blaze-debugbar').forEach((e) => e.remove());
        [...document.querySelectorAll('body *')].forEach((e) => {
            const cs = getComputedStyle(e);
            if ((cs.position === 'fixed') && /BLAZE ON|Edit with|Open Profiler/.test(e.textContent || '') && e.textContent.length < 600) e.remove();
        });
        for (const [x, y] of [[window.innerWidth - 120, window.innerHeight - 25], [window.innerWidth - 60, window.innerHeight - 25]]) {
            let el = document.elementFromPoint(x, y);
            while (el && el.parentElement && el.parentElement !== document.body) el = el.parentElement;
            const txt = (el?.textContent || '') + (el?.shadowRoot?.textContent || '');
            if (el && el !== document.body && /Herd/.test(txt) && txt.length < 2000) el.remove();
        }
        document.querySelectorAll('body *').forEach((e) => {
            if (e.children.length !== 0) return;
            for (const [from, to] of initialSwaps) {
                if (e.textContent.trim() === from) e.textContent = to;
            }
        });
        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);
        let n;
        while ((n = walker.nextNode())) {
            for (const [re, to] of swaps) n.nodeValue = n.nodeValue.replace(re, to);
        }
        document.querySelectorAll('input').forEach((i) => {
            for (const [re, to] of swaps) i.value = i.value.replace(re, to);
        });
    }, MASKS, INITIAL_SWAPS);
}

/** The local PMSS sample row holds only placeholder text; show readable demo values instead. */
async function relabelRegistrationRequest(page) {
    await page.evaluate(() => {
        const row = document.querySelector('tbody tr');
        if (!row || !/\btest\b/.test(row.textContent)) return;
        const values = [null, 'Network Switch, 24-port', '2026-07-0012', 'Maria Santos', 'Accounting Section, Room 2'];
        values.forEach((value, i) => {
            const cell = row.children[i];
            if (!value || !cell) return;
            const texts = [];
            const walker = document.createTreeWalker(cell, NodeFilter.SHOW_TEXT);
            let node;
            while ((node = walker.nextNode())) if (node.nodeValue.trim()) texts.push(node);
            if (texts[0]) texts[0].nodeValue = value;
            if (i === 1 && texts[1]) { texts[1].nodeValue = 'Cisco · CBS250-24T-4G · SN FOC100045'; }
            texts.slice(i === 1 ? 2 : 1).forEach((t) => { t.nodeValue = ''; });
        });
    });
}

const shots = [
    { name: '01-login', url: '/login', guest: true },
    { name: '02-portal', url: '/', guest: true },
    { name: '04-portal-track', url: '/', guest: true, act: async (p) => { await clickText(p, 'Track a request'); } },
    { name: '05-dashboard', url: '/dashboard' },
    { name: '06-categories', url: '/inventory/categories' },
    { name: '07-suppliers', url: '/inventory/suppliers' },
    { name: '08-items', url: '/inventory/items' },
    { name: '09-item-create', url: '/inventory/items', act: async (p) => { await p.evaluate(() => window.Flux.modal('create-item').show()); await sleep(1500); } },
    { name: '10-receiving', url: '/inventory/receiving' },
    { name: '11-receiving-create', url: '/inventory/receiving', act: async (p) => { await p.evaluate(() => window.Flux.modal('create-receiving').show()); await sleep(1500); } },
    { name: '12-stocks', url: '/inventory/stocks' },
    { name: '13-adjustments', url: '/inventory/adjustments' },
    { name: '14-adjustment-create', url: '/inventory/adjustments', act: async (p) => { await p.evaluate(() => window.Flux.modal('create-adjustment').show()); await sleep(1500); } },
    { name: '15-requisitions', url: '/requisitions' },
    { name: '17-approval-review', url: '/requisitions?status=pending', act: async (p) => { await clickText(p, 'Review'); await sleep(1000); } },
    { name: '19-issuance-release', url: '/requisitions?status=approved', act: async (p) => { await clickText(p, 'Release'); await sleep(1000); } },
    { name: '20-close-balance', url: '/requisitions?status=approved', act: async (p) => { await clickText(p, 'Release'); await sleep(1000); await clickText(p, 'Close remaining balance'); } },
    { name: '21-par', url: '/property-management/par' },
    { name: '22-document-editor', url: '/property-management/par', act: async (p) => { await clickText(p, 'Open'); await sleep(1000); } },
    { name: '23-tags', url: '/property-management/tags' },
    { name: '24-reports', url: '/monitoring/reports' },
    { name: '25-stock-monitoring', url: '/monitoring/stock-monitoring' },
    { name: '26-expiration', url: '/monitoring/expiration-monitoring' },
    { name: '27-transactions', url: '/monitoring/transaction-history' },
    { name: '28-reconciliation', url: '/monitoring/stock-reconciliation' },
    { name: '29-audit-logs', url: '/monitoring/audit-logs' },
    { name: '30-storage-locations', url: '/configurations/storage-locations' },
    { name: '31-property-settings', url: '/configurations/property-settings' },
    { name: '32-sticker-profiles', url: '/configurations/sticker-profiles' },
    { name: '33-users', url: '/users', confirm: true },
    { name: '34-profile', url: '/settings/profile' },
    { name: '35-ics', url: '/property-management/ics' },
    { name: '36-property-register', url: '/property-management/register' },
    { name: '37-registration-requests', url: '/property-management/registration-requests', act: relabelRegistrationRequest },
    { name: '38-security', url: '/settings/security', confirm: true },
    { name: '39-export-menu', url: '/monitoring/stock-monitoring', act: async (p) => { await clickText(p, 'Export', 'button'); } },
    { name: '40-item-name-hint', url: '/inventory/items', act: async (p) => {
        await p.evaluate(() => window.Flux.modal('create-item').show());
        await sleep(1500);
        await p.hover('dialog[open] [data-field-hint][aria-label="About Item Name"]');
        await sleep(800);
    } },
];

(async () => {
    fs.mkdirSync(outDir, { recursive: true });
    const browser = await puppeteer.launch({
        executablePath: CHROME,
        headless: true,
        args: ['--window-size=1440,900'],
    });
    const guestCtx = await browser.createBrowserContext();
    const authCtx = await browser.createBrowserContext();

    const authPage = await authCtx.newPage();
    await authPage.setViewport({ width: 1440, height: 900, deviceScaleFactor: 1.5 });
    await authPage.emulateMediaFeatures([{ name: 'prefers-color-scheme', value: 'light' }]);
    await authPage.goto(BASE + '/login', { waitUntil: 'networkidle2' });
    await authPage.type('input[name=email]', EMAIL);
    await authPage.type('input[name=password]', PASSWORD);
    await Promise.all([authPage.waitForNavigation({ waitUntil: 'networkidle2' }), authPage.click('[data-test=login-button]')]);
    console.log('logged in at', authPage.url());

    const guestPage = await guestCtx.newPage();
    for (const pg of [authPage, guestPage]) {
        await pg.emulateMediaFeatures([{ name: 'prefers-color-scheme', value: 'light' }]);
        await pg.evaluateOnNewDocument(() => {
            try { localStorage.setItem('portal-tour-done', '1'); localStorage.setItem('flux.appearance', 'light'); } catch {}
        });
    }
    await guestPage.setViewport({ width: 1440, height: 900, deviceScaleFactor: 1.5 });

    for (const s of shots) {
        if (only && !only.some((part) => s.name.includes(part))) continue;
        const page = s.guest ? guestPage : authPage;
        try {
            await page.goto(BASE + s.url, { waitUntil: 'networkidle2', timeout: 60000 });
            if (s.confirm && page.url().includes('confirm-password')) {
                await page.type('input[name=password]', PASSWORD);
                await Promise.all([page.waitForNavigation({ waitUntil: 'networkidle2' }), page.keyboard.press('Enter')]);
            }
            if (!s.guest && new URL(page.url()).pathname === '/login') throw new Error('Not signed in (wrong password, or too many sign-ins; wait a minute)');
            await sleep(1500);
            if (s.act) await s.act(page);
            await mask(page);
            // An open window locks scrolling and leaves an empty strip where the scrollbar was.
            await page.addStyleTag({ content: 'html, body { padding-right: 0 !important; scrollbar-gutter: auto !important; }' });
            await page.screenshot({ path: path.join(outDir, s.name + '.png'), fullPage: !!s.full });
            console.log('ok', s.name, page.url());
        } catch (e) {
            console.log('FAIL', s.name, e.message);
        }
    }
    await browser.close();
})();
