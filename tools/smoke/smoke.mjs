// Smoke test: opens every backend page of the KLXM addons (and optionally every page of the sitemap) and reports what
// is obviously broken – HTTP status, error pages, console errors, failed requests, CSP violations, text escaped twice.
// No data is changed: only GET requests, no forms are submitted.
//
//   node smoke.mjs                       backend of the local instance
//   node smoke.mjs --frontend            plus all pages of the sitemap
//   node smoke.mjs --url=https://… --addons=fluid,routes
//
//   node smoke.mjs --frontend --host=www.example.org   also follow links to this domain
//
// Login: SMOKE_USER + SMOKE_PASSWORD, or SMOKE_LOGIN_FILE (text file with lines „Benutzer: …“ / „Passwort: …“).
// Exit code 1 when something was found.

import { readFileSync } from 'node:fs';
import { chromium } from 'playwright';

const args = Object.fromEntries(process.argv.slice(2).map((a) => {
  const [k, ...v] = a.replace(/^--/, '').split('=');
  return [k, v.length ? v.join('=') : true];
}));
const base = String(args.url || process.env.SMOKE_URL || 'http://localhost:8086').replace(/\/$/, '');
const addons = String(args.addons || 'fluid,fluid_plus,fluid_demo,routes,tiptap,videojs,nav,video_editor,image_editor,quickbar,meta_extras,glossary,consent_kit').split(',');
const maxPages = Number(args.max || 200);

function credentials() {
  if (process.env.SMOKE_USER && process.env.SMOKE_PASSWORD) return [process.env.SMOKE_USER, process.env.SMOKE_PASSWORD];
  const file = process.env.SMOKE_LOGIN_FILE;
  if (!file) throw new Error('Login missing: set SMOKE_USER and SMOKE_PASSWORD, or SMOKE_LOGIN_FILE');
  const text = readFileSync(file, 'utf8');
  const get = (k) => (text.match(new RegExp('^' + k + '\\s*:\\s*(.+)$', 'mi')) || [])[1]?.trim();
  const user = get('Benutzer') || get('User'); const pass = get('Passwort') || get('Password');
  if (!user || !pass) throw new Error('Login file without „Benutzer:“/„Passwort:“ lines');
  return [user, pass];
}

// links to the site's own domain of a local instance (yrewrite domain like redaxo6.localhost) → the tested address
const baseHost = new URL(base).hostname;
const sameSite = (u) => {
  try {
    const x = new URL(u);
    return x.hostname === baseHost || /\.(localhost|test)$/.test(x.hostname) || (args.host && x.hostname === args.host) ? base + x.pathname + x.search : u;
  } catch { return u; }
};
const ours = (page) => addons.some((a) => page === a || page.startsWith(a + '/'));
const findings = [];
let checked = 0;

const browser = await chromium.launch();
const context = await browser.newContext();
const page = await context.newPage();
let current = { errors: [], failed: [] };
page.on('console', (m) => { if (m.type() === 'error') current.errors.push(m.text().slice(0, 200)); });
page.on('pageerror', (e) => current.errors.push('JS: ' + String(e.message).slice(0, 200)));
page.on('response', (r) => { if (r.status() >= 400 && r.url().startsWith(base)) current.failed.push(r.status() + ' ' + r.url().replace(base, '')); });
// CSP violations reach the page as events – collected there and read after loading
await context.addInitScript(() => {
  window.__csp = [];
  document.addEventListener('securitypolicyviolation', (e) => window.__csp.push(e.violatedDirective + ' ' + (e.blockedURI || 'inline')));
});

