// Storefront enforcement test (Playwright). Needs the test site at http://localhost:8889 with the
// shop fixtures loaded; pass their ids as IDS='{"relx":..,"pack":..,"mixed":..,"mixedVars":{..},"sep":..}'.
// Set WP to the WordPress folder (used to change options between steps).
const { chromium } = require('playwright');
const { execSync } = require('child_process');
const B = 'http://localhost:8889';
const S = (process.env.SHOTS_DIR || require('path').join(__dirname, 'shots')) + '/';
require('fs').mkdirSync(S, { recursive: true });
const WP = process.env.WP;
const IDS = JSON.parse(process.env.IDS);
const results = [];
const check = (label, ok, extra = '') => results.push(`${ok ? 'PASS' : 'FAIL'} ${label}${ok ? '' : ' — ' + String(extra).replace(/\s+/g, ' ').slice(0, 300)}`);
const opt = (name, val) => execSync(`php -r '$_SERVER["HTTP_HOST"]="localhost:8889"; require "${WP}/site/wp-load.php"; update_option("${name}", "${val}");'`);
const errorsText = async (page) => (await page.locator('.woocommerce-error, .wc-block-components-notice-banner.is-error').allTextContents()).join(' | ');

(async () => {
  const browser = await chromium.launch();
  const fresh = async () => { const ctx = await browser.newContext({ viewport: { width: 1280, height: 900 } }); const page = await ctx.newPage(); page.on('pageerror', e => results.push('JSERR ' + e.message)); return { ctx, page }; };

  // A–D: user's case — store default minimum 100.
  {
    const { ctx, page } = await fresh();
    await page.goto(`${B}/?p=${IDS.relx}`);
    const qty = page.locator('form.cart input.qty');
    check('relx page: qty input min=100', (await qty.getAttribute('min')) === '100', await qty.getAttribute('min'));
    check('relx page: qty starts at 100', (await qty.inputValue()) === '100', await qty.inputValue());
    check('relx page: notice "Minimum 100"', /Minimum 100/.test(await page.textContent('.wcmmq-notice')));
    await page.screenshot({ path: S + 'shop-1-product.png' });

    // Shopper forces 1 (bypassing the browser check, like typing 1 did before).
    await qty.evaluate(el => { el.removeAttribute('min'); el.value = '1'; });
    await page.click('form.cart button[type=submit]');
    await page.waitForLoadState('networkidle');
    const err = await errorsText(page);
    check('relx: adding 1 is refused with message', /minimum quantity for "Relx 2.5ML Transparent" is 100/.test(err), err);
    check('relx: nothing added ("added to your cart" absent)', !/added to your cart/.test(await page.textContent('body')));
    await page.screenshot({ path: S + 'shop-2-refused.png' });

    await page.goto(`${B}/?p=${IDS.relx}`);
    await page.click('form.cart button[type=submit]');
    await page.waitForLoadState('networkidle');
    check('relx: adding 100 works', /added to your cart/.test(await page.textContent('body')));

    await page.goto(`${B}/?page_id=${execSync(`php -r '$_SERVER["HTTP_HOST"]="localhost:8889"; require "${WP}/site/wp-load.php"; echo wc_get_page_id("cart");'`)}`);
    const cartQty = page.locator('input.qty').first();
    await cartQty.evaluate(el => { el.removeAttribute('min'); el.removeAttribute('step'); });
    await cartQty.fill('50');
    await page.click('button[name=update_cart]');
    await page.waitForLoadState('networkidle');
    await page.waitForTimeout(1500);
    const cErr = await errorsText(page);
    check('cart: lowering to 50 refused', /minimum quantity .* is 100\. You have 50/.test(cErr), cErr);
    check('cart: quantity stays 100', (await page.locator('input.qty').first().inputValue()) === '100', await page.locator('input.qty').first().inputValue());

    await page.goto(`${B}/?page_id=${execSync(`php -r '$_SERVER["HTTP_HOST"]="localhost:8889"; require "${WP}/site/wp-load.php"; echo wc_get_page_id("checkout");'`)}`);
    check('checkout: form shown when cart is valid', await page.isVisible('form.checkout'));

    // Order rule: minimum order total RM500 (cart is RM300).
    opt('wcmmq_order_min_total', '500');
    await page.reload();
    check('checkout: min order total blocks checkout', /There are some issues with the items in your cart/.test(await page.textContent('main')) && !(await page.isVisible('form.checkout')));
    await page.click('a.wc-backward');
    await page.waitForLoadState('networkidle');
    const oErr = await errorsText(page);
    check('cart: explains min order total', /minimum order amount is RM500\.00\. Your cart comes to RM300\.00/.test(oErr), oErr);
    await page.screenshot({ path: S + 'shop-3-order-total.png' });
    opt('wcmmq_order_min_total', '');
    await ctx.close();
  }

  // E: multiples of 6, max 18.
  {
    const { ctx, page } = await fresh();
    await page.goto(`${B}/?p=${IDS.pack}`);
    const qty = page.locator('form.cart input.qty');
    check('pack page: step 6, min 6, max 18', (await qty.getAttribute('step')) === '6' && (await qty.getAttribute('min')) === '6' && (await qty.getAttribute('max')) === '18');
    await qty.evaluate(el => { el.removeAttribute('step'); el.value = '7'; });
    await page.click('form.cart button[type=submit]');
    await page.waitForLoadState('networkidle');
    check('pack: adding 7 refused (multiples of 6)', /sold in multiples of 6/.test(await errorsText(page)), await errorsText(page));
    await page.goto(`${B}/?p=${IDS.pack}`);
    await page.locator('form.cart input.qty').evaluate(el => { el.removeAttribute('max'); el.value = '24'; });
    await page.click('form.cart button[type=submit]');
    await page.waitForLoadState('networkidle');
    check('pack: adding 24 refused (max 18)', /maximum quantity .* is 18/.test(await errorsText(page)), await errorsText(page));
    await page.goto(`${B}/?p=${IDS.pack}`);
    await page.locator('form.cart input.qty').fill('12');
    await page.click('form.cart button[type=submit]');
    await page.waitForLoadState('networkidle');
    await page.goto(`${B}/?p=${IDS.pack}`);
    await page.locator('form.cart input.qty').fill('12');
    await page.click('form.cart button[type=submit]');
    await page.waitForLoadState('networkidle');
    check('pack: 12 in cart + 12 more refused (would be 24)', /maximum quantity .* is 18\. You have 24/.test(await errorsText(page)), await errorsText(page));
    await ctx.close();
  }

  // F: combined variations, min 10 in total.
  {
    const { ctx, page } = await fresh();
    await page.goto(`${B}/?p=${IDS.mixed}`);
    check('mixed page: notice says combined', /Minimum 10 \(all options combined\)/.test(await page.textContent('.wcmmq-notice')), await page.textContent('.wcmmq-notice'));
    await page.selectOption('select[name=attribute_colour]', 'Red');
    await page.waitForTimeout(500);
    await page.locator('form.cart input.qty').fill('4');
    await page.click('form.cart button.single_add_to_cart_button');
    await page.waitForLoadState('networkidle');
    check('mixed: 4 Red can be added (total checked in cart)', /added to your cart/.test(await page.textContent('body')), await errorsText(page));
    const checkoutId = execSync(`php -r '$_SERVER["HTTP_HOST"]="localhost:8889"; require "${WP}/site/wp-load.php"; echo wc_get_page_id("checkout");'`);
    await page.goto(`${B}/?page_id=${checkoutId}`);
    check('mixed: checkout blocked at 4 total', /There are some issues/.test(await page.textContent('main')) && !(await page.isVisible('form.checkout')));
    await page.click('a.wc-backward');
    await page.waitForLoadState('networkidle');
    const e1 = await errorsText(page);
    check('mixed: cart explains combined minimum', /minimum quantity for "Mixed Pods" is 10\. You have 4/.test(e1), e1);
    await page.screenshot({ path: S + 'shop-5-combined-cart.png' });
    await page.goto(`${B}/?p=${IDS.mixed}`);
    await page.selectOption('select[name=attribute_colour]', 'Blue');
    await page.waitForTimeout(500);
    await page.locator('form.cart input.qty').fill('6');
    await page.click('form.cart button.single_add_to_cart_button');
    await page.waitForLoadState('networkidle');
    await page.goto(`${B}/?page_id=${checkoutId}`);
    check('mixed: 4 Red + 6 Blue = 10 → checkout allowed', await page.isVisible('form.checkout'), await errorsText(page));
    await ctx.close();
  }

  // G: separate variation rules on the product page.
  {
    const { ctx, page } = await fresh();
    await page.goto(`${B}/?p=${IDS.sep}`);
    await page.selectOption('select[name=attribute_size]', 'S');
    await page.waitForTimeout(500);
    const q = page.locator('form.cart input.qty');
    check('variation S: step 5, value 5, notice', (await q.getAttribute('step')) === '5' && (await q.inputValue()) === '5' && /multiples of 5/.test(await page.textContent('.wcmmq-notice')), `${await q.getAttribute('step')} ${await q.inputValue()} ${await page.textContent('.wcmmq-notice')}`);
    await page.selectOption('select[name=attribute_size]', 'L');
    await page.waitForTimeout(500);
    check('variation L: step 4, value 8 (5 rounded up to multiple of 4)', (await q.getAttribute('step')) === '4' && (await q.inputValue()) === '8', `${await q.getAttribute('step')} ${await q.inputValue()}`);
    await page.screenshot({ path: S + 'shop-4-variation.png' });
    await ctx.close();
  }

  // H: Store API (what the block cart and checkout use).
  {
    const { ctx, page } = await fresh();
    const api = ctx.request;
    let r = await api.get(`${B}/?rest_route=/wc/store/v1/cart`);
    const nonce = r.headers()['nonce'];
    const post = (route, data) => api.post(`${B}/?rest_route=/wc/store/v1/${route}`, { headers: { Nonce: nonce }, data });
    r = await post('cart/add-item', { id: IDS.relx, quantity: 1 });
    let body = await r.json();
    const item = (body.items || [])[0] || {};
    check('store api: add 1 → line raised to minimum 100', item.quantity === 100, JSON.stringify(body).slice(0, 300));
    check('store api: line limits min 100', item.quantity_limits && item.quantity_limits.minimum === 100, JSON.stringify(item.quantity_limits));
    r = await post('cart/update-item', { key: item.key, quantity: 50 });
    body = await r.json();
    check('store api: update to 50 refused', r.status() === 400 && /minimum quantity/i.test(body.message || ''), `${r.status()} ${body.message}`);

    r = await post('cart/add-item', { id: IDS.mixedVars.Red, quantity: 4, variation: [{ attribute: 'Colour', value: 'Red' }] });
    body = await r.json();
    check('store api: combined 4 Red added', r.status() === 201, `${r.status()} ${body.message}`);
    const cartErrs = JSON.stringify(body.errors || []);
    check('store api: cart reports combined minimum error', /Mixed Pods.*is 10/.test(cartErrs), cartErrs);
    r = await post('checkout', { billing_address: { first_name: 'A', last_name: 'B', address_1: '1 St', city: 'KL', postcode: '50000', country: 'MY', state: 'SGR', email: 'test@example.com', phone: '1' }, shipping_address: { first_name: 'A', last_name: 'B', address_1: '1 St', city: 'KL', postcode: '50000', country: 'MY', state: 'SGR' }, payment_method: 'cod' });
    body = await r.json();
    check('store api: checkout refused while combined min unmet', r.status() >= 400 && /Mixed Pods.*is 10/.test(JSON.stringify(body)), `${r.status()} ${JSON.stringify(body).slice(0, 300)}`);
    await ctx.close();
  }

  console.log(results.join('\n'));
  await browser.close();
})().catch(e => { console.log(results.join('\n')); console.error(e); process.exit(1); });
