const { chromium } = require('playwright');
const { execSync } = require('child_process');
// Product-card test (Playwright). Needs the shop fixtures plus a [products] page and a shortcode page:
// IDS='{...}' PAGES='{"grid":ID,"short":ID}' WP=/path/to/wordpress node tests/e2e-cards.js
const B = 'http://localhost:8889', WP = process.env.WP;
const S = (process.env.SHOTS_DIR || require('path').join(__dirname, 'shots')) + '/';
require('fs').mkdirSync(S, { recursive: true });
const IDS = JSON.parse(process.env.IDS), P = JSON.parse(process.env.PAGES);
const r = []; const check = (l, ok, x = '') => r.push(`${ok ? 'PASS' : 'FAIL'} ${l}${ok ? '' : ' — ' + String(x).replace(/\s+/g, ' ').slice(0, 300)}`);
const opt = (n, v) => execSync(`php -r '$_SERVER["HTTP_HOST"]="localhost:8889"; require "${WP}/site/wp-load.php"; update_option("${n}", "${v}");'`);
const card = (page, name) => page.locator('li.product', { hasText: name });
(async () => {
  const b = await chromium.launch(); const page = await b.newPage({ viewport: { width: 1280, height: 1000 } });
  for (const [label, url] of [['shop page', `${B}/?post_type=product`], ['[products] grid', `${B}/?page_id=${P.grid}`]]) {
    await page.goto(url);
    const relx = await card(page, 'Relx').textContent();
    check(`${label}: Relx card shows "Minimum 100"`, /Minimum 100/.test(relx), relx);
    const pack = await card(page, 'Six Pack').textContent();
    check(`${label}: Six Pack card shows min/max/multiples`, /Minimum 6 · Maximum 18 · Sold in multiples of 6/.test(pack), pack);
    const mixed = await card(page, 'Mixed Pods').textContent();
    check(`${label}: combined variable shows rule`, /Minimum 10 \(all options combined\)/.test(mixed), mixed);
    const sep = await card(page, 'Separate Sizes').textContent();
    check(`${label}: per-variation product shows nothing`, !/Minimum|multiples/.test(sep), sep);
    const order = await card(page, 'Relx').evaluate(li => { const p = li.querySelector('.price'), n = li.querySelector('.wcmmq-loop-notice'); return !!(p && n && (p.compareDocumentPosition(n) & Node.DOCUMENT_POSITION_FOLLOWING)); });
    check(`${label}: notice sits after the price`, order);
  }
  await page.goto(`${B}/?post_type=product`);
  await page.screenshot({ path: S + 'cards.png' });
  await page.goto(`${B}/?page_id=${P.short}`);
  const t = await page.textContent('.entry-content');
  check('shortcode id=relx renders, variable-per-variation renders nothing', /X\s*Minimum 100\s*Y\s*Z/.test(t), t);
  opt('wcmmq_show_loop_notice', 'no');
  await page.goto(`${B}/?post_type=product`);
  check('setting off hides card notices', (await page.locator('.wcmmq-loop-notice').count()) === 0);
  await page.goto(`${B}/?p=${IDS.relx}`);
  check('setting off keeps product page notice', /Minimum 100/.test(await page.textContent('.wcmmq-notice')));
  opt('wcmmq_show_loop_notice', 'yes');
  console.log(r.join('\n')); await b.close();
})().catch(e => { console.log(r.join('\n')); console.error(e); process.exit(1); });