async function check(url, label) {
  current = { errors: [], failed: [] };
  let status = 'ERR';
  try {
    const r = await page.goto(url, { waitUntil: 'networkidle', timeout: 30000 });
    status = r ? r.status() : 'ERR';
  } catch (e) {
    current.errors.push(String(e.message).split('\n')[0]);
  }
  const info = await page.evaluate(() => {
    const text = document.body ? document.body.innerText : '';
    return {
      fatal: /Whoops|Fatal error|Uncaught |Stack trace/.test(text.slice(0, 5000)) || !!document.querySelector('.Whoops'),
      escaped: [...new Set(text.match(/&(amp|lt|gt|quot|#0?39);/g) || [])],
      csp: window.__csp || [],
    };
  }).catch(() => ({ fatal: false, escaped: [], csp: [] }));
  ++checked;
  const problems = [];
  if (status !== 200) problems.push('status ' + status);
  if (info.fatal) problems.push('error page');
  if (info.escaped.length) problems.push('escaped twice: ' + info.escaped.join(' '));
  for (const c of info.csp) problems.push('CSP: ' + c);
  for (const f of current.failed) problems.push('request ' + f);
  for (const e of current.errors) if (!/Failed to load resource/.test(e)) problems.push('console: ' + e);
  if (problems.length) findings.push([label, [...new Set(problems)]]);
}

// login
const [user, pass] = credentials();
await page.goto(base + '/redaxo/index.php', { waitUntil: 'networkidle' });
await page.fill('input[name="rex_user_login"]', user);
await page.fill('input[name="rex_user_psw"]', pass);
await Promise.all([page.waitForURL((u) => u.searchParams.has('page'), { timeout: 30000 }).catch(() => {}), page.press('input[name="rex_user_psw"]', 'Enter')]);
await page.waitForLoadState('networkidle');
if (await page.locator('input[name="rex_user_psw"]').count()) throw new Error('Login failed');

// backend: pages of our addons from the navigation, then their subpages
const pagesOf = () => page.$$eval('a[href*="page="]', (as) => [...new Set(as.map((a) => new URL(a.href).searchParams.get('page')).filter(Boolean))]);
const queue = (await pagesOf()).filter(ours);
const seen = new Set();
while (queue.length && seen.size < maxPages) {
  const p = queue.shift();
  if (seen.has(p)) continue;
  seen.add(p);
  await check(base + '/redaxo/index.php?page=' + encodeURIComponent(p), 'backend ' + p);
  for (const s of await pagesOf()) if (ours(s) && !seen.has(s)) queue.push(s);
}

// website: every address of the sitemap (logged in, so edit mode and toolbar are tested too)
if (args.frontend) {
  const xml = await (await fetch(base + '/sitemap.xml')).text();
  const urls = [...xml.matchAll(/<loc>([^<]+)<\/loc>/g)].map((m) => m[1].replace(/^https?:\/\/[^/]+/, base)).slice(0, maxPages);
  if (urls.length) {
    for (const u of urls) await check(u, 'website ' + u.replace(base, ''));
  } else {
    // empty sitemap (e.g. local instance without domain): follow the internal links from the start page
    const todo = [base + '/']; const done = new Set();
    while (todo.length && done.size < maxPages) {
      const u = todo.shift();
      if (done.has(u)) continue;
      done.add(u);
      await check(u, 'website ' + u.replace(base, ''));
      const links = await page.$$eval('a[href]', (as) => as.map((a) => a.href)).catch(() => []);
      for (const l of links) {
        const clean = sameSite(l.split('#')[0]);
        if (clean.startsWith(base + '/') && !clean.includes('/redaxo/') && !clean.includes('?') && !/\.(jpe?g|png|webp|avif|gif|svg|pdf|zip|mp4|webm|mp3|m4a|ogg|oga|wav|mov|m3u8|vtt|txt|xml|json)$/i.test(clean) && !done.has(clean)) todo.push(clean);
      }
    }
  }
}

await browser.close();
console.log(`Smoke test ${base}: ${checked} pages, ${findings.length} with findings`);
for (const [label, problems] of findings) {
  console.log('\n' + label);
  for (const p of problems) console.log('  - ' + p);
}
process.exit(findings.length ? 1 : 0);
