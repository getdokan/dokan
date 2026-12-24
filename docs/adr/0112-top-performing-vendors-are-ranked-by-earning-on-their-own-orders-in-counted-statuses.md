# Top-performing Vendors are ranked by Earning on their own orders in counted statuses

Status: Accepted

## Context

The admin dashboard lists the top five Vendors for a selected month (`GET dokan/v1/admin/dashboard/top-performing-vendors?date=YYYY-MM`) with their total Earning, order count and Commission. Teammates ask "is the ranking by sales or by Earning?" and "do cancelled orders count?".

## Rule

`VendorOrderStatsStore::get_top_performing_vendors()` (`lite:includes/Models/DataStore/VendorOrderStatsStore.php::get_top_performing_vendors()`) groups `dokan_order_stats` rows joined to `wc_order_stats` by `vendor_id` and returns, per Vendor:

- `total_earning` = `SUM(vendor_earning)`,
- `total_orders` = `COUNT(order_id)`,
- `total_commission` = `SUM(admin_commission)`,

ordered by `total_earning` descending and limited to 5, over rows that:

- have `DATE(wc_order_stats.date_created)` between the period's first and last day inclusive;
- are not in an excluded status (`ReportUtil::get_exclude_order_statuses()`);
- are a single-vendor Order or a Suborder (`OrderType::get_vendor_order_types_excluding_refunds()`), so parent Orders and refund rows are not read;
- have `vendor_id > 0`, so an order without a Vendor never takes one of the five places.

The period comes from `parse_date_range()` (the selected month, ending today for the running month; see [ADR-0097](./0097-an-active-vendor-on-the-admin-dashboard-is-one-with-a-positive-earning-on-an-order-created-in-the-period.md)). `AdminDashboardStatsController::get_top_performing_vendors()` (`lite:includes/REST/AdminDashboardStatsController.php::get_top_performing_vendors()`) then drops any row whose `vendor_id` does not load a user (a deleted account), numbers the rest from 1 and passes the list through `dokan_rest_admin_dashboard_top_performing_vendors_data`.

So:

- **Ranking is by Earning** (the Vendor's share including the shipping and tax they receive), not by sales or Commission.
- **Only counted orders rank a Vendor**: pending, failed and cancelled Vendor orders add nothing.
- **Total Orders is the number of the Vendor's orders.** A refund lowers the Earning on the order's own row ([ADR-0100](./0100-commission-and-earning-in-analytics-are-the-vendor-orders-figures-after-refunds-while-refunds-reduce-sales-as-separate-rows.md)) and does not add to the count.

## Settings that change it

- `woocommerce_excluded_report_order_statuses` (default pending, failed, cancelled): orders in these statuses are left out ([ADR-0101](./0101-reports-leave-out-the-order-statuses-excluded-in-woocommerce-analytics-settings.md)).
- Fee recipients and Commission formulas change the Earning that drives the ranking.

## Worked example

Settings: global Commission `fixed` 10 % + 0 flat; fee recipients `seller`; no tax or shipping; excluded statuses at default.

In June:

- Vendor A: completed Vendor order 200.00 (Earning 180.00), and a cancelled one 100.00 (Earning 90.00). One 20.00 refund on the completed order, imported: its row becomes Earning 162.00.
- Vendor B: completed Vendor order 250.00 (Earning 225.00).
- One multi-vendor checkout of 300.00 split between Vendors C and D; the parent row (`vendor_id` 0) has Earning 270.00, the Suborders 135.00 each.

| Vendor | total_earning | total_orders | Listed |
|---|---|---|---|
| B | 225.00 | 1 | rank 1 |
| A | 162.00 | 1 | rank 2 |
| C | 135.00 | 1 | rank 3 |
| D | 135.00 | 1 | rank 4 |

Vendor A's cancelled order and refund row are not read, and neither is the parent row.

## Edge cases

- Two Vendors with equal Earning are returned in database order.
- A Vendor whose account was deleted is dropped after the top five are selected, so fewer than five can be listed.

## Why

The other dashboard figures already leave out the excluded statuses. A ranking that rewarded cancelled or failed orders, counted refund rows as orders and gave one of the five places to the `vendor_id` 0 group did not show what the list is named for.

## Consequences & risks

- A Vendor whose only orders in the month are in an excluded status is not listed until one of them moves to a counted status.

_Verified against WooCommerce 11.4.1 — 2026-12-24._
