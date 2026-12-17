# A coupon used on a multi-vendor order counts one use, on the parent order

Status: Accepted (decided in getdokan/dokan-pro#6515; replaces the earlier retroactive record of one use per order, Suborders included)

## Context

WooCommerce coupons can carry a total **usage limit** (`usage_limit`) and a **usage limit per user** (`usage_limit_per_user`). WooCommerce counts a use per *order*: each order that carries the coupon and reaches a counted status increments the coupon's `usage_count` and adds one `_used_by` entry for the Customer. Dokan turns a multi-vendor Order into a parent Order plus one Suborder per Vendor, and each Suborder carries its own coupon line (see [ADR-0087](./0087-a-coupon-discount-is-split-across-suborders-exactly-as-woocommerce-allocated-it-to-each-line-item.md)). Until this decision, WooCommerce counted every Suborder too, so one checkout from N Vendors used 1 + N uses and usage-limited promotions ran out early (getdokan/dokan-pro#6515).

## Rule

**A coupon used at checkout counts one use, recorded on the parent Order. Suborders keep their coupon line and their share of the discount, but never change the coupon's usage count. A single-vendor Order (no Suborders) records one use, as in plain WooCommerce.**

1. **Checkout.** WooCommerce validates the coupon once, against the cart (`wc:includes/class-wc-discounts.php::validate_coupon_usage_limit()`, `::validate_coupon_user_usage_limit()`), and counts the parent Order's use when the parent reaches a counted status (`wc:includes/wc-order-functions.php::wc_update_coupon_usage_counts()`).
2. **Suborders are marked as counted on the parent.** `create_sub_order()` sets the Suborder meta `_dokan_coupon_usage_on_parent = yes` (`lite:includes/Order/Manager.php::COUPON_USAGE_ON_PARENT_META`) and the WooCommerce flag `_recorded_coupon_usage_counts` before giving the Suborder the parent's status (`lite:includes/Order/Manager.php::create_sub_order()`).
3. **Status changes skip marked Suborders.** Dokan replaces WooCommerce's `wc_update_coupon_usage_counts` callback on `woocommerce_order_status_{pending,completed,processing,on-hold,cancelled,failed}` and `woocommerce_trash_order` with `lite:includes/Order/Hooks.php::update_coupon_usage_counts()`, which returns early for a marked Suborder and otherwise calls WooCommerce's function unchanged (`lite:includes/Order/Hooks.php::__construct()`, `::COUPON_USAGE_HOOKS`). The swap happens only if WooCommerce's callback is still registered.
4. **Coupon edits copied from the parent skip marked Suborders.** When a coupon is added to or removed from a parent Order after checkout, Lite copies the edit to each Suborder ([ADR-0086](./0086-a-coupon-added-to-or-removed-from-a-parent-order-is-mirrored-onto-its-suborders.md)). For a marked Suborder the copy runs with `lite:includes/Order/SubOrderCouponDataStore.php`, a coupon data store whose `increase_usage_count()` and `decrease_usage_count()` leave the count unchanged (`lite:includes/Vendor/Coupon.php::without_sub_order_coupon_usage()`). It is swapped in through `woocommerce_coupon_data_store` only while the copy runs, and only when the store in use is WooCommerce's default `WC_Coupon_Data_Store_CPT`.
5. **Reversal follows the parent.** Cancelling, failing or trashing the parent gives its one use back. Cancelling a single Suborder gives nothing back, because the Customer still used the coupon on the rest of the Order.

## Settings that change it

Per coupon (WooCommerce coupon settings):

| Field | Default | Effect under this rule |
|---|---|---|
| `usage_limit` (Usage limit per coupon) | empty = unlimited | One checkout consumes one use, however many Vendors it spans. |
| `usage_limit_per_user` (Usage limit per user) | empty = unlimited | The Customer's `_used_by` entries grow by one per checkout. |

Dokan Lite has no setting that changes how uses are counted. A store that replaces the coupon data store keeps WooCommerce counting for coupon edits copied to Suborders (step 4).

## Worked example

Coupon `WELCOME`: `percent` 10 %, `usage_limit_per_user = 2`, `usage_limit = 100`, current `usage_count = 0`.

1. Customer C buys from Vendor A only. One order, no Suborders. After payment (`processing`): `usage_count = 1`; C has 1 use.
2. C later buys from Vendors A and B with `WELCOME`. The Order is split into Suborders #A and #B, both with a `WELCOME` coupon line and their share of the discount. On payment the parent moves to `processing` (+1); Dokan moves #A and #B to `processing`, which counts nothing. Now `usage_count = 2` and C has 2 uses.
3. C tries `WELCOME` a third time: refused ("usage limit reached"), because C has placed two Orders with it.

If the Order in step 2 is then cancelled, the parent gives back its use: `usage_count = 1`. This holds also for an `on-hold` parent whose Suborders stay `on-hold` because the transition list does not allow `on-hold` → `cancelled` ([ADR-0039](./0039-a-parent-order-status-change-is-copied-to-its-suborders-only-along-an-allowed-transition-list.md)).

## Edge cases

- **Orders placed before this rule.** Their Suborders have no marker and were counted the old way, so WooCommerce's own counting still applies to them: each of their orders that is cancelled gives its own use back. Suborders that stay `on-hold` when the parent is cancelled keep theirs. Counts on Orders that are never cancelled stay inflated; nothing recalculates them.
- **Coupon edited directly on a Suborder.** Adding or removing a coupon on a Suborder's own edit screen (not through the parent) is not a copied edit, so WooCommerce counts it: `WC_Order::apply_coupon()` adds a use because the Suborder is flagged as recorded, and `WC_Order::remove_coupon()` always removes one (`wc:includes/abstracts/abstract-wc-order.php::apply_coupon()`, `::remove_coupon()`). Removing the checkout coupon from a single Suborder therefore lowers the count by one that was never added. [ADR-0086](./0086-a-coupon-added-to-or-removed-from-a-parent-order-is-mirrored-onto-its-suborders.md) already recommends editing coupons on the parent only.
- **Validation is unchanged.** The limit is still checked once against the cart at checkout. A Suborder rejecting a copied coupon (for example because the parent's use reached the limit) is the existing behaviour of [ADR-0086](./0086-a-coupon-added-to-or-removed-from-a-parent-order-is-mirrored-onto-its-suborders.md).
- **Add-on Vendor coupons** restricted to one Vendor's products record one use, like any other coupon.

## Why

A Customer who redeems a coupon once at checkout has used it once, regardless of how Dokan splits the Order for Vendors. Counting Suborders made "first N customers" and "once per customer" promotions run out after a fraction of the intended uses and overstated redemptions in WooCommerce's coupon list. The parent Order is the Customer-facing record ([ADR-0004](./0004-vendor-order-is-authoritative-parent-is-mirror.md)), so it carries the count.

## Consequences & risks

- WooCommerce's "Usage / Limit" column and per-customer limits match the number of checkouts.
- Dokan replaces a WooCommerce core callback. Code that expects `wc_update_coupon_usage_counts` on the status hooks finds `Order\Hooks::update_coupon_usage_counts` instead; it calls WooCommerce's function for every order except marked Suborders.
- Pre-existing inflated counts are not migrated.

_Verified against Lite branch fix/6515-coupon-usage-sub-orders (off develop @df73d8ef8) / WooCommerce 11.2.1 — 2026-12-09._
