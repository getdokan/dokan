# Business-rule questions (Dokan Lite regression set)

## Purpose

The business-rule ADRs in `docs/adr/` (0020 to 0112, together with the earlier ADRs they build on) are meant to be the team's source of truth for how Dokan Lite handles money, orders, refunds, withdraws, Vendors, products, coupons, shipping and reports. This file is the regression test for that claim. An agent that reads **only** `CONTEXT.md`, `docs/adr/` and `docs/adr/reference/`, and never opens the PHP source, must be able to answer every question below correctly.

Every question here can be answered from Dokan Lite and WooCommerce alone. Questions whose answer depends on add-on code are kept in the add-on's own repository.

Question IDs are stable; gaps are questions retired or moved to an add-on's own repository, and are not reused.

Each entry records:

- **Question**: asked verbatim, the way a teammate or merchant would ask it.
- **Settings assumed**: the option values the expected answer relies on. Where the answer branches on a setting, every branch is part of the expected answer.
- **Expected answer**: the answer obtained by following the code path. A run passes when the agent's answer states the same rule, the same setting keys and defaults, and (for money questions) the same numbers.
- **Code citations**: where the expected answer was verified, as `lite:path::symbol()` or `wc:path::symbol()` (file plus method or function; no line numbers, because they drift).
- **Answering ADR**: the ADR or ADRs that should let an agent answer without reading code.
- **Last eval verdict**: the result of the most recent run.

## How to re-run

1. Start a fresh agent session with read access limited to `CONTEXT.md`, `docs/adr/` and `docs/adr/reference/` of this repository. Do not give it the source tree.
2. Ask each question exactly as written, adding the "Settings assumed" line as context.
3. Compare the reply with the expected answer. Mark **pass** when the rule, setting keys, defaults and figures all match; **partial** when the rule is right but a branch, default or figure is missing or wrong; **fail** otherwise.
4. For every partial or fail, fix the answering ADR (or add a new one) rather than this file, then ask the question again.
5. After a Dokan or WooCommerce upgrade, re-check the code citations of each expected answer against the new source before re-running, and update the answer, the ADR and the verdict together.
6. Record the date and outcome in "Last eval verdict".

---

## Commission

### 01-commission-Q1

**Question:** What commission types can an admin choose in Dokan, and how is the admin's commission actually calculated for each one?

**Settings assumed:** `dokan_selling[commission_type]` in {`fixed` (default), `category_based`}; the legacy types `combine`, `percentage` and `flat` exist only on data saved before 3.14.0.

**Expected answer:**

The answer depends on the global setting `dokan_selling[commission_type]`. The same type field also exists at Vendor level (user meta `dokan_admin_percentage_type`) and at product level (post meta `_per_product_admin_commission_type`).

The types offered in the UI are `fixed` and `category_based` (`lite:includes/functions.php::dokan_commission_types()`, filterable through `dokan_commission_types`). The default is `fixed`. The settings field defaults to `fixed` (`lite:includes/Admin/Settings.php::get_settings_fields()`, field `commission_type`), and any save that leaves `commission_type` empty is forced to `fixed` (`lite:includes/Admin/Settings.php::set_commission_type_if_not_set()`). The percentage field (`admin_percentage`) and the fixed fee field (`additional_fee`) both show a UI default of `10` (`lite:includes/Admin/Settings.php::get_settings_fields()`, fields `admin_percentage` and `additional_fee`). The legacy types `combine`, `percentage` and `flat` from before 3.14.0 still exist in old data (`lite:includes/Commission.php::get_legacy_commission_types()`). The 3.14.0 upgrade rewrote global `flat` and `percentage` as `fixed`, with the other component set to 0 (`lite:includes/Upgrade/Upgrades/V_3_14_0.php::update_global_commission_type()`).

Every type is computed by one function, `Calculator::calculate_raw_admin_commission` (`lite:includes/Commission/Calculator.php::calculate_raw_admin_commission()`). The formula is: admin commission = (line total + admin-funded discount) × percentage / 100 + flat × quantity + combine_flat − admin-funded discount. How the flat part is applied depends on the type:

- `fixed` (and `category_based`, `flat`, `percentage`): the commission is a percentage plus a flat fee charged per unit. `Setting::get_flat_value()` returns the flat fee, which is multiplied by the line quantity, and `get_combine_flat()` returns 0 (`lite:includes/Commission/Model/Setting.php::get_flat_value()`, `::get_combine_flat()`, `::is_combined()`).
- `combine` (legacy): the commission is a percentage plus a flat fee charged once per line item, not per unit. `get_flat_value()` returns 0 and `get_combine_flat()` returns the flat fee (`lite:includes/Commission/Model/Setting.php::get_flat_value()`, `::get_combine_flat()`, `::is_combined()`).
- `category_based`: uses the same formula as `fixed`, but the percentage and flat values are taken from the category table instead of the plain fields (see 01-commission-Q4).

The result is rounded and capped at the line total, and the Vendor receives the remainder (`lite:includes/Commission/Calculator.php::calculate()`). The `Formula\Fixed`, `Flat`, `Combine` and `CategoryBased` classes are no longer used for the money calculation; only their `SOURCE` constants are still referenced.

**Code citations:** `lite:includes/functions.php::dokan_commission_types()` · `lite:includes/Admin/Settings.php::set_commission_type_if_not_set()` · `lite:includes/Admin/Settings.php::get_settings_fields()` (fields `commission_type`, `admin_percentage`, `additional_fee`) · `lite:includes/Commission.php::get_legacy_commission_types()` · `lite:includes/Upgrade/Upgrades/V_3_14_0.php::update_global_commission_type()` · `lite:includes/Commission/Calculator.php::calculate_raw_admin_commission()` · `lite:includes/Commission/Model/Setting.php::get_flat_value()` · `lite:includes/Commission/Calculator.php::calculate()`

**Answering ADR:** [ADR-0026](../0026-fixed-commission-is-a-percentage-of-the-line-total-plus-a-flat-fee-charged-per-unit.md), [ADR-0029](../0029-the-commission-formula-is-taken-from-the-product-then-the-vendor-then-the-global-setting-then-zero.md)

**Last eval verdict:** pass (2026-10-22)

### 01-commission-Q4

**Question:** We use category-based commission. Which category's rate applies to a product, and what happens if that category has no rate set?

