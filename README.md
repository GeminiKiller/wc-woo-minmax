# Min/Max Quantities for WooCommerce

Set minimum, maximum and "sell in multiples of" quantity rules per product, per variation and per category, plus store-wide order limits.

**Status: phases 1–5 of 8.** Rules are set in the admin and enforced on the product page, in the classic cart and checkout, and in the block cart and checkout.

## What shoppers see

- **Product page:** the quantity box starts at the minimum and only allows valid amounts (min, max, step). A line such as "Minimum 100 · Sold in multiples of 10" is shown above it. For variable products, both update when a variation is picked.
- **Product cards** (shop and category pages, `[products]`, and page-builder grids such as Elementor's Products widget that use WooCommerce's card template): the rule is shown under the price, and "Add to cart" adds the minimum quantity. Turn this off under WooCommerce → Settings → Min/Max → Display. For fully custom card templates (e.g. Elementor Pro Loop Grid), add the shortcode `[wcmmq_quantity_rule]` (optionally `id="123"`).
- **Adding to cart:** a quantity that breaks a rule is refused with a message, e.g. *The minimum quantity for "Relx 2.5ML Transparent" is 100. You have 1.* Quantities already in the cart are counted.
- **Classic cart:** changing a quantity to a value that breaks a rule is refused. Any remaining problem (e.g. a combined-variations minimum or an order total) is listed on the cart page, and the checkout page shows WooCommerce's "There are some issues with the items in your cart" until it is fixed.
- **Block cart and checkout:** the quantity selector uses the same limits. A new line added below the minimum is raised to the minimum, which is WooCommerce's standard block behaviour. Problems are shown as cart errors, and the order cannot be placed.
- **Combine variations:** the shopper can add, say, 4 Red and 6 Blue; the minimum and multiple are checked on the total at the cart.

## Requirements

- WordPress 6.5+
- WooCommerce 8.0+ (tested on 11.3.2 with WordPress 7.2)
- PHP 7.4+

## Where rules are set

| Level | Where | Fields |
|---|---|---|
| Variation | Product → Variations → each variation | Min, max, multiples of |
| Product | Product data → Inventory → Quantity rules | Min, max, multiples of, *Combine variations*, *Exclude from order rules* |
| Category | Products → Categories (add/edit form, plus a list column) | Min, max, multiples of |
| Store default | WooCommerce → Settings → Min/Max | Min, max, multiples of |
| Order | WooCommerce → Settings → Min/Max | Min/max items per order, min/max order total |

Empty fields mean no rule at that level.

## Which rule applies

Each field (min, max, multiples of) is decided on its own, from most to least specific:

**variation → product → category → store default**

The first level that sets a value wins. For example, a category can set "multiples of 6" while one product in it sets its own maximum, and both apply.

- **More than one category:** the strictest value wins (highest min, lowest max, largest multiple).
- **Combine variations** (on a variable product): rules on individual variations are ignored and the product-level rule applies to all variations together. Their quantities are counted together in the cart.
- **Empty fields:** they show the inherited value as a placeholder, e.g. "Inherited: 6".

## Fixing bad values on save

The fixes below happen on save, and the admin sees a notice explaining each change:

- If a "multiples of" value is set, the minimum is rounded up and the maximum rounded down to a multiple of it. Otherwise neither could ever be reached.
- A maximum lower than the minimum is removed.
- For order rules, a maximum below the minimum is removed.

## For developers

```php
$rule = \WCMMQ\Rules::for_product( $product_or_id ); // ->min, ->max, ->step (0 = none), ->source
\WCMMQ\Rules::order_rules();                          // min_items, max_items, min_total, max_total
\WCMMQ\Rules::combines_variations( $product );
\WCMMQ\Rules::is_excluded_from_order_rules( $product );
```

Filters:

| Filter | Use |
|---|---|
| `wcmmq_product_rule( Rule $rule, WC_Product $product )` | Change a resolved rule |
| `wcmmq_quantity_violations( string[] $messages, WC_Product $product, $qty, Rule $rule )` | Change or add cart messages |
| `wcmmq_product_notice_text( string $text, Rule $rule, WC_Product $product )` | Change or hide (`''`) the product page rule text |

Enforcement works through WooCommerce's own `woocommerce_quantity_input_min/max/step` filters, which also feed the Store API used by blocks. It also uses `woocommerce_add_to_cart_validation`, `woocommerce_update_cart_validation` and `woocommerce_check_cart_items`.

When fields come from different levels they are made consistent: with a step, the minimum is at least one step and both minimum and maximum are multiples of it, and a maximum below the minimum is raised to the minimum. A store default minimum also applies to products that only set a step or maximum. Give such products their own minimum if the default should not apply.

### Storage

| Where | Keys |
|---|---|
| Product and variation meta | `_wcmmq_min`, `_wcmmq_max`, `_wcmmq_step`, `_wcmmq_combine_variations`, `_wcmmq_exclude_order_rules` |
| Category term meta | `wcmmq_min`, `wcmmq_max`, `wcmmq_step` |
| Options | `wcmmq_default_{min,max,step}`, `wcmmq_order_{min,max}_{items,total}`, `wcmmq_show_loop_notice` |

`uninstall.php` removes all of these when the plugin is deleted.

### Compatibility declarations

| Feature | Declared |
|---|---|
| HPOS | Compatible |
| Cart/Checkout blocks | Compatible (rules enforced through the Store API) |
| Block product editor | **Not** compatible (the fields are added to the classic editor only) |

## Tests

- `tests/smoke-rules.php`: 16 checks covering precedence, multiple categories, variations, *Combine variations* and normalisation. Run it with `WP_LOAD=/path/to/wp-load.php php tests/smoke-rules.php`.
- `tests/e2e-admin.js`: 24 Playwright checks covering the product, variation, category, settings and plugins screens.
- `tests/e2e-shop.js`: 28 Playwright checks covering the product page, classic cart and checkout, combined variations, order total, and Store API (block cart/checkout).
- `tests/e2e-cards.js`: 13 checks covering rule text on product cards, the shortcode and the Display setting.
- `phpcs.xml.dist`: WordPress-Extra, WordPress-Docs and PHPCompatibilityWP (PHP 7.4+).

## Roadmap

| Phase | Scope |
|---|---|
| 3 ✅ | Product page quantity box (min/max/step attributes, variation switching) |
| 4 ✅ | Classic cart and checkout validation |
| 5 ✅ | Block cart/checkout via the Store API |
| 6 | Edge cases (stock, sold individually, admin-created orders) |
| 7 | REST API and CSV import/export |
| 8 | Release packaging |

## License

MIT. See [LICENSE](LICENSE).
