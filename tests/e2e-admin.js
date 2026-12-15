// Admin screen test (Playwright). Needs a WordPress site at http://localhost:8889 with admin/password,
// WooCommerce + this plugin active, and fresh fixtures: IDS='{"simple":ID,"variable":ID}' node tests/e2e-admin.js
// Screenshots go to SHOTS_DIR (default: ./shots/).
const { chromium } = require('playwright');
const B = 'http://localhost:8889';
const S = (process.env.SHOTS_DIR || require('path').join(__dirname, 'shots')) + '/';
require('fs').mkdirSync(S, { recursive: true });
const results = [];
const IDS = JSON.parse(process.env.IDS);
const check = (label, ok, extra = '') => { results.push(`${ok ? 'PASS' : 'FAIL'} ${label}${ok ? '' : ' — ' + extra}`); };

(async () => {
  const browser = await chromium.launch();
  const page = await browser.newPage({ viewport: { width: 1400, height: 1000 } });
  const errors = [];
  page.on('pageerror', e => errors.push(e.message));

  await page.goto(B + '/wp-login.php');
  await page.fill('#user_login', 'admin');
  await page.fill('#user_pass', 'password');
  await page.click('#wp-submit');
  await page.waitForLoadState('networkidle');

  // 1. Simple product: Inventory fields, normalisation on save.
  await page.goto(B + `/wp-admin/post.php?post=${IDS.simple}&action=edit`);
  await page.click('.inventory_options a');
  const visible = await page.isVisible('#wcmmq_min');
  check('simple: min field visible in Inventory tab', visible);
  check('simple: placeholder says No limit', (await page.getAttribute('#wcmmq_min', 'placeholder')) === 'No limit');
  check('simple: combine-variations hidden for simple product', !(await page.isVisible('#wcmmq_combine_variations')));
  await page.fill('#wcmmq_min', '5');
  await page.fill('#wcmmq_max', '20');
  await page.fill('#wcmmq_step', '6');
  await page.check('#wcmmq_exclude_order_rules');
  await page.click('#publish');
  await page.waitForLoadState('networkidle');
  await page.click('.inventory_options a');
  check('simple: min normalised to 6', (await page.inputValue('#wcmmq_min')) === '6', await page.inputValue('#wcmmq_min'));
  check('simple: max normalised to 18', (await page.inputValue('#wcmmq_max')) === '18', await page.inputValue('#wcmmq_max'));
  check('simple: step saved 6', (await page.inputValue('#wcmmq_step')) === '6');
  check('simple: exclude checkbox saved', await page.isChecked('#wcmmq_exclude_order_rules'));
  const notice = await page.textContent('#woocommerce_errors').catch(() => '');
  check('simple: adjustment notice shown', /changed to 6/.test(notice || '') && /changed to 18/.test(notice || ''), notice);
  await page.screenshot({ path: S + '1-simple-inventory.png', fullPage: false });

  // Clearing fields removes rules.
  await page.fill('#wcmmq_max', '');
  await page.click('#publish');
  await page.waitForLoadState('networkidle');
  await page.click('.inventory_options a');
  check('simple: clearing max removes it', (await page.inputValue('#wcmmq_max')) === '');

  // 2. Category.
  await page.goto(B + '/wp-admin/edit-tags.php?taxonomy=product_cat&post_type=product');
  check('category: add form has min field', await page.isVisible('#wcmmq_min'));
  await page.fill('#tag-name', 'Bulk');
  await page.fill('#wcmmq_min', '3');
  await page.fill('#wcmmq_max', '30');
  await page.fill('#wcmmq_step', '3');
  await page.click('#submit');
  await page.waitForSelector('#the-list tr:has-text("Bulk")');
  await page.reload();
  const row = await page.textContent('#the-list tr:has-text("Bulk")');
  check('category: list column shows rules', /Min 3/.test(row) && /Max 30/.test(row) && /Multiples of 3/.test(row), row.replace(/\s+/g, ' '));
  await page.screenshot({ path: S + '2-category-list.png' });
  await page.click('#the-list tr:has-text("Bulk") a.row-title');
  await page.waitForLoadState('networkidle');
  check('category: edit form shows saved min', (await page.inputValue('#wcmmq_min')) === '3');
  await page.fill('#wcmmq_max', '2');
  await page.click('input[type=submit].button-primary');
  await page.waitForLoadState('networkidle');
  const catNotice = await page.textContent('.notice-warning').catch(() => '');
  check('category: invalid max removed with notice', /Maximum 2 .*removed/.test(catNotice || '') && (await page.inputValue('#wcmmq_max')) === '', catNotice);
  await page.screenshot({ path: S + '3-category-edit.png', fullPage: true });

  // 3. Variable product + variations.
  await page.goto(B + `/wp-admin/post.php?post=${IDS.variable}&action=edit`);
  await page.click('.inventory_options a');
  check('variable: combine-variations visible', await page.isVisible('#wcmmq_combine_variations'));
  await page.fill('#wcmmq_min', '4');
  await page.click('#publish');
  await page.waitForLoadState('networkidle');
  await page.click('.variations_options a');
  await page.waitForSelector('.woocommerce_variation');
  await page.click('.woocommerce_variation:first-child h3');
  await page.waitForSelector('#wcmmq_variation_max_0', { state: 'visible' });
  check('variation: placeholder shows inherited parent min', (await page.getAttribute('#wcmmq_variation_min_0', 'placeholder')) === 'Inherited: 4', await page.getAttribute('#wcmmq_variation_min_0', 'placeholder'));
  await page.fill('#wcmmq_variation_max_0', '12');
  await page.click('button.save-variation-changes');
  await page.waitForSelector('.woocommerce_variation');
  await page.waitForTimeout(1500);
  await page.click('.woocommerce_variation:first-child h3');
  await page.waitForSelector('#wcmmq_variation_max_0', { state: 'visible' });
  check('variation: max saved', (await page.inputValue('#wcmmq_variation_max_0')) === '12', await page.inputValue('#wcmmq_variation_max_0'));
  await page.screenshot({ path: S + '4-variation.png', fullPage: false });
  // Bad variation input → notice
  await page.fill('#wcmmq_variation_min_0', '20');
  await page.click('button.save-variation-changes');
  await page.waitForTimeout(2500);
  const varNotice = await page.textContent('#variable_product_options').catch(() => '');
  check('variation: max<min notice', /variation #\d+.*maximum was removed/i.test(varNotice.replace(/\s+/g, ' ')), '');

  // Combine on → variation fields replaced by note.
  await page.click('.inventory_options a');
  await page.check('#wcmmq_combine_variations');
  await page.click('#publish');
  await page.waitForLoadState('networkidle');
  await page.click('.variations_options a');
  await page.waitForSelector('.woocommerce_variation');
  await page.click('.woocommerce_variation:first-child h3');
  await page.waitForTimeout(500);
  check('variation: note shown when combined', await page.isVisible('.wcmmq-variation-note'));

  // 4. Settings tab.
  await page.goto(B + '/wp-admin/admin.php?page=wc-settings&tab=wcmmq');
  check('settings: tab present', await page.isVisible('#wcmmq_default_min'));
  await page.fill('#wcmmq_default_min', '2');
  await page.fill('#wcmmq_order_min_items', '10');
  await page.fill('#wcmmq_order_max_items', '5');
  await page.fill('#wcmmq_order_min_total', '25.50');
  await page.click('button[name=save]');
  await page.waitForLoadState('networkidle');
  const sNotice = await page.textContent('#wpbody-content');
  check('settings: max items < min items error', /maximum items is lower/.test(sNotice || ''), sNotice);
  check('settings: max items cleared', (await page.inputValue('#wcmmq_order_max_items')) === '');
  check('settings: min total kept', (await page.inputValue('#wcmmq_order_min_total')) === '25.5', await page.inputValue('#wcmmq_order_min_total'));
  await page.screenshot({ path: S + '5-settings.png', fullPage: true });

  // 5. Plugins screen settings link.
  await page.goto(B + '/wp-admin/plugins.php');
  check('plugins: Settings link', await page.isVisible('tr[data-plugin="wc-minmax-qty/wc-minmax-qty.php"] a:has-text("Settings")'));

  check('no JS page errors', errors.length === 0, errors.join(' | '));
  console.log(results.join('\n'));
  await browser.close();
})().catch(e => { console.log(results.join('\n')); console.error(e); process.exit(1); });