**Settings assumed:** `dokan_selling[commission_type]` = `category_based` (or the Vendor's `dokan_admin_percentage_type` = `category_based`).

**Expected answer:**

This only applies when the level that wins the chain has type `category_based`. The global level uses `dokan_selling[commission_type]` = `category_based`; the Vendor level uses `dokan_admin_percentage_type` = `category_based`. In every other case the plain percentage and flat fields are used.

**Which category is used.** The product's first chosen category is used (`reset($chosen_cat)`, `lite:includes/Commission/Strategies/Product.php::get_category_from_product()`; `lite:includes/Commission/ProductCommission.php::calculate()`). In single-category mode only one category is kept. In multi-category mode, whichever category is first in the saved list wins (`lite:includes/ProductCategory/Helper.php::get_saved_products_category()`). Rates are never combined, and the highest rate across several categories is never picked.

**Global lookup** (`lite:includes/Commission/Settings/GlobalSetting.php::get()`):

- If `dokan_selling[commission_category_based_values]['items'][category_id]` exists, its percentage and flat are used.
- Otherwise the `['all']` row ("All Categories") is used.
- If that is also empty, the percentage and flat stay blank, the global level does not count as set, and the chain falls to the default of 0% and 0 flat (`lite:includes/Commission/Strategies/DefaultStrategy.php::set_settings()`). The admin then earns nothing.

**Vendor lookup.** The same items-then-`all` rule is applied to the Vendor's `admin_category_commission` meta (`lite:includes/Commission/Settings/Vendor.php::get()`). If neither row exists, the Vendor level does not count as set and the global level is tried next (`lite:includes/Commission/Model/Setting.php::is_applicable()`).

**How the values are applied.** The category's percentage and flat behave exactly like the `fixed` type: the percentage applies to the line total, and the flat fee is charged per unit (`lite:includes/Commission/Model/Setting.php::get_flat_value()`, `::get_combine_flat()`; `lite:includes/Commission/Calculator.php::calculate_raw_admin_commission()`).

The settings switch `dokan_selling[reset_sub_category_when_edit_all_category]` defaults to `on`. While it is on, editing a parent category's rate in the admin UI also rewrites the rates of its subcategories (`lite:includes/Admin/Settings.php::get_settings_fields()`, field `reset_sub_category_when_edit_all_category`). At calculation time there is no parent-category inheritance: a subcategory without its own row falls back to `all`, not to its parent.

**Code citations:** `lite:includes/Commission/Strategies/Product.php::get_category_from_product()` · `lite:includes/ProductCategory/Helper.php::get_saved_products_category()` · `lite:includes/Commission/Settings/GlobalSetting.php::get()` · `lite:includes/Commission/Settings/Vendor.php::get()` · `lite:includes/Commission/Model/Setting.php::is_applicable()` · `lite:includes/Commission/Strategies/DefaultStrategy.php::set_settings()` · `lite:includes/Commission/Calculator.php::calculate_raw_admin_commission()` · `lite:includes/Admin/Settings.php::get_settings_fields()` (field `reset_sub_category_when_edit_all_category`)

**Answering ADR:** [ADR-0023](../0023-category-based-commission-uses-the-products-chosen-category-and-falls-back-to-the-all-categories-rate.md), [ADR-0020](../0020-a-commission-of-zero-is-a-deliberate-setting-and-only-an-empty-field-falls-through-to-the-next-level.md)

**Last eval verdict:** pass (2026-10-22)

### 01-commission-Q5

**Question:** Is the fixed commission fee charged once per order, once per product line, or per unit? And how is the commission rounded? For example, can the admin ever take more than the product price?

**Settings assumed:** `dokan_selling[commission_type]` = `fixed`, `admin_percentage` = 10, `additional_fee` = 5 (or 0 in the rounding example); WooCommerce price decimals = 2.

**Expected answer:**

Commission is calculated separately for each order line item, and the results are summed per order. `OrderCommission::calculate` loops over `$order->get_items()`, runs `OrderLineItemCommission` for each line, and adds up the admin and Vendor amounts (`lite:includes/Commission/OrderCommission.php::calculate()`). Shipping, tax and fees are not part of commission; they are handled by the fee-recipient rules. On Dokan's own admin-earning order types, such as advertisement and subscription orders, the whole line amount goes to the admin (the admin-order-type branch in `lite:includes/Commission/OrderCommission.php::calculate()`; `lite:includes/Analytics/Reports/OrderType.php::get_admin_earning_order_types()`, `::is_admin_order_type()`).

**Flat fee.** For type `fixed` (and for `category_based`, legacy `flat` and legacy `percentage`), the flat fee is charged per unit: flat × line quantity (`lite:includes/Commission/Calculator.php::calculate_raw_admin_commission()`; `lite:includes/Commission/Model/Setting.php::get_flat_value()`). For the legacy `combine` type, the flat fee is charged once per line item, regardless of quantity (`lite:includes/Commission/Model/Setting.php::get_combine_flat()`, `::is_combined()`; `lite:includes/Commission/Calculator.php::calculate_raw_admin_commission()`). No type charges a flat fee once per order.

**Rounding and cap.** Only the admin's share is rounded, to the WooCommerce price decimals setting (`wc_get_price_decimals`). It is then capped at the line total, and the Vendor receives the exact remainder: `admin = min(round(raw, decimals), line_total)` and `vendor = line_total - admin` (`lite:includes/Commission/Calculator.php::calculate()`). The code comments explain why: rounding both shares would leave a fraction of a cent credited to neither party. The admin can therefore never take more than the line total, though the amount can go negative when an admin-funded coupon applies.

**Worked examples.** Settings: global `commission_type` = `fixed`, `admin_percentage` = 10, `additional_fee` = 5, and 2 price decimals.

- 2 units at $50, so the line total is $100. The admin gets 100 × 10% + 5 × 2 = $20.00. The Vendor gets $80.00. With the legacy `combine` type and the same values, the admin would get 10 + 5 = $15.00, and the Vendor $85.00.
- 1 unit at $3.00. The raw commission is 0.30 + 5 = 5.30. It is capped to $3.00, so the Vendor gets $0.00.
- Same settings but `additional_fee` = 0, with 1 unit at $33.33. The raw commission is 3.333, which rounds to $3.33. The Vendor gets $30.00.

The global admin percentage only accepts 0 to 100 when saved for the `fixed` or `flat` type; an out-of-range value is reverted to the stored value (`lite:includes/Admin/Settings.php::validate_fixed_price_values()`). A product's percentage is handled differently: an out-of-range value is saved as empty, not reverted (`lite:includes/Product/Hooks.php::save_per_product_commission_options()`). If the product's flat fee is also empty, the product level does not count as set and the chain falls through to the next level. If a flat fee is set, the product level still applies, with no percentage and only the flat fee (`lite:includes/Commission/Model/Setting.php::is_applicable()`).

**Code citations:** `lite:includes/Commission/OrderCommission.php::calculate()` · `lite:includes/Commission/Calculator.php::calculate()` · `lite:includes/Commission/Calculator.php::calculate_raw_admin_commission()` · `lite:includes/Commission/Model/Setting.php::get_flat_value()` · `lite:includes/Commission/Model/Setting.php::get_combine_flat()` · `lite:includes/Analytics/Reports/OrderType.php::get_admin_earning_order_types()` · `lite:includes/Admin/Settings.php::validate_fixed_price_values()` · `lite:includes/Product/Hooks.php::save_per_product_commission_options()` · `lite:includes/Commission/Model/Setting.php::is_applicable()`

**Answering ADR:** [ADR-0026](../0026-fixed-commission-is-a-percentage-of-the-line-total-plus-a-flat-fee-charged-per-unit.md), [ADR-0024](../0024-commission-is-rounded-and-capped-on-the-admin-share-and-the-vendor-takes-the-exact-remainder.md), [ADR-0030](../0030-the-commission-on-a-vendor-order-is-the-sum-of-its-line-item-commissions.md)

**Last eval verdict:** pass (2026-10-22). Expected answer corrected on 2026-11-19: an out-of-range product percentage is saved as empty rather than reverted, and the product level still applies when its flat fee is set. Re-run recommended.

### 01-commission-Q6

**Question:** If the admin changes the commission rate today, does that change what vendors earn on orders that were placed last week (for example, when an old order is edited or a coupon is removed)?

**Settings assumed:** Any commission settings; the behaviour does not depend on setting values.

**Expected answer:**

No. An existing line item keeps the commission terms it was first calculated with. See Lite ADR 0013.

The first source in the chain is the order item itself (`lite:includes/Commission/Strategies/OrderItem.php` (class docblock), `::set_next()`). The first time a line item is calculated, the source that wins (product, Vendor, global or default) is written onto the item as `_dokan_commission_source`, `_dokan_commission_rate`, `_dokan_commission_type`, `_dokan_additional_fee` and `_dokan_commission_meta`. This is done by `AbstractStrategy::save_settings_to_order_item` (`lite:includes/Commission/Strategies/AbstractStrategy.php::save_settings_to_order_item()`; `lite:includes/Commission/OrderLineItemCommission.php::calculate()`) through `Settings\OrderItem::save` (`lite:includes/Commission/Settings/OrderItem.php::save()`). From then on, the item's own stored rate or fee is non-empty, so the chain stops there (`lite:includes/Commission/Settings/OrderItem.php::get()`; `lite:includes/Commission/Model/Setting.php::is_applicable()`). The original source label is also kept (`lite:includes/Commission/Strategies/OrderItem.php::get_source()`).

When an existing order is edited and saved (for example a coupon is added or removed, or a line item is added or deleted), `Order\VendorBalanceUpdateHandler` recalculates it on `woocommerce_update_order`: it rewrites the Vendor's earning row in the vendor balance ledger and the `dokan_orders` net amount (`lite:includes/Order/VendorBalanceUpdateHandler.php::register_hooks()`, `::handle_order_edit()`, `::update_balance()`, `::update_dokan_order_table()`; see ADR 0042). The existing lines are recalculated with their frozen terms but the new line totals, so a removed coupon changes the base amount, not the rate. A line item added to the order after the rate change has no stored terms yet. It picks up whatever the chain resolves at that moment, meaning the current product, Vendor or global rate, and those terms are then frozen on it. The same applies when an add-on changes a Vendor's commission settings: only line items calculated afterwards use the new rate.

Orders processed before Dokan 3.14 that stored a flat `_dokan_admin_fee` on the order keep returning that saved value (`lite:includes/Commission.php::get_earning_by_order()`).

There is a hook to change frozen terms: `dokan_order_line_item_commission_settings_before_save` (`lite:includes/Commission/Settings/OrderItem.php::save()`). Short of using it, or deleting the item meta, there is no UI path to re-price old line items.

**Code citations:** `lite:includes/Commission/Strategies/OrderItem.php` (class docblock) · `lite:includes/Commission/Strategies/AbstractStrategy.php::save_settings_to_order_item()` · `lite:includes/Commission/OrderLineItemCommission.php::calculate()` · `lite:includes/Commission/Settings/OrderItem.php::get()` · `lite:includes/Commission/Settings/OrderItem.php::save()` · `lite:includes/Commission/Model/Setting.php::is_applicable()` · `lite:includes/Order/VendorBalanceUpdateHandler.php::register_hooks()` · `lite:includes/Order/VendorBalanceUpdateHandler.php::handle_order_edit()` · `lite:includes/Order/VendorBalanceUpdateHandler.php::update_dokan_order_table()` · `lite:includes/Commission.php::get_earning_by_order()`

**Answering ADR:** [ADR-0013](../0013-commission-terms-are-frozen-onto-the-order-at-first-calculation.md), [ADR-0042](../0042-editing-a-vendor-order-recalculates-its-earning-in-the-vendor-balance-ledger.md)

**Last eval verdict:** pass (2026-10-22). Expected answer corrected at finalisation: the order-edit recalculation runs through `VendorBalanceUpdateHandler`, because `Commission\RecalculateCommissions` returns from its constructor before registering any hook (`lite:includes/Commission/RecalculateCommissions.php::__construct()`). Re-run recommended.

---

## Fees, shipping and tax attribution

### 02-fees-shipping-tax-Q1

**Question:** When a customer pays a shipping charge, does that money go to the vendor or to the marketplace admin? Does the admin take commission on it?

**Settings assumed:** `dokan_selling[shipping_fee_recipient]` default `seller`.

**Expected answer:**

It depends on one admin setting: Dokan → Settings → Transaction → Fees → "Shipping Fee". It is stored as `dokan_selling[shipping_fee_recipient]` and the default is `seller`.

- `seller` (Vendor, the default): the order's shipping total, minus any shipping already refunded, is added to the Vendor's earning (`OrderCommission::get_vendor_shipping_fee`, `lite:includes/Commission/OrderCommission.php::get_vendor_shipping_fee()`). The admin's share of shipping is 0.
- `admin`: the same amount is added to the admin's fees (`OrderCommission::get_admin_shipping_fee`, `lite:includes/Commission/OrderCommission.php::get_admin_shipping_fee()`). The Vendor gets none of the shipping.

Shipping is never commissionable. Commission is calculated per product line item, on the line's `get_total()`, which is after discount and before tax (`lite:includes/Commission/OrderLineItemCommission.php::calculate()`; percentage formula at `lite:includes/Commission/Formula/Percentage.php::calculate()`). Shipping, tax and shipping tax are passed straight through to whoever the recipient setting names. The Vendor's earning is `vendor_net_earning + get_total_vendor_fees()` (`lite:includes/Commission/OrderCommission.php::get_vendor_earning()`, `::get_total_vendor_fees()`). The admin's total is `admin commission + get_total_admin_fees()` (`lite:includes/Commission/OrderCommission.php::get_total_admin_fees()`, `::get_admin_total_earning()`).

In a multi-vendor order, each Suborder copies only the parent's shipping lines whose `seller_id` item meta matches that Vendor, and sets its own shipping total from them (`Order\Manager::create_shipping`, `lite:includes/Order/Manager.php::create_shipping()`). So each Vendor's recipient rule applies only to that Vendor's own shipping. The settings field is defined at `lite:includes/Admin/Settings/Schema/SettingsSchema.php::transaction_page()` (field `shipping_fee_recipient`), with the legacy field at `lite:includes/Admin/Settings.php::get_settings_fields()` (field `shipping_fee_recipient`). The value is resolved through the `dokan_shipping_fee_recipient` filter (`lite:includes/Fees.php::get_shipping_fee_recipient()`), which payment add-ons can use to force a recipient.

Other order fees, meaning WooCommerce fee lines such as a checkout surcharge, follow a separate rule with no setting. They go to the admin by default. They go to the Vendor only when the order's `_wc_order_attribution_source_type` meta is `vendor`, which marks an order the Vendor created manually. That rule is in `OrderCommission::get_order_fee_recipient` (`lite:includes/Commission/OrderCommission.php::get_order_fee_recipient()`) and can be changed with the `dokan_order_commission_order_fee_recipient` filter. Suborders are built from line items, shipping, tax and coupons only (`lite:includes/Order/Manager.php::create_sub_order()`). Fee lines are not copied, so on a split order the fee lines stay on the parent order and add nothing to any Vendor's earning.

**Code citations:** `lite:includes/Fees.php::get_shipping_fee_recipient()` · `lite:includes/Commission/OrderCommission.php::get_admin_shipping_fee()` · `lite:includes/Commission/OrderCommission.php::get_vendor_shipping_fee()` · `lite:includes/Commission/OrderCommission.php::get_vendor_earning()` · `lite:includes/Commission/OrderCommission.php::get_total_admin_fees()`, `::get_total_vendor_fees()` · `lite:includes/Commission/OrderCommission.php::get_order_fee_recipient()` · `lite:includes/Commission/OrderLineItemCommission.php::calculate()` · `lite:includes/Admin/Settings/Schema/SettingsSchema.php::transaction_page()` · `lite:includes/Order/Manager.php::create_shipping()`

**Answering ADR:** [ADR-0035](../0035-shipping-fees-go-to-the-vendor-unless-the-shipping-fee-recipient-is-set-to-admin.md), [ADR-0036](../0036-shipping-tax-and-fees-are-added-to-the-vendor-earning-or-the-admin-commission-outside-the-commission-formula.md), [ADR-0033](../0033-order-fee-lines-go-to-the-admin-unless-the-vendor-created-the-order.md)

**Last eval verdict:** pass (2026-10-22)

### 02-fees-shipping-tax-Q2

**Question:** Who keeps the sales tax collected on an order, and is tax on shipping treated the same way as tax on products?

**Settings assumed:** `dokan_selling[tax_fee_recipient]` default `seller`; `dokan_selling[shipping_tax_fee_recipient]` UI default `seller`, falling back to `tax_fee_recipient` when the key is absent.

**Expected answer:**

They are two separate settings, and both default to the Vendor.

1. **Product tax**: Settings → Transaction → Fees → "Product Tax Fee" (the new schema id is `product_tax_fee_recipient`). It is stored as `dokan_selling[tax_fee_recipient]` (`lite:includes/Admin/Settings/Schema/SettingsSchema.php::transaction_page()`, field `product_tax_fee_recipient`) and the default is `seller`. Product tax is computed as (order total tax − tax refunded) − (shipping tax − shipping tax refunded). The order's total tax includes shipping tax (`wc:includes/abstracts/abstract-wc-order.php::set_shipping_tax()`, `::set_cart_tax()`), which is why shipping tax is subtracted.
   - `seller`: product tax is added to the Vendor's earning (`get_vendor_tax_fee`, `lite:includes/Commission/OrderCommission.php::get_vendor_tax_fee()`).
   - `admin`: product tax is added to the admin's fees (`get_admin_tax_fee`, `lite:includes/Commission/OrderCommission.php::get_admin_tax_fee()`).
2. **Shipping tax**: "Shipping Tax Fee", stored as `dokan_selling[shipping_tax_fee_recipient]` (`lite:includes/Admin/Settings/Schema/SettingsSchema.php::transaction_page()`, field `shipping_tax_fee_recipient`). The settings UI default is `seller`. The amount is the order's shipping tax minus shipping tax refunded.
   - `seller`: goes to the Vendor (`lite:includes/Commission/OrderCommission.php::get_vendor_shipping_tax_fee()`).
   - `admin`: goes to the admin (`lite:includes/Commission/OrderCommission.php::get_admin_shipping_tax_fee()`).
   - Key never saved: if the settings were never saved with this key (by the Fees page, the setup wizard or the onboarding Basic step, which prefills `seller` and stores it on save), the code falls back to that order's product-tax recipient (`Fees::get_shipping_tax_fee_recipient`, `lite:includes/Fees.php::get_shipping_tax_fee_recipient()`). So on such a site, shipping tax follows product tax rather than defaulting to the Vendor.

The UI help text says the same: shipping tax is not included in the shipping fee, and shipping tax is not included in product tax (`lite:includes/Admin/Settings.php::get_settings_fields()`, the `desc` of fields `shipping_fee_recipient` and `tax_fee_recipient`). So all three amounts (shipping, product tax and shipping tax) can go to different parties. None of them is commissionable. Each value can be changed by a filter, which payment add-ons use to force a recipient: `dokan_tax_fee_recipient` (`lite:includes/Fees.php::get_tax_fee_recipient()`) and `dokan_shipping_tax_fee_recipient` (`lite:includes/Fees.php::get_shipping_tax_fee_recipient()`). The two filters are independent, so an add-on that forces only the product-tax recipient leaves shipping tax on the saved value (or the product-tax fallback when the key is unsaved).

On a split order, each Suborder gets tax lines totalling its own products' tax, plus the tax on its own shipping lines (`Order\Manager::create_taxes`, `lite:includes/Order/Manager.php::create_taxes()`).

**Code citations:** `lite:includes/Fees.php::get_tax_fee_recipient()` · `lite:includes/Fees.php::get_shipping_tax_fee_recipient()` · `lite:includes/Commission/OrderCommission.php::get_admin_tax_fee()`, `::get_admin_shipping_tax_fee()` · `lite:includes/Commission/OrderCommission.php::get_vendor_shipping_tax_fee()`, `::get_vendor_tax_fee()` · `lite:includes/Admin/Settings/Schema/SettingsSchema.php::transaction_page()` · `lite:includes/Admin/Settings.php::get_settings_fields()` (fields `tax_fee_recipient`, `shipping_tax_fee_recipient`) · `wc:includes/abstracts/abstract-wc-order.php::set_shipping_tax()` · `lite:includes/Order/Manager.php::create_taxes()`

**Answering ADR:** [ADR-0034](../0034-product-tax-goes-to-the-tax-fee-recipient-and-excludes-shipping-tax.md), [ADR-0037](../0037-shipping-tax-goes-to-the-shipping-tax-fee-recipient-and-falls-back-to-the-product-tax-recipient.md)

**Last eval verdict:** pass (2026-10-22)

### 02-fees-shipping-tax-Q3

**Question:** Walk me through a real order: product $100, 10% product tax, $20 shipping with $2 shipping tax, 10% commission. How much does the vendor earn and how much does the admin keep under the different fee settings?

**Settings assumed:** Global commission Percentage 10% with no flat part; single Vendor; no coupon and no refund; three scenarios of `shipping_fee_recipient` / `tax_fee_recipient` / `shipping_tax_fee_recipient` as stated.

**Expected answer:**

Assumptions: a single-vendor order with no coupon and no refund. The global commission is Percentage 10% with no flat part. The product line `get_total()` is 100, product tax is 10, shipping total is 20, shipping tax is 2, and the order total is 132.

**Step 1: commission on the product line only.** Admin commission = 100 × 10 / 100 = 10. Vendor net earning = 100 − 10 = 90 (`lite:includes/Commission/Formula/Percentage.php::calculate()`, applied per line item in `lite:includes/Commission/OrderCommission.php::calculate()`).

**Step 2: add the pass-through amounts to whichever side each setting names.** Vendor earning = 90 + Vendor shipping + Vendor product tax + Vendor shipping tax (`lite:includes/Commission/OrderCommission.php::get_vendor_earning()`, `::get_total_vendor_fees()`). Admin total = max(10, 0) + admin shipping + admin product tax + admin shipping tax (`lite:includes/Commission/OrderCommission.php::get_total_admin_fees()`, `::get_admin_total_earning()`; `get_admin_commission` clamps at 0, `lite:includes/Commission/Model/Commission.php::get_admin_commission()`). Product tax = total tax 12 − shipping tax 2 = 10.

- **Settings A, all defaults** (`shipping_fee_recipient` = `seller`, `tax_fee_recipient` = `seller`, `shipping_tax_fee_recipient` = `seller`): Vendor = 90 + 20 + 10 + 2 = **122**. Admin = **10**.
- **Settings B** (shipping = `seller`, tax = `admin`, shipping tax = `admin`): Vendor = 90 + 20 = **110**. Admin = 10 + 10 + 2 = **22**.
- **Settings C** (all three = `admin`): Vendor = **90**. Admin = 10 + 20 + 10 + 2 = **42**.

In every case, Vendor + admin = 132, the order total.

**Step 3: what gets stored.** `dokan_sync_insert_order` writes one `dokan_orders` row with `order_total` = 132 and `net_amount` = the Vendor figure, which is 122, 110 or 90 (`lite:includes/Order/functions.php::dokan_sync_insert_order()`). It also writes a `dokan_vendor_balance` debit for the same amount (same function). Any later reader of the admin side computes it as `order_total − net_amount` (`Commission::get_earning_from_order_table`, `lite:includes/Commission.php::get_earning_from_order_table()`).

Edge case: after a refund, each pass-through amount shrinks by its refunded part (`get_shipping_refunded`, `get_tax_refunded`, `get_total_shipping_tax_refunded`, `lite:includes/Commission/OrderCommission.php::get_shipping_refunded()`, `::get_tax_refunded()`, `::get_total_shipping_tax_refunded()`). A refund's shipping and tax are charged back to whichever party that order's recipient setting names (`OrderRefundCommission::get_tax_refund_for` and `get_shipping_refund_for`, `lite:includes/Commission/OrderRefundCommission.php::get_tax_refund_for()`, `::get_shipping_refund_for()`).

**Code citations:** `lite:includes/Commission/Formula/Percentage.php::calculate()` · `lite:includes/Commission/OrderCommission.php::calculate()` · `lite:includes/Commission/OrderCommission.php::get_vendor_earning()` · `lite:includes/Commission/OrderCommission.php::get_total_admin_fees()`, `::get_total_vendor_fees()` · `lite:includes/Commission/OrderCommission.php::get_admin_total_earning()` · `lite:includes/Commission/Model/Commission.php::get_admin_commission()` · `lite:includes/Order/functions.php::dokan_sync_insert_order()` · `lite:includes/Commission.php::get_earning_from_order_table()` · `lite:includes/Commission/OrderRefundCommission.php::get_tax_refund_for()`, `::get_shipping_refund_for()`

**Answering ADR:** [ADR-0036](../0036-shipping-tax-and-fees-are-added-to-the-vendor-earning-or-the-admin-commission-outside-the-commission-formula.md)

**Last eval verdict:** pass (2026-10-22). An edge case about `Commission\RecalculateCommissions` was removed at finalisation, because that class registers no hooks (`lite:includes/Commission/RecalculateCommissions.php::__construct()`).

### 02-fees-shipping-tax-Q4

**Question:** If the admin switches the shipping or tax recipient from Vendor to Admin today, will that change the earnings on orders that were already placed?

**Settings assumed:** Any; the point is the per-order snapshot of the recipient.

**Expected answer:**

No. The recipient is captured on each order the first time it is looked up, and that saved value is used from then on.

- Shipping: `Fees::get_shipping_fee_recipient` first reads the order meta `shipping_fee_recipient`. Only when that meta is empty does it read `dokan_selling[shipping_fee_recipient]` (default `seller`), run the `dokan_shipping_fee_recipient` filter, and save the result to the order meta (`lite:includes/Fees.php::get_shipping_fee_recipient()`).
- Product tax: `get_tax_fee_recipient` does the same with the `tax_fee_recipient` meta (`lite:includes/Fees.php::get_tax_fee_recipient()`).
- Shipping tax: `get_shipping_tax_fee_recipient` does the same with the `shipping_tax_fee_recipient` meta (`lite:includes/Fees.php::get_shipping_tax_fee_recipient()`).

The commission and refund calculators always go through these getters (`lite:includes/Commission/OrderCommission.php::get_admin_shipping_fee()`, `::get_admin_tax_fee()`, `::get_admin_shipping_tax_fee()`, `::get_vendor_shipping_fee()`, `::get_vendor_shipping_tax_fee()`, `::get_vendor_tax_fee()`; `lite:includes/Commission/OrderRefundCommission.php::get_tax_refund_for()`, `::get_shipping_refund_for()`). An order that has already been looked up keeps its original recipient, even when it is recalculated or refunded after the setting changes. A new setting value applies only to orders that have no saved recipient meta yet, which in practice means new orders.

Orders from before shipping tax had its own setting were backfilled when the site upgraded to 3.7.19. For every order that is not a parent order and has no `shipping_tax_fee_recipient` meta, the upgrader copies the order's saved `tax_fee_recipient` into it (`lite:includes/Upgrade/Upgrades/BackgroundProcesses/V_3_7_19_UpdateOrderMeta.php::task()`). Those older orders therefore treat shipping tax the same way as their product tax.

On very old installs, the 2.8.6 upgrader seeded both `shipping_fee_recipient` and `tax_fee_recipient` from the former single `extra_fee_recipient` setting, or from `seller` when that was empty (`lite:includes/Upgrade/Upgrades/V_2_8_6.php::update_fees_recipient()`).

**Code citations:** `lite:includes/Fees.php::get_shipping_fee_recipient()` · `lite:includes/Fees.php::get_tax_fee_recipient()` · `lite:includes/Fees.php::get_shipping_tax_fee_recipient()` · `lite:includes/Commission/OrderCommission.php::get_admin_shipping_fee()` · `lite:includes/Commission/OrderRefundCommission.php::get_tax_refund_for()`, `::get_shipping_refund_for()` · `lite:includes/Upgrade/Upgrades/BackgroundProcesses/V_3_7_19_UpdateOrderMeta.php::task()` · `lite:includes/Upgrade/Upgrades/V_2_8_6.php::update_fees_recipient()`

**Answering ADR:** [ADR-0013](../0013-commission-terms-are-frozen-onto-the-order-at-first-calculation.md), [ADR-0037](../0037-shipping-tax-goes-to-the-shipping-tax-fee-recipient-and-falls-back-to-the-product-tax-recipient.md)

**Last eval verdict:** pass (2026-10-22)

### 02-fees-shipping-tax-Q5

**Question:** On a plain Dokan Lite store using PayPal, who pays PayPal's transaction fee, and how is it split between vendors on a multi-vendor order?

**Settings assumed:** Lite only; payment method `paypal`, `ppec_paypal` or `ppcp-gateway`; recipients default `seller`; 10% commission; fee 6.00 on a 200 parent order split 132/68.

**Expected answer:**

In Lite, the gateway processing fee is taken out of the Vendor's earning. There is no setting that changes this, and it applies only to PayPal gateways that record the fee.

**Which fee is used.** `Fees::get_processing_fee` reads a fee only for these payment methods (`lite:includes/Fees.php::get_processing_fee()`):

- `paypal`: order meta `PayPal Transaction Fee`.
- `ppec_paypal`: the `PPEC_FEE_META_NAME_NEW` meta.
- `ppcp-gateway` (WooCommerce PayPal Payments): `paypal_fee.value` from the PayPal fee breakdown.

For any other gateway the fee is 0, unless something hooks the `dokan_get_processing_fee` filter.

**When it is applied.** `Fees::calculate_gateway_fee` runs on `woocommerce_order_status_changed` at priority 100, on `woocommerce_thankyou_ppec_paypal`, and on `woocommerce_paypal_payments_order_captured` (`lite:includes/Fees.php::__construct()`). It walks the order itself, or every Suborder if the order was split (`Commission::get_all_order_to_be_processed`, `lite:includes/Commission.php::get_all_order_to_be_processed()`). It skips any order that has no `dokan_orders` row yet, or that already carries `dokan_gateway_fee` meta (the early `continue` checks in `lite:includes/Fees.php::calculate_gateway_fee()`).

**How it is split.** Each order's share is fee × (that order's total ÷ the paid order's total) (`lite:includes/Fees.php::calculate_gateway_fee()`). The `dokan_orders.net_amount` value and the matching `dokan_vendor_balance` debit are both rewritten to the earning minus that share (same method). The share is saved as `dokan_gateway_fee` meta, and an order note is added (same method).

Later recalculations stay consistent. When `dokan_gateway_fee_paid_by` is empty, `OrderCommission` treats the payer as `seller` for every gateway except `dokan-stripe-connect` (`lite:includes/Commission/OrderCommission.php::get_dokan_gateway_fee()`). `get_vendor_gateway_fee` then subtracts the fee from the Vendor's fees again (`lite:includes/Commission/OrderCommission.php::get_total_vendor_fees()`, `::get_vendor_gateway_fee()`).

**Worked example.** Settings are the defaults (all recipients `seller`) with 10% commission. A Suborder for Vendor A has total 132 and earning 122, as in 02-fees-shipping-tax-Q3. A Suborder for Vendor B has total 68. The parent order total is 200 and PayPal's fee is 6.00.

- Vendor A's share = 6 × 132 / 200 = **3.96**, so `net_amount` = 122 − 3.96 = **118.04**.
- Vendor B's share = 6 × 68 / 200 = **2.04**, deducted from B's earning in the same way.

In the order table, the admin side is `order_total − net_amount` = 132 − 118.04 = 13.96. That is the admin's 10 of commission plus the 3.96 that the Vendor reimbursed, which covers what PayPal actually kept.

Add-ons can change the share or the resulting net with the `dokan_get_processing_gateway_fee` and `dokan_orders_vendor_net_amount` filters (`lite:includes/Fees.php::calculate_gateway_fee()`).

**Code citations:** `lite:includes/Fees.php::__construct()` · `lite:includes/Fees.php::calculate_gateway_fee()` · `lite:includes/Fees.php::get_processing_fee()` · `lite:includes/Commission.php::get_all_order_to_be_processed()` · `lite:includes/Commission/OrderCommission.php::get_total_vendor_fees()` · `lite:includes/Commission/OrderCommission.php::get_dokan_gateway_fee()`, `::get_vendor_gateway_fee()`

**Answering ADR:** [ADR-0032](../0032-a-paypal-processing-fee-is-prorated-across-vendor-orders-and-deducted-from-the-vendor-earning.md)

**Last eval verdict:** pass (2026-10-22)

---

## Order status and earnings

### 03-order-status-earnings-Q1

**Question:** A customer bought from three vendors in one checkout. If the admin changes the main (parent) order's status, do the vendors' suborders change too, and does a vendor completing their suborder change the parent? What if the cart only had one vendor?

**Settings assumed:** No filter on `dokan_sub_order_status_update_whitelist` or `dokan_excluded_payment_gateways_on_order_status_update`.

**Expected answer:**

**Downward, from the parent to its Suborders.** Every time any order changes status, Dokan copies the new status onto each child order, but only if a transition whitelist allows the move from the child's current status (`Hooks::on_order_status_change`, `lite:includes/Order/Hooks.php::on_order_status_change()`). When a move is blocked, Dokan skips it and writes a log line: "Skipped status update for sub-order ..." (`lite:includes/Order/Hooks.php::log_skipped_status_update()`). The default whitelist (the `$default_whitelist` array in `lite:includes/Order/Hooks.php::is_status_change_allowed()`) is:

- pending: may move to any status.
- on-hold: may move to pending, on-hold, processing, completed or failed. It does **not** follow the parent to cancelled or refunded.
- processing: may move to completed, failed, cancelled or refunded. It does **not** follow the parent to on-hold or pending.
- completed: may move only to refunded.
- failed: may move to pending, on-hold, processing, failed or cancelled. It does **not** follow the parent to completed or refunded.
- cancelled and refunded: terminal. They never follow the parent.

If either the current status or the new status is missing from the whitelist (for example a custom order status), the move is always allowed (`lite:includes/Order/Hooks.php::is_status_change_allowed()`). Developers can change the table with the `dokan_sub_order_status_update_whitelist` filter (same method). Two examples: cancelling an on-hold parent (an unpaid bank-transfer order, say) leaves its on-hold Suborders unchanged; completing a parent completes Suborders that are processing or pending.

**Upward, from Suborders to the parent.** Only one rule exists. Whenever a Suborder changes status, Dokan checks all the sibling Suborders. If every one of them is completed, the parent is set to completed with the note "Mark parent order completed when all child orders are completed" (`Hooks::on_sub_order_change`, `lite:includes/Order/Hooks.php::on_sub_order_change()`). The siblings come from `get_child_orders()`, which leaves out trashed orders by default, so a trashed Suborder does not hold the parent open (`lite:includes/Order/Manager.php::get_child_orders()`). No other status moves up: if all Suborders are cancelled or refunded, the parent keeps its own status. During the same check, any sibling Suborder that is processing and needs no processing (digital or virtual items only) is auto-completed. This happens only when the Suborder that just changed is paid and its payment method is not `bacs`, `cheque` or `cod`; that exclusion list can be changed with the `dokan_excluded_payment_gateways_on_order_status_update` filter (`lite:includes/Order/Hooks.php::on_sub_order_change()`). New Suborders start with the parent's status at the time they are split (`Manager::create_sub_order`, `lite:includes/Order/Manager.php::create_sub_order()`). For the reasoning behind parent orders being a shell (no stock reduction, no refund handling), see Lite ADR 0004; for the Suborder model, see Lite ADR 0012.

**Single-vendor orders.** When the cart has only one Vendor, no Suborder is created. Dokan writes `_dokan_vendor_id` on the order itself, and that order is the Vendor order (`Manager::maybe_split_orders`, `lite:includes/Order/Manager.php::maybe_split_orders()`). It has no children, so status changes simply apply to it, and the upward rule never runs because its parent id is 0 (the parent-id early return in `lite:includes/Order/Hooks.php::on_sub_order_change()`). Its own `dokan_orders` and `dokan_vendor_balance` rows hold the Vendor's earning. If an admin creates an order in wp-admin that has neither a parent nor Suborders, Dokan splits it the first time its status changes in admin (`lite:includes/Order/Hooks.php::on_order_status_change()`).

**Code citations:** `lite:includes/Order/Hooks.php::__construct()` (the status-change hooks) · `lite:includes/Order/Hooks.php::on_order_status_change()` · `lite:includes/Order/Hooks.php::is_status_change_allowed()` · `lite:includes/Order/Hooks.php::on_sub_order_change()` · `lite:includes/Order/Manager.php::get_child_orders()` · `lite:includes/Order/Manager.php::create_sub_order()` · `lite:includes/Order/Manager.php::maybe_split_orders()`

**Answering ADR:** [ADR-0039](../0039-a-parent-order-status-change-is-copied-to-its-suborders-only-along-an-allowed-transition-list.md), [ADR-0038](../0038-a-parent-order-is-completed-automatically-only-when-every-suborder-is-completed.md), [ADR-0043](../0043-paid-digital-only-suborders-are-completed-automatically-unless-paid-with-a-manual-gateway.md)

**Last eval verdict:** pass (2026-10-22). Expected answer extended on 2026-11-19: trashed Suborders are left out of the completion roll-up. Re-run recommended.

### 03-order-status-earnings-Q2

**Question:** Which order statuses make a sale count toward a vendor's earnings and balance? Does a processing order count, or only completed ones?

**Settings assumed:** `dokan_withdraw[withdraw_order_status]` default `['wc-completed']`; `withdraw_date_limit` 0.

**Expected answer:**

It depends on the setting `dokan_withdraw[withdraw_order_status]` ("Order Status for Withdraw"). This is a multi-select whose options are Completed (`wc-completed`), Processing (`wc-processing`) and On-hold (`wc-on-hold`) (`lite:includes/Utilities/AdminSettings.php::withdraw_order_status_options()`). The default is only `wc-completed` (`lite:includes/Admin/Settings.php::get_settings_fields()`, field `withdraw_order_status`, and the code fallback in `lite:includes/Withdraw/functions.php::dokan_withdraw_get_active_order_status()`). Dokan always adds `wc-refunded` to whichever statuses are selected (same function). The `dokan_withdraw_active_status` filter can change the final list.

How each choice behaves: every Vendor order (a Suborder, or a single-vendor order) has one `dokan_vendor_balance` row with `trn_type` = `dokan_orders` and `debit` = the Vendor's earning. When an order changes status, the row's status column is overwritten with the new status (`lite:includes/Order/Hooks.php::on_order_status_change()`). `Vendor::get_earnings` sums the debit only on rows whose status is in the active list and whose `balance_date` has been reached (`lite:includes/Vendor/Vendor.php::get_earnings()`). `Vendor::get_balance` applies the same status filter (`lite:includes/Vendor/Vendor.php::get_balance()`).

- Default (Completed only): a processing or on-hold order adds nothing until it reaches completed.
- Completed + Processing: an order counts as soon as it is processing, typically right after payment.
- Completed + Processing + On-hold: on-hold orders, such as unpaid bank transfers, also count.
- In every branch, pending, failed, cancelled, draft and custom statuses never count. Refunded always counts; the refund itself is subtracted separately (see 03-order-status-earnings-Q5).

When an order moves out of a counted status, for example processing to cancelled, it stops counting immediately, because the same row's status is overwritten.

The row is created at checkout, when the order or Suborder is synced (`dokan_sync_insert_order`, `lite:includes/Order/functions.php::dokan_sync_insert_order()`). In this version that insert never sets a status (the model default is `''`, `lite:includes/Models/VendorBalance.php::$data`), so the row starts counting only after the first status change writes one. `balance_date` is also pushed into the future by the withdraw threshold, `dokan_withdraw[withdraw_date_limit]` or the Vendor's user meta `withdraw_date_limit`, default 0 days (`lite:includes/functions.php::dokan_get_withdraw_threshold()`, `lite:includes/Order/functions.php::dokan_sync_insert_order()`). Separately, the Vendor's "total sales" figure ignores this setting: it sums `order_total` from `dokan_orders` for completed, processing and on-hold orders (`lite:includes/Vendor/Vendor.php::get_total_sales()`).

**Code citations:** `lite:includes/Admin/Settings.php::get_settings_fields()` (field `withdraw_order_status`) · `lite:includes/Utilities/AdminSettings.php::withdraw_order_status_options()` · `lite:includes/Withdraw/functions.php::dokan_withdraw_get_active_order_status()` · `lite:includes/Order/Hooks.php::on_order_status_change()` · `lite:includes/Vendor/Vendor.php::get_earnings()` · `lite:includes/Vendor/Vendor.php::get_balance()` · `lite:includes/Order/functions.php::dokan_sync_insert_order()` · `lite:includes/functions.php::dokan_get_withdraw_threshold()` · `lite:includes/Vendor/Vendor.php::get_total_sales()`

**Answering ADR:** [ADR-0044](../0044-the-vendor-balance-ledger-copies-the-vendor-order-status-on-every-status-change.md), [ADR-0064](../0064-the-withdrawable-balance-is-matured-earnings-in-a-withdraw-order-status-minus-every-matured-withdraw-and-refund.md), [ADR-0040](../0040-a-vendor-order-earning-is-written-to-the-vendor-balance-ledger-once-when-the-order-is-created-not-when-it-is-paid.md)

**Last eval verdict:** pass (2026-10-22)

### 03-order-status-earnings-Q3

**Question:** Our vendors take Cash on Delivery orders. Do those orders add to the vendor's Dokan balance like card payments do?

**Settings assumed:** `dokan_withdraw[exclude_cod_payment]` default `off`.

**Expected answer:**

It depends on `dokan_withdraw[exclude_cod_payment]` ("Exclude COD Payments"), a switch with default `off` (`lite:includes/Admin/Settings.php::get_settings_fields()`, field `exclude_cod_payment`).

- `off` (default): COD orders are treated like any other order. Each status change copies the new status onto the order's `dokan_vendor_balance` row (`lite:includes/Order/Hooks.php::on_order_status_change()`), so the order counts as soon as it reaches a status selected in `withdraw_order_status` (see 03-order-status-earnings-Q2). Refunds on COD orders write the usual approved `dokan_refund` credit rows (`lite:includes/Order/RefundHandler.php::insert_into_balance_table()`).
- `on`, and the order's payment method is `cod`: `on_order_status_change` still updates `dokan_orders.order_status` and still pushes the status to the Suborders (`lite:includes/Order/Hooks.php::on_order_status_change()`). It then returns before it updates the balance row (the COD-exclusion early return in the same method). The balance row's status therefore never matches an active status, and the order never adds to `Vendor::get_earnings` or `get_balance` (`lite:includes/Vendor/Vendor.php::get_earnings()`, `::get_balance()`). Refund credits for that order are also suppressed: `RefundHandler::exclude_cod_payment` makes `dokan_refund_should_insert_into_vendor_balance` return false (`lite:includes/Order/RefundHandler.php::exclude_cod_payment()`). The idea is that the Vendor already holds the cash, so neither the sale nor its refund passes through the Dokan balance. The order still shows in the Vendor's order list and in `dokan_orders`.

The decision can be overridden per order with the filters `dokan_order_should_exclude_from_vendor_balance` (status path, `lite:includes/Order/Hooks.php::on_order_status_change()`) and `dokan_order_refund_should_exclude_from_vendor_balance` (refund path, `lite:includes/Order/RefundHandler.php::exclude_cod_payment()`); a POS add-on, for example, can use them. Gateway names other than `cod` are never excluded by this switch.

**Code citations:** `lite:includes/Admin/Settings.php::get_settings_fields()` (field `exclude_cod_payment`) · `lite:includes/Order/Hooks.php::on_order_status_change()` · `lite:includes/Order/RefundHandler.php::register_hooks()` · `lite:includes/Order/RefundHandler.php::exclude_cod_payment()` · `lite:includes/Order/RefundHandler.php::insert_into_balance_table()` · `lite:includes/Vendor/Vendor.php::get_earnings()`

**Answering ADR:** [ADR-0058](../0058-cash-on-delivery-earnings-stay-out-of-the-withdrawable-balance-only-while-exclude-cod-payments-is-on.md), [ADR-0052](../0052-refunds-of-excluded-cash-on-delivery-orders-never-touch-the-vendor-balance.md)

**Last eval verdict:** pass (2026-10-22)

### 03-order-status-earnings-Q4

**Question:** Can you walk me through a vendor's earnings with real numbers: some orders completed, one processing, one cancelled, and a couple of refunds?

**Settings assumed:** Dokan Lite only; `dokan_withdraw[exclude_cod_payment]` = `off`; `withdraw_date_limit` = 0; Branch A `withdraw_order_status` = `['wc-completed']` (default), Branch B adds `wc-processing` and `wc-on-hold`.

**Expected answer:**

Assumptions: no COD exclusion, withdraw threshold 0 days, and every row's `balance_date` is already in the past. The earning figures below are the `dokan_vendor_balance` debit amounts that Dokan stored for Vendor V when each Vendor order was synced (`dokan_sync_insert_order` sets debit = the Vendor's earning, `lite:includes/Order/functions.php::dokan_sync_insert_order()`).

