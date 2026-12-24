# An active Vendor on the admin dashboard is one with a positive Earning on an order created in the period

Status: Accepted

## Context

The admin dashboard's monthly overview (`GET dokan/v1/admin/dashboard/monthly-overview?date=YYYY-MM`) compares this month with the previous one for New Products, Active Vendors, New Vendor Registration, New Customers, Order Cancellation Rate and Recurring Customers. Teammates ask "what makes a Vendor active?" and "which days does 'last month' cover?".

## Rule

**Comparison window.** `AdminDashboardStatsController::parse_date_range()` (`lite:includes/REST/AdminDashboardStatsController.php::parse_date_range()`) turns the selected month into:

- current period: the 1st of the month to the last day of the month, or to **today** when the selected month is the running month;
- previous period: the 1st of the previous month to its last day, or, for the running month, to the **same day of the month** (capped at the previous month's length).

So for the running month the overview compares month-to-date with the same number of days last month. The range is filterable through `dokan_rest_admin_dashboard_date_range`.

**Active Vendors.** `VendorOrderStatsStore::get_active_vendors_count()` (`lite:includes/Models/DataStore/VendorOrderStatsStore.php::get_active_vendors_count()`) counts `DISTINCT dokan_order_stats.vendor_id` over rows that:

- are not in an excluded status;
- have `vendor_earning > 0`;
- have `vendor_id > 0`, so parent Order rows and orders without a Vendor are not counted;
- have `DATE(wc_order_stats.date_created)` between the start and the end date inclusive.

The tooltip describes this as "Vendors sold minimum 1 product" (`lite:includes/Models/DataStore/AdminDashboardStatsStore.php::get_active_vendors_data()`); the count is filterable through `dokan_admin_dashboard_active_vendors_count`.

**The other overview counters** (`lite:includes/Models/DataStore/AdminDashboardStatsStore.php`):

- New Products: published products created in the period, excluding subscription-pack and `subscription` product types and the advertisement product (`::get_new_products_data()`; types filter `dokan_rest_admin_dashboard_exclude_product_types`).
- New Vendor Registration: users registered in the period whose capabilities contain `seller` (`::get_new_vendor_registration_data()`).
- New Customers: users registered in the period whose capabilities contain `customer` (`::get_new_customers_data()`). The whole last day of each period is included.
- Order Cancellation Rate: share of orders created in the period with status `wc-cancelled`, counting parent Orders and Suborders alike (`::get_order_cancellation_rate_data()`). The orders are counted through `wc_get_orders()`, so the rate is the same with either order storage ([ADR-0018](./0018-orders-are-storage-agnostic-through-woocommerce-crud.md)). Only orders in a registered order status are counted, which leaves out drafts and trashed orders.
- Recurring Customers: distinct customers with a non-excluded order in the period who had already placed an earlier one (`::get_recurring_customers_data()`). Only top-level orders are compared (`parent_id` 0), so the Suborders of one multi-vendor checkout are not a second purchase.

## Settings that change it

- `woocommerce_excluded_report_order_statuses` (default pending, failed, cancelled): orders in these statuses do not make a Vendor active.
- Fee recipients and Commission formula: they decide `vendor_earning`, so a Vendor whose whole order went to Commission (Earning 0) is not active.
- Filters named above.

## Worked example

Settings: defaults; global Commission `fixed` 10 % + 0 flat. Today is 15 June; the Store Admin opens June.

- Current period: 1–15 June. Previous period: 1–15 May.
- On 10 June one processing multi-vendor checkout produced Suborders for Vendor A (Earning 54.00) and Vendor B (Earning 36.00); its parent Order row has `vendor_id` 0 and Earning 90.00. Vendor C's only order is pending payment.
- Active Vendors = distinct {A, B} = **2**. The parent Order row has no Vendor, and Vendor C is excluded by status.
- Vendor D's first order is placed on 15 June at 10:00. It makes D active the same day: Active Vendors is then **3**.

## Edge cases

- **Parent Order rows are not a Vendor.** Parent Orders are stored with `vendor_id = 0` and a full Earning (`lite:includes/Analytics/Reports/Orders/Stats/DataStore.php::update()`, `::get_vendor_id_from_order()`); the count reads only rows that have a Vendor.
- **The whole last day counts.** The period is compared by date, so an order created at any time on the last day, or today for the running month, makes its Vendor active.
- **Refunded-to-zero orders**: once a full refund is imported the row's Earning is 0, so that order no longer makes its Vendor active.

## Why

The "minimum one sale" definition is stated in the tooltip. Vendor 0 is not a Vendor and the last day belongs to the period, so both follow what the tooltip and the period label say. The Recurring Customers rule follows its tooltip too: "Customers who returned and purchased again in the time period".

## Consequences & risks

None recorded.

## Recommendations

None.

_Verified against WooCommerce 11.4.1 — 2026-12-24._
