// Crawl interne du site fullpowerexhaust.com pour détecter les liens cassés (404).
// Vérifie les pages HTML internes + les ressources internes liées (href/src).
// Ignore les bindings Vue (:href / :src) qui ne sont pas de vrais attributs au repos.
import { writeFileSync } from 'node:fs';

const BASE = 'https://fullpowerexhaust.com';
const ALLOWED_HOSTS = new Set(['fullpowerexhaust.com', 'www.fullpowerexhaust.com']);

// Liens à ne pas tester (actions qui modifient l'état) ou facettes dynamiques
const SKIP = [
  /\/logout/i,
  /token=/i,
  /action=/i,
  /add-to-cart/i,
  /delete/i,
  /remove/i,
  /[?&]add=/i,
  /controller=cart/i,
  /controller=order/i,
  /[?&]q=/i,
  /\/module\/ps_shoppingcart\/ajax/i,
  /\/module\/ps_emailalerts\/ajax/i,
];

const MAX_PAGES = 3000;
const CONCURRENCY = 8;

const seen = new Map(); // url -> { status, source }
const queue = [];
const enqueued = new Set();
const sourceOf = new Map(); // url -> first page that linked it
const broken = [];
const skipped = [];

function normalize(href, fromUrl) {
  if (!href) return null;
  href = href.trim();
  if (!href || href.startsWith('#') || href.startsWith('mailto:') || href.startsWith('tel:') || href.startsWith('javascript:') || href.startsWith('data:')) return null;
  let u;
  try { u = new URL(href, fromUrl); } catch { return null; }
  if (u.protocol !== 'http:' && u.protocol !== 'https:') return null;
  if (!ALLOWED_HOSTS.has(u.hostname)) return null;
  u.hash = '';
  const s = u.toString();
  if (SKIP.some((r) => r.test(s))) { skipped.push({ url: s, from: fromUrl }); return null; }
  return s;
}

function extractLinks(html, fromUrl) {
  const out = new Set();
  // negative lookbehind pour ignorer :href et :src (bindings Vue)
  const re = /(?<!:)(?:href|src)\s*=\s*["']([^"']+)["']/gi;
  let m;
  while ((m = re.exec(html)) !== null) {
    const n = normalize(m[1], fromUrl);
    if (n) out.add(n);
  }
  return [...out];
}

async function check(url) {
  try {
    const res = await fetch(url, {
      method: 'GET',
      redirect: 'follow',
      headers: { 'User-Agent': 'FullPowerExhaust-LinkAudit/1.0' },
    });
    const ct = res.headers.get('content-type') || '';
    let body = '';
    if (ct.includes('text/html')) {
      body = await res.text();
    } else {
      try { await res.arrayBuffer(); } catch {}
    }
    return { status: res.status, finalUrl: res.url, html: body, ct };
  } catch (e) {
    return { status: 0, error: String(e), html: '', ct: '' };
  }
}

async function run() {
  enqueued.add(BASE + '/');
  sourceOf.set(BASE + '/', '(root)');
  queue.push({ url: BASE + '/', depth: 0 });

  let processed = 0;
  while (queue.length && processed < MAX_PAGES) {
    const batch = queue.splice(0, CONCURRENCY);
    await Promise.all(batch.map(async ({ url, depth }) => {
      if (seen.has(url)) return;
      const r = await check(url);
      seen.set(url, { status: r.status, ct: r.ct });
      processed++;
      if (r.status < 200 || r.status >= 400) {
        broken.push({ url, status: r.status, error: r.error || '', source: sourceOf.get(url) || '' });
      }
      if (depth < 6 && r.html) {
        const links = extractLinks(r.html, r.finalUrl || url);
        for (const l of links) {
          if (!enqueued.has(l)) {
            enqueued.add(l);
            sourceOf.set(l, url);
            queue.push({ url: l, depth: depth + 1 });
          }
        }
      }
    }));
    if (processed % 200 === 0) console.error(`processed=${processed} queued=${queue.length}`);
  }

  const report = {
    totalChecked: seen.size,
    processed,
    brokenCount: broken.length,
    broken,
    skippedCount: skipped.length,
  };
  writeFileSync('/tmp/link_audit_report.json', JSON.stringify(report, null, 2));

  console.log('TOTAL CHECKED:', seen.size);
  console.log('BROKEN:', broken.length);
  for (const b of broken) console.log(b.status, b.url, 'SOURCE:', b.source, b.error || '');
  console.log('SKIPPED (state/dynamic):', skipped.length);
}

run().catch((e) => { console.error(e); process.exit(1); });