Vendor V's orders:

- #101, completed, earning 90.00. The admin made an itemised partial refund whose Vendor share is 18.00.
- #102, processing, earning 45.00. The admin made an itemised partial refund whose Vendor share is 10.00.
- #103, on-hold, earning 27.00.
- #104, cancelled, earning 30.00.
- #105, earning 60.00, fully refunded with an itemised refund. WooCommerce moves it to refunded (`wc:includes/wc-order-functions.php::wc_create_refund()`), and Dokan inserts a 60.00 credit.

What the code writes:

- Each order's status change overwrites the status on its debit row (`lite:includes/Order/Hooks.php::on_order_status_change()`).
- Each itemised refund fires `woocommerce_order_refunded` (`wc:includes/wc-order-functions.php::wc_create_refund()`). `RefundHandler::handle_refund` then calls `insert_into_balance_table`, which adds a separate row: `trn_type` `dokan_refund`, credit = the Vendor's share of the refund, status `approved`, `balance_date` = now (`lite:includes/Order/RefundHandler.php::handle_refund()`, `::insert_into_balance_table()`).
- The debit itself stays at the un-refunded earning, because order edits recalculate it with refund adjustment switched off (`VendorBalanceUpdateHandler::handle_order_edit`, `lite:includes/Order/VendorBalanceUpdateHandler.php::handle_order_edit()`, `::update_balance()`).

`Vendor::get_earnings` returns SUM(debit) on `dokan_orders` rows whose status is active, minus SUM(credit) on approved `dokan_refund` rows (`lite:includes/Vendor/Vendor.php::get_earnings()`).

**Branch A**, default `withdraw_order_status` = [`wc-completed`]. The active statuses are `wc-refunded` and `wc-completed` (`lite:includes/Withdraw/functions.php::dokan_withdraw_get_active_order_status()`).

- Debits: #101 90 + #105 60 = 150.00.
- Credits: 18 + 10 + 60 = 88.00. The 10.00 credit on #102 is subtracted even though #102's own debit does not count yet, because the credit query does not filter on order status.
- Earnings = 150 − 88 = **62.00**.

**Branch B**, `withdraw_order_status` = [`wc-completed`, `wc-processing`, `wc-on-hold`].

- Debits: 90 + 45 + 27 + 60 = 222.00.
- Credits: 88.00.
- Earnings = **134.00**.

In both branches, the cancelled order #104 (30.00) contributes nothing. The fully refunded #105 nets to 0 (debit 60, credit 60). If #102 is later completed, Branch A becomes 150 + 45 − 88 = 107.00.

Balance is not the same as earnings: `Vendor::get_balance` subtracts every credit row, including withdrawals (`lite:includes/Vendor/Vendor.php::get_balance()`). If a gateway fee applies, `Fees::calculate_gateway_fee` lowers the debit after payment (`lite:includes/Fees.php::calculate_gateway_fee()`).

**Code citations:** `lite:includes/Order/functions.php::dokan_sync_insert_order()` · `lite:includes/Order/Hooks.php::on_order_status_change()` · `lite:includes/Order/RefundHandler.php::handle_refund()` · `lite:includes/Order/RefundHandler.php::insert_into_balance_table()` · `lite:includes/Order/VendorBalanceUpdateHandler.php::handle_order_edit()`, `::update_balance()` · `lite:includes/Vendor/Vendor.php::get_earnings()` · `lite:includes/Withdraw/functions.php::dokan_withdraw_get_active_order_status()` · `wc:includes/wc-order-functions.php::wc_create_refund()` · `lite:includes/Fees.php::calculate_gateway_fee()`

**Answering ADR:** [ADR-0044](../0044-the-vendor-balance-ledger-copies-the-vendor-order-status-on-every-status-change.md), [ADR-0048](../0048-each-refund-is-booked-as-a-separate-dokan-refund-credit-on-the-vendor-balance.md), [ADR-0064](../0064-the-withdrawable-balance-is-matured-earnings-in-a-withdraw-order-status-minus-every-matured-withdraw-and-refund.md), [ADR-0107](../0107-the-legacy-dashboard-earning-counter-is-ledger-earnings-in-withdraw-statuses-minus-approved-refunds.md)

