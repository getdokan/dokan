# The admin dashboard "Total Sales" and "Total Commissions" tiles cover all orders since launch

Status: Accepted

## Context

The Dokan admin dashboard (WP Admin → Dokan → Dashboard, React, since 4.1.0) has an "all time" row of tiles: Total Products, Total Vendors, Total Customers, Total Orders, Total Sales and Total Commissions, served by `GET dokan/v1/admin/dashboard/all-time-stats`. Teammates ask "is Total Sales lifetime revenue?" and "why don't Total Sales and Total Orders match?".

## Rule

`AdminDashboardStatsController::get_all_time_stats()` (`lite:includes/REST/AdminDashboardStatsController.php::get_all_time_stats()`) builds the money tiles from WooCommerce's orders-stats query (`Automattic\WooCommerce\Admin\API\Reports\Orders\Stats\Query`, imported as `DataStore`) with an explicit start and end date:

```php
[
    'after'  => '1970-01-01 00:00:00',
    'before' => current_time( 'Y-m-d' ) . ' 23:59:59',
    'fields' => [ 'total_sales', 'total_admin_commission' ],
]   // filter: dokan_rest_admin_dashboard_all_time_stats_sales_args
```

`before` is the end of the current day, so WooCommerce can reuse its cached report until an order changes. `after` must be a real date: when it is missing or null, WooCommerce falls back to now minus one week (`wc:src/Admin/API/Reports/DataStore.php::get_default_query_vars()`, `wc:src/Admin/API/Reports/TimeInterval.php::default_after()`). The query also passes through Dokan's analytics filters, so it:

- covers **every order since launch** up to today, by the WooCommerce date type (default `date_paid`);
- counts Vendor orders, single-vendor Orders and marketplace-owned orders, never parent Orders ([ADR-0098](./0098-analytics-count-each-sale-once-at-the-vendor-order-level-and-never-count-parent-orders.md));
- leaves out the excluded statuses ([ADR-0101](./0101-reports-leave-out-the-order-statuses-excluded-in-woocommerce-analytics-settings.md));
- reports **Total Sales** as WooCommerce `total_sales` (gross order totals, minus refund rows) and **Total Commissions** as `SUM(admin_commission)` (formula Commission plus admin fees, net of refunds; see [ADR-0105](./0105-the-commission-figure-in-reports-includes-shipping-tax-and-fees-routed-to-the-admin-minus-the-admins-gateway-fee.md)).

The other tiles are lifetime too: published products excluding subscription packs and the advertisement product, approved Vendors, users with the customer role (all in `lite:includes/REST/AdminDashboardStatsController.php::get_all_time_stats()`) and Total Orders ([ADR-0103](./0103-the-admin-dashboard-total-orders-tile-counts-parent-orders-and-suborders-alike.md)).

## Settings that change it

- No Dokan setting. `dokan_rest_admin_dashboard_all_time_stats_sales_args` can change `after` and `before` to limit the tiles to a period.
- `woocommerce_date_type`, `woocommerce_excluded_report_order_statuses`: as in the linked ADRs.
- `woocommerce_analytics_enabled`: without imported Analytics data both tiles are 0.

## Worked example

Settings: defaults; only a global Commission formula, `fixed` 10 % + 0 flat; no tax or shipping.

Since launch the marketplace has sold three Vendor orders, all paid: 100.00 a year ago, 60.00 two months ago and 40.00 yesterday. Yesterday it also refunded 20.00 of the 100.00 order.

- Total Sales = 100.00 + 60.00 + 40.00 − 20.00 = **180.00**.
- Total Commissions = 8.00 + 6.00 + 4.00 = **18.00** (the refund reduced the first order's Commission from 10.00 to 8.00).

## Edge cases

- With the default date type (`date_paid`), an order without a paid date is not in Total Sales or Total Commissions, although Total Orders counts it when its status is on the tile's list.

## Why

The section is titled "All-Time Marketplace Stats", so its money tiles have to cover the same lifetime as its counters. A fixed early date is used instead of the WooCommerce install date, so orders imported from an older store are included.

## Consequences & risks

- The tiles still do not reconcile with Total Orders, which counts parent Orders as well ([ADR-0103](./0103-the-admin-dashboard-total-orders-tile-counts-parent-orders-and-suborders-alike.md)).

_Verified against Lite branch fix/admin-dashboard-all-time-stats (off develop @ca0cb3fde) / WooCommerce 11.4.2 — 2026-12-31._
