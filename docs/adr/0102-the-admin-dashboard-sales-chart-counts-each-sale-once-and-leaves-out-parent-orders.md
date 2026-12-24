# The admin dashboard sales chart counts each sale once and leaves out parent Orders

Status: Accepted

## Context

The admin dashboard shows a daily sales chart for a selected month (`GET dokan/v1/admin/dashboard/sales-chart?date=YYYY-MM`) with total sales, net sales, Commission and order count per day. Unlike WooCommerce Analytics, it is a Dokan SQL query over `dokan_order_stats` joined to `wc_order_stats`. Teammates ask "does the chart count a multi-vendor checkout twice?" and "does the chart include refunds?".

## Rule

`AdminDashboardStatsController::get_sales_chart()` (`lite:includes/REST/AdminDashboardStatsController.php::get_sales_chart()`) calls `VendorOrderStatsStore::get_sales_chart_data( $start, $end, true )` (`lite:includes/Models/DataStore/VendorOrderStatsStore.php::get_sales_chart_data()`), which per day returns

- `total_sales` = `SUM(wc_order_stats.total_sales)`,
- `net_sales` = `SUM(wc_order_stats.net_total)` (order total minus tax and shipping, `wc:src/Admin/API/Reports/Orders/Stats/DataStore.php::get_net_total()`),
- `commissions` = `SUM(dokan_order_stats.admin_commission)`,
- `order_count` = `COUNT(order_id)`,

over rows that:

- are **not a parent Order** (`order_type` other than 0): Suborders, single-vendor Orders and marketplace-owned orders are summed, so a multi-vendor checkout is counted once, through its Suborders;
- are not in an excluded status (`ReportUtil::get_exclude_order_statuses()`);
- have `total_sales > 0`, which drops every refund row and every zero-total order;
- were created between the first day of the month and its last day, or today for the running month (range from `lite:includes/REST/AdminDashboardStatsController.php::parse_date_range()`).

`Orders\Stats\DataStore::update()` computes a full Commission split for parent Orders too (it runs `OrderCommission` for every `shop_order`, `lite:includes/Analytics/Reports/Orders/Stats/DataStore.php::update()`, and line items without an order Vendor resolve their Vendor from the product, `lite:includes/Commission/Strategies/OrderItem.php::__construct()`), so a parent row carries the same amounts as its Suborders together. That is why the chart leaves the parent row out.

## Settings that change it

- `woocommerce_excluded_report_order_statuses`: which statuses are left out (default pending, failed, cancelled).
- No setting for order types or dates; the date basis is always order creation ([ADR-0099](./0099-analytics-date-a-sale-by-the-woocommerce-date-type-but-dokan-dashboard-statistics-use-the-order-creation-date.md)).
- `dokan_rest_admin_dashboard_sales_chart_data` filters the response.

## Worked example

Settings: only a global Commission formula, `fixed` 10 % + 0 flat; no tax or shipping; excluded statuses at default.

On 3 June: one multi-vendor checkout (#100 = 100.00, Suborders #101 = 60.00 for Vendor A and #102 = 40.00 for Vendor B) and one single-vendor Order #110 = 50.00, all processing.

| Row | type | total_sales | admin_commission |
|---|---|---|---|
| #100 | 0 (parent) | 100.00 | 10.00 |
| #101 | 2 | 60.00 | 6.00 |
| #102 | 2 | 40.00 | 4.00 |
| #110 | 1 | 50.00 | 5.00 |

Chart for 3 June: total sales **150.00**, Commission **15.00**, orders **3**. The parent row #100 is left out.
WooCommerce Analytics for the same orders (date type `date_created`) shows the same.

## Edge cases

- Refunds never appear as negative amounts, because refund rows have negative totals and are filtered out. They lower only the Commission stored on the refunded order's row; that row's `total_sales` stays the original order total.

## Why

A parent Order repeats the totals of its Suborders, so adding both showed every multi-vendor checkout twice. Leaving the parent row out counts each sale once, as WooCommerce Analytics does ([ADR-0098](./0098-analytics-count-each-sale-once-at-the-vendor-order-level-and-never-count-parent-orders.md)).

## Consequences & risks

- The chart still differs from WooCommerce Analytics in two ways: it dates a sale by order creation ([ADR-0099](./0099-analytics-date-a-sale-by-the-woocommerce-date-type-but-dokan-dashboard-statistics-use-the-order-creation-date.md)), and refunds never reduce it.

## Recommendations

- Decide explicitly whether refunds should be netted per day.

_Verified against WooCommerce 11.4.1 — 2026-12-24._