**Last eval verdict:** pass (2026-10-22)

### 03-order-status-earnings-Q5

**Question:** What happens to the vendor's balance when an order is cancelled or fails, or when someone just changes the status to Refunded?

**Settings assumed:** Dokan Lite only; `exclude_cod_payment` off (if on, excluded COD orders never touch the balance at all; see 03-order-status-earnings-Q3).

**Expected answer:**

Dokan Lite keeps one earning (debit) row per Vendor order and writes refunds as separate credit rows. A status change never deletes the debit row or changes its amount; it only overwrites the row's status column (`lite:includes/Order/Hooks.php::on_order_status_change()`). Whether the debit counts then depends on that status being in the active list (`dokan_withdraw[withdraw_order_status]` plus the always-included `wc-refunded`, `lite:includes/Withdraw/functions.php::dokan_withdraw_get_active_order_status()`).

**Cancelled or failed.** Neither status is ever in the active list, so the order's earning drops out of the Vendor's earnings and balance as soon as the status changes (`lite:includes/Vendor/Vendor.php::get_earnings()`, `::get_balance()`). It comes back automatically if the order returns to an active status, for example failed to processing, because the same row is updated again. No credit row is written. Any refund credits already recorded for the order remain. The `dokan_orders` row also keeps its `net_amount` and only changes `order_status` (the `dokan_orders` update in `lite:includes/Order/Hooks.php::on_order_status_change()`). For a parent order, the cancel reaches only the Suborders the whitelist allows: pending, processing and failed Suborders follow; on-hold and completed ones do not (`lite:includes/Order/Hooks.php::is_status_change_allowed()`).

**Refunded.** The result depends on how the order became refunded.

- An itemised refund (amounts or quantities entered against line items, shipping or tax): WooCommerce creates a refund with those items and fires `woocommerce_order_refunded` (`wc:includes/wc-order-functions.php::wc_create_refund()`). `RefundHandler::handle_refund` works out the Vendor's share (`OrderRefundCommission::get_vendor_total_refund` = prorated line-item earning + Vendor tax + Vendor shipping − gateway fee returned, `lite:includes/Commission/OrderRefundCommission.php::get_vendor_total_refund()`). It then inserts an approved `dokan_refund` credit for that amount, but only if the amount is greater than 0 (`lite:includes/Order/RefundHandler.php::insert_into_balance_table()`). Earnings fall by that amount.
- Only the status is changed to Refunded, with no itemised refund: WooCommerce's `wc_order_fully_refunded` creates a refund for the remaining amount with no line items (`wc:includes/wc-order-functions.php::wc_order_fully_refunded()`). Dokan computes the Vendor's share from refund items only (`OrderCommission::calculate_for_refund`, `lite:includes/Commission/OrderCommission.php::calculate_for_refund()`; tax and shipping from refund items, `lite:includes/Commission/OrderRefundCommission.php::get_shipping_refund_for()`, `::get_refunded_tax_totals()`), so the share is 0 and no credit row is written. The debit row's status becomes `wc-refunded`, which always counts, so the Vendor's earning for that order still counts in full. In other words, a status-only "Refunded" does not take money out of the Vendor's balance; only itemised refunds do.
- A refund on a parent order that has Suborders is ignored. Lite returns early for parent-order refunds (the `DOKAN_PARENT_ORDER_REFUND` early return in `lite:includes/Order/RefundHandler.php::handle_refund()`), and the refund calculator returns 0 for parent orders (`lite:includes/Commission/OrderRefundCommission.php::get_vendor_total_refund()`). Vendor balances change only through refunds on the Suborders. See Lite ADR 0004.
- Lite's older `Hooks::manage_refunded_for_order` handler, which would credit the full earning, does not write a credit on a status-only change either (`lite:includes/Order/Hooks.php::manage_refunded_for_order()`).

An add-on that announces itself through `dokan_is_pro_exists` switches Lite's refund handler off (the `is_pro_exists()` early return in `lite:includes/Order/RefundHandler.php::handle_refund()`); this answer describes Lite on its own.

**Code citations:** `lite:includes/Order/Hooks.php::on_order_status_change()` · `lite:includes/Order/Hooks.php::is_status_change_allowed()` · `lite:includes/Order/Hooks.php::manage_refunded_for_order()` · `lite:includes/Withdraw/functions.php::dokan_withdraw_get_active_order_status()` · `lite:includes/Vendor/Vendor.php::get_earnings()` · `lite:includes/Order/RefundHandler.php::handle_refund()` · `lite:includes/Order/RefundHandler.php::insert_into_balance_table()` · `lite:includes/Commission/OrderRefundCommission.php::get_vendor_total_refund()` · `lite:includes/Commission/OrderCommission.php::calculate_for_refund()` · `wc:includes/wc-order-functions.php::wc_order_fully_refunded()`

**Answering ADR:** [ADR-0041](../0041-cancelling-or-failing-a-vendor-order-drops-its-earning-from-the-balance-without-a-reversal-entry.md), [ADR-0050](../0050-only-the-itemised-part-of-a-refund-is-charged-to-the-vendor.md), [ADR-0004](../0004-vendor-order-is-authoritative-parent-is-mirror.md)

**Last eval verdict:** pass (2026-10-22)

---

## Refunds

### 04-refund-Q2

**Question:** A customer bought 2 units at $50 each from one Vendor, plus $10 shipping. We refund one unit and the shipping. How much comes out of the Vendor's balance, and how much Commission does the admin keep?

**Settings assumed:** `dokan_selling[admin_percentage]` = 10, no flat fee; `dokan_selling[shipping_fee_recipient]` = `seller` (default); no tax; no coupon; `dokan_withdraw[exclude_cod_payment]` = `off` (default); single-vendor order or Suborder; `dokan_refund_gateway_fee` not hooked (returns 0).

**Expected answer:**

Refund lines: $50 on the product line and $10 on the shipping line. Refund total $60.

**1) The original sale** (`lite:includes/Commission/Calculator.php::calculate()`):

- Admin Commission = round(100 × 10%) = $10.00. The Vendor takes the exact remainder: $100 − $10 = $90.
- Shipping goes to the Vendor.
- Vendor earning = $90 + $10 = $100. This is written as the Vendor balance row with `trn_type` = `dokan_orders` and debit 100 (`lite:includes/Order/functions.php::dokan_sync_insert_order()`).

**2) The refund.** `OrderRefundCommission::get_vendor_total_refund` = prorated line earning + Vendor's tax share + Vendor's shipping share − gateway fee returned (`lite:includes/Commission/OrderRefundCommission.php::get_vendor_total_refund()`).

- Line item (`Calculator::calculate_for_refund`, `lite:includes/Commission/Calculator.php::calculate_for_refund()`). The split is in proportion to the item's original Commission:
  - admin part = round((10 / 100) × 50) = $5.00
  - Vendor part = 50 − 5 = $45.00

  Only the admin share is rounded, and the Vendor absorbs the remainder (`lite:includes/Commission/Calculator.php::calculate_for_refund()`). The original item split comes from `OrderCommission::calculate_for_refund` → `OrderLineItemCommission::calculate_for_refund_item` (`lite:includes/Commission/OrderCommission.php::calculate_for_refund()`; `lite:includes/Commission/OrderLineItemCommission.php::calculate_for_refund_item()`).
- Shipping: the recipient is the seller, so the Vendor gives back $10 (`get_shipping_refund_for`, `lite:includes/Commission/OrderRefundCommission.php::get_shipping_refund_for()`).
- Tax: $0.
- Gateway fee returned: $0. The `dokan_refund_gateway_fee` filter defaults to 0 (`lite:includes/Commission/OrderRefundCommission.php::get_gateway_fee_refund_for()`).
- Vendor total = 45 + 10 = $55.

**3) Where it is recorded.** `RefundHandler::insert_into_balance_table` writes one row to `dokan_vendor_balance` (`lite:includes/Order/RefundHandler.php::insert_into_balance_table()`): `trn_type` = `dokan_refund`, `trn_id` = order ID, credit 55, debit 0, status `approved`.

- The original debit row of 100 is **not** reduced. `VendorBalanceUpdateHandler` recomputes it with refunds ignored (`set_should_adjust_refund(false)`, `lite:includes/Order/VendorBalanceUpdateHandler.php::handle_order_edit()`).
- The Vendor's earnings are SUM(debit of `dokan_orders` rows whose status is in the withdraw statuses) − SUM(credit of approved `dokan_refund` rows) (`lite:includes/Vendor/Vendor.php::get_earnings()`). Here that is 100 − 55 = **$45**.

**4) Result.**

- The customer gets $60 back. The Vendor bears $55 and the admin gives up $5 of Commission.
- The admin keeps $5 Commission on the remaining unit. Check: 10% of the remaining $50 is $5.
- The `dokan_orders` row is recalculated on the next order save: `net_amount` = $45 and `order_total` = 110 − 60 = $50 (`VendorBalanceUpdateHandler::update_dokan_order_table`, `lite:includes/Order/VendorBalanceUpdateHandler.php::update_dokan_order_table()`; the per-item adjustment is in `OrderLineItemCommission::adjust_refunds`, `lite:includes/Commission/OrderLineItemCommission.php::adjust_refunds()`).

Note on flat fees: a per-unit flat Commission is **not** added back per unit. It is prorated by amount, like the rest of the item's Commission. For example, 10% + $2 per unit on this line gives an admin share of $14. Refunding $50 then takes back round(14/100 × 50) = $7 from the admin.

In Lite the calculation runs as soon as the refund is created (see ADR 0049).

**Code citations:** `lite:includes/Commission/Calculator.php::calculate_for_refund()` · `lite:includes/Commission/OrderCommission.php::calculate_for_refund()` · `lite:includes/Commission/OrderLineItemCommission.php::calculate_for_refund_item()` · `lite:includes/Commission/OrderLineItemCommission.php::adjust_refunds()` · `lite:includes/Commission/OrderRefundCommission.php::get_vendor_total_refund()` · `lite:includes/Commission/OrderRefundCommission.php::get_shipping_refund_for()` · `lite:includes/Commission/OrderRefundCommission.php::get_gateway_fee_refund_for()` · `lite:includes/Order/RefundHandler.php::insert_into_balance_table()` · `lite:includes/Order/VendorBalanceUpdateHandler.php::handle_order_edit()` · `lite:includes/Vendor/Vendor.php::get_earnings()`

**Answering ADR:** [ADR-0047](../0047-a-refund-reverses-commission-and-vendor-earning-pro-rata-to-the-refunded-share-of-each-line-item.md), [ADR-0048](../0048-each-refund-is-booked-as-a-separate-dokan-refund-credit-on-the-vendor-balance.md), [ADR-0051](../0051-refunded-shipping-and-tax-go-back-from-whichever-party-received-them-and-the-gateway-fee-stays-where-it-was.md)

**Last eval verdict:** pass (2026-10-22)

### 04-refund-Q3

**Question:** If the admin just types a refund amount instead of entering it against specific products or shipping lines, does the Vendor's balance still go down?

**Settings assumed:** No custom filter on `dokan_refund_should_insert_into_vendor_balance` or `dokan_vendor_earning_in_refund`.

**Expected answer:**

No. Dokan works out the Vendor's and admin's shares from the refund's line rows (products, shipping, tax). A refund that has only a total amount and no line rows takes $0 from the Vendor's balance.

How the code does it:

- Product lines: `OrderCommission::calculate_for_refund` loops over `$refund->get_items()`, the refunded product lines only, and prorates each one against the original line's Commission (`lite:includes/Commission/OrderCommission.php::calculate_for_refund()`, especially its `$refund->get_items()` loop).
- Shipping: read only from the refund's shipping rows (`lite:includes/Commission/OrderRefundCommission.php::get_shipping_refund_for()`).
- Tax: read only from the refund's tax rows (`lite:includes/Commission/OrderRefundCommission.php::get_refunded_tax_totals()`).
- WooCommerce only creates refund rows for lines that were given a quantity, total or tax (the line-items loop in `wc:includes/wc-order-functions.php::wc_create_refund()`). With no lines filled in, the refund carries just its total (same function).
- So `get_vendor_total_refund()` = 0 (`lite:includes/Commission/OrderRefundCommission.php::get_vendor_total_refund()`).
- `RefundHandler::insert_into_balance_table` only writes a `dokan_refund` row when the amount is above 0: `apply_filters( 'dokan_refund_should_insert_into_vendor_balance', $vendor_earning_refund > 0, ... )` (`lite:includes/Order/RefundHandler.php::insert_into_balance_table()`). With 0, no row is written and the Vendor's balance does not change. The admin carries the whole refund.

The same applies when the order status is set to Refunded without an itemised refund. WooCommerce's `wc_order_fully_refunded` (`wc:includes/wc-order-functions.php::wc_order_fully_refunded()`) then creates an automatic refund for whatever is left, with `'line_items' => array()` and no gateway call. Lite also has an older handler, `manage_refunded_for_order`, that would credit the full earning (`lite:includes/Order/Hooks.php::manage_refunded_for_order()`). It does not write a credit on this path.

Practical guidance: to charge a refund back to the Vendor, enter it against the product lines, plus the shipping and tax lines if those were refunded.

**Code citations:** `lite:includes/Commission/OrderCommission.php::calculate_for_refund()` · `lite:includes/Commission/OrderRefundCommission.php::get_vendor_total_refund()` · `lite:includes/Commission/OrderRefundCommission.php::get_shipping_refund_for()` · `lite:includes/Commission/OrderRefundCommission.php::get_refunded_tax_totals()` · `lite:includes/Order/RefundHandler.php::insert_into_balance_table()` · `wc:includes/wc-order-functions.php::wc_create_refund()` · `wc:includes/wc-order-functions.php::wc_order_fully_refunded()` · `lite:includes/Order/Hooks.php::manage_refunded_for_order()`

**Answering ADR:** [ADR-0050](../0050-only-the-itemised-part-of-a-refund-is-charged-to-the-vendor.md)

**Last eval verdict:** pass (2026-10-22)

### 04-refund-Q4

**Question:** Does refunding a Cash on Delivery order take money out of the Vendor's withdrawable balance?

**Settings assumed:** `dokan_withdraw[exclude_cod_payment]` default `off`; both branches described.

**Expected answer:**

It depends on the setting `dokan_withdraw[exclude_cod_payment]` (Withdraw options → "Exclude COD payments"). The default is `off`.

- **Off (default):** COD orders are treated like any other order. Their earning counts toward the Vendor's balance once the order reaches a withdraw status. A refund writes a `dokan_refund` credit row for the Vendor's prorated share, and the balance goes down by that amount (`lite:includes/Order/RefundHandler.php::insert_into_balance_table()`). The calculation is the one in 04-refund-Q2.
- **On, and the order was paid with `cod`:**
  - `RefundHandler::exclude_cod_payment` returns false for `dokan_refund_should_insert_into_vendor_balance`, so no `dokan_refund` row is written (`lite:includes/Order/RefundHandler.php::register_hooks()`, `::exclude_cod_payment()`, especially its `$exclude_cod_option` read and the `cod` payment-method check).
  - The sale itself is also kept out of the balance. On a status change, `Hooks::on_order_status_change` returns before it updates the status of the order's `dokan_orders` balance row (the COD-exclusion early return in `lite:includes/Order/Hooks.php::on_order_status_change()`). That row therefore never reaches a status that `Vendor::get_earnings` counts, since `get_earnings` only sums `dokan_orders` debits whose status is in the withdraw statuses (`lite:includes/Vendor/Vendor.php::get_earnings()`).
  - Net effect: a COD order is neither added to nor taken from the withdrawable balance when it is refunded. The Vendor collected the cash and settles it themselves.
- **On, but the order used another gateway:** same as off.

Override: other plugins (for example POS) can change the decision through the filters `dokan_order_refund_should_exclude_from_vendor_balance` (`lite:includes/Order/RefundHandler.php::exclude_cod_payment()`) and `dokan_order_should_exclude_from_vendor_balance` (`lite:includes/Order/Hooks.php::on_order_status_change()`).

**Code citations:** `lite:includes/Order/RefundHandler.php::register_hooks()` · `lite:includes/Order/RefundHandler.php::exclude_cod_payment()` · `lite:includes/Order/RefundHandler.php::insert_into_balance_table()` · `lite:includes/Order/Hooks.php::on_order_status_change()` · `lite:includes/Vendor/Vendor.php::get_earnings()`

**Answering ADR:** [ADR-0052](../0052-refunds-of-excluded-cash-on-delivery-orders-never-touch-the-vendor-balance.md), [ADR-0058](../0058-cash-on-delivery-earnings-stay-out-of-the-withdrawable-balance-only-while-exclude-cod-payments-is-on.md)

**Last eval verdict:** pass (2026-10-22)

### 04-refund-Q5

**Question:** When we refund shipping or tax, who pays that back: the Vendor or the admin?

**Settings assumed:** Defaults: `dokan_selling[shipping_fee_recipient]` = `seller`, `dokan_selling[tax_fee_recipient]` = `seller`, `dokan_selling[shipping_tax_fee_recipient]` falls back to `tax_fee_recipient`. The example uses `shipping_tax_fee_recipient` = `admin`.

**Expected answer:**

Whoever originally received that fee gives it back. Who received it depends on three settings. Each one is copied onto the order the first time it is read, so changing a setting later does not change refunds on existing orders.

1. **Shipping:** `dokan_selling[shipping_fee_recipient]`, default `seller` (`lite:includes/Fees.php::get_shipping_fee_recipient()` reads it with default `seller` and saves it to order meta `shipping_fee_recipient`).
   - `seller` (default): refunded shipping rows are added to the Vendor's refund amount and come off the Vendor's balance.
   - `admin`: refunded shipping counts towards the admin's share, and the Vendor's balance is untouched for it.

   (Rule: `OrderRefundCommission::get_shipping_refund_for`, `lite:includes/Commission/OrderRefundCommission.php::get_shipping_refund_for()`.)
2. **Product tax:** `dokan_selling[tax_fee_recipient]`, default `seller` (`lite:includes/Fees.php::get_tax_fee_recipient()`, saved as order meta `tax_fee_recipient`).
   - `seller` (default): the refunded product tax comes off the Vendor's balance.
   - `admin`: the admin carries it.
