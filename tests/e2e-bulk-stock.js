// Products list (column, Quick Edit, Bulk Edit), stock below minimum on the storefront,
// and the block-cart "refuse" option. Needs the shop fixtures; admin/password login.
// IDS='{...}' WP=/path/to/wordpress node tests/e2e-bulk-stock.js
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const B = 'http://localhost:8889', WP = process.env.WP, IDS = JSON.parse(process.env.IDS);
const S = (process.env.SHOTS_DIR || require('path').join(__dirname, 'shots')) + '/';
require('fs').mkdirSync(S, { recursive: true });
const r = []; const check = (l, ok, x = '') => r.push(`${ok ? 'PASS' : 'FAIL'} ${l}${ok ? '' : ' — ' + String(x).replace(/\s+/g, ' ').slice(0, 300)}`);
const php = (code) => execSync(`php -r '$_SERVER["HTTP_HOST"]="localhost:8889"; require "${WP}/site/wp-load.php"; ${code}'`).toString();
const meta = (id) => JSON.parse(php(`$p = wc_get_product(${id}); echo json_encode(array($p->get_meta("_wcmmq_min"), $p->get_meta("_wcmmq_max"), $p->get_meta("_wcmmq_step")));`));

(async () => {
  const b = await chromium.launch();
  const ctx = await b.newContext({ viewport: { width: 1400, height: 1000 } });
  const page = await ctx.newPage();
  page.on('pageerror', e => r.push('JSERR ' + e.message));
  await page.goto(B + '/wp-login.php');
  await page.fill('#user_login', 'admin'); await page.fill('#user_pass', 'password'); await page.click('#wp-submit');
  await page.waitForLoadState('networkidle');

  // Column.
  await page.goto(B + '/wp-admin/edit.php?post_type=product');
  const row = id => page.locator(`#post-${id}`);
  check('list: Relx column shows store default Min 100', /Min 100/.test(await row(IDS.relx).locator('td.column-wcmmq_rules').textContent()));
  check('list: Six Pack own values in bold', (await row(IDS.pack).locator('td.column-wcmmq_rules strong').count()) === 3, await row(IDS.pack).locator('td.column-wcmmq_rules').innerHTML());
  check('list: per-variation product labelled', /Per variation/.test(await row(IDS.sep).locator('td.column-wcmmq_rules').textContent()));
  check('list: combined product labelled', /Variations combined/.test(await row(IDS.mixed).locator('td.column-wcmmq_rules').textContent()));

  // Quick Edit: prefilled, then change.
  await row(IDS.pack).hover();
  await row(IDS.pack).locator('button.editinline').click();
  const qe = page.locator(`#edit-${IDS.pack}`);
  await qe.waitFor();
  check('quick edit: prefilled with own values', [await qe.locator('input.wcmmq_min').inputValue(), await qe.locator('input.wcmmq_max').inputValue(), await qe.locator('input.wcmmq_step').inputValue()].join() === '6,18,6');
  await page.screenshot({ path: S + 'quick-edit.png' });
  await qe.locator('input.wcmmq_min').fill('12');
  await qe.locator('input.wcmmq_max').fill('');
  await qe.locator('button.save').click();
  await page.waitForSelector(`#edit-${IDS.pack}`, { state: 'detached' });
  await page.waitForTimeout(500);
  check('quick edit: saved (min 12, max cleared, step 6)', JSON.stringify(meta(IDS.pack)) === JSON.stringify(['12', '', '6']), JSON.stringify(meta(IDS.pack)));
  check('quick edit: row column refreshed', /Min 12/.test(await row(IDS.pack).locator('td.column-wcmmq_rules').textContent()));

  // Bulk Edit Relx + Six Pack: set max 300 only; then clear Six Pack min with 0.
  await page.goto(B + '/wp-admin/edit.php?post_type=product');
  await page.check(`#cb-select-${IDS.relx}`); await page.check(`#cb-select-${IDS.pack}`);
  await page.selectOption('#bulk-action-selector-top', 'edit'); await page.click('#doaction');
  const be = page.locator('#bulk-edit');
  await be.waitFor();
  await be.locator('input.wcmmq_max').fill('300');
  await be.locator('#bulk_edit').click();
  await page.waitForLoadState('networkidle');
  check('bulk edit: max set on both, other fields unchanged', JSON.stringify([meta(IDS.relx), meta(IDS.pack)]) === JSON.stringify([['', '300', ''], ['12', '300', '6']]), JSON.stringify([meta(IDS.relx), meta(IDS.pack)]));
  await page.check(`#cb-select-${IDS.pack}`);
  await page.selectOption('#bulk-action-selector-top', 'edit'); await page.click('#doaction');
  await be.waitFor();
  await be.locator('input.wcmmq_min').fill('0');
  await be.locator('#bulk_edit').click();
  await page.waitForLoadState('networkidle');
  check('bulk edit: 0 clears own min', JSON.stringify(meta(IDS.pack)) === JSON.stringify(['', '300', '6']), JSON.stringify(meta(IDS.pack)));
  await page.goto(B + '/wp-admin/edit.php?post_type=product');
  await page.screenshot({ path: S + 'product-list.png' });

  // Stock below minimum on the storefront (Relx: store default min 100, stock 40).
  php(`$p = wc_get_product(${IDS.relx}); $p->set_manage_stock(true); $p->set_stock_quantity(40); $p->save(); update_option("wcmmq_low_stock_mode","unavailable");`);
  const shop = await (await b.newContext()).newPage();
  await shop.goto(`${B}/?p=${IDS.relx}`);
  check('stock short: explained on product page', /Only 40 left, not enough for the minimum order of 100/.test(await shop.textContent('body')));
  check('stock short: no add to cart button', (await shop.locator('form.cart button[type=submit]').count()) === 0);
  await shop.goto(`${B}/?post_type=product`);
  check('stock short: explained on product card', /Only 40 left, not enough/.test(await shop.locator(`li.post-${IDS.relx}`).textContent()));
  await shop.goto(`${B}/?p=${IDS.relx}`);
  await shop.screenshot({ path: S + 'stock-short.png' });
  php('update_option("wcmmq_low_stock_mode","allow_remaining");');
  await shop.goto(`${B}/?p=${IDS.relx}`);
  const q = shop.locator('form.cart input.qty');
  check('stock short (allow remaining): box fixed at 40', (await q.inputValue()) === '40' && (await q.getAttribute('min')) === '40' && (await q.getAttribute('max')) === '40', `${await q.inputValue()} ${await q.getAttribute('min')} ${await q.getAttribute('max')}`);
  await shop.click('form.cart button[type=submit]');
  await shop.waitForLoadState('networkidle');
  check('stock short (allow remaining): buying 40 works', /added to your cart/.test(await shop.textContent('body')));
  php(`$p = wc_get_product(${IDS.relx}); $p->set_manage_stock(false); $p->save(); update_option("wcmmq_low_stock_mode","unavailable");`);

  // Block cart refuse option.
  php('update_option("wcmmq_store_api_below_min","refuse");');
  const api = (await b.newContext()).request;
  let res = await api.get(`${B}/?rest_route=/wc/store/v1/cart`);
  const nonce = res.headers()['nonce'];
  res = await api.post(`${B}/?rest_route=/wc/store/v1/cart/add-item`, { headers: { Nonce: nonce }, data: { id: IDS.relx, quantity: 1 } });
  const body = await res.json();
  check('block refuse: adding 1 is refused', res.status() === 400 && /minimum quantity/.test(body.message || ''), `${res.status()} ${body.message}`);
  res = await api.post(`${B}/?rest_route=/wc/store/v1/cart/add-item`, { headers: { Nonce: nonce }, data: { id: IDS.relx } });
  check('block refuse: add without quantity uses minimum', res.status() === 201 && (await res.json()).items[0].quantity === 100, res.status());
  php('update_option("wcmmq_store_api_below_min","raise");');

  console.log(r.join('\n')); await b.close();
})().catch(e => { console.log(r.join('\n')); console.error(e); process.exit(1); });