3. **Shipping tax:** `dokan_selling[shipping_tax_fee_recipient]`. Its default is whatever the product tax recipient is (`lite:includes/Fees.php::get_shipping_tax_fee_recipient()`, saved as order meta `shipping_tax_fee_recipient`).
   - `seller`: the refunded shipping tax comes off the Vendor's balance.
   - `admin`: the admin carries it.

   (Tax routing: `OrderRefundCommission::get_tax_refund_for` and `get_refunded_tax_totals`, `lite:includes/Commission/OrderRefundCommission.php::get_tax_refund_for()`, `::get_refunded_tax_totals()`.)

**Example:** a $10 shipping line plus $1.50 of shipping tax is refunded. Settings are shipping = `seller` (default) and shipping tax = `admin`. The Vendor's `dokan_refund` row includes $10, and the admin carries the $1.50 (`OrderRefundCommission::get_vendor_total_refund`, `lite:includes/Commission/OrderRefundCommission.php::get_vendor_total_refund()`).

**Product lines** are always split by the line's original Commission, never by these settings (`Calculator::calculate_for_refund`, `lite:includes/Commission/Calculator.php::calculate_for_refund()`).

**Parent orders:** refunds made on a parent order that has Suborders allocate nothing (`has_sub_orders`, `lite:includes/Commission/OrderRefundCommission.php::has_sub_orders()`). Refund the Suborder instead.

**Code citations:** `lite:includes/Fees.php::get_shipping_fee_recipient()` · `lite:includes/Fees.php::get_tax_fee_recipient()` · `lite:includes/Fees.php::get_shipping_tax_fee_recipient()` · `lite:includes/Commission/OrderRefundCommission.php::get_vendor_total_refund()` · `lite:includes/Commission/OrderRefundCommission.php::get_tax_refund_for()` · `lite:includes/Commission/OrderRefundCommission.php::get_shipping_refund_for()` · `lite:includes/Commission/OrderRefundCommission.php::get_refunded_tax_totals()` · `lite:includes/Commission/Calculator.php::calculate_for_refund()` · `lite:includes/Commission/OrderRefundCommission.php::has_sub_orders()`

**Answering ADR:** [ADR-0051](../0051-refunded-shipping-and-tax-go-back-from-whichever-party-received-them-and-the-gateway-fee-stays-where-it-was.md)

**Last eval verdict:** pass (2026-10-22)

---

## Withdraw

### 05-withdraw-Q1

**Question:** A vendor says their order money is not showing in their withdrawable balance yet. Which orders actually count toward the balance a vendor can withdraw, and does Cash on Delivery change anything?

**Settings assumed:** `dokan_withdraw[withdraw_order_status]` default `['wc-completed' => 'wc-completed']`; `dokan_withdraw[exclude_cod_payment]` default `off`.

**Expected answer:**

It depends on two admin settings under Dokan → Settings → Withdraw: "Order Status for Withdraw" and "Exclude COD Payments".

How the balance is calculated: `Vendor::get_balance()` adds up the earning (debit) rows in the `dokan_vendor_balance` ledger whose status is one of the active withdraw statuses and whose `balance_date` is today or earlier. It then subtracts every credit row (approved withdrawals, refunds and similar) dated today or earlier, whatever its status (`lite:includes/Vendor/Vendor.php::get_balance()`, its ledger query). Each earning row's status follows the order's WooCommerce status, because `Order\Hooks::on_order_status_change` copies the new status onto the `dokan_orders` ledger row (`lite:includes/Order/Hooks.php::on_order_status_change()`, the vendor-balance update near its end). When an earning is first recorded its status is empty, so it does not count until the order changes status (`lite:includes/Order/functions.php::dokan_sync_insert_order()`).

**Setting 1: `dokan_withdraw[withdraw_order_status]`.** This is a multicheck with the options Completed (`wc-completed`), Processing (`wc-processing`) and On-hold (`wc-on-hold`) (`lite:includes/Utilities/AdminSettings.php::withdraw_order_status_options()`). The default is only `wc-completed` (`lite:includes/Admin/Settings.php::get_settings_fields()`, field `withdraw_order_status`; the code fallback in `dokan_withdraw_get_active_order_status` is also `['wc-completed']`, `lite:includes/Withdraw/functions.php::dokan_withdraw_get_active_order_status()`). `wc-refunded` is always added to the list (same function), so the original earning on a refunded order still counts and the separate refund credit row cancels it out.

- Default (Completed only): an order's earning becomes withdrawable only when the Suborder or Vendor order is Completed. Processing or On-hold orders show in reports but not in the withdrawable balance.
- Processing ticked as well: the earning becomes withdrawable as soon as the order is Processing, which usually means once payment is captured.
- On-hold ticked as well: on-hold orders count too.
- Pending payment, cancelled and failed orders never count, because those statuses cannot be selected.

**Setting 2: `dokan_withdraw[exclude_cod_payment]`.** This is a switch and the default is `off` (`lite:includes/Admin/Settings.php::get_settings_fields()`, field `exclude_cod_payment`).

- `off`: COD orders behave like any other order.
- `on`: if an order's payment method is `cod`, `on_order_status_change` returns before it updates the vendor-balance ledger status (the COD-exclusion early return in `lite:includes/Order/Hooks.php::on_order_status_change()`). The earning row never picks up a withdraw-eligible status, so COD earnings never become withdrawable. The refund side follows the same rule: no refund credit is posted to the balance for COD orders (`lite:includes/Order/RefundHandler.php::exclude_cod_payment()`, `lite:includes/Order/Hooks.php::manage_refunded_for_order()`). The idea is that the Vendor already collected the cash in person. Add-ons can override the decision through the `dokan_order_should_exclude_from_vendor_balance` filter.

A further timing condition, the withdraw threshold in days, also controls when an earning matures (see ADR 0063).

**Code citations:** `lite:includes/Vendor/Vendor.php::get_balance()` · `lite:includes/Withdraw/functions.php::dokan_withdraw_get_active_order_status()` · `lite:includes/Utilities/AdminSettings.php::withdraw_order_status_options()` · `lite:includes/Admin/Settings.php::get_settings_fields()` (fields `withdraw_order_status`, `exclude_cod_payment`) · `lite:includes/Order/Hooks.php::on_order_status_change()` · `lite:includes/Order/RefundHandler.php::exclude_cod_payment()` · `lite:includes/Order/functions.php::dokan_sync_insert_order()`

**Answering ADR:** [ADR-0064](../0064-the-withdrawable-balance-is-matured-earnings-in-a-withdraw-order-status-minus-every-matured-withdraw-and-refund.md), [ADR-0058](../0058-cash-on-delivery-earnings-stay-out-of-the-withdrawable-balance-only-while-exclude-cod-payments-is-on.md), [ADR-0063](../0063-the-withdraw-threshold-delays-each-earning-by-a-fixed-number-of-days-counted-from-checkout.md)

**Last eval verdict:** pass (2026-10-22)

### 05-withdraw-Q3

**Question:** If we charge a withdrawal fee, who pays it and how much does the vendor actually receive? For example, a vendor with $300 available asks to withdraw $200 by PayPal.

**Settings assumed:** `withdraw_charges[paypal]` fixed = 2, percentage = 3; `withdraw_limit` = 50; Vendor balance 300; `withdraw_order_status` default.

**Expected answer:**

The Vendor pays the fee. It comes out of the payout, and the Vendor's balance is still reduced by the full amount requested.

Settings: `dokan_withdraw[withdraw_charges][<method>]` stores a `fixed` amount and a `percentage` for each withdraw method. Both default to 0.00. Only methods registered with `apply_charge` = true can carry a charge, which covers PayPal and Bank in Lite (`lite:includes/Withdraw/functions.php::dokan_withdraw_register_methods()`, `::dokan_withdraw_get_chargeable_methods()`, `::dokan_withdraw_get_method_charges()`; field at `lite:includes/Admin/Settings.php::get_settings_fields()`, field `withdraw_charges`). Add-ons that register further methods decide for each one whether a charge applies.

Formula, from `Withdraw::calculate_charge` (`lite:includes/Withdraw/Withdraw.php::calculate_charge()`): charge = fixed + (percentage / 100) × requested amount; receivable = amount − charge. When the request is created, the charge, the receivable amount and the charge settings used are saved into the request's details (`lite:includes/Withdraw/Withdraw.php::create()`). Validation rejects a request whose receivable amount would be negative (`lite:includes/Withdraw/Manager.php::is_valid_approval_request()`).

**Worked example.** Settings: `withdraw_charges[paypal]` = {fixed: 2, percentage: 3}, `withdraw_limit` = 50 (the default), PayPal email set in the Vendor's payment settings, current balance 300.

1. The Vendor requests 200 by PayPal. Validation (`lite:includes/Withdraw/Manager.php::is_valid_approval_request()`): 200 ≤ 300 balance, 200 ≥ 50 minimum, PayPal is one of the Vendor's active methods, the Vendor is enabled for selling. All checks pass.
2. Charge = 2 + 3% × 200 = 2 + 6 = 8.00. Receivable = 200 − 8 = 192.00.
3. The request is saved as pending. The balance is still 300, because pending requests are not deducted.
4. When the admin approves it, `Hooks::update_vendor_balance` writes a credit row for the full amount of 200, not 192 (`lite:includes/Withdraw/Hooks.php::update_vendor_balance()`). The new balance is 300 − 200 = 100.
5. The admin pays the Vendor 192 outside Dokan. The 8 difference stays with the marketplace.

Edge case: the minimum withdraw limit is checked against the gross amount. A request for exactly 50 under these settings passes the limit, costs 2 + 1.50 = 3.50 in charges, and pays the Vendor 46.50.

**Code citations:** `lite:includes/Withdraw/Withdraw.php::calculate_charge()` · `lite:includes/Withdraw/Withdraw.php::create()` · `lite:includes/Withdraw/Manager.php::is_valid_approval_request()` · `lite:includes/Withdraw/Hooks.php::update_vendor_balance()` · `lite:includes/Withdraw/functions.php::dokan_withdraw_get_chargeable_methods()` · `lite:includes/Withdraw/functions.php::dokan_withdraw_get_method_charges()` · `lite:includes/Admin/Settings.php::get_settings_fields()` (field `withdraw_charges`)

**Answering ADR:** [ADR-0061](../0061-the-withdraw-charge-is-a-fixed-fee-plus-a-percentage-deducted-from-the-requested-amount.md), [ADR-0056](../0056-a-withdraw-moves-money-only-when-the-admin-approves-it-and-approval-is-final.md)

**Last eval verdict:** pass (2026-10-22)

### 05-withdraw-Q4

**Question:** What limits apply when a vendor asks for a withdrawal? Is there a minimum or maximum, can they have more than one request open, and what blocks a request?

**Settings assumed:** `dokan_withdraw[withdraw_limit]` default `50`; `dokan_withdraw[withdraw_methods]` default `['paypal']`.

**Expected answer:**

**Minimum.** This depends on `dokan_withdraw[withdraw_limit]` ("Minimum Withdraw Limit"). The settings default is `50` (`lite:includes/Admin/Settings.php::get_settings_fields()`, field `withdraw_limit`). If the option was never saved, the code falls back to 0 (`lite:includes/Withdraw/Manager.php::get_withdraw_limit()`).

- Set to X > 0: the request is rejected with "Withdraw amount must be greater than or equal to X" when the amount is below X (`lite:includes/Withdraw/Manager.php::is_valid_approval_request()`).
- Blank or 0: there is no minimum.

Negative values are refused when settings are saved (`lite:includes/Admin/Settings.php::set_withdraw_limit_value_validation()`).

**Maximum.** There is no separate maximum-withdraw setting. The only ceiling is the Vendor's current withdrawable balance. Amount and balance are compared in whole cents, so withdrawing the exact balance works (`lite:includes/Withdraw/Manager.php::is_valid_approval_request()`).

**One open request at a time.** A Vendor who already has a pending request cannot create another, whether through AJAX or REST (`has_pending_request`, `lite:includes/Withdraw/Manager.php::has_pending_request()`; `lite:includes/Withdraw/Hooks.php::ajax_handle_withdraw_request()`; `lite:includes/REST/WithdrawController.php::create_item()`). A pending request does not lower the displayed balance. The money only leaves the balance when the request is approved (see 05-withdraw-Q5).

**Other checks** in `Manager::is_valid_approval_request` (`lite:includes/Withdraw/Manager.php::is_valid_approval_request()`):

- The amount must not be empty, and negative amounts are refused (`lite:includes/Withdraw/Hooks.php::ajax_handle_withdraw_request()`).
- The method must be one the Vendor has set up in payment settings: a PayPal email, a bank account number, or a Skrill email, plus any methods add-ons supply through `dokan_get_seller_active_withdraw_methods` (`lite:includes/Withdraw/functions.php::dokan_get_seller_active_withdraw_methods()`). The Vendor-facing list is also limited to the methods the admin enabled in `dokan_withdraw[withdraw_methods]`, which defaults to PayPal only (`lite:includes/Admin/Settings.php::get_settings_fields()`, field `withdraw_methods`; `lite:includes/Withdraw/functions.php::dokan_withdraw_get_active_methods()`).
- The Vendor must be enabled for selling (`dokan_is_seller_enabled`).
- The fee must not exceed the amount (see 05-withdraw-Q3).
- Add-ons can add rules through the `dokan_withdraw_is_valid_request` filter.

**Reverse withdrawal** (see Lite ADR 0015): if a Vendor does not pay their reverse-withdrawal balance in time, the admin-chosen failure actions can include "Hide Withdraw Menu", which removes the Withdraw menu from that Vendor's dashboard (`lite:includes/ReverseWithdrawal/Hooks.php::unset_withdraw_menu()`; options at `lite:includes/ReverseWithdrawal/SettingsHelper.php::get_failed_payment_actions()`). The failure action "Make Vendor Status Inactive" disables selling, and that makes the `dokan_is_seller_enabled` check fail for any new request.

**Code citations:** `lite:includes/Withdraw/Manager.php::is_valid_approval_request()` · `lite:includes/Withdraw/Manager.php::has_pending_request()` · `lite:includes/Withdraw/Manager.php::get_withdraw_limit()` · `lite:includes/Admin/Settings.php::get_settings_fields()` (field `withdraw_limit`) · `lite:includes/Admin/Settings.php::set_withdraw_limit_value_validation()` · `lite:includes/Withdraw/Hooks.php::ajax_handle_withdraw_request()` · `lite:includes/REST/WithdrawController.php::create_item()` · `lite:includes/Withdraw/functions.php::dokan_get_seller_active_withdraw_methods()` · `lite:includes/ReverseWithdrawal/Hooks.php::unset_withdraw_menu()` · `lite:includes/ReverseWithdrawal/SettingsHelper.php::get_failed_payment_actions()`

**Answering ADR:** [ADR-0057](../0057-a-withdraw-must-be-at-least-the-minimum-withdraw-limit-and-at-most-the-balance-and-there-is-no-maximum-limit.md), [ADR-0054](../0054-a-vendor-may-have-only-one-pending-withdraw-request-and-a-pending-request-does-not-hold-the-balance.md), [ADR-0055](../0055-a-withdraw-can-use-only-a-method-the-admin-enabled-and-the-vendor-has-filled-in.md), [ADR-0060](../0060-overdue-reverse-withdrawal-debt-can-block-withdraws-but-is-never-deducted-from-the-balance.md)

**Last eval verdict:** pass (2026-10-22)

### 05-withdraw-Q5

**Question:** What happens to a withdrawal request after a vendor submits it? Who approves it, what statuses can it have, and can it be cancelled or reversed?

**Settings assumed:** None.

**Expected answer:**

**Statuses.** A request is stored in the `dokan_withdraw` table with a numeric status: 0 = pending, 1 = approved (`completed` maps to the same code), 2 = cancelled (`Manager::get_status_code` / `get_status_name`, `lite:includes/Withdraw/Manager.php::get_status_code()`, `::get_status_name()`). Every request starts as pending, whether the Vendor created it by AJAX or REST, or an add-on created it (`lite:includes/Withdraw/Hooks.php::ajax_handle_withdraw_request()`; `lite:includes/REST/WithdrawController.php::create_item()`).

**Approval.** Only an administrator or shop manager (`manage_woocommerce`) can approve, either one request at a time with `PUT /withdraw/{id}` or in bulk with `POST /withdraw/batch` (`lite:includes/REST/WithdrawController.php::update_item()`, `::batch_items()`; batch permission in `::batch_items_permissions_check()`). Before approving, the request is checked again with `is_valid_approval_request`. The Vendor must still have enough balance, the amount must meet the minimum, the method must still be active, and the Vendor must still be enabled. A request that is already approved cannot be approved again (`lite:includes/Withdraw/Manager.php::is_valid_approval_request()`). Saving the new status fires `dokan_withdraw_request_approved` (`lite:includes/Withdraw/Withdraw.php::update()`). Lite then writes a single ledger credit row for the full requested amount (`trn_type` `dokan_withdraw`, status `approved`), which lowers the Vendor's balance. If the balance has dropped below the amount by then, no credit row is written, and the code checks for an existing row so the same request is never credited twice (`lite:includes/Withdraw/Hooks.php::__construct()`, `::update_vendor_balance()`). The Vendor receives the "Withdraw Approved" email (`lite:includes/Emails/WithdrawApproved.php::__construct()`, the `dokan_withdraw_request_approved` trigger). Approval does not send money. The admin makes the payment outside Dokan, unless a payment-gateway add-on pays Vendors automatically at order time.

**Cancellation.** Only pending requests can be cancelled. `is_valid_cancellation_request` looks up the request with status = pending and refuses anything else (`lite:includes/Withdraw/Manager.php::is_valid_cancellation_request()`). A Vendor may cancel their own pending request, and the controller forces the status to cancelled because Vendors cannot do anything else to a request. An admin or shop manager can cancel any pending request, one at a time or in bulk (`lite:includes/REST/WithdrawController.php::update_item()`, `::batch_items()`). Cancelling never touches the balance, because a pending request was never deducted. The Vendor receives the "Withdraw Cancelled" email (`lite:includes/Emails/WithdrawCancelled.php::__construct()`, the `dokan_withdraw_request_cancelled` trigger).

**Reversing an approved request.** An approved request cannot be cancelled. Admins (`manage_woocommerce`) can delete any request (`lite:includes/REST/WithdrawController.php::delete_item_permissions_check()`, `::delete_item()`). Deleting only removes the request row and clears the cache (`lite:includes/Withdraw/Withdraw.php::delete()`; `lite:includes/Withdraw/WithdrawCache.php::__construct()`, the `dokan_withdraw_deleted` hook). The "Approve withdraw request" credit in the vendor-balance ledger is left in place, so deleting an approved request does not give the money back to the Vendor's balance.

**Code citations:** `lite:includes/Withdraw/Manager.php::get_status_code()` · `lite:includes/Withdraw/Manager.php::is_valid_cancellation_request()` · `lite:includes/Withdraw/Manager.php::is_valid_approval_request()` · `lite:includes/Withdraw/Hooks.php::update_vendor_balance()` · `lite:includes/Withdraw/Withdraw.php::update()` · `lite:includes/REST/WithdrawController.php::update_item()` · `lite:includes/REST/WithdrawController.php::batch_items()` · `lite:includes/REST/WithdrawController.php::delete_item()` · `lite:includes/Emails/WithdrawApproved.php::__construct()` · `lite:includes/Emails/WithdrawCancelled.php::__construct()`

**Answering ADR:** [ADR-0056](../0056-a-withdraw-moves-money-only-when-the-admin-approves-it-and-approval-is-final.md), [ADR-0059](../0059-only-a-pending-withdraw-can-be-cancelled-and-cancelling-never-changes-the-balance.md)

**Last eval verdict:** pass (2026-10-22)

---

## Vendor lifecycle

### 06-vendor-lifecycle-Q1

**Question:** When someone signs up as a vendor, can they start selling straight away, or does an admin have to approve them first? Is it the same for a brand-new sign-up and for an existing customer who clicks "Become a Vendor"?

**Settings assumed:** Both values of `dokan_selling[new_seller_enable_selling]`: `automatically` (the default, which is also what the legacy `on` and an unsaved option mean) and `manually` (which is also what the legacy `off` means). No extension hooks `dokan_can_enable_selling` or `dokan_new_seller_enable_selling_status`.

**Expected answer:**

It depends on one setting: `dokan_selling[new_seller_enable_selling]` (labelled "Enable Selling" for new Vendors). Dokan reads it through `AdminSettings::get_new_seller_enable_selling_status()` (`lite:includes/Utilities/AdminSettings.php::get_new_seller_enable_selling_status()`). If the option has never been saved it falls back to the legacy value `on`. The legacy value `on` is mapped to `automatically` and `off` is mapped to `manually` (same method), so the effective default is `automatically`. The result passes through the filter `dokan_new_seller_enable_selling_status`, and the list of choices passes through `dokan_new_seller_enable_selling_statuses`, so add-ons can add more choices (`lite:includes/Utilities/AdminSettings.php::get_new_seller_enable_selling_status()`, `::new_seller_enable_selling_statuses()`).

What the setting does:

- `automatically` (the default): the new Vendor is activated. `Vendor::make_active()` writes the user meta `dokan_enable_selling` = `yes` and fires `dokan_vendor_enabled` (`lite:includes/Vendor/Vendor.php::make_active()`).
- `manually`: the Vendor is created without selling enabled. `dokan_enable_selling` stays absent or is set to `no`, and an admin has to switch selling on later, either in WP Admin → Users → Edit User (`lite:includes/Admin/UserProfile.php::save_meta_fields()`) or through the Vendor REST/admin update (`lite:includes/Vendor/Manager.php::update()`).

The same setting applies on every registration path:

1. **The WooCommerce / Dokan registration form with the vendor role.** WordPress fires `user_register`, and Dokan's `dokan_admin_user_register()` activates or deactivates the Vendor according to the setting (`lite:includes/functions.php::dokan_admin_user_register()`, hooked on `user_register` right below it). The form handler only stores the store profile and fires `dokan_new_seller_created` (`lite:includes/Registration.php::save_vendor_info()`). The "publish products directly" (trusted) flag is not set on this path, so the Vendor starts untrusted.
2. **An existing customer using "Become a Vendor" (My Account).** The handler `BecomeAVendor::become_a_seller_form_handler()` (`lite:includes/Frontend/MyAccount/BecomeAVendor.php::become_a_seller_form_handler()`) calls `dokan_user_update_to_seller()`. That function swaps the role to seller, then calls `make_active()` for `automatically` or `make_inactive()` for `manually`, and always sets `dokan_publishing` = `no` (untrusted) (`lite:includes/functions.php::dokan_user_update_to_seller()`). `user_register` does not fire here, because the user already exists.
3. **An admin creates the Vendor (admin UI or REST).** `wp_insert_user` fires `user_register`, so the setting applies first. After that, if the admin sent `enabled=true`, `make_active()` runs, and `trusted=true` sets `dokan_publishing` = `yes` (`lite:includes/Vendor/Manager.php::create()`). Sending `enabled=false` at creation does not switch off a Vendor that the `automatically` setting already activated.

Even with `automatically`, an extension can block activation through the `dokan_can_enable_selling` filter. When that happens, `make_active()` returns without writing the meta (`lite:includes/Vendor/Vendor.php::make_active()`).

What "not enabled" means in practice for a Vendor:

- the dashboard shows a "not enabled" warning (`lite:includes/Dashboard/Templates/Dashboard.php::show_seller_dashboard_notice()`);
- the Vendor cannot add products (`lite:includes/Assets.php::add_product_listing_localized_args()`, `lite:includes/REST/ProductController.php::validation_before_create_item()`);
- withdraw requests are refused (`lite:includes/Withdraw/Manager.php::is_valid_approval_request()`);
- the store is left out of the default "approved" store listing, which requires `dokan_enable_selling` = `yes` (`lite:includes/Vendor/Manager.php::get_vendors()`).

**Code citations:** `lite:includes/Utilities/AdminSettings.php::get_new_seller_enable_selling_status()` · `lite:includes/Utilities/AdminSettings.php::new_seller_enable_selling_statuses()` · `lite:includes/functions.php::dokan_admin_user_register()` (and its `user_register` hook) · `lite:includes/functions.php::dokan_user_update_to_seller()` · `lite:includes/Frontend/MyAccount/BecomeAVendor.php::become_a_seller_form_handler()` · `lite:includes/Registration.php::save_vendor_info()` · `lite:includes/Vendor/Vendor.php::make_active()` · `lite:includes/Vendor/Vendor.php::make_inactive()` · `lite:includes/Vendor/Manager.php::create()` · `lite:includes/Vendor/Manager.php::update()` · `lite:includes/Admin/UserProfile.php::save_meta_fields()` · `lite:includes/Dashboard/Templates/Dashboard.php::show_seller_dashboard_notice()` · `lite:includes/Withdraw/Manager.php::is_valid_approval_request()` · `lite:includes/REST/ProductController.php::validation_before_create_item()` · `lite:includes/Vendor/Manager.php::get_vendors()`

**Answering ADR:** [ADR-0066](../0066-a-new-vendors-selling-is-enabled-automatically-or-left-pending-according-to-the-enable-selling-setting.md), [ADR-0065](../0065-a-customer-becomes-a-vendor-through-become-a-vendor-and-loses-their-previous-roles.md), [ADR-0067](../0067-a-vendor-without-selling-enabled-keeps-the-dashboard-but-cannot-add-products-or-request-a-withdraw.md), [ADR-0071](../0071-enabling-a-vendors-selling-can-be-vetoed-by-an-add-on-but-disabling-cannot.md)

**Last eval verdict:** pass (2026-10-22)

### 06-vendor-lifecycle-Q3

**Question:** If we disable a vendor's selling, what happens to their products? Say the vendor has 230 published products, 5 waiting for review and 3 drafts, and we re-enable them a week later. Which products come back online?

**Settings assumed:** `dokan_product_status_changer_per_page` left at its default of 100; no extension hooks `dokan_can_enable_selling`; no manual status changes while the Vendor is disabled; the Action Scheduler queue runs.

**Expected answer:**

Disabling selling (Edit User checkbox, Vendor REST update, or `dokan()->vendor->deactivate()`) calls `Vendor::make_inactive()`. That method sets `dokan_enable_selling` = `no`, queues a background status change with the task type `change_status`, and fires `dokan_vendor_disabled` (`lite:includes/Vendor/Vendor.php::make_inactive()`, `lite:includes/Vendor/Manager.php::deactivate()`).

**Which products are picked.** `ChangeProductStatus::get_products()` selects only the Vendor's products with status `publish` for the `change_status` task, and only products with status `pending` for the `revert` task. Every WooCommerce product type is included except `product_pack` (`lite:includes/Vendor/ChangeProductStatus.php::get_products()`).

**How the work is queued.** `add_to_queue()` reads the product IDs straight away, 100 per page by default (filter `dokan_product_status_changer_per_page`), and schedules one Action Scheduler job, `dokan_product_status_changer_async`, for each page (`lite:includes/Abstracts/ProductStatusChanger.php::$per_page`, `::add_to_queue()`).

**What each job does to a product.** It sets the status to `pending` and stores the old status in the product meta `_dokan_previous_status` (`lite:includes/Abstracts/ProductStatusChanger.php::change_status()`).

**Worked example** (default page size of 100):

- **Disable.** The query matches the 230 published products only, so 3 jobs are queued (100 + 100 + 30). When they run, all 230 products become `pending` with `_dokan_previous_status` = `publish`. The 5 products that were already pending and the 3 drafts are not selected, so they are left alone and get no meta. The storefront now shows none of the Vendor's products, and the shop has 235 pending plus 3 draft.
- **While disabled.** The Vendor sees the "not enabled" notice (`lite:includes/Dashboard/Templates/Dashboard.php::show_seller_dashboard_notice()`), cannot create products (`lite:includes/REST/ProductController.php::validation_before_create_item()`, `lite:includes/Assets.php::add_product_listing_localized_args()`) and cannot request withdrawals (`lite:includes/Withdraw/Manager.php::is_valid_approval_request()`). The store also drops out of the default "approved" store list (`lite:includes/Vendor/Manager.php::get_vendors()`).
- **Re-enable.** `make_active()` sets `dokan_enable_selling` = `yes`, queues the `revert` task and fires `dokan_vendor_enabled` (`lite:includes/Vendor/Vendor.php::make_active()`). The revert query matches all 235 pending products, so 3 jobs are queued (100 + 100 + 35). For each product, `revert()` restores `_dokan_previous_status` and deletes the meta. When a product has no stored previous status, `revert()` returns without changing it (`lite:includes/Abstracts/ProductStatusChanger.php::revert()`).
- **Result:** the 230 products come back as `publish`. The 5 products that were pending before the Vendor was disabled stay `pending`, so an admin still has to review them. The 3 drafts stay drafts.

Edge cases:

- If an extension blocks re-activation through `dokan_can_enable_selling`, the revert job is never queued and the 230 products stay pending (`lite:includes/Vendor/Vendor.php::make_active()`).
- If an admin changes one of those products by hand while the Vendor is disabled (for example publishes it), the product is no longer `pending` when the Vendor is re-enabled, so the revert query does not pick it up.
- The status change runs in the background, so the products only move once the Action Scheduler queue has run.
- Within `add_to_queue()`, the branch that schedules `dokan_clear_product_cache_async` sits behind a while condition that already stops on an empty page, so in practice that branch is not reached (`lite:includes/Abstracts/ProductStatusChanger.php::add_to_queue()`).

**Code citations:** `lite:includes/Vendor/Vendor.php::make_inactive()` · `lite:includes/Vendor/Vendor.php::change_product_status()` · `lite:includes/Vendor/Vendor.php::make_active()` · `lite:includes/Vendor/Manager.php::deactivate()` · `lite:includes/Vendor/ChangeProductStatus.php::get_products()` · `lite:includes/Abstracts/ProductStatusChanger.php::add_to_queue()` · `lite:includes/Abstracts/ProductStatusChanger.php::change_status()` · `lite:includes/Abstracts/ProductStatusChanger.php::revert()` · `lite:includes/Dashboard/Templates/Dashboard.php::show_seller_dashboard_notice()` · `lite:includes/Withdraw/Manager.php::is_valid_approval_request()` · `lite:includes/Vendor/Manager.php::get_vendors()`

**Answering ADR:** [ADR-0070](../0070-disabling-a-vendor-puts-their-published-products-into-pending-review-and-re-enabling-restores-only-those.md), [ADR-0067](../0067-a-vendor-without-selling-enabled-keeps-the-dashboard-but-cannot-add-products-or-request-a-withdraw.md)

**Last eval verdict:** pass (2026-10-22)

---

## Products

### 07-products-Q3

**Question:** When a vendor picks a sub-category for a product, which categories does the product actually end up in? Can a vendor pick more than one category?

**Settings assumed:** `dokan_any_category_selection` = `off` (default) versus `on`; `product_category_style` = `single` (the default, and the only value on Lite alone) versus `multiple` (only when an add-on provides the setting).

**Expected answer:**

Two settings in the `dokan_selling` option control this.

**A) `dokan_selling[dokan_any_category_selection]`** ("Select any category", default `off`). `Helper::set_object_terms_from_chosen_categories()` always stores what the Vendor picked in post meta `chosen_product_cat`. The `product_cat` terms it then assigns depend on this setting:

- `off` (default): for each chosen category, it adds every ancestor from `get_ancestors(..., 'product_cat')` plus the category itself, removes duplicates (`array_unique`), and assigns the result.
- `on`: only the chosen categories are assigned. No ancestors are added.

Worked example. The tree is Men (id 10) > Clothing (id 20) > T-Shirts (id 30). The Vendor picks T-Shirts.

- Setting `off`: `get_ancestors(30)` returns [20, 10], merged with [30], so the product gets 3 categories: {20, 10, 30}. `chosen_product_cat` = [30].
- Setting `on`: the product gets 1 category: {30}. `chosen_product_cat` = [30].

**B) `dokan_selling[product_category_style]`**, read by `Helper::product_category_selection_is_single()`. It defaults to `single`. Lite registers no admin field for it, so on Lite alone it is always `single`; an add-on can provide the Single/Multiple choice.

- `single`: the classic edit form keeps only the first chosen category (`reset()`). REST product create rejects more than one category with error `dokan_product_category_no_more_one`. Every product must have a category; REST returns `dokan_product_category` when none is given.
- `multiple`: all chosen categories are kept. Example with setting A `off`: the Vendor picks T-Shirts (30) and Shoes (40, child of Men 10). Merging [20, 10, 30] and [10, 40] gives 4 unique categories: {10, 20, 30, 40}. With setting A `on`, the product gets 2 categories: {30, 40}.

**Code citations:** `lite:includes/ProductCategory/Helper.php::product_category_selection_is_single()` · `lite:includes/ProductCategory/Helper.php::is_any_category_selection_enabled()` · `lite:includes/ProductCategory/Helper.php::set_object_terms_from_chosen_categories()` · `lite:includes/Admin/Settings.php::get_settings_fields()` (field `dokan_any_category_selection`) · `lite:includes/Dashboard/Templates/Products.php::handle_product_update()` · `lite:includes/REST/ProductController.php::validation_before_create_item()` · `lite:includes/Product/functions.php::dokan_save_product()`

**Answering ADR:** [ADR-0083](../0083-choosing-a-subcategory-also-assigns-its-parent-categories-unless-any-category-selection-is-on.md), [ADR-0080](../0080-a-vendor-product-needs-a-category-and-single-category-mode-keeps-only-one.md)

**Last eval verdict:** pass (2026-10-22)

---

### 07-products-Q4

**Question:** When I approve a vendor's pending product, does the vendor get an e-mail? Does it matter whether I publish it in WP Admin, the new admin dashboard or through the REST API, and what happens when I enable a disabled vendor again?

**Settings assumed:** "Dokan Pending Product Published" e-mail enabled (default).

**Expected answer:**

Approval is WordPress publishing: moving the product from `pending` to `publish`. `Product\Hooks::send_notification_on_product_publish()` listens to WordPress's `pending_to_publish` transition and, for a `product`, fires `dokan_pending_product_published_notification( $post, $seller )` with the post author as the Vendor. The `ProductPublished` e-mail listens to that action and e-mails the Vendor.

- **Where it is published does not matter.** `Product\Hooks` is a common service loaded on every request, so the Vendor gets one e-mail whether the Store Admin publishes in the WP Admin product editor or quick edit, the React admin dashboard, a REST call (for example `PUT wc/v3/products/{id}` with `status: publish`), WP-CLI or a cron job.
- **No e-mail when the Vendor publishes their own product.** If `dokan_get_current_user_id()` (Vendor Staff resolve to their Vendor) equals the post author, the notification is skipped: a Vendor with Direct Publishing publishing their own pending product, or their Staff doing it, is not an approval.
- **No e-mail when a disabled Vendor is enabled again.** Re-enabling restores the Vendor's products from `pending` to `publish` through the background status job (ADR-0070). Its `dokan_product_status_revert_before_save` / `_after_save` hooks mark the product being restored, and the notification is skipped for it, so the Vendor does not get one e-mail per product.
- **No e-mail without the `pending_to_publish` transition**: a draft published directly, or a scheduled (`future`) product going live.
- **Once per approval**, not once per product: a product that goes back to `pending` and is published again sends the Vendor another e-mail.

**Code citations:** `lite:includes/Product/Hooks.php::__construct()` · `lite:includes/Product/Hooks.php::send_notification_on_product_publish()` · `lite:includes/Product/Hooks.php::start_status_revert()` · `lite:includes/Product/Hooks.php::end_status_revert()` · `lite:includes/Abstracts/ProductStatusChanger.php::revert()` · `lite:includes/Emails/ProductPublished.php::__construct()` · `lite:includes/functions.php::dokan_get_current_user_id()` · `lite:includes/DependencyManagement/Providers/CommonServiceProvider.php::$services`

**Answering ADR:** [ADR-0078](../0078-a-pending-vendor-product-goes-live-only-when-a-store-admin-publishes-it-and-each-side-is-emailed-once.md), [ADR-0070](../0070-disabling-a-vendor-puts-their-published-products-into-pending-review-and-re-enabling-restores-only-those.md)

**Last eval verdict:** pass (2026-12-15).

---

## Coupons

### 08-coupons-Q1

**Question:** A customer has products from two different vendors in the cart. Can they still use a coupon, or does it fail because the cart is mixed?

**Settings assumed:** No global Dokan setting is involved; the behaviour depends only on the coupon's `discount_type`.

**Expected answer:**

It depends on the coupon's discount type, which is a per-coupon setting (the WooCommerce `discount_type` field). Dokan has no global marketplace option that changes this rule.

**Branch 1: `fixed_cart`** ("Fixed cart discount"). If the cart holds products from more than one Vendor, the coupon is rejected with "This coupon is invalid for multiple vendors." Dokan Lite hooks `woocommerce_coupon_is_valid` (`lite:includes/Order/Hooks.php::__construct()`). `Hooks::ensure_coupon_is_valid` resolves the Vendor of every product line in the cart or order through `dokan_get_vendor_by_product( $id, true )`, removes duplicates, and throws when the type is `fixed_cart` and more than one distinct Vendor is found (`lite:includes/Order/Hooks.php::ensure_coupon_is_valid()`). The count covers every line in the cart, not only the lines the coupon would discount. A fixed cart coupon therefore fails as soon as any other Vendor's product (or a product sold by the admin store) is added. The check also runs when a coupon is applied to an existing order, because it reads `WC_Discounts::get_items()`.

**Branch 2: `percent`** ("Percentage discount") **or `fixed_product`** ("Fixed product discount"). These types are allowed in a mixed cart. WooCommerce works out the discount line by line (`wc:includes/class-wc-discounts.php::apply_coupon_percent()` for percent and `::apply_coupon_fixed_product()` for fixed product), so each discount belongs to a single product and therefore to a single Vendor. Which lines actually get the discount follows the coupon's own WooCommerce restrictions (products, categories, exclusions, minimum spend and so on). In Lite, the only Dokan-specific check is the fixed cart rule above. After Lite's own check, the result goes through the `dokan_coupon_is_valid` filter (`lite:includes/Order/Hooks.php::ensure_coupon_is_valid()`), which add-ons can use to add further rules.

Note: the docblock above `ensure_coupon_is_valid` says the method checks that an admin product is in the cart (`lite:includes/Order/Hooks.php::ensure_coupon_is_valid()`, its docblock). The code does not do this. The only rule it enforces is the fixed cart / multiple Vendor rule.

**Code citations:** `lite:includes/Order/Hooks.php::__construct()` (the `woocommerce_coupon_is_valid` hook) · `lite:includes/Order/Hooks.php::ensure_coupon_is_valid()` (body, `dokan_coupon_is_valid` filter and docblock) · `wc:includes/class-wc-discounts.php::apply_coupon_percent()` · `wc:includes/class-wc-discounts.php::apply_coupon_fixed_product()`

**Answering ADR:** [ADR-0089](../0089-a-fixed-cart-coupon-can-be-used-only-when-every-product-in-the-cart-comes-from-one-vendor.md)

**Last eval verdict:** pass (2026-10-22)

### 08-coupons-Q3

**Question:** A customer uses a 10% coupon on an order with $100 from Vendor A and $50 from Vendor B. How much discount ends up on each vendor's order?

**Settings assumed:** Coupon `SAVE10`, type `percent`, amount 10, no product restrictions; one coupon only; no tax and no shipping; `woocommerce_calc_discounts_sequentially` = `no` (default); no `limit_usage_to_x_items`. Vendor A: 1 × $100. Vendor B: 2 × $25.

**Expected answer:**

Each Vendor's Suborder gets exactly the discount WooCommerce calculated for that Vendor's own product lines. Vendor A gets $10 and Vendor B gets $5. The discount is not spread evenly or pro-rated afresh across Suborders.

The code path:

1. **Cart.** WooCommerce works out a percentage discount per line: floor(price × 10%) in cents (`wc:includes/class-wc-discounts.php::apply_coupon_percent()`). Vendor A has one product at $100, so the discount is $10. Vendor B has two products at $25 each (line price $50), so the discount is $5. The total is $15. WooCommerce's remainder check also gives round(150 × 10%) = 15, so there is no leftover to redistribute (the `apply_coupon_remainder()` call at the end of `wc:includes/class-wc-discounts.php::apply_coupon_percent()`). Dokan Lite's `Vendor\Coupon::intercept_wc_coupon` sits on `woocommerce_coupon_get_apply_quantity` (`lite:includes/Vendor/Coupon.php::__construct()`, `::intercept_wc_coupon()`). It re-applies the coupon on a clone and reads `WC_Discounts::get_discounts()`, which returns currency units rather than cents (`wc:includes/class-wc-discounts.php::get_discounts()`). It stores the result on each cart line under `_dokan_coupon_info[SAVE10]`. Line A gets discount 10, per_qty_amount 10 and quantity 1. Line B gets discount 5, per_qty_amount 2.5 and quantity 2. The coupon's commission meta is stored with them (`lite:includes/Vendor/Coupon.php::save_coupon_data_to_cart_item()`).
2. **Checkout.** `add_coupon_info_to_order_item` copies `_dokan_coupon_info` onto each parent-order line item (`lite:includes/Vendor/Coupon.php::__construct()`, `::add_coupon_info_to_order_item()`). The parent order has subtotal 150, discount 15 and total 135. Its line totals are 90 for A and 45 for B.
3. **Splitting.** `Order\Manager::create_sub_order` builds one Suborder per Vendor (`lite:includes/Order/Manager.php::create_sub_order()`). `create_line_items` copies each line's subtotal and its already-discounted total (`set_total( $item->get_total() )`), together with all item meta, including `_dokan_coupon_info` (`lite:includes/Order/Manager.php::create_line_items()`). `create_coupons` then adds up `_dokan_coupon_info[code]['discount']` across the Suborder's lines, for codes that are present on the parent. It adds one coupon line item per code with that amount and `discount_tax` hard-coded to 0 (`lite:includes/Order/Manager.php::create_coupons()`).
4. **Totals.** The Suborder's `calculate_totals()` does not re-apply the coupon. It sets discount_total = line subtotal − line total (`wc:includes/abstracts/abstract-wc-order.php::calculate_totals()`).

Result:

- Suborder A: subtotal 100, coupon line SAVE10 = 10, discount_total 10, total 90.
- Suborder B: subtotal 50, coupon line SAVE10 = 5, discount_total 5, total 45.

The Suborders add up to 135, which matches the parent.

If a Vendor's lines received no discount (for example, they are excluded by the coupon's product restrictions), that Suborder gets no coupon line at all. A fixed cart coupon could not have been used here, because the cart has two Vendors (08-coupons-Q1).

Edge cases:

- With several coupons stacked on one line, `add_coupon_info_to_order_item` caps the combined recorded discount at product price × quantity. Coupons processed after the cap is reached are recorded as 0 for that line (`lite:includes/Vendor/Coupon.php::add_coupon_info_to_order_item()`).
- If an admin later applies a coupon to a parent order that has Suborders, it is also applied to every Suborder that lacks it (`lite:includes/Vendor/Coupon.php::apply_coupon_to_child_orders()`). The parent's line items get a `_dokan_coupon_info` record for that coupon (`lite:includes/Vendor/Coupon.php::save_coupon_data_to_order_item()`), but the Suborders' line items do not. `intercept_wc_coupon` detaches itself from `woocommerce_coupon_get_apply_quantity` before it fires `dokan_wc_coupon_applied`, and the Suborders receive the coupon inside that action, so nothing records their per-line share (`lite:includes/Vendor/Coupon.php::intercept_wc_coupon()`, `::apply_coupon_to_child_orders()`). Suborder lines carry a record only for coupons used at checkout, where it is copied from the parent lines.
- Removing a coupon line removes that coupon's record from the same order's lines (`lite:includes/Vendor/Coupon.php::__construct()`, `::remove_coupon_info_from_order_item()`, `::remove_coupon_discount_from_items()`). On a parent order it also removes the coupon from each Suborder that has it (the parent-order branch of `lite:includes/Vendor/Coupon.php::remove_coupon_info_from_order_item()`, `::remove_coupon_from_child_orders()`). On a Suborder it also removes the record from the parent lines of the same products, but only for products whose Suborder line had a record (the Suborder branch of `lite:includes/Vendor/Coupon.php::remove_coupon_info_from_order_item()`). For a coupon added after checkout, removing it from a Suborder therefore leaves the parent's records in place. This path never removes the parent's own coupon line.

How the $10 and $5 are then charged in commission (the Vendor bears it, the admin bears it, or it is shared) is the rule in ADR 0025.

**Code citations:** `wc:includes/class-wc-discounts.php::apply_coupon_percent()` · `wc:includes/class-wc-discounts.php::get_discounts()` · `lite:includes/Vendor/Coupon.php::intercept_wc_coupon()` · `lite:includes/Vendor/Coupon.php::save_coupon_data_to_cart_item()` · `lite:includes/Vendor/Coupon.php::add_coupon_info_to_order_item()` · `lite:includes/Order/Manager.php::create_sub_order()` · `lite:includes/Order/Manager.php::create_line_items()` · `lite:includes/Order/Manager.php::create_coupons()` · `wc:includes/abstracts/abstract-wc-order.php::calculate_totals()` · `lite:includes/Vendor/Coupon.php::save_coupon_data_to_order_item()` · `lite:includes/Vendor/Coupon.php::apply_coupon_to_child_orders()`, `::remove_coupon_from_child_orders()` · `lite:includes/Vendor/Coupon.php::remove_coupon_info_from_order_item()`, `::remove_coupon_discount_from_items()`

**Answering ADR:** [ADR-0087](../0087-a-coupon-discount-is-split-across-suborders-exactly-as-woocommerce-allocated-it-to-each-line-item.md), [ADR-0086](../0086-a-coupon-added-to-or-removed-from-a-parent-order-is-mirrored-onto-its-suborders.md), [ADR-0025](../0025-coupon-discounts-reduce-commission-according-to-who-funds-the-coupon.md)

**Last eval verdict:** pass (2026-10-22). Edge cases corrected on 2026-11-19: a coupon added to a parent order after checkout is applied to the Suborders without a per-line `_dokan_coupon_info` record on their items. Re-run recommended.

### 08-coupons-Q4

**Question:** A coupon has a usage limit. If a customer buys from three vendors in one checkout with that coupon, does that use up one use or several?

**Settings assumed:** Coupon with `usage_limit` set (WooCommerce coupon field); Suborder status whitelist unfiltered; parent order moves from pending to processing on payment.

**Expected answer:**

Dokan Lite adds no coupon-usage logic of its own. Validation and counting are WooCommerce's, and they run per WooCommerce order. Each Dokan Suborder is a full WooCommerce order.

**Validation happens once, against the whole cart.** When the coupon is applied, WooCommerce checks `usage_count < usage_limit` (`wc:includes/class-wc-discounts.php::validate_coupon_usage_limit()`) and the per-customer limit (`::validate_coupon_user_usage_limit()`) a single time for the cart. A coupon with one use left is therefore accepted for a cart from any number of Vendors.

**Counting happens per order.** WooCommerce records a use for every coupon code on an order when that order moves into pending, on-hold, processing or completed. It undoes the use on cancelled, failed or trash. A per-order flag (`_recorded_coupon_usage_counts`) ensures each order is counted only once (`wc:includes/wc-order-functions.php::wc_update_coupon_usage_counts()`). `increase_usage_count( $used_by, $order )` increments the global count and also the per-user record (same function).

**Dokan copies the coupon onto Suborders.** `Order\Manager::create_coupons` adds a coupon line item with the same code to every Suborder whose lines carry a share of that coupon's discount (`lite:includes/Order/Manager.php::create_coupons()`). At creation the Suborder's status is set from empty to the parent's status. WooCommerce fires no status-transition hook for a change from an empty status (`wc:includes/class-wc-order.php::set_status()`). When the parent later changes status, for example pending to processing after payment, `Order\Hooks::on_order_status_change` calls `update_status()` on each Suborder (`lite:includes/Order/Hooks.php::on_order_status_change()`). The Suborder whitelist allows any change from pending (`lite:includes/Order/Hooks.php::is_status_change_allowed()`). That is a real transition, so `woocommerce_order_status_processing` fires for the Suborder (`wc:includes/class-wc-order.php::status_transition()`) and `wc_update_coupon_usage_counts` runs for it.

Following the code, one checkout therefore records 1 use for the parent plus 1 for each Suborder that received part of the discount. With three Vendors who all received a discount, that is 4 uses, and the per-customer count rises by the same amount. Suborders of Vendors whose products got no discount carry no coupon line and add nothing. Example: a coupon has `usage_limit` 5 and `usage_count` 2. It is accepted for the three-vendor cart, because 2 < 5. After payment the count is 2 + 1 + 3 = 6. This is the code-path result, and no Dokan code excludes Suborders from WooCommerce's counter. Confirm it on a staging order before quoting it to a merchant.

No global Dokan setting changes this. A coupon restricted to one Vendor's products only discounts that Vendor's lines, so it normally lands on the parent and one Suborder, which records 2 uses for that checkout.

**Code citations:** `wc:includes/class-wc-discounts.php::validate_coupon_usage_limit()` · `wc:includes/class-wc-discounts.php::validate_coupon_user_usage_limit()` · `wc:includes/wc-order-functions.php::wc_update_coupon_usage_counts()` · `lite:includes/Order/Manager.php::create_coupons()` · `wc:includes/class-wc-order.php::set_status()` · `wc:includes/class-wc-order.php::status_transition()` · `lite:includes/Order/Hooks.php::on_order_status_change()` · `lite:includes/Order/Hooks.php::is_status_change_allowed()`

**Answering ADR:** [ADR-0088](../0088-a-coupon-used-on-a-multi-vendor-order-counts-one-use-for-the-order-and-one-for-each-suborder.md)

**Last eval verdict:** pass (2026-10-22)

---

## Shipping

### 09-shipping-Q1

**Question:** A customer buys from two vendors in one checkout on a Dokan Lite site with no shipping add-on. The admin has a single WooCommerce Flat rate method. How much shipping does the customer pay, and why is it different from a normal WooCommerce store?

**Settings assumed:** No Dokan add-on has taken over the shipping split; admin zone Flat rate cost `5 + 2 * [qty]`; no shipping classes; no coupons.

**Expected answer:**

On a Lite-only site Dokan replaces WooCommerce's single cart package with one shipping package per Vendor. It does this through the `woocommerce_cart_shipping_packages` filter, and only when no add-on has announced itself through `dokan_is_pro_exists` (`lite:includes/Shipping/Hooks.php::__construct()`). `Hooks::split_shipping_packages` (`lite:includes/Shipping/Hooks.php::split_shipping_packages()`) loops over the cart, skips virtual items, groups the rest by the product's `post_author` (the Vendor), and builds one package per Vendor with that Vendor's items, `contents_cost` = the sum of their `line_total` (after discount), the cart coupons, `seller_id` and the customer's destination. The result can be changed through the `dokan_cart_shipping_packages` filter (at the end of the same method). WooCommerce then runs every method in the matching admin zone once per package, so a Flat rate is charged once for each Vendor package. Lite has no Vendor-level shipping methods; the admin's WooCommerce zone methods apply to every Vendor's package. Each package is labelled "Shipping: <store name>" through `Hooks::change_shipping_pack_name`, which also exposes the `dokan_shipping_package_name` filter (`lite:includes/Shipping/Hooks.php::change_shipping_pack_name()`).

**Worked example.** One admin zone matches the customer, with Flat rate cost = `5 + 2 * [qty]`; no shipping classes; no coupons. Cart: Vendor A, 1 × 50.00 (physical); Vendor B, 2 × 20.00 (physical); Vendor B also adds 1 virtual e-book.

- Package A: qty 1, so the Flat rate evaluates to 5 + 2 × 1 = 7.00 (`WC_Shipping_Flat_Rate::calculate_shipping` evaluates the cost with qty = package item quantity and cost = package `contents_cost`, `wc:includes/shipping/flat-rate/class-wc-shipping-flat-rate.php::calculate_shipping()`, `::evaluate_cost()`).
- Package B: the e-book is left out because it is virtual (the virtual-item skip in `lite:includes/Shipping/Hooks.php::split_shipping_packages()`), so qty is 2 and the rate is 5 + 2 × 2 = 9.00.
- The customer pays 7.00 + 9.00 = **16.00** in shipping. On stock WooCommerce the cart would be a single package with qty 3, giving 5 + 2 × 3 = 11.00.

With a plain fixed cost of 10, the customer would pay 10 per Vendor, so 20.00 for two Vendors.

What changes this: an add-on that announces itself through `dokan_is_pro_exists` stops Lite from registering these hooks (`lite:includes/Shipping/Hooks.php::__construct()`) and is expected to provide its own split.

**Code citations:** `lite:includes/Shipping/Hooks.php::__construct()` · `lite:includes/Shipping/Hooks.php::split_shipping_packages()` · `lite:includes/Shipping/Hooks.php::change_shipping_pack_name()` · `wc:includes/shipping/flat-rate/class-wc-shipping-flat-rate.php::calculate_shipping()`

**Answering ADR:** [ADR-0094](../0094-the-cart-is-split-into-one-shipping-package-per-vendor-and-virtual-items-get-no-package.md), [ADR-0092](../0092-in-dokan-lite-every-vendor-package-is-charged-the-stores-own-woocommerce-shipping-rates-separately.md)

**Last eval verdict:** pass (2026-10-22)

### 09-shipping-Q4

**Question:** After a multi-vendor order is placed, where does each vendor's shipping charge end up? Does the vendor's suborder show only their own shipping?

**Settings assumed:** Multi-vendor order (2 Vendors); same cart as 09-shipping-Q1.

**Expected answer:**

Yes. Every shipping line on the parent order is tagged with the Vendor whose package it came from, and each Suborder receives only its own Vendor's lines.

1. **Tagging at checkout.** When WooCommerce creates the order's shipping items, Dokan hooks `woocommerce_checkout_create_order_shipping_item` and stores the package's `seller_id` as the `seller_id` item meta (`Hooks::add_shipping_pack_meta`, `lite:includes/Shipping/Hooks.php::__construct()`, `::add_shipping_pack_meta()`). Because there is one package per Vendor (see 09-shipping-Q1), the parent order has one shipping line per Vendor, each labelled "Shipping: <store name>" (`lite:includes/Shipping/Hooks.php::change_shipping_pack_name()`).
2. **Splitting.** `Order\Manager::maybe_split_orders` creates Suborders only when the order has more than one Vendor. With a single Vendor, no Suborder is made: the order is stamped with `_dokan_vendor_id` and keeps its own shipping line (`lite:includes/Order/Manager.php::maybe_split_orders()`). For each Suborder, `Manager::create_shipping` (`lite:includes/Order/Manager.php::create_shipping()`) reads the parent's shipping items and keeps those whose `seller_id` meta equals the Suborder's Vendor. Add-ons can change this through the `dokan_shipping_methods` filter (same method; the old `dokan_shipping_method` filter is deprecated since 3.7.19). It then clones each matching line onto the Suborder and sets the Suborder's shipping total to the sum of those lines. If no line matches, for example because the Vendor's items were all virtual, the Suborder gets no shipping (the empty-match early return in the same method). The shipping tax total for the Vendor's order is summed from those same lines (`lite:includes/Order/Manager.php::create_taxes()`).

Example, continuing 09-shipping-Q1: the parent order carries "Shipping: Store A" 7.00 (`seller_id` = A) and "Shipping: Store B" 9.00 (`seller_id` = B), for a parent shipping total of 16.00. Suborder A gets one 7.00 line and a `shipping_total` of 7.00; Suborder B gets one 9.00 line and a `shipping_total` of 9.00. The parent order keeps both lines; parent orders are not the place where Vendor shipping is tracked.

There are no admin settings for this placement; it always follows the `seller_id` tag. Who earns the shipping money (the Vendor or the admin) is a separate rule (see ADR 0035).

**Code citations:** `lite:includes/Shipping/Hooks.php::__construct()` · `lite:includes/Shipping/Hooks.php::add_shipping_pack_meta()` · `lite:includes/Order/Manager.php::maybe_split_orders()` · `lite:includes/Order/Manager.php::create_shipping()` · `lite:includes/Order/Manager.php::create_taxes()`

**Answering ADR:** [ADR-0091](../0091-each-shipping-line-belongs-to-one-vendor-and-a-suborder-receives-only-its-own-vendors-shipping-lines.md)

**Last eval verdict:** pass (2026-10-22)

---

## Reports

### 10-reports-analytics-Q1

**Question:** Which orders actually count in a vendor's analytics and in the marketplace analytics? Do pending, failed or cancelled orders show up, and could a multi-vendor order be counted twice?

**Settings assumed:** `woocommerce_excluded_report_order_statuses` at its WooCommerce default (pending, failed, cancelled) unless a branch says otherwise.

**Expected answer:**

It depends on WooCommerce's "Excluded report order statuses" setting. Dokan does not keep its own status list for the modern analytics; it reuses WooCommerce's.

The setting is `woocommerce_excluded_report_order_statuses` (WooCommerce → Analytics → Settings). By default it excludes pending, failed and cancelled. `auto-draft` and `trash` are always excluded on top of whatever is saved (`wc:src/Admin/API/Reports/DataStore.php::get_excluded_report_order_statuses()`; the defaults appear in `wc:src/Internal/Admin/Settings.php::add_settings()`, field `woocommerce_excluded_report_order_statuses`). Dokan's own SQL helpers read the same option with the same default, and they also always exclude `checkout-draft`. Their result passes through `woocommerce_analytics_excluded_order_statuses` and then `dokan_analytics_excluded_order_statuses` (`lite:includes/Utilities/ReportUtil.php::get_exclude_order_statuses()`).

How each choice plays out:

- **Default (pending, failed, cancelled excluded):** processing, on-hold, completed, refunded and any custom statuses are counted.
- **The admin adds a status, for example on-hold:** those orders disappear from every report total.
- **The admin removes a status, for example cancelled:** cancelled orders start counting.

The same rule is applied in WooCommerce Analytics, both in wp-admin and in the Vendor dashboard (because Dokan joins `dokan_order_stats` onto WooCommerce's query and does not change the status logic), in the Lite admin-dashboard sales chart (`lite:includes/Models/DataStore/VendorOrderStatsStore.php::get_sales_chart_data()`) and in the Lite admin-dashboard "active vendors" count (`lite:includes/Models/DataStore/VendorOrderStatsStore.php::get_active_vendors_count()`). Two exceptions apply no excluded-status filter: the admin-dashboard "top performing vendors" query applies no status filter at all (`lite:includes/Models/DataStore/VendorOrderStatsStore.php::get_top_performing_vendors()`), and the "Total Orders" tile uses its own fixed status list (see below).

**Double counting.** Each order and refund gets an `order_type` in `dokan_order_stats` (the `DOKAN_*` constants in `lite:includes/Analytics/Reports/OrderType.php`, assigned in `lite:includes/Analytics/Reports/Orders/Stats/DataStore.php::update()`). WooCommerce Analytics queries are then limited to the Vendor-level order types (`BaseQueryFilter::add_where_subquery`, `lite:includes/Analytics/Reports/BaseQueryFilter.php::add_where_subquery()`, `::get_order_and_refund_types_to_include()`):

- single-vendor orders
- Suborders
- Suborder refunds and single-order refunds
- advertisement and subscription orders

Multi-vendor parent orders (type 0) and parent refunds (type 3) are therefore left out.

`should_filter_by_vendor_id()` always returns true (`lite:includes/Analytics/Reports/BaseQueryFilter.php::should_filter_by_vendor_id()`), so this applies to the admin as well. The admin sees the sum of all Suborders, not the parent order. The admin can narrow the report with the `sellers` query parameter, while a Vendor is always locked to their own ID (`lite:includes/Analytics/Reports/BaseQueryFilter.php::get_vendor_id()`).

**Exceptions: three Lite admin-dashboard figures do count parent orders.** They run their own queries and do not apply the Vendor-level order-type filter above:

- **Sales chart.** It sums every order type, so a multi-vendor checkout appears twice: once as the parent row and once as its Suborders. Total sales, net sales, Commission and order count are all affected. Rows with `total_sales` of 0 or less, which includes every refund row, are left out (`lite:includes/Models/DataStore/VendorOrderStatsStore.php::get_sales_chart_data()`; `lite:includes/REST/AdminDashboardStatsController.php::get_sales_chart()`). See ADR 0102.
- **"Total Orders" tile.** It counts every `shop_order` in completed, processing, on-hold or refunded status, with no Vendor or type filter, so a multi-vendor checkout counts as 1 + the number of Vendors. This status list is fixed in code and ignores the excluded-statuses setting (`lite:includes/REST/AdminDashboardStatsController.php::get_all_time_stats()`; `lite:includes/Order/Manager.php::all()`). See ADR 0103.
- **"Top performing vendors" list.** It groups rows by `vendor_id` with no order-type or status filter. Parent rows are stored with `vendor_id` 0 (`lite:includes/Analytics/Reports/Orders/Stats/DataStore.php::get_vendor_id_from_order()`), so they form their own group, which can take one of the five slots before the controller drops it; fewer than five Vendors may then be listed. Refund rows also add to a Vendor's order count (`lite:includes/Models/DataStore/VendorOrderStatsStore.php::get_top_performing_vendors()`; `lite:includes/REST/AdminDashboardStatsController.php::get_top_performing_vendors()`). See ADR 0112.

The order count includes only non-refund types (single orders and Suborders). Refund rows are not counted as orders (`lite:includes/Analytics/Reports/Orders/Stats/QueryFilter.php::modify_admin_report_columns()`, `lite:includes/Analytics/Reports/OrderType.php::get_vendor_order_types_excluding_refunds()`).

**When WooCommerce Analytics is turned off.** The old Lite dashboard sales overview does not use the setting. It uses a fixed list of completed, processing and on-hold, which can be changed only through the `woocommerce_reports_order_statuses` filter (`lite:includes/reports.php::dokan_get_order_report_data()`).

**Code citations:** `wc:src/Admin/API/Reports/DataStore.php::get_excluded_report_order_statuses()` · `wc:src/Internal/Admin/Settings.php::add_settings()` · `lite:includes/Utilities/ReportUtil.php::get_exclude_order_statuses()` · `lite:includes/Analytics/Reports/BaseQueryFilter.php::add_where_subquery()` · `lite:includes/Analytics/Reports/BaseQueryFilter.php::should_filter_by_vendor_id()` · `lite:includes/Analytics/Reports/BaseQueryFilter.php::get_vendor_id()` · `lite:includes/Analytics/Reports/OrderType.php::get_vendor_order_types()` · `lite:includes/Analytics/Reports/Orders/Stats/QueryFilter.php::modify_admin_report_columns()` · `lite:includes/Models/DataStore/VendorOrderStatsStore.php::get_active_vendors_count()` · `lite:includes/Models/DataStore/VendorOrderStatsStore.php::get_top_performing_vendors()` · `lite:includes/Models/DataStore/VendorOrderStatsStore.php::get_sales_chart_data()` · `lite:includes/REST/AdminDashboardStatsController.php::get_sales_chart()`, `::get_all_time_stats()`, `::get_top_performing_vendors()` · `lite:includes/Order/Manager.php::all()` · `lite:includes/Analytics/Reports/Orders/Stats/DataStore.php::get_vendor_id_from_order()` · `lite:includes/reports.php::dokan_get_order_report_data()`

**Answering ADR:** [ADR-0101](../0101-reports-leave-out-the-order-statuses-excluded-in-woocommerce-analytics-settings.md), [ADR-0098](../0098-analytics-count-each-sale-once-at-the-vendor-order-level-and-never-count-parent-orders.md), [ADR-0095](../0095-a-vendor-sees-only-their-own-vendor-orders-in-analytics-and-only-report-managers-can-choose-a-vendor.md), [ADR-0102](../0102-the-admin-dashboard-sales-chart-adds-parent-orders-and-suborders-together.md), [ADR-0103](../0103-the-admin-dashboard-total-orders-tile-counts-parent-orders-and-suborders-alike.md), [ADR-0112](../0112-top-performing-vendors-are-ranked-by-earning-on-orders-created-in-the-month-whatever-their-status.md)

**Last eval verdict:** pass (2026-10-22). Expected answer extended on 2026-11-19: the admin-dashboard sales chart, "Total Orders" tile and "top performing vendors" list count parent orders. Re-run recommended.

### 10-reports-analytics-Q3

**Question:** A vendor sold a $100 item, the admin's commission is 10%, and later the customer got a $50 partial refund. What will the analytics show for net sales, vendor earning and admin commission?

**Settings assumed:** 10% percentage commission (flat 0); no shipping, tax, fees, coupons or gateway fee; WooCommerce Analytics enabled; default excluded statuses; `woocommerce_date_type` = `date_paid`.

**Expected answer:**

The order is a single-vendor order, or the Vendor's Suborder; both are Vendor-level order types.

**At sale time (one `dokan_order_stats` row for the order).** WooCommerce re-imports the order and Dokan's listener calls `DataStore::sync_order` (`lite:includes/Analytics/Reports/Orders/Stats/ScheduleListener.php::register_hooks()`, `::sync_dokan_order()`). For a `shop_order`, this runs `OrderCommission` (`lite:includes/Analytics/Reports/Orders/Stats/DataStore.php::update()`). The line-item calculation splits the $100 item into $10 admin commission and $90 Vendor earning (`lite:includes/Commission/OrderLineItemCommission.php::calculate()`).

The stored values are:

- `vendor_earning` = Vendor net earning + Vendor fees = 90 + 0 = **$90** (`lite:includes/Commission/OrderCommission.php::get_vendor_earning()`, `::get_total_vendor_fees()`)
- `admin_commission` = admin net commission + admin fees = **$10** (`lite:includes/Commission/OrderCommission.php::get_admin_commission()`)

**After the $50 refund:**

1. *The refund gets its own row.* It is a `shop_order_refund` with order_type 4 (Suborder refund) or 5 (single-order refund). No commission is calculated for it, so its `vendor_earning` and `admin_commission` are **0** (`lite:includes/Analytics/Reports/Orders/Stats/DataStore.php::update()`). WooCommerce's row for the refund has `total_sales` = −50 and `net_total` = −50, because net total is total minus tax minus shipping (`wc:src/Admin/API/Reports/Orders/Stats/DataStore.php::get_net_total()`).
2. *The original order row is recalculated net of the refund.* `wc_create_refund()` saves the order (`wc:includes/wc-order-functions.php::wc_create_refund()`), and that save triggers a re-import of the order. Refund adjustment is on by default (`should_adjust_refund = true`, `lite:includes/Commission/AbstractCommissionCalculator.php::$should_adjust_refund`). `OrderLineItemCommission::adjust_refunds()` (`lite:includes/Commission/OrderLineItemCommission.php::adjust_refunds()`) calls `Calculator::calculate_for_refund(90, 10, 100, 50)` (`lite:includes/Commission/Calculator.php::calculate_for_refund()`):
   - admin share of the refund = round(10 / 100 × 50) = 5
   - Vendor share of the refund = 50 − 5 = 45
   - new admin commission = 10 − 5 = **$5**
   - new Vendor earning = 90 − 45 = **$45**

**Result in the Vendor's Revenue/Orders analytics.** The stats query adds `SUM(vendor_earning)` and `SUM(admin_commission)` across all included order and refund types (`lite:includes/Analytics/Reports/Orders/Stats/QueryFilter.php::add_select_subquery_for_total()`):

- Total Vendor earning = 45 (order) + 0 (refund) = **$45**
- Total admin commission = 5 + 0 = **$5**
- Net sales (WooCommerce `net_total`) = 100 + (−50) = **$50**
- Order count = **1**, because refund rows are not counted as orders (`lite:includes/Analytics/Reports/Orders/Stats/QueryFilter.php::modify_admin_report_columns()`)

The refund therefore reduces earning and commission once, on the original order's row, and reduces sales once, through the negative refund row. Nothing is subtracted twice.

**Date effect when the refund lands in a later period.** With the default date type `date_paid`, WooCommerce gives the refund row a `date_paid` equal to the refund's own creation date (the refund date backfill in `wc:src/Admin/API/Reports/Orders/Stats/DataStore.php::update()`). The −$50 net sales therefore appears in the refund's month. The earning reduction, however, is written onto the original order's row, so the original month's Vendor earning changes from $90 to $45.

**Code citations:** `lite:includes/Analytics/Reports/Orders/Stats/ScheduleListener.php::register_hooks()` · `lite:includes/Analytics/Reports/Orders/Stats/DataStore.php::update()` · `lite:includes/Commission/OrderCommission.php::get_vendor_earning()` · `lite:includes/Commission/OrderCommission.php::get_admin_commission()` · `lite:includes/Commission/AbstractCommissionCalculator.php::$should_adjust_refund` · `lite:includes/Commission/OrderLineItemCommission.php::adjust_refunds()` · `lite:includes/Commission/Calculator.php::calculate_for_refund()` · `lite:includes/Analytics/Reports/Orders/Stats/QueryFilter.php::add_select_subquery_for_total()` · `wc:includes/wc-order-functions.php::wc_create_refund()` · `wc:src/Admin/API/Reports/Orders/Stats/DataStore.php::update()` · `wc:src/Admin/API/Reports/Orders/Stats/DataStore.php::get_net_total()`

**Answering ADR:** [ADR-0100](../0100-commission-and-earning-in-analytics-are-the-vendor-orders-figures-after-refunds-while-refunds-reduce-sales-as-separate-rows.md), [ADR-0047](../0047-a-refund-reverses-commission-and-vendor-earning-pro-rata-to-the-refunded-share-of-each-line-item.md)

**Last eval verdict:** pass (2026-10-22)

### 10-reports-analytics-Q4

**Question:** An order was placed on March 31 but paid or completed on April 2. Which month does it show up in on the reports?

**Settings assumed:** `woocommerce_date_type` covered for all three values (default `date_paid`).

**Expected answer:**

It depends on which report you open, and for WooCommerce Analytics it also depends on the WooCommerce "Date Type" setting.

**1. WooCommerce Analytics** (the Vendor dashboard Reports app when analytics is on, and wp-admin Analytics). The setting is `woocommerce_date_type` (WooCommerce → Analytics → Settings → Date Type). Its default is `date_paid`, and the allowed values are `date_created`, `date_paid` and `date_completed` (`wc:src/Internal/Admin/Settings.php::add_settings()`, field `woocommerce_date_type`). The orders stats data store reads it, and falls back to `date_paid` if the value is invalid (`wc:src/Admin/API/Reports/Orders/Stats/DataStore.php::__construct()`).

Dokan's order-stats store subclasses WooCommerce's and leaves the date column alone; the line that would override it is commented out (`lite:includes/Analytics/Reports/Orders/Stats/WcDataStore.php::initialize_queries()`, `lite:includes/Analytics/Reports/Orders/Stats/DataStore.php::__construct()`). Dokan also preloads `woocommerce_date_type` into the Vendor app, so Vendors use the admin's choice (`lite:includes/Analytics/Settings.php::get_preload_options()`).

How each choice plays out:

- **`date_paid` (default):** the order shows in **April**, because it was paid on April 2. An order that was never paid has a NULL date and drops out of date-filtered reports.
- **`date_created`:** the order shows in **March**.
- **`date_completed`:** the order shows in the month it reached completed status. An order that has not completed yet does not appear.

Refunds get `date_paid` and `date_completed` backfilled from the refund's own creation date, but only when the parent order has that date itself (the refund date backfill in `wc:src/Admin/API/Reports/Orders/Stats/DataStore.php::update()`). A refund therefore usually lands in the period it was issued, not the period of the original sale.

**2. The Lite admin dashboard widgets** (sales chart, active vendors, top performing vendors) ignore the setting and always filter on the order's creation date, `wc_order_stats.date_created` (`lite:includes/Models/DataStore/VendorOrderStatsStore.php::get_active_vendors_count()`, `::get_top_performing_vendors()`, `::get_sales_chart_data()`). This order shows in **March**.

**3. The legacy Vendor dashboard sales chart** (used when WooCommerce Analytics is off) also plots Vendor orders by creation date, through `dokan_get_order_report_data()` (`lite:includes/reports.php::dokan_get_order_report_data()`; see ADR 0110), so this order shows in **March**.

**Code citations:** `wc:src/Internal/Admin/Settings.php::add_settings()` · `wc:src/Admin/API/Reports/Orders/Stats/DataStore.php::__construct()` · `wc:src/Admin/API/Reports/Orders/Stats/DataStore.php::update()` · `lite:includes/Analytics/Reports/Orders/Stats/WcDataStore.php::initialize_queries()` · `lite:includes/Analytics/Reports/Orders/Stats/DataStore.php::__construct()` · `lite:includes/Analytics/Settings.php::get_preload_options()` · `lite:includes/Models/DataStore/VendorOrderStatsStore.php::get_sales_chart_data()` · `lite:includes/reports.php::dokan_get_order_report_data()`

**Answering ADR:** [ADR-0099](../0099-analytics-date-a-sale-by-the-woocommerce-date-type-but-dokan-dashboard-statistics-use-the-order-creation-date.md), [ADR-0110](../0110-the-legacy-vendor-sales-chart-plots-gross-totals-of-processing-on-hold-and-completed-vendor-orders-by-creation-date.md)

**Last eval verdict:** pass (2026-10-22). The add-on report sections of the original answer were removed at finalisation; item 3 was added from ADR 0110. Re-run recommended.

---

_Verified against Lite @863e6f9c5 / WooCommerce 11.2.1 — 2026-11-19._
