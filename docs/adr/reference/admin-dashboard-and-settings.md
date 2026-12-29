# Admin Area, Settings, Vendor Dashboard and Supporting Subsystems (Dokan Lite)

This document covers the parts of Dokan Lite that configure and present the marketplace rather than move money or products:

- the WordPress admin area (the `Dokan` menu, the React admin dashboard pages and the legacy/new switcher, admin notices, user profile and user list extensions, status and tools),
- the admin settings store (the flat `dokan_admin_settings` option, the Legacy bridge and the Legacy mirror),
- the legacy setup wizard, the React onboarding app and the admin setup guide,
- the vendor dashboard (routing, navigation, PHP templates and the React "new" dashboard),
- vendor analytics on top of WooCommerce Analytics, plus the legacy `reports.php` fallback,
- Dokan Intelligence (AI Assist),
- transactional emails,
- captcha providers,
- the dummy-data importer,
- the `Models` layer used by admin dashboard statistics and Vendor Balance.

Related reading:

- `CONTEXT.md` for canonical terms (**Vendor**, **Store Admin**, **Site Admin**, **Vendor Staff**, **Canonical setting**, **Legacy key**, **Legacy bridge**, **Legacy mirror**, **Transformer**, **Commission**, **Earning**, **Balance**, **Withdraw**).
- [ADR-0002](../0002-flat-dokan-admin-settings-as-canonical-store.md): the flat `dokan_admin_settings` array is the canonical settings store.
- [ADR-0003](../0003-settings-legacy-mirror-mode.md): Legacy mirror mode keeps legacy rows physically populated.
- [ADR-0005](../0005-canonical-admin-capability.md): `manage_woocommerce` is the canonical admin capability.
- [bootstrap-and-container.md](bootstrap-and-container.md) for the container and service-provider mechanics this document relies on.
- [withdraw-and-reverse-withdrawal.md](withdraw-and-reverse-withdrawal.md) and [orders-commission-fees.md](orders-commission-fees.md) for the money flows whose emails and statistics are described here.

**Related ADRs:** [ADR-0002](../0002-flat-dokan-admin-settings-as-canonical-store.md) (flat settings store), [ADR-0003](../0003-settings-legacy-mirror-mode.md) (Legacy mirror), [ADR-0005 (canonical admin capability)](../0005-canonical-admin-capability.md), [ADR-0007](../0007-staff-actions-gated-by-dokan-capabilities.md) (Vendor Staff gated by Dokan capabilities), [ADR-0009](../0009-switched-off-dashboard-menus-close-their-routes-and-store-links.md) (switched-off dashboard menus close their routes), [ADR-0014](../0014-marketplace-money-lives-in-custom-tables-not-post-types.md) (money in custom tables, read by the `Models` layer and vendor analytics).

---

## 1. Bootstrap map

Every subsystem in this document is wired through the Lite DI container. Two loading paths matter.

**Path A: the `Hookable` loop.** `WeDevs_Dokan::init_plugin()` (`lite:dokan-class.php::init_plugin()`) runs on `woocommerce_loaded` and calls `init_hooks()` (`lite:dokan-class.php::init_hooks()`). There it resolves every container entry tagged with the `Hookable` interface and calls `register_hooks()` on each. The tag is added automatically: `BaseServiceProvider::add_with_implements_tags()` (`lite:includes/DependencyManagement/BaseServiceProvider.php::add_with_implements_tags()`) tags each registered class with every interface returned by `class_implements()`. So any class registered with `share_with_implements_tags()` that implements `WeDevs\Dokan\Contracts\Hookable` boots at `woocommerce_loaded`, on both admin and frontend requests.

**Path B: tagged groups in `init_classes()`.** `WeDevs_Dokan::init_classes()` (`lite:dokan-class.php::init_classes()`) runs on `init` priority 4. It resolves the `common-service` tag always, `admin-service` only when `is_admin()`, `frontend-service` otherwise, `container-service` always, and `ajax-service` during AJAX. Classes in those groups do their hook registration in their constructors.

**Lazy services.** Classes that are neither `Hookable` nor in a resolved tag group (for example `SettingsRegistry`, `Intelligence\Manager`, `AdminSetupGuide`, the Models) are constructed on first `dokan_get_container()->get()`.

| Provider | File | Registers | Load path |
|---|---|---|---|
| `ServiceProvider` | `lite:includes/DependencyManagement/Providers/ServiceProvider.php` | Named aliases in `ServiceProvider::$services` (`lite:includes/DependencyManagement/Providers/ServiceProvider.php::$services`) including `email` (`Emails\Manager`), `dashboard` (`Dashboard\Manager`), `dummy_data_importer`, `admin_notices` (`Admin\Notices\Manager`); boots every provider below (`lite:includes/DependencyManagement/Providers/ServiceProvider.php::boot()`) | `container-service` tag, Path B |
| `AdminServiceProvider` | `lite:includes/DependencyManagement/Providers/AdminServiceProvider.php` | `Admin\Hooks`, `Admin\Menu`, `Admin\AdminBar`, `Admin\Pointers`, `Admin\Settings`, `Admin\UserProfile`, `Admin\UserList`, `Admin\SetupWizard` | `admin-service` tag, Path B (admin requests only) |
| `AdminSettingsServiceProvider` | `lite:includes/DependencyManagement/Providers/AdminSettingsServiceProvider.php::register()` | `SettingsRegistry`, `SchemaValidator`, `SettingsRepository`, `LegacySettingsBridge`, `LegacySettingsRepository`, `BridgeBootstrap`, `LegacyMirror`; passes the shared `SettingsRepository` (and, for `LegacySettingsRepository`, the shared `LegacySettingsBridge`) as explicit constructor arguments, because the container does not autowire; binds the two repository interfaces to the shared concrete instances | `BridgeBootstrap` and `LegacyMirror` are `Hookable` (Path A); the rest are lazy |
| `AdminDashboardServiceProvider` | `lite:includes/DependencyManagement/Providers/AdminDashboardServiceProvider.php` | `Admin\Dashboard\Dashboard`, `LegacySwitcher`, and the page services (`Modules`, `Tools`, `Status`, `ProFeatures`, the seasonal `BlackFriday` page, `Withdraw`, `Vendors`, `ReverseWithdrawal`, `Extensions`, `SetupGuide`, `Settings`) | All `Hookable`, Path A |
| `AdminSetupGuideServiceProvider` | `lite:includes/DependencyManagement/Providers/AdminSetupGuideServiceProvider.php` | `AdminSetupGuide` and the steps `BasicStep`, `CommissionStep`, `WithdrawStep`, `AppearanceStep` | Steps are `Hookable` (Path A); `AdminSetupGuide` is lazy |
| `CommonServiceProvider` | `lite:includes/DependencyManagement/Providers/CommonServiceProvider.php` | `VendorNavMenuChecker` (among others) | `common-service`, Path B |
| `AnalyticsServiceProvider` | `lite:includes/DependencyManagement/Providers/AnalyticsServiceProvider.php` | `ScheduleListener`, every `QueryFilter`, `DataStoreModifier`, `CacheKeyModifier`, `DataStoreCacheModifier`, `Analytics\Assets`, `VendorDashboardManager`, `Analytics\Settings` | All `Hookable`, Path A |
| `IntelligenceServiceProvider` | `lite:includes/DependencyManagement/Providers/IntelligenceServiceProvider.php` | `Intelligence\Assets`, `Intelligence\Manager`, `Intelligence\Admin\Settings`, providers `OpenAI` and `Gemini`, and twelve model classes | Assets, Settings, providers and models are `Hookable` (Path A); `Manager` is lazy |
| `CaptchaServiceProvider` | `lite:includes/DependencyManagement/Providers/CaptchaServiceProvider.php` | `Captcha\Manager`, `GoogleRecaptchaV3Provider`, `CloudflareTurnstileProvider` | All `Hookable`, Path A |
| `ModelServiceProvider` | `lite:includes/DependencyManagement/Providers/ModelServiceProvider.php` | `VendorBalance`, `VendorOrderStats`, `AdminDashboardStats` and their data stores | Registered with `add()` (not shared), so each `get()` returns a new instance. Its `TAG` constant reads `'ajax-service'`, but `register()` does not attach any tag. |

Procedural files: `includes/reports.php` is required only when the premium add-on's `dokan_pro()` function does not exist (`lite:dokan-class.php::includes()`); `includes/Admin/functions.php` is required only in admin (same method); `includes/functions-dashboard-navigation.php` is loaded through the `autoload.files` list in Composer's `composer.json`.

---

## 2. Admin area

### 2.1 Purpose & ownership

[Lite] owns the top-level `Dokan` admin menu, the mount points for the Vue (legacy) and React admin apps, the switch between them, admin notices, Dokan fields on the WordPress user profile, the "pending vendors" view in the user list, the admin toolbar entries, the pointers tour, the status report and the tools actions. An add-on may add submenu items and dashboard pages through the hooks listed in 2.5.

### 2.2 Entry points & bootstrap

| Entry point | Location | Trigger |
|---|---|---|
| `Admin\Menu::add_admin_menu()` | `lite:includes/Admin/Menu.php::add_admin_menu()` | `admin_menu` (registered in `lite:includes/Admin/Menu.php::__construct()`) |
| `Admin\Dashboard\Dashboard::register_hooks()` | `lite:includes/Admin/Dashboard/Dashboard.php::register_hooks()` | Path A |
| `Admin\Dashboard\Dashboard::register_menu()` | `lite:includes/Admin/Dashboard/Dashboard.php::register_menu()` | `dokan_admin_menu` priority 99 |
| `Admin\Dashboard\LegacySwitcher::register_hooks()` | `lite:includes/Admin/Dashboard/LegacySwitcher.php::register_hooks()` | Path A |
| `Admin\Notices\Manager::__construct()` | `lite:includes/Admin/Notices/Manager.php::__construct()` | `admin_notices` alias in `ServiceProvider` |
| `Admin\Hooks::__construct()` | `lite:includes/Admin/Hooks.php::__construct()` | `admin-service` |
| `Admin\UserProfile::__construct()` | `lite:includes/Admin/UserProfile.php::__construct()` | `admin-service` |
| `Admin\UserList::__construct()` | `lite:includes/Admin/UserList.php::__construct()` | `admin-service` |
| `Admin\AdminBar::__construct()` | `lite:includes/Admin/AdminBar.php::__construct()` | `admin-service` |
| `Admin\Pointers::__construct()` | `lite:includes/Admin/Pointers.php::__construct()` | `admin-service` |
| `Admin\Status\StatusSchema::get_schema()` | `lite:includes/Admin/Status/StatusSchema.php::get_schema()` | Called by `AdminDashboardController` for `GET dokan/v1/admin/dashboard/status` |
| `Admin\Tools\ToolsActions` | `lite:includes/Admin/Tools/ToolsActions.php` | Instantiated on demand in `Ajax` (`lite:includes/Ajax.php::create_pages()`, `::check_all_dokan_pages_exists()`, `::clear_caches()`) and by `ToolsController` |

### 2.3 Key classes

| Class | File | Responsibility |
|---|---|---|
| `Admin\Menu` | `lite:includes/Admin/Menu.php` | Registers the `dokan` top-level page (renders `#dokan-admin-panel-header` and `#dokan-vue-admin`), appends hash-routed submenu entries (Dashboard, Withdraw, Reverse Withdrawal, Vendors, Tools, Help, Settings), positions the `ProFeatures`, seasonal `BlackFriday` and `Extensions` page services via `append_dashboard_page_submenu()` (`lite:includes/Admin/Menu.php::append_dashboard_page_submenu()`), and adds an external "Chat with us" link when the premium add-on is absent (`! dokan()->is_pro_exists()`, in `add_admin_menu()`). |
| `Admin\Dashboard\Dashboard` | `lite:includes/Admin/Dashboard/Dashboard.php` | Registers the `dokan-dashboard` submenu page with a visible "Dashboard" title at position 1 (`lite:includes/Admin/Dashboard/Dashboard.php::register_menu()`; renders `#dokan-admin-dashboard`; `LegacySwitcher` blanks the title of whichever of the two Dashboard entries is not preferred, `lite:includes/Admin/Dashboard/LegacySwitcher.php::handle_dokan_admin_submenu()`), collects `Pageable` services through `dokan_admin_dashboard_pages`, builds the localized `dokanAdminDashboardSettings` object, registers the React admin bundles. |
| `Admin\Dashboard\Pages\AbstractPage` | `lite:includes/Admin/Dashboard/Pages/AbstractPage.php` | Base for every React admin page; `register_hooks()` enlists the page on `dokan_admin_dashboard_pages`. Contract in `Pageable` (`lite:includes/Admin/Dashboard/Pageable.php`). |
| `Admin\Dashboard\LegacySwitcher` | `lite:includes/Admin/Dashboard/LegacySwitcher.php` | Chooses per page between the legacy Vue screen and the new React screen, filters the `dokan` submenu accordingly (`lite:includes/Admin/Dashboard/LegacySwitcher.php::handle_dokan_admin_submenu()`) and handles the `switch_admin_panel` redirect (`::handle_dashboard_redirect()`). Also decides vendor-side legacy preferences for the product editor and store settings (`::is_product_editor_legacy_preferred()`, `::is_store_settings_legacy_preferred()`). |
| `Admin\Notices\Manager` | `lite:includes/Admin/Notices/Manager.php` | Instantiates `WhatsNew`, `PluginReview`, `LimitedTimePromotion`, `UpgradeToV4`, `NewSettingsNotice`; renders `#dokan-admin-notices` on every admin page except `page=dokan-dashboard`, whose React header renders the notices itself; adds permalink, logo-update, plugin-update and vendor-onboarding-page notices to `dokan_admin_notices`. |
| `Admin\Notices\Helper` | `lite:includes/Admin/Notices/Helper.php` | `dokan_get_admin_notices()` (`lite:includes/Admin/Notices/Helper.php::dokan_get_admin_notices()`) applies `dokan_admin_notices` and sorts by priority; `dokan_get_promo_notices()` (`::dokan_get_promo_notices()`) applies `dokan_admin_promo_notices`. Feeds `AdminNoticeController`. |
| `Admin\Hooks` | `lite:includes/Admin/Hooks.php` | Vendor meta box on the product edit screen, product-author override on save, vendor search AJAX for the author picker, per-product Commission bulk-edit field, the `dokan_pages` merge on save (`lite:includes/Admin/Hooks.php::update_pages()`: `array_replace_recursive` of the submitted row over the stored one; classic AJAX save only, see 3.4), and the pending-to-publish notification bridge. |
| `Admin\UserProfile` | `lite:includes/Admin/UserProfile.php` | Renders and saves Dokan Store fields on the WordPress user profile for Store Admins. Since 5.3.4 it reports a taken store URL on `user_profile_update_errors` (`lite:includes/Admin/UserProfile.php::validate_store_url()`), and `::save_meta_fields()` renames `user_nicename` only when the URL is available. |
| `Admin\UserList` | `lite:includes/Admin/UserList.php` | Adds a "pending vendors" view and an "Approve Vendors" bulk action (offered only on that view) to `users.php`. Approval skips users the current admin cannot manage (`lite:includes/Admin/UserList.php::handle_bulk_actions()` calls `lite:includes/Utilities/VendorUtil.php::current_user_can_manage_vendor()`: on multisite, a non-super-admin only approves members of the current site who are not super admins). |
| `Admin\Status\StatusSchema` | `lite:includes/Admin/Status/StatusSchema.php` | Flat array of status elements (tab, section, subsection, heading, paragraph, link, button, table), each naming its parent with `tab_id`, `section_id` or `subsection_id` like the settings schema; top level tabs render as one plugin-ui tab row; built through the `dokan_get_admin_status_schema` filter. Text is plain; `get_schema()` normalises provider output and contains a throwing provider, and `src/Status` resolves children from the flat list and escapes it (ADR-0113). |
| `Admin\Tools\ToolsActions` | `lite:includes/Admin/Tools/ToolsActions.php` | Create default Dokan pages, check their existence, clear Dokan caches (fires `dokan_caches_cleared`). |
| `Admin\WithdrawLogExporter` | `lite:includes/Admin/WithdrawLogExporter.php` | CSV exporter for Withdraw logs; used by `WithdrawController` (`lite:includes/REST/WithdrawController.php::get_items()`) and `Withdraw\Hooks` (`lite:includes/Withdraw/Hooks.php::download_withdraw_log_export_file()`). |
| `Admin\RecommendedPlugins` | `lite:includes/Admin/RecommendedPlugins.php` | List of recommended plugins for the setup wizard and onboarding app. |

### 2.4 Execution flow

**Menu assembly.** `Menu::add_admin_menu()` returns early unless the user has `dokan_admin_menu_capability()` (`manage_woocommerce` by default, filterable through `dokan_menu_capability`, `lite:includes/functions.php::dokan_admin_menu_capability()`). It adds the `dokan` page and appends the Dashboard, Withdraw, Reverse Withdrawal and Vendors hash-routed entries, then fires `dokan_admin_menu`. The classic Withdraw entry is always the plain title "Withdraw": `add_admin_menu()` builds a pending-count badge from `dokan_get_withdraw_count()` (`lite:includes/Admin/Menu.php::add_admin_menu()`) but never uses it when it adds the entry; only the React Withdraw page's menu title carries the badge (`lite:includes/Admin/Dashboard/Pages/Withdraw.php::menu()`). After `dokan_admin_menu` it appends Tools and Help, fires `dokan_admin_menu_after_help`, positions the `ProFeatures` page, positions the seasonal `BlackFriday` page (an add-on may replace that page's content), appends Settings, fires `dokan_admin_menu_after_settings` and positions the `Extensions` page. When the premium add-on is absent (`! dokan()->is_pro_exists()`) it finally appends an external "Chat with us" link. `Dashboard::register_menu()` listens at priority 99, adds the `dokan-dashboard` submenu page and appends one `admin.php?page=dokan-dashboard#/{route}` entry per non-hidden `Pageable`. After the `admin_menu` callbacks, `LegacySwitcher::handle_dokan_admin_submenu()` (priority 20) deduplicates the menu by title: for each page it keeps either the legacy entry (`admin.php?page=dokan#/...`) or the React entry (`admin.php?page=dokan-dashboard#/...`).

**Legacy/new preference.** For the Settings page the preference is site-wide: `is_legacy_settings_page()` returns true unless the option `dokan_new_settings_page_enabled` equals `yes` (`lite:includes/Admin/Dashboard/LegacySwitcher.php::is_legacy_settings_page()`). A fresh install writes that option as `yes` (`lite:includes/Install/Installer.php::do_install()`, only when `dokan_theme_version` was never set), so fresh sites start on the React settings screen. A site upgraded from a version that did not write the option has no row, so it stays on the classic screen until the Store Admin switches. For other pages the preference is a transient `dokan_legacy_{slug}_page`, and with no transient the React screen wins, so Withdraw, Vendors and the other dual pages default to React. Two code paths build the transient name differently: the switch (`lite:includes/Admin/Dashboard/LegacySwitcher.php::handle_dashboard_redirect()`) and `is_legacy_page()` map the `legacy_key` through `::get_custom_transient_key()` (filter `dokan_admin_legacy_url_map`, for example `refund` → `refunds`), while the menu dedupe in `::handle_dokan_admin_submenu()` reads `'dokan_legacy_' . sanitize_title_with_dashes( menu title ) . '_page'` directly, so the two agree only when the mapped slug equals the sanitized menu title. Switching is a GET to any admin URL with `dokan_action=switch_admin_panel`, `legacy_key`, optional `switch_to`, and a `dokan_admin_switching_nonce` parameter holding a nonce for the `dokan_switch_admin_panel` action (`LegacySwitcher::handle_dashboard_redirect`).

```mermaid
flowchart TD
    A["admin_menu"] --> B["Menu::add_admin_menu (cap check)"]
    B --> C["add_menu_page 'dokan' + Dashboard / Withdraw / Reverse Withdrawal / Vendors"]
    C --> D["do_action dokan_admin_menu"]
    D --> E["Dashboard::register_menu (prio 99)"]
    E --> F["add_submenu_page 'dokan-dashboard' + one entry per Pageable"]
    D --> G["Tools / Help / dokan_admin_menu_after_help / ProFeatures / BlackFriday / Settings / dokan_admin_menu_after_settings / Extensions / Chat with us (no premium add-on)"]
    F --> H["LegacySwitcher::handle_dokan_admin_submenu (prio 20)"]
    G --> H
    H --> I{"Settings entry?"}
    I -- yes --> J["option dokan_new_settings_page_enabled"]
    I -- no --> K["transient dokan_legacy_{slug}_page"]
    J --> L["keep legacy OR React entry"]
    K --> L
```

**Add-on entries.** An add-on may add classic entries through the `dokan_admin_menu` action and React pages as `AbstractPage` subclasses on `dokan_admin_dashboard_pages`. When an add-on registers both a classic and a React screen for the same page, `LegacySwitcher` keeps one of them; the `dokan_admin_legacy_url_map` defaults in `get_custom_transient_key()` (for example `refund` → `refunds`) exist for such pages.

**Product edit screen.** The author picker AJAX (`search_vendors()`) returns users with the `seller`, `administrator` or `shop_manager` role (`lite:includes/Admin/Hooks.php::search_vendors()`). `override_product_author_by_admin()` changes the author only when a Vendor is posted, the product already resolves to a Vendor, and the two differ (`lite:includes/Admin/Hooks.php::override_product_author_by_admin()`). The Commission bulk edit (`lite:includes/Admin/Hooks.php::save_custom_bulk_edit_field()`) needs `manage_woocommerce` and `dokan_override_bulk_product_commission=1`, and skips `product_pack`, `external` and `grouped` products (filter `dokan_excluded_product_types_for_bulk_edit`) and the advertisement and reverse-withdrawal base products.

**Notices.** Notices are data, not HTML. Each notice class adds an array to `dokan_admin_notices`; the Vue app mounted in `#dokan-admin-notices` fetches them from `GET dokan/v1/admin/notices/admin` (and promotions from `.../notices/promo`). Dismiss/postpone actions are AJAX handlers that write options or transients (section 2.6).

**Product publish notification.** `Admin\Hooks::send_notification_on_product_publish()` listens on `pending_to_publish` and fires `dokan_pending_product_published_notification` with the post and Vendor; the `ProductPublished` email (section 8) listens on that action.

### 2.5 Hooks

Hooks fired by [Lite]:

| Hook | Type | Fired in | Purpose |
|---|---|---|---|
| `dokan_menu_capability` | filter | `dokan_admin_menu_capability()` (`lite:includes/functions.php::dokan_admin_menu_capability()`) | Capability for the Dokan admin menu (default `manage_woocommerce`). |
| `dokan_menu_position` | filter | `dokan_admin_menu_position()` (`lite:includes/functions.php::dokan_admin_menu_position()`) | Menu position (default `55.4`). |
| `dokan_admin_menu` | action | `Menu::add_admin_menu` | Add submenu items; consumed by `Dashboard::register_menu` and by add-ons. |
| `dokan_admin_menu_after_help` | action | `Menu::add_admin_menu` | Insert items between Help and Settings. |
| `dokan_admin_menu_after_settings` | action | `Menu::add_admin_menu` | Insert items after Settings. |
| `dokan_enqueue_admin_dashboard_script` | action | `Menu::dashboard_script` | Enqueue additional legacy admin assets. |
| `dokan_admin_dashboard_pages` | filter | `Dashboard::get_pages` | List of `Pageable` services; consumed by every `AbstractPage`, including pages an add-on registers. |
| `dokan_admin_dashboard_page_settings` | filter | `Dashboard::settings` | Per-page localized settings. |
| `dokan_admin_dashboard_pages_settings` | filter | `Dashboard::settings` | Whole localized settings map. |
| `dokan_admin_setup_guides_header_info` | filter | `Dashboard::settings` | Header info for the setup guide banner. |
| `dokan_admin_notices` | filter | `Notices\Helper::dokan_get_admin_notices` | Collect admin notices. |
| `dokan_admin_promo_notices` | filter | `Notices\Helper::dokan_get_promo_notices` | Collect promotional notices. |
| `dokan_new_settings_notice_postponed_days` | filter | `NewSettingsNotice::postpone_notice` | Days to hide the "new settings" notice (default 20). |
| `dokan_ask_for_review_admin_notice_initial_delay_days`, `dokan_ask_for_review_admin_notice_postponed_days` | filter | `PluginReview` | Review-notice timing. |
| `dokan_pending_product_published_notification` | action | `Admin\Hooks::send_notification_on_product_publish` | Product moved from pending to publish. |
| `dokan_excluded_product_types_for_bulk_edit` | filter | `Admin\Hooks::save_custom_bulk_edit_field` | Product types skipped by the Commission bulk edit. |
| `dokan_user_profile_after_phone_number`, `dokan_seller_meta_fields` | action | `UserProfile::add_meta_fields` | Extra profile fields. |
| `dokan_process_seller_meta_fields` | action | `UserProfile::save_meta_fields` | After profile fields are saved. |
| `dokan_show_admin_bar_visit_dashboard` | filter | `AdminBar::__construct` | Toggle the "Visit Vendor Dashboard" toolbar link. |
| `dokan_render_admin_toolbar` | action | `AdminBar::dokan_admin_toolbar` | Extend the toolbar. |
| `dokan_after_pointer_setup`, `dokan_pointer_{screen_id}` | action / filter | `Pointers` | Pointer tour extension. |
| `dokan_get_admin_status_schema` | filter | `StatusSchema::get_schema` | Append Status page elements; the second argument holds each table's requested page (`StatusSchema::get_table_page()`); consumed by `VendorNavMenuChecker::add_status_section` and `Upgrade\StatusSection::add_section`. |
| `dokan_caches_cleared` | action | `ToolsActions::clear_dokan_caches` | After the Tools "clear caches" action. |
| `dokan_recommended_plugins_list`, `dokan_recommended_plugin_is_active`, `dokan_recommended_inactive_plugins` | filter | `RecommendedPlugins` | Recommended-plugin list. |

Hooks consumed by [Lite] (WordPress core unless noted):

| Hook | Callback | Notes |
|---|---|---|
| `admin_menu` | `Menu::add_admin_menu`, `LegacySwitcher::handle_dokan_admin_submenu` (20), `SetupWizard::admin_menus` | |
| `admin_init` | `LegacySwitcher::handle_dashboard_redirect` | |
| `admin_enqueue_scripts` | `Dashboard::enqueue_scripts`, `Notices\Manager::load_dokan_admin_notices_styles`, `Pointers::setup_pointers_for_screen` (20), `UserProfile::enqueue_scripts` | |
| `admin_notices` | `Dashboard::inject_before_notices` (-9999), `Dashboard::inject_after_notices` (`PHP_INT_MAX`), `Notices\Manager::render_missing_woocommerce_notice`, `render_global_admin_notices_html`, `LimitedTimePromotion::render_promo_notices_html`, `UserList::show_bulk_action_notices` | |
| `admin_footer_text`, `update_footer` | `Dashboard::add_switching_container`, `Dashboard::add_update_footer` | |
| `pending_to_publish` | `Admin\Hooks::send_notification_on_product_publish` | |
| `add_meta_boxes` | `Admin\Hooks::add_seller_meta_box` | |
| `woocommerce_process_product_meta` [WooCommerce] | `Admin\Hooks::override_product_author_by_admin` (12) | Fired as `woocommerce_process_{post_type}_meta` in `wc:includes/admin/class-wc-admin-meta-boxes.php::save_meta_boxes()`. |
| `woocommerce_product_bulk_edit_end` [WooCommerce] | `Admin\Hooks::add_product_commission_bulk_edit_field` | Template `wc:includes/admin/views/html-bulk-edit-product.php` (end of the bulk-edit form). |
| `woocommerce_product_bulk_edit_save` [WooCommerce] | `Admin\Hooks::save_custom_bulk_edit_field` | `wc:includes/admin/class-wc-admin-post-types.php::bulk_edit_save()`. |
| `post_types_to_delete_with_user` | `Admin\Hooks::add_wc_post_types_to_delete_user` | |
| `dokan_save_settings_value` | `Admin\Hooks::update_pages` | Lite-fired filter, applied only by the classic AJAX save; see section 3. |
| `show_user_profile`, `edit_user_profile`, `personal_options_update`, `edit_user_profile_update`, `user_profile_update_errors` | `UserProfile` | |
| `views_users`, `pre_get_users`, `bulk_actions-users`, `handle_bulk_actions-users` | `UserList` | |
| `wp_before_admin_bar_render`, `admin_bar_menu` (35) | `AdminBar` | |

### 2.6 Data storage

| Key | Type | Written by | Meaning |
|---|---|---|---|
| `dokan_new_settings_page_enabled` | option | `Installer::do_install` (fresh installs, `yes`); `LegacySwitcher::switch_settings_page` | `yes` = React settings screen; absent = classic screen (sites upgraded without the row). |
| `dokan_legacy_{slug}_page` | transient | `LegacySwitcher::handle_dashboard_redirect` | Per-page legacy preference (15 days); absent = React screen. |
| `dokan_legacy_dashboard_page` | option (legacy) | none; deleted by `handle_dashboard_redirect` | Superseded by the transients. `SetupWizard::register_admin_scripts` still reads it to pick the onboarding app's return URL. |
| `dismiss_dokan_admin_logo_update_notice` | option | `Notices\Manager::dismiss_dokan_admin_logo_update_notice` (through the private `dismiss_notice()` helper) | Logo-update notice dismissed. |
| `dokan_review_notice_hidden`, `dokan_review_notice_postponed`, `dokan_installed_time` | option | `PluginReview` (and installer for `dokan_installed_time`) | Review notice state. |
| `dokan_lite_whats_new_versions` | option | `WhatsNew::dismiss_new_notice` | Lite versions whose "what's new" notice was seen. `Notices\Helper` also reads `dokan_pro_whats_new_versions`, which Lite does not write. |
| `_dokan_limited_time_promo` | option | `LimitedTimePromotion::dismiss_limited_time_promo` | Dismissed promotion keys. |
| `promo_notices` | Dokan cache transient | `Notices\Helper::dokan_get_promo_notices` | Cached promotion feed, one day. |
| `dokan_new_settings_notice_postponed` (`NewSettingsNotice::POSTPONED_TRANSIENT`) | transient | `NewSettingsNotice::postpone_notice` | Postpones the "new settings" notice. |
| `dokan_pointer_{screen}` | option | `Pointers::dismiss_screen` | Pointer tour dismissed. |
| User meta `dokan_profile_settings`, `dokan_publishing`, `dokan_feature_seller`, `dokan_store_name` | user meta | `UserProfile::save_meta_fields` (`lite:includes/Admin/UserProfile.php::save_meta_fields()`) | Store profile and Operating Terms edited from the WP profile screen. Selling activation goes through `dokan()->vendor->activate()` / `deactivate()` only when the posted value differs from the current one. The screen does not write the Vendor-level Commission meta (`dokan_admin_percentage`, `dokan_admin_percentage_type`), so saving it leaves the Vendor's Commission unchanged; that meta is written by `Vendor\Manager` and `Commission\Settings\Vendor::save` (see [database.md](database.md)). |

### 2.7 REST / AJAX endpoints

| Route / action | Method | Permission |
|---|---|---|
| `dokan/v1/admin/notices/admin` | GET | `check_permission` → `manage_woocommerce` (`DokanBaseAdminController`, `lite:includes/REST/DokanBaseAdminController.php::check_permission()`) |
| `dokan/v1/admin/notices/promo` | GET | same |
| `dokan/v1/admin/dashboard/feed`, `dokan/v1/admin/dashboard/status` | GET | same (`AdminDashboardController`) |
| `dokan/v1/admin/report/summary`, `dokan/v1/admin/report/overview` | GET | same (`AdminReportController`) |
| `dokan/v1/admin/help`, `dokan/v1/admin/option` | GET | same (`AdminMiscController`) |
| `dokan/v1/admin/dashboard/{todo,analytics,monthly-overview,sales-chart,all-time-stats,top-performing-vendors,most-reviewed-products,vendor-metrics}` | GET | same (`AdminDashboardStatsController`) |
| `dokan/v1/admin/tools/create-pages` (POST), `.../check-all-dokan-pages-exists` (GET), `.../clear-caches` (POST) | as listed | same (`ToolsController`) |
| `dokan/v1/admin/extensions/install` | POST | `AdminExtensionsController::check_install_permission` |
| `wp_ajax_dismiss_dokan_admin_logo_update_notice` | POST | nonce `dismiss_dokan_admin_logo_update_notice_nonce` + `manage_woocommerce` |
| `wp_ajax_dokan_ask_for_review_notice_action` | POST | nonce `dokan_admin_review_notice_nonce` + `manage_woocommerce` |
| `wp_ajax_dokan-whats-new-notice` | POST | nonce `dokan_admin` + `manage_options` |
| `wp_ajax_dokan_dismiss_limited_time_promotional_notice` | POST | nonce `dokan_promotional_notice` + `manage_woocommerce` |
| `wp_ajax_dokan_new_settings_notice_postpone` | POST | nonce `dokan_new_settings_notice_nonce` + `dokan_admin_menu_capability()` |
| `wp_ajax_dokan_product_search_author` | GET | nonce `dokan_admin_product` + `manage_woocommerce` |
| `wp_ajax_dokan-dismiss-wp-pointer` | POST | Admin pointer tour; handled by `Pointers::dismiss_screen` |

### 2.8 Permissions & capabilities

The admin menu, every `dokan/v1/admin/*` controller derived from `DokanBaseAdminController`, the settings AJAX handlers and the profile fields all gate on `manage_woocommerce`, the canonical **Store Admin** capability ([ADR-0005](../0005-canonical-admin-capability.md)). `WhatsNew` gates on `manage_options` (**Site Admin**). The missing-WooCommerce notice requires `activate_plugins`. The notice, settings and author-search AJAX handlers each verify a per-action nonce and a capability (see 2.7).

### 2.9 WooCommerce touchpoints

Product meta save and bulk edit hooks (2.5). The Status page reads WooCommerce state through its flat element schema; the Tools page creates Dokan pages next to WooCommerce pages.

### 2.10 Dependencies

Internal: container, `Admin\Settings` (localized data), `Withdraw` (pending-count badge on the React Withdraw menu entry via `dokan_get_withdraw_count()`; the classic entry shows no count), `Vendor` manager (`UserList` bulk actions). External: WordPress admin APIs, WooCommerce admin screens, the React admin bundle (`dokan-admin-dashboard`, `dokan-admin-panel-header`, `dokan-admin-switching` script handles registered in `Dashboard::register_scripts`).

### 2.11 Extension points

- Add a React admin page: subclass `Admin\Dashboard\Pages\AbstractPage`, implement `get_id()`, `menu()`, `settings()`, `scripts()`, `styles()`, `register()`, and register it as a shared `Hookable` service. Return `'hidden' => true` from `menu()` to place the submenu yourself.
- Add a legacy submenu: hook `dokan_admin_menu`, `dokan_admin_menu_after_help` or `dokan_admin_menu_after_settings`.
- Add a notice: return an array from a `dokan_admin_notices` filter callback (priority-sorted by `Helper`).
- Add a status section: filter `dokan_get_admin_status_schema` and append a `section` element plus its children (a table is one element with `headers` and `rows`).

---

## 3. Admin settings store

### 3.1 Purpose & ownership

[Lite] owns the admin settings store for the whole Dokan bounded context. The flat `dokan_admin_settings` option is the canonical store: one entry per **Canonical setting**, keyed by a globally unique field id ([ADR-0002](../0002-flat-dokan-admin-settings-as-canonical-store.md)). The historical per-section rows (`dokan_general`, `dokan_selling`, `dokan_withdraw`, `dokan_reverse_withdrawal`, `dokan_pages`, `dokan_appearance`, `dokan_privacy`, `dokan_ai`, ...) are **Legacy keys**. The **Legacy bridge** maps canonical ids to Legacy keys at runtime; the **Legacy mirror** keeps the legacy rows physically populated so a downgrade finds real data ([ADR-0003](../0003-settings-legacy-mirror-mode.md)). An add-on may contribute schema fields and mappings through the filters in 3.5.

Two admin screens write settings:

- the classic Vue screen, via AJAX against legacy sections (`Admin\Settings`);
- the React screen (the default on fresh installs, see 2.4), via REST against the flat store (`AdminSettingsController`).

### 3.2 Entry points & bootstrap

| Entry point | Location |
|---|---|
| `dokan_get_option( $option, $section, $default )` (read accessor) | `lite:includes/functions.php::dokan_get_option()` |
| `dokan_save_legacy_settings_section( $option_name, $payload )` (legacy write accessor) | `lite:includes/functions.php::dokan_save_legacy_settings_section()` |
| `dokan_admin_settings_rearrange_map()` | `lite:includes/functions.php::dokan_admin_settings_rearrange_map()` |
| `Admin\Settings::get_settings_value()` / `save_settings_value()` (classic screen AJAX) | `lite:includes/Admin/Settings.php::get_settings_value()`, `::save_settings_value()` |
| `REST\AdminSettingsController::register_routes()` | `lite:includes/REST/AdminSettingsController.php::register_routes()` |
| `AdminSettingsController::update_item()` | `lite:includes/REST/AdminSettingsController.php::update_item()` |
| `BridgeBootstrap::register_hooks()` | `lite:includes/Admin/Settings/Migration/BridgeBootstrap.php::register_hooks()` |
| `LegacyMirror::register_hooks()` | `lite:includes/Admin/Settings/Migration/LegacyMirror.php::register_hooks()` |

### 3.3 Key classes

| Class | File | Responsibility |
|---|---|---|
| `Settings\Schema\SettingsSchema` | `lite:includes/Admin/Settings/Schema/SettingsSchema.php::get_schema()` | Static flat element list (pages, subpages, tabs, sections, field groups, fields). Pages: general, transaction, vendor, appearance, compliance, AI assist, moderation, product. Fields declare `legacy_key`, optional `legacy_transformer` and `legacy_merge`. `get_schema()` ends with `apply_filters( 'dokan_get_admin_settings_schema', $elements )`. |
| `Settings\Schema\SettingsRegistry` | `lite:includes/Admin/Settings/Schema/SettingsRegistry.php::get_schema()` | Builds the processed schema: base schema → generated `hook_key`s → `hook_key` filters on structural nodes → defaults → values from the repository → lazy option lists → validation (debug mode). Cached per instance; `clear_cache()` after writes. |
| `Settings\Schema\SchemaValidator` | `lite:includes/Admin/Settings/Schema/SchemaValidator.php::validate()` | Checks required properties, parent references, reachability, duplicate and unique field ids, variants. |
| `Settings\Repository\SettingsRepository` | `lite:includes/Admin/Settings/Repository/SettingsRepository.php` | The flat store. `OPTION_KEY = 'dokan_admin_settings'`. `all()`, `get()`, `update( $slice )` (`lite:includes/Admin/Settings/Repository/SettingsRepository.php::update()`, merge), `replace( $payload )` (`::replace()`, full write). Per-request snapshot flushed on `update_option_/add_option_/delete_option_dokan_admin_settings`. |
| `Settings\Repository\LegacySettingsRepository` | `lite:includes/Admin/Settings/Repository/LegacySettingsRepository.php` | Legacy-section facade. `all( $section )` returns the raw row overlaid with mapped canonical values; `lite:includes/Admin/Settings/Repository/LegacySettingsRepository.php::update()` and `::replace()` route through the bridge. Snapshots flushed on WordPress `added_option`/`updated_option`/`deleted_option`; a write to `dokan_admin_settings` flushes every section snapshot. |
| `Settings\Migration\LegacySettingsBridge` | `lite:includes/Admin/Settings/Migration/LegacySettingsBridge.php` | Bidirectional map between canonical ids and `LegacyAddress`es, harvested from the schema (`lite:includes/Admin/Settings/Migration/LegacySettingsBridge.php::harvest_from_schema()`) and the `dokan_legacy_settings_key_mapping` filter (`::build_map()`). Key methods: `::hydrate_legacy_from_new()`, `::persist_legacy_section()`, `::write_new_to_legacy()`, `::strip_mapped_keys()`, `::is_legacy_mirror_enabled()`. |
| `Settings\Migration\LegacyAddress` | `lite:includes/Admin/Settings/Migration/LegacyAddress.php` | Value object for `option.field[.subfield]` addresses with `read_from()` / `write_to()`. |
| `Settings\Migration\Transformer\*` | `lite:includes/Admin/Settings/Migration/Transformer/` | **Transformers** between canonical and legacy shapes (pass-through, on/off inversion, multicheck arrays, withdraw charge, withdraw method toggle, double input, and so on). |
| `Settings\Migration\BridgeBootstrap` | `lite:includes/Admin/Settings/Migration/BridgeBootstrap.php` | Read overlay: attaches `option_{section}` and `default_option_{section}` filters for every known legacy section at `init` priority 999, so raw `get_option( 'dokan_selling' )` calls see canonical values. Static re-entry latch; `without_overlay( callable )` (`lite:includes/Admin/Settings/Migration/BridgeBootstrap.php::without_overlay()`) suspends it. |
| `Settings\Migration\LegacyMirror` | `lite:includes/Admin/Settings/Migration/LegacyMirror.php` | Write-through of canonical changes to legacy rows, adoption of direct legacy writes, `admin_init` reconciliation, and the legacy `dokan_before_saving_settings` / `dokan_after_saving_settings` compatibility actions for REST saves (`lite:includes/Admin/Settings/Migration/LegacyMirror.php::before_save()`, `::after_save()`). |
| `Admin\Settings` | `lite:includes/Admin/Settings.php` | Classic screen: section list (`lite:includes/Admin/Settings.php::get_settings_sections()`), field definitions (`::get_settings_fields()`), AJAX read/save, sanitization. |
| `REST\AdminSettingsController` | `lite:includes/REST/AdminSettingsController.php` | React screen: returns the processed schema, validates/sanitizes per field, saves to the flat store. |

### 3.4 Execution flow

**Write paths.** Both screens end with the same physical state: canonical values in `dokan_admin_settings` and, with the mirror enabled (the default), the same values mapped into the legacy rows.

```mermaid
sequenceDiagram
    autonumber
    participant Vue as "Classic screen (AJAX)"
    participant React as "React screen (REST)"
    participant ADM as "Admin\\Settings"
    participant LR as "LegacySettingsRepository"
    participant BR as "LegacySettingsBridge"
    participant RC as "AdminSettingsController"
    participant LM as "LegacyMirror"
    participant SR as "SettingsRepository"
    participant DB as "wp_options"

    Vue->>ADM: "wp_ajax_dokan_save_settings (section, settingsData)"
    ADM->>ADM: "cap + nonce, sanitize_options, filter dokan_save_settings_value"
    ADM->>ADM: "do_action dokan_before_saving_settings"
    ADM->>LR: "dokan_save_legacy_settings_section, then replace(section, payload)"
    LR->>BR: "persist_legacy_section(section, payload)"
    BR->>SR: "transform mapped keys, update(new_slice)"
    SR->>DB: "update_option dokan_admin_settings"
    SR-->>LM: "do_action dokan_admin_settings_changed"
    LR->>DB: "update_option section (mapped keys kept when mirror on)"
    LR-->>ADM: "do_action dokan_legacy_settings_changed"
    ADM->>ADM: "do_action dokan_after_saving_settings"

    React->>RC: "PUT dokan/v1/admin/settings/{page_id} {values}"
    RC->>RC: "leaf ids, sanitize_field_value, validate_field_value"
    RC->>LM: "before_save(sanitized) -> dokan_before_saving_settings per section"
    RC->>RC: "do_action dokan_rest_before_saving_settings"
    RC->>SR: "update(sanitized)"
    SR->>DB: "update_option dokan_admin_settings"
    SR-->>LM: "dokan_admin_settings_changed -> mirror_changes"
    LM->>BR: "write_new_to_legacy (inside without_overlay)"
    BR->>DB: "update_option legacy rows"
    RC->>LM: "after_save -> dokan_after_saving_settings per section"
    RC->>RC: "do_action dokan_rest_after_saving_settings, then registry clear_cache"
```

Notes on the REST write: request keys may be dot paths (`page.subpage.field_id`); only the leaf id is used. Unknown ids are ignored. A field that fails validation blocks the save unless it is hidden by its dependency rules (`is_field_hidden()`), in which case the stored value is kept. The response is the full processed schema, filtered through `dokan_rest_admin_settings_response`. The React screen posts every field of the saved subpage, not only the changed ones (`lite:src/admin/dashboard/pages/settings/index.tsx::handleSave()` with the scope values from the plugin-ui settings component), so the first save of a subpage persists the defaults it displayed.

**Classic save listeners on REST saves.** `Admin\Settings` loads only in wp-admin, so `LegacyMirror::before_save()` resolves it from the container (`lite:includes/Admin/Settings/Migration/LegacyMirror.php::before_save()`) before firing `dokan_before_saving_settings` per legacy section. That makes `Admin\Settings::set_withdraw_limit_value_validation()` (`lite:includes/Admin/Settings.php::set_withdraw_limit_value_validation()`) run on React saves too. The REST `number` sanitizer (`lite:includes/REST/AdminSettingsController.php::sanitize_field_value()`) leaves the sign alone and `minimum_withdraw_limit` declares no `min_value`, so a negative minimum is rejected by that listener, which answers with `wp_send_json_error( ..., 400 )` and exits: an admin-ajax-shaped body, not a REST `WP_Error` (code reading). The `dokan_save_settings_value` filter belongs to the classic save: its listeners, such as `Admin\Hooks::update_pages()`, are applied in `lite:includes/Admin/Settings.php::save_settings_value()`.

**Read paths.**

```mermaid
flowchart TD
    A["dokan_get_option(option, section, default)"] --> B["dokan_admin_settings_rearrange_map"]
    B --> C["LegacySettingsRepository::get(section, option)"]
    C --> D{"snapshot cached?"}
    D -- no --> E["get_option(section) raw row"]
    E --> F["LegacySettingsBridge::hydrate_legacy_from_new(section, raw)"]
    F --> G["mapped keys overlaid from dokan_admin_settings via Transformers"]
    G --> H["snapshot stored"]
    D -- yes --> H
    H --> I["value or default"]

    J["raw get_option('dokan_selling')"] --> K["filter option_dokan_selling / default_option_dokan_selling"]
    K --> L{"BridgeBootstrap latch set?"}
    L -- yes --> M["raw value returned"]
    L -- no --> N["hydrate_legacy_from_new -> projected array"]

    O["React screen / setup guide"] --> P["SettingsRegistry::get_schema"]
    P --> Q["SettingsRepository::all -> field values"]
```

If the container is not yet available, `dokan_get_option()` falls back to a raw `get_option()` read without the overlay; `dokan_save_legacy_settings_section()` likewise falls back to a raw `update_option()`.

**Direct legacy writes and reconciliation.** `LegacyMirror::register_write_listeners()` (at `init` priority 1000) captures `pre_update_option_{section}` and the generic `update_option`/`add_option` actions so a plain `update_option( 'dokan_general', ... )` from CLI, cron or third-party code is adopted into `dokan_admin_settings`. On `admin_init` priority 5, `maybe_reconcile()` compares the mapped legacy values against the baseline stored in `dokan_admin_settings_legacy_snapshot` and adopts any key changed while the bridge was absent (for example on a downgraded plugin version); last write wins.

```mermaid
flowchart TD
    A["admin_init prio 5: LegacyMirror::maybe_reconcile"] --> B{"mirror enabled?"}
    B -- no --> Z["return"]
    B -- yes --> C["current = snapshot_legacy_as_new()"]
    C --> D{"option dokan_admin_settings_legacy_snapshot exists?"}
    D -- no --> E["write_new_to_legacy(all canonical) inside without_overlay"]
    E --> F["stamp baseline"]
    D -- yes --> G{"current equals baseline for mapped keys?"}
    G -- yes --> Z
    G -- no --> H["adopt keys changed vs baseline and differing from canonical"]
    H --> I["SettingsRepository::update(adopt)"]
    I --> J["dokan_admin_settings_changed -> mirror_changes -> stamp"]
    J --> F
```

### 3.5 Hooks

Fired by [Lite]:

| Hook | Type | Fired in | Purpose |
|---|---|---|---|
| `dokan_get_admin_settings_schema` | filter | `SettingsSchema::get_schema` | Add or alter schema elements; the extension point for add-on settings. |
| `{hook_key}` (generated per structural node) | filter | `SettingsRegistry::fire_hook_key_filters` | Alter the children of a page/subpage/section. |
| `dokan_admin_settings_schema_skip_validation`, `dokan_admin_settings_schema_validation_result`, `dokan_admin_settings_schema_required_properties`, `dokan_admin_settings_schema_parent_pointer_map`, `dokan_admin_settings_schema_types_requiring_parent`, `dokan_admin_settings_known_variants` | filter | `SchemaValidator` | Validator configuration. |
| `dokan_admin_settings_schema_before_validate`, `dokan_admin_settings_schema_after_validate` | action | `SchemaValidator::validate` | |
| `dokan_admin_settings_pre_save` | filter | `SettingsRepository::update` / `replace` | Normalize or block a canonical write. |
| `dokan_admin_settings_changed` | action | `SettingsRepository::update` / `replace` | After a canonical write (`$changed`, `$before`, `$after`); consumed by `LegacyMirror::mirror_changes`. |
| `dokan_legacy_settings_pre_save` | filter | `LegacySettingsRepository::update` / `replace` | Normalize or block a legacy-section write. |
| `dokan_legacy_settings_changed` | action | `LegacySettingsRepository::update` / `replace` | After a legacy-section write. |
| `dokan_legacy_settings_key_mapping` | filter | `LegacySettingsBridge::build_map` | Mappings the per-field `legacy_key` cannot express; available to add-ons. |
| `dokan_admin_settings_legacy_mirror` | filter | `LegacySettingsBridge::is_legacy_mirror_enabled` | Return `false` to disable the mirror (strict mode). |
| `dokan_admin_settings_rearrange_map` | filter | `dokan_admin_settings_rearrange_map()` | Redirect `(option, section)` pairs that moved between legacy sections. |
| `dokan_rest_admin_settings_response` | filter | `AdminSettingsController::get_items` / `update_item` | REST response schema. |
| `dokan_rest_before_saving_settings`, `dokan_rest_after_saving_settings` | action | `AdminSettingsController::update_item` | Around the REST save. |
| `dokan_rest_admin_settings_validate_field`, `dokan_rest_admin_settings_sanitize_field` | filter | `AdminSettingsController` | Per-variant validation and sanitization. |
| `dokan_settings_sections`, `dokan_settings_fields` | filter | `Admin\Settings` | Classic screen sections and fields; consumed by `Intelligence\Admin\Settings` and `Captcha\Manager`. |
| `dokan_settings_general_site_options` and other per-group field filters | filter | `Admin\Settings::get_settings_fields` | Classic screen field groups. |
| `dokan_get_settings_values` | filter | `Admin\Settings::get_settings_value` / `save_settings_value` | Values returned to the classic screen. |
| `dokan_save_settings_value` | filter | `Admin\Settings::save_settings_value` | Normalize a classic save. |
| `dokan_before_saving_settings`, `dokan_after_saving_settings` | action | `Admin\Settings::save_settings_value`; `LegacyMirror::before_save` / `after_save` for REST saves | Legacy per-section save listeners (validation, rewrites, crons). |
| `dokan_settings_withdraw_methods_default` | filter | `Admin\Settings` | Default enabled withdraw methods (`paypal`). |

Consumed by [Lite] in this subsystem: `option_{section}` and `default_option_{section}` (`BridgeBootstrap`), `pre_update_option_{section}`, `update_option`, `add_option` (`LegacyMirror`), `added_option` / `updated_option` / `deleted_option` (`LegacySettingsRepository`), `update_option_dokan_admin_settings` / `add_option_...` / `delete_option_...` (`SettingsRepository`), `init` (999 / 1000), `admin_init` (5), and the AJAX actions in 3.7.

### 3.6 Data storage

| Key | Type | Notes |
|---|---|---|
| `dokan_admin_settings` | option (autoloaded) | Flat `canonical_id => value` map. Canonical store. |
| `dokan_general`, `dokan_selling`, `dokan_withdraw`, `dokan_reverse_withdrawal`, `dokan_pages`, `dokan_appearance`, `dokan_privacy`, `dokan_ai` (and module sections) | options | Legacy keys. With the mirror on they hold mapped values plus unmapped keys; with it off they hold unmapped keys only. |
| `dokan_admin_settings_legacy_snapshot` | option | Reconciliation baseline (canonical-id space). `LegacyMirror::SNAPSHOT_KEY`. |
| `dokan_new_settings_page_enabled` | option | Which admin settings screen is shown (2.6). |

**Withdraw settings.** Lite fields live on Transaction → Withdraw (subpage `withdraw_charge`, `lite:includes/Admin/Settings/Schema/SettingsSchema.php::transaction_page()`, plus `::withdraw_order_status_field()`); an add-on may append fields to the same subpage through `dokan_get_admin_settings_schema`.

| Canonical id | Legacy key (`dokan_withdraw.*`) | Schema default | Notes |
|---|---|---|---|
| `paypal_withdraw`, `bank_transfer_withdraw` | `withdraw_methods.paypal`, `withdraw_methods.bank` | `on`, `off` | `WithdrawMethodToggleTransformer`. |
| `paypal_withdraw_charges`, `bank_transfer_withdraw_charges` | `withdraw_charges.paypal`, `withdraw_charges.bank` | | `WithdrawChargeTransformer`. |
| `minimum_withdraw_limit` | `withdraw_limit` | `50` | Number, no `min_value`. |
| `withdraw_order_status` | `withdraw_order_status.{status}` | `[ 'wc-processing' ]` (`::withdraw_order_status_field()`) | Multicheck, one slot per status (`MulticheckArrayTransformer`). |
| `include_cod_payments_in_balance` | `exclude_cod_payment` | `on` (Include) | `InvertOnOffTransformer`; legacy default `off`. Also decides whether refunds of COD orders touch the Balance (`lite:includes/Order/RefundHandler.php::exclude_cod_payment()`, `lite:includes/Order/Hooks.php::on_order_status_change()`, `::manage_refunded_for_order()`), see [ADR-0058](../0058-cash-on-delivery-earnings-stay-out-of-the-withdrawable-balance-only-while-exclude-cod-payments-is-on.md). |

Lite also reads two `dokan_withdraw` keys that only an add-on's settings write: `withdraw_date_limit` (default `0`, `lite:includes/functions.php::dokan_get_withdraw_threshold()`, see [ADR-0063](../0063-the-withdraw-threshold-delays-each-earning-by-a-fixed-number-of-days-counted-from-checkout.md)) and `hide_withdraw_option` (default `off`, `lite:includes/REST/VendorDashboardController.php::get_preferences()`). Add-ons may add further withdraw methods and fields through `dokan_get_admin_settings_schema`.

**Withdraw defaults diverge.** Nothing seeds `dokan_admin_settings` or `dokan_withdraw` on install. The bridge overlays only canonical keys that are present (`lite:includes/Admin/Settings/Migration/LegacySettingsBridge.php::hydrate_legacy_from_new()`), while the React screen shows the schema default for any unsaved field (`lite:includes/Admin/Settings/Schema/SettingsRegistry.php::populate_values()`). Until a Withdraw save, the four places disagree:

| Setting | React schema | Classic field | Legacy wizard | Runtime fallback |
|---|---|---|---|---|
| Minimum withdraw | `50` | `'50'` (`lite:includes/Admin/Settings.php::get_settings_fields()`) | `50` (`lite:includes/Admin/SetupWizard.php::dokan_setup_withdraw()`) | `0` (`lite:includes/Withdraw/Manager.php::get_withdraw_limit()`, `lite:includes/REST/WithdrawController.php::get_balance()`, `lite:includes/Dashboard/Templates/Withdraw.php::withdraw_dashboard_layout_display()`) |
| Order status for withdraw | `wc-processing` | `wc-completed` (`lite:includes/Admin/Settings.php::get_settings_fields()`) | `wc-completed` (`lite:includes/Admin/SetupWizard.php::dokan_setup_withdraw()`) | `wc-completed`, plus `wc-refunded` always (`lite:includes/Withdraw/functions.php::dokan_withdraw_get_active_order_status()`) |

So a fresh site enforces no minimum and counts only completed orders while both admin screens show 50 (and the React screen shows processing). The first React save of the Withdraw subpage persists the displayed values (3.4). See [ADR-0057](../0057-a-withdraw-must-be-at-least-the-minimum-withdraw-limit-and-at-most-the-balance-and-there-is-no-maximum-limit.md) and [ADR-0064](../0064-the-withdrawable-balance-is-matured-earnings-in-a-withdraw-order-status-minus-every-matured-withdraw-and-refund.md).

**Refund settings.** Lite has no refund-specific field; refunds follow `include_cod_payments_in_balance` above. An add-on may add its own refund-request settings through `dokan_get_admin_settings_schema`.

**Product settings.** The Lite `product` page is an empty shell (`lite:includes/Admin/Settings/Schema/SettingsSchema.php::product_page()`) that add-ons fill. Lite's product fields sit in Vendor → Vendor Capabilities (`dokan_selling.*`, `lite:includes/Admin/Settings/Schema/SettingsSchema.php::vendor_page()`): `one_page_product_creation` → `one_step_product_create`, `vendor_new_product_popup` → `disable_product_popup` (inverted), `vendor_can_change_order_status` → `order_status_change`, `vendor_select_any_product_category` → `dokan_any_category_selection`, `product_status` → `product_status`, `vendor_product_category_selection_mode` → `product_category_style`. An add-on may append fields to the same section; `lite:includes/Admin/Settings/Schema/DuplicateFieldRemover.php` removes an add-on's repeated copy of the last two. The default product status is `publish` for a trusted Vendor and otherwise the `product_status` setting (`lite:includes/Product/Hooks.php::apply_product_status_setting()`). `SettingsSchema::get_schema()` drops fields marked `is_lite => false` when the premium add-on is absent (`! dokan()->is_pro_exists()`, `lite:includes/Admin/Settings/Schema/SettingsSchema.php::get_schema()`); no Lite field carries the flag yet.

### 3.7 REST / AJAX endpoints

| Route / action | Method | Permission |
|---|---|---|
| `dokan/v1/admin/settings` | GET | `manage_woocommerce` |
| `dokan/v1/admin/settings/{page_id}` (`page_id` matches `[a-z_-]+`; body `values` object) | PUT/PATCH/POST (`EDITABLE`) | `manage_woocommerce` |
| `wp_ajax_dokan_get_setting_values` | POST | `manage_woocommerce` + nonce `dokan_admin` |
| `wp_ajax_dokan_save_settings` | POST | `manage_woocommerce` + nonce `dokan_admin`; `section` must be one of `get_settings_sections()` ids |
| `wp_ajax_dokan_refresh_admin_settings_field_options` | POST | Store Admin on the classic settings screen (nonce `dokan_admin_settings`); returns a field's option list from `dokan_settings_refresh_option_{section}_{field}` |

### 3.8 Permissions & capabilities

All writes require `manage_woocommerce` (**Store Admin**). The classic save restricts the target option name to the declared section ids, so the AJAX handler cannot write arbitrary options. The REST save writes only ids present on the requested page of the processed schema, after per-field sanitization and validation.

### 3.9 WooCommerce touchpoints

None at the storage level. Several schema option lists are built from WooCommerce data (order statuses, pages).

### 3.10 Dependencies

Internal: container (shared repository instances are required so snapshots do not drift, see the comment in `AdminSettingsServiceProvider::register`). External: WordPress options API.

### 3.11 Extension points

- New setting: add a `field` element through `dokan_get_admin_settings_schema` with a unique `id`; set `legacy_key` (and a Transformer if shapes differ) if older code reads it through `dokan_get_option()`.
- Read a setting in new code: `dokan_get_container()->get( SettingsRepository::class )->get( 'canonical_id' )`; in code still addressing legacy sections: `dokan_get_option( $key, $section )`.
- Write a setting: `SettingsRepository::update( [ 'id' => $value ] )`. Do not call `update_option()` on legacy rows next to `dokan_save_legacy_settings_section()`; the repository owns that write.
- React for the settings UI follows the `dokan-settings` skill conventions in this repository.

---

## 4. Setup wizard, onboarding and admin setup guide

### 4.1 Purpose & ownership

[Lite] ships three generations of first-run configuration:

1. **Legacy PHP setup wizard** (`Admin\SetupWizard`): the `dokan-setup` page. In the admin context it now renders only an HTML shell and enqueues the React onboarding app.
2. **React onboarding app** (`dokan-admin-onboard` bundle) backed by `dokan/v1/admin/onboarding`.
3. **Admin setup guide** (`AdminSetupGuide` + steps) shown inside the React admin dashboard, backed by `dokan/v1/admin/setup-guide`. Steps write directly to the canonical store.

`SetupWizardNoWC` handles the no-WooCommerce case; `SetupWizardWCAdmin` is reached only through `SetupWizardNoWC` when `WC_VERSION < 4.6.0` (guarded by the "temporary fix" condition in `SetupWizard::__construct`), so it is inert on WooCommerce 11.2.1.

### 4.2 Entry points & bootstrap

| Entry point | Location |
|---|---|
| Activation redirect transient `_dokan_setup_page_redirect` | Set in `lite:includes/Install/Installer.php::do_install()`; consumed by `Core::redirect_after_activate()` (`lite:includes/Core.php::redirect_after_activate()`) and `WeDevs_Dokan::woocommerce_not_loaded()` |
| `dokan_redirect_to_admin_setup_wizard()` | `lite:includes/functions.php::dokan_redirect_to_admin_setup_wizard()`; redirects to `admin_url( 'index.php' )` with `page=dokan-setup` |
| `SetupWizard::__construct()` | `lite:includes/Admin/SetupWizard.php::__construct()` |
| `SetupWizard::setup_wizard()` | `lite:includes/Admin/SetupWizard.php::setup_wizard()` (`admin_init` priority 99) |
| `SetupWizardNoWC` | `lite:dokan-class.php::woocommerce_not_loaded()` (instantiated when WooCommerce is not loaded, admin only) |
| `REST\AdminOnboardingController::create_onboarding()` | `lite:includes/REST/AdminOnboardingController.php::create_onboarding()` |
| `AdminSetupGuide::get_steps()` | `lite:includes/Admin/OnboardingSetup/AdminSetupGuide.php::get_steps()` |
| `AbstractStep::save()` | `lite:includes/Admin/OnboardingSetup/Steps/AbstractStep.php::save()` |

### 4.3 Key classes

| Class | File | Responsibility |
|---|---|---|
| `Admin\SetupWizard` | `lite:includes/Admin/SetupWizard.php` | Registers a hidden `dokan-setup` submenu (`lite:includes/Admin/SetupWizard.php::admin_menus()`, parent `''`), defines steps through `dokan_admin_setup_wizard_steps` (`::set_steps()`), dispatches step handlers on POST, registers the `dokan-admin-onboard-app` script with `onboardingData` (`::register_admin_scripts()`). In admin, `set_setup_wizard_template()` prints only header and footer. |
| `Admin\SetupWizardNoWC` | `lite:includes/Admin/SetupWizardNoWC.php` | Wizard variant that offers WooCommerce installation. |
| `REST\AdminOnboardingController` | `lite:includes/REST/AdminOnboardingController.php` | Saves `dokan_onboarding`, the custom store URL (via `dokan_save_legacy_settings_section( 'dokan_general', ... )`), share-essentials, marketplace goal, and installs selected recommended plugins. |
| `Admin\OnboardingSetup\AdminSetupGuide` | `lite:includes/Admin/OnboardingSetup/AdminSetupGuide.php` | Collects steps through `dokan_admin_setup_guide_steps`, sorts by priority, tracks overall completion in `dokan_admin_setup_guide_steps_completed`. |
| `Steps\AbstractStep` | `lite:includes/Admin/OnboardingSetup/Steps/AbstractStep.php` | A step lists canonical field ids (`get_field_ids()`); `populate()` re-parents those schema fields under a wizard section; `save()` whitelists the ids and calls `SettingsRepository::update()`, then marks the step complete. |
| `BasicStep`, `CommissionStep`, `WithdrawStep`, `AppearanceStep` | `lite:includes/Admin/OnboardingSetup/Steps/` | Priorities 10/20/30/40. `BasicStep` (not skippable) covers Fee recipients, vendor order-status control and automatic Selling Activation; `CommissionStep` covers the Commission formula and values; `WithdrawStep` covers withdraw methods, minimum limit and order status; `AppearanceStep` covers store contact form, theme sidebar and vendor-info visibility. |

### 4.4 Execution flow

```mermaid
sequenceDiagram
    autonumber
    participant WP as "Activation"
    participant Core as "Core::redirect_after_activate"
    participant SW as "SetupWizard::setup_wizard"
    participant App as "React onboarding app"
    participant OC as "AdminOnboardingController"
    participant SG as "Setup guide (React dashboard)"
    participant SGC as "AdminSetupGuideController"
    participant ST as "AbstractStep::save"
    participant SR as "SettingsRepository"

    WP->>Core: "transient _dokan_setup_page_redirect (30s)"
    Core->>SW: "redirect to index.php?page=dokan-setup"
    SW->>SW: "manage_woocommerce check, set_steps, enqueue dokan-admin-onboard-app"
    SW->>App: "HTML shell (header + footer), exit"
    App->>OC: "POST dokan/v1/admin/onboarding"
    OC->>OC: "update dokan_onboarding, custom_store_url, share essentials, goal, plugins"
    OC->>OC: "do_action woocommerce_flush_rewrite_rules, dokan_after_save_admin_onboarding"
    SG->>SGC: "GET / POST dokan/v1/admin/setup-guide[/{id}]"
    SGC->>ST: "step->save(values)"
    ST->>SR: "update(whitelisted canonical ids)"
    ST->>ST: "option {storage_key}_completed = true"
```

The legacy step handlers (`dokan_setup_store_save`, `dokan_setup_selling_save`, `dokan_setup_commission_save`, `dokan_setup_withdraw_save`) still exist and save through `dokan_save_legacy_settings_section()`, so they also land in the canonical store. `dokan_setup_recommended_save` writes WooCommerce registration options and installs plugins instead (4.9). They run only when a POST with `save_step` and a valid `dokan-setup` nonce reaches `setup_wizard()`.

Opening the admin wizard switches the vendor dashboard to the new UI. `setup_wizard_header()` fires `dokan_setup_wizard_styles` (`lite:includes/Admin/SetupWizard.php::setup_wizard_header()`) on every render of the shell, and `FullWidthVendorLayout::update_layout_style()` (hooked in `lite:includes/Shortcodes/FullWidthVendorLayout.php::register_hooks()`, body in `::update_layout_style()`, admin requests only) writes `vendor_layout_style`, `vendor_product_editor` and `vendor_store_settings` = `latest` into `dokan_appearance`. From then on Products and Settings → Store link to the React screens (`lite:includes/functions-dashboard-navigation.php::dokan_get_dashboard_nav()`), although the schema default of both editor fields is `legacy` (5.6).

### 4.5 Hooks

Fired by [Lite]: `dokan_admin_setup_wizard_steps` (filter), `dokan_setup_wizard_enqueue_scripts`, `dokan_setup_wizard_styles`, `dokan_admin_setup_wizard_save_step_store`, `dokan_admin_setup_wizard_save_step_setup_selling`, `dokan_admin_setup_wizard_save_step_setup_commission`, `dokan_setup_wizard_view_withdraw_methods`, `dokan_setup_wizard_save_withdraw_options` (filter), `dokan_share_essentials_updated`, `dokan_admin_onboarding_schema` (filter), `dokan_before_save_admin_onboarding`, `dokan_admin_onboarding_response` (filter), `dokan_after_save_admin_onboarding`, `dokan_admin_setup_guide_steps` (filter), `dokan_admin_setup_guide_steps_mapper` (filter), `dokan_admin_setup_guide_is_setup_complete` (filter), `{storage_key}_skippable` (filter, per step). `AdminOnboardingController::create_onboarding` also fires WooCommerce's `woocommerce_flush_rewrite_rules` action (WooCommerce fires the same action in `wc:includes/class-wc-install.php::install()`).

Consumed by [Lite]: `user_has_cap` (`SetupWizard::set_user_cap`, only when WooCommerce is inactive), `admin_menu`, `init` (`register_admin_scripts`), `admin_init` (99). `SetupWizardWCAdmin.php` adds `woocommerce_enable_setup_wizard` → `__return_false` at file load (top of `lite:includes/Admin/SetupWizardWCAdmin.php`, before the class); WooCommerce reads it in `wc:src/Internal/Admin/Onboarding/OnboardingSetupWizard.php::do_admin_redirects()`.

### 4.6 Data storage

| Key | Type | Meaning |
|---|---|---|
| `_dokan_setup_page_redirect` | transient | One-shot activation redirect. |
| `dokan_setup_wizard_no_wc` | transient | Wizard started without WooCommerce. |
| `dokan_admin_setup_wizard_ready` | option | Legacy wizard reached the "Ready" step. |
| `dokan_onboarding` | option | Onboarding app state. |
| `dokan_share_essentials` | option | Usage-data consent from onboarding. |
| `dokan_marketplace_goal` | option | Marketplace goal from onboarding. |
| `dokan_admin_setup_guide_steps_completed` | option | Setup guide completed. |
| `dokan_admin_onboarding_setup_step_{basic,commission,withdraw,appearance}_completed` | option | Per-step completion flags. |
| `woocommerce_setup_background_installing_{plugin}` | option | Background plugin install marker (`SetupWizard::install_plugin`). |

Setting values themselves go to `dokan_admin_settings` (section 3).

### 4.7 REST / AJAX endpoints

| Route | Method | Permission |
|---|---|---|
| `dokan/v1/admin/onboarding` | GET, POST | `manage_woocommerce` |
| `dokan/v1/admin/setup-guide` | GET, `EDITABLE` | `manage_woocommerce` |
| `dokan/v1/admin/setup-guide/{id}` (`[\w-]+`) | GET, `EDITABLE` | `manage_woocommerce` |

### 4.8 Permissions & capabilities

`SetupWizard` registers its hooks only if `current_user_can( 'manage_woocommerce' )` and re-checks in `setup_wizard()`. When WooCommerce is not active, `set_user_cap()` grants `manage_woocommerce` to users who hold `manage_options`, so a Site Admin can reach the wizard before WooCommerce defines the capability. Legacy step handlers verify the `dokan-setup` nonce; step navigation verifies `dokan_admin_setup_wizard_nonce`. Plugin installation additionally requires `install_plugins` and `activate_plugins` (`user_can_install_plugin()`). Onboarding rejects reserved WordPress slugs as the store URL.

### 4.9 WooCommerce touchpoints

Disables WooCommerce's own setup wizard redirect while `SetupWizardWCAdmin.php` is loaded; the recommended step enables WooCommerce account registration options (`woocommerce_enable_myaccount_registration`, `woocommerce_registration_generate_username`, `woocommerce_registration_generate_password`) in `dokan_setup_recommended_save()`.

### 4.10 Dependencies

Internal: settings store (section 3), `RecommendedPlugins`, `SettingsRegistry` for step field definitions. External: `WC_Admin_Setup_Wizard` (only for `SetupWizardWCAdmin`), WordPress plugin installer.

### 4.11 Extension points

Add a setup-guide step by subclassing `Steps\AbstractStep`, declaring `$id`, `$priority`, `$storage_key` and `get_field_ids()`, and registering it as a `Hookable` service. Add a legacy wizard step through `dokan_admin_setup_wizard_steps`.

---

## 5. Vendor dashboard

### 5.1 Purpose & ownership

[Lite] owns the frontend vendor dashboard: the `[dokan-dashboard]` shortcode page, its rewrite endpoints, the PHP templates for overview, products, orders, Withdraw, Reverse withdrawal and settings, the navigation menu, and the React "new" dashboard mounted at the `new` endpoint. An add-on may add menu items, endpoints and templates through the filters in 5.5.

### 5.2 Entry points & bootstrap

| Entry point | Location |
|---|---|
| `dokan()->dashboard` (`Dashboard\Manager`) | `lite:includes/Dashboard/Manager.php::__construct()`; builds `Templates\Manager` |
| `Dashboard\Templates\Manager::__construct()` | `lite:includes/Dashboard/Templates/Manager.php::__construct()`; instantiates `Main`, `Dashboard`, `Products`, `Orders`, `Settings`, `Withdraw`, `MultiStepCategories`, `ReverseWithdrawal`, `NewDashboard` |
| `Shortcodes\Dashboard::render_shortcode()` | `lite:includes/Shortcodes/Dashboard.php::render_shortcode()` |
| `Rewrites::register_rule()` | `lite:includes/Rewrites.php::register_rule()` (query vars via `dokan_query_var_filter`) |
| `dokan_get_dashboard_nav()` | `lite:includes/functions-dashboard-navigation.php::dokan_get_dashboard_nav()` |
| `dokan_get_restricted_dashboard_routes()` (since 5.3.3) | `lite:includes/functions-dashboard-navigation.php::dokan_get_restricted_dashboard_routes()` |
| `dokan_dashboard_nav()` | `lite:includes/functions-dashboard-navigation.php::dokan_dashboard_nav()` |
| `dokan_get_navigation_url()` | `lite:includes/functions.php::dokan_get_navigation_url()` |
| `dokan_is_seller_dashboard()` | `lite:includes/functions.php::dokan_is_seller_dashboard()` |
| `VendorNavMenuChecker::__construct()` | `lite:includes/VendorNavMenuChecker.php::__construct()` |
| `NewDashboard::__construct()` | `lite:includes/Dashboard/Templates/NewDashboard.php::__construct()` |

### 5.3 Key classes

| Class / function | File | Responsibility |
|---|---|---|
| `Shortcodes\Dashboard` | `lite:includes/Shortcodes/Dashboard.php` | Router: requires WooCommerce and `dokan_is_user_seller()`, filters query vars through `dokan_dashboard_shortcode_query_vars`, loads the template for the matched endpoint after a capability check, else fires `dokan_load_custom_template`. |
| `Templates\Main` | `lite:includes/Dashboard/Templates/Main.php` | Renders the side navigation on `dokan_dashboard_content_before`; adds notification counts to menu titles. |
| `Templates\Dashboard` | `lite:includes/Dashboard/Templates/Dashboard.php` | Overview widgets (big counters, orders, products, sales chart) when WooCommerce Analytics is disabled. |
| `Templates\Orders`, `Templates\Products`, `Templates\Settings`, `Templates\Withdraw`, `Templates\ReverseWithdrawal`, `Templates\MultiStepCategories` | `lite:includes/Dashboard/Templates/` | Screen-specific handlers and template parts (documented in the products, orders and Withdraw architecture docs). `Templates\Settings` saves Store profile settings and fires `dokan_store_profile_saved`. |
| `Templates\NewDashboard` | `lite:includes/Dashboard/Templates/NewDashboard.php` | Adds the `new` query var, renders `dashboard/new-dashboard` (React mount) for users with `dokan_view_overview_menu`, enqueues `dokan-react-frontend`. |
| `VendorNavMenuChecker` | `lite:includes/VendorNavMenuChecker.php` | For each menu item with a `react_route`, rewrites its URL to `{dashboard}/new/#{route}` unless the active theme overrides one of the PHP templates the legacy screen depends on; reports overrides as an admin notice and a Status section. |
| `LegacySwitcher::is_product_editor_legacy_preferred()` / `is_store_settings_legacy_preferred()` | `lite:includes/Admin/Dashboard/LegacySwitcher.php::is_product_editor_legacy_preferred()`, `::is_store_settings_legacy_preferred()` | Decide whether Products and Settings → Store link to legacy PHP screens or React routes. |

### 5.4 Execution flow

```mermaid
flowchart TD
    A["Request to dashboard page (dokan_pages.dashboard)"] --> B["[dokan-dashboard] shortcode"]
    B --> C{"WC active and dokan_is_user_seller?"}
    C -- no --> X["message"]
    C -- yes --> D["filter dokan_dashboard_shortcode_query_vars"]
    D --> E{"query var"}
    E -- products --> P["cap dokan_view_product_menu -> products/products"]
    E -- new-product --> NP["cap dokan_add_product -> dokan_render_new_product_template"]
    E -- orders --> O["cap dokan_view_order_menu -> orders/orders"]
    E -- withdraw --> W["cap dokan_view_withdraw_menu -> withdraw/withdraw"]
    E -- reverse-withdrawal --> RW["cap dokan_view_withdraw_menu -> reverse-withdrawal/reverse-withdrawal"]
    E -- settings --> S["settings/store"]
    E -- edit-account --> EA["dashboard/edit-account"]
    E -- "page (root)" --> OV["cap dokan_view_overview_menu -> dashboard/dashboard"]
    E -- other --> CT["do_action dokan_load_custom_template"]
    CT --> NEW{"query var 'new'?"}
    NEW -- yes --> R["NewDashboard: dashboard/new-dashboard (React, hash routes)"]
    NEW -- no --> PRO["other listeners (Withdraw requests, add-on endpoints)"]
```

Every template calls `do_action( 'dokan_dashboard_content_before' )`, on which `Templates\Main::dashboard_side_navigation()` renders `global/dashboard-nav` with the active menu (filterable through `dokan_dashboard_nav_active`).

**Navigation build.** `dokan_get_dashboard_nav()` defines `dashboard`, `products`, `orders`, `withdraw`, `settings` (with `store` and `payment` submenus), applies `dokan_get_dashboard_settings_nav` and `dokan_get_dashboard_nav`, assigns default positions (190 for menus, 200 for submenus), applies `dokan_dashboard_nav_submenu` per menu, sorts by `pos`, and removes entries whose `permission` capability the user lacks (`lite:includes/functions-dashboard-navigation.php::dokan_check_menu_permission()`). A menu whose submenus are all filtered out is dropped. When WooCommerce Analytics is enabled, the Dashboard item links to `?path=%2Fanalytics%2FOverview`.

**React route rewriting.** `VendorNavMenuChecker::convert_to_react_menu()` runs on `dokan_get_dashboard_nav` at priority 999. For an item with `react_route`, it checks the template dependency list (for example `settings/store` depends on `settings/store-form`, `settings/store-time`, `settings/address-form`, `maps/dokan-maps-with-search`; `withdraw` depends on ten `withdraw/*` templates). If none of those templates is overridden by the theme or by a `dokan_get_template_part` filter, the URL becomes `dokan_get_navigation_url( 'new' ) . '#' . $route`. `maybe_rewrite_to_react_route()` applies the same mapping to `dokan_get_navigation_url( $name )` calls.

**Switched-off menus.** A switched-off dashboard menu closes its routes on both the legacy and the React dashboard ([ADR-0009](../0009-switched-off-dashboard-menus-close-their-routes-and-store-links.md)). An add-on that lets the Store Admin switch menus off marks those items `is_switched_on => false`. `dokan_get_restricted_dashboard_routes()` collects the hash routes of those items (and their submenus), and `Assets` localizes them as `dokanFrontend.restrictedRoutes` on the vendor dashboard (`lite:includes/Assets.php::load_dokan_global_scripts()`); the React router renders its 403 screen for a matching route or any sub-route (`lite:src/routing/index.tsx::isRestrictedRoute()`, `::withRouter()`). Legacy PHP routes are closed through the `dokan_dashboard_shortcode_query_vars` filter: a listener returns a `WP_Error`, which the shortcode renders as an error message (`lite:includes/Shortcodes/Dashboard.php::render_shortcode()`).

### 5.5 Hooks

Fired by [Lite]:

| Hook | Type | Fired in |
|---|---|---|
| `dokan_query_var_filter` | filter | `Rewrites::register_rule` (endpoint list) |
| `dokan_dashboard_shortcode_query_vars` | filter | `Shortcodes\Dashboard::render_shortcode` |
| `dokan_render_new_product_template` | action | `Shortcodes\Dashboard::render_shortcode` |
| `dokan_load_custom_template` | action | `Shortcodes\Dashboard::render_shortcode` |
| `dokan_dashboard_content_before`, `dokan_dashboard_content_inside_before`, `dokan_dashboard_before_widgets`, `dokan_dashboard_left_widgets`, `dokan_dashboard_right_widgets` | action | dashboard templates (`templates/dashboard/dashboard.php`) |
| `dokan_dashboard_widget_applicable` | filter | `Templates\Dashboard` widget methods |
| `dokan_get_dashboard_nav`, `dokan_get_dashboard_settings_nav`, `dokan_dashboard_nav_submenu` | filter | `dokan_get_dashboard_nav()` |
| `dokan_dashboard_nav_active` | filter | `Templates\Main::dashboard_side_navigation` |
| `dokan_load_hamburger_menu`, `dokan_dashboard_nav_menu_key`, `dokan_dashboard_nav_submenu_key`, `dokan_vendor_dashboard_menu_title`, `dokan_dashboard_nav_common_link` | filter | `dokan_dashboard_nav()` |
| `dokan_get_navigation_url` | filter | `dokan_get_navigation_url()` |
| `dokan_get_dashboard_page_id`, `dokan_get_current_page_id` | filter | `dokan_is_seller_dashboard()` |
| `dokan_get_dashboard_nav_template_dependency`, `dokan_get_dashboard_nav_template_dependency_resolutions`, `dokan_is_dashboard_nav_dependency_resolved`, `dokan_get_url_for_react_route` | filter | `VendorNavMenuChecker` |
| `dokan_store_profile_settings_args` (filter), `dokan_store_profile_saved` (action) | | `Templates\Settings::insert_settings_info` |

Consumed by [Lite]: `dokan_get_dashboard_nav` (999, `VendorNavMenuChecker`; `Templates\Orders::add_pending_order_count`), `dokan_get_navigation_url` (5), `dokan_admin_notices`, `dokan_get_admin_status_schema`, `dokan_query_var_filter` (`NewDashboard`), `dokan_load_custom_template` (`NewDashboard`, `Templates\Withdraw`), `wp_enqueue_scripts`, `template_redirect` (`Templates\Orders::handle_order_export`, `Templates\Withdraw`), `body_class`, `wp_footer` (`MultiStepCategories`).

### 5.6 Data storage

| Key | Type | Meaning |
|---|---|---|
| `dokan_pages` → `dashboard` | legacy setting | Page id hosting `[dokan-dashboard]`; read by `dokan_get_navigation_url()` and `dokan_is_seller_dashboard()`. |
| `dokan_appearance` → `vendor_product_editor`, `vendor_store_settings` | legacy setting | Read by `LegacySwitcher::is_product_editor_legacy_preferred()` / `is_store_settings_legacy_preferred()`; for a logged-in user the value `latest` selects the React screen, anything else the legacy PHP screen. With no current user (cron, emails) both return `false`, so the React screen is assumed (`lite:includes/Admin/Dashboard/LegacySwitcher.php::is_product_editor_legacy_preferred()`, `::is_store_settings_legacy_preferred()`). The canonical default is `legacy` (`lite:includes/Admin/Settings/Schema/SettingsSchema.php::appearance_page()`), but the admin setup wizard writes `latest` (4.4). |
| `dokan_appearance` → `vendor_layout_style` | legacy setting | `latest` serves the full-width React vendor dashboard layout (`FullWidthVendorLayout::is_latest_layout()`; schema default `legacy`, `lite:includes/Admin/Settings/Schema/SettingsSchema.php::appearance_page()`); also set to `latest` by the admin setup wizard. |
| `dokan_profile_settings` | user meta | Store profile written by `Templates\Settings`. |

### 5.7 REST / AJAX endpoints

| Route | Method | Permission |
|---|---|---|
| `dokan/v1/vendor-dashboard` | GET | `is_user_logged_in`; data scoped to `dokan_get_current_user_id()` |
| `dokan/v1/vendor-dashboard/profile`, `/sales`, `/products`, `/orders` | GET | same |
| `dokan/v1/vendor-dashboard/preferences` | GET | `__return_true` (site preferences for the React dashboard) |

### 5.8 Permissions & capabilities

The shortcode requires a Vendor (`dokan_is_user_seller()`). Each screen checks a Dokan capability from `dokan_get_all_caps()` (`lite:includes/functions.php::dokan_get_all_caps()`): `dokan_view_overview_menu`, `dokan_view_product_menu`, `dokan_add_product`, `dokan_view_order_menu`, `dokan_view_withdraw_menu`, `dokan_view_store_settings_menu`, `dokan_view_store_payment_menu`. Menu items carry the same capability in `permission` and are hidden when it is missing. Switched-off menus are also closed as routes, on both the legacy and the React dashboard (5.4). Vendor Staff act within their Vendor's scope because data access uses `dokan_get_current_user_id()` ([ADR-0007](../0007-staff-actions-gated-by-dokan-capabilities.md)).

### 5.9 WooCommerce touchpoints

The shortcode requires WooCommerce. Rewrite rules read `woocommerce_permalinks` for the product base. The React dashboard uses WooCommerce REST and analytics endpoints (section 6).

### 5.10 Dependencies

Internal: `Rewrites`, `LegacySwitcher`, `ReportUtil`, template loader `dokan_get_template_part()`. External: WordPress rewrite API, `dokan-react-frontend` bundle.

### 5.11 Extension points

- Add a dashboard menu item: filter `dokan_get_dashboard_nav` with `title`, `icon`, `url`, `pos`, `permission`, optional `react_route` and `submenu`.
- Add an endpoint: add it via `dokan_query_var_filter`, then render it on `dokan_load_custom_template`.
- Mark a React route as dependent on PHP templates: filter `dokan_get_dashboard_nav_template_dependency`.

---

## 6. Vendor analytics and legacy reports

### 6.1 Purpose & ownership

[Lite] scopes WooCommerce Analytics to a Vendor and adds a Dokan order-stats lookup table so analytics can separate parent orders, Suborders, refunds and admin-only orders. The table also feeds the admin dashboard statistics (section 10). When WooCommerce Analytics is disabled, the vendor overview uses the PHP widgets and `includes/reports.php`.

The switch is `ReportUtil::is_analytics_enabled()` (`lite:includes/Utilities/ReportUtil.php::is_analytics_enabled()`): `yes` in WooCommerce's `woocommerce_analytics_enabled` option (`wc:src/Internal/Admin/Analytics.php::TOGGLE_OPTION_NAME`), filterable through `dokan_is_analytics_enabled`.

### 6.2 Entry points & bootstrap

| Entry point | Location |
|---|---|
| `ScheduleListener::register_hooks()` | `lite:includes/Analytics/Reports/Orders/Stats/ScheduleListener.php::register_hooks()` (also called from its constructor; WordPress deduplicates the identical callbacks) |
| `Orders\Stats\DataStore::update()` | `lite:includes/Analytics/Reports/Orders/Stats/DataStore.php::update()` |
| `BaseQueryFilter::get_vendor_id()` | `lite:includes/Analytics/Reports/BaseQueryFilter.php::get_vendor_id()` |
| `VendorDashboardManager::register_hooks()` | `lite:includes/Analytics/VendorDashboardManager.php::register_hooks()` |
| `Analytics\Assets::register_hooks()` | `lite:includes/Analytics/Assets.php::register_hooks()` (no-op unless analytics is enabled) |
| `dokan_get_order_report_data()` | `lite:includes/reports.php::dokan_get_order_report_data()` |
| `dokan_dashboard_sales_overview()` | `lite:includes/reports.php::dokan_dashboard_sales_overview()` |

### 6.3 Key classes

| Class | File | Responsibility |
|---|---|---|
| `Reports\Orders\Stats\DataStore` | `lite:includes/Analytics/Reports/Orders/Stats/DataStore.php` | Writes one row per order or refund into `{prefix}dokan_order_stats` (Commission/Earning breakdown from `OrderCommission`), deletes rows on order deletion. |
| `Reports\Orders\Stats\ScheduleListener` | `lite:includes/Analytics/Reports/Orders/Stats/ScheduleListener.php` | Mirrors WooCommerce's analytics sync into the Dokan table. |
| `Reports\OrderType` | `lite:includes/Analytics/Reports/OrderType.php` | Classifies an order: parent (0), single-vendor (1), Suborder (2), parent refund (3), Suborder refund (4), single refund (5), advertisement order/refund (6/7), vendor subscription order/refund (8/9). Special types come from `dokan_get_order_type`. Provides admin vs Vendor type sets. |
| `Reports\BaseQueryFilter` and the per-report `QueryFilter` classes | `lite:includes/Analytics/Reports/` | Join `dokan_order_stats` into WooCommerce analytics SQL and filter by order type and Vendor. |
| `Reports\DataStoreModifier` | `lite:includes/Analytics/Reports/DataStoreModifier.php` | Swaps certain WooCommerce report data stores for Dokan subclasses (`woocommerce_data_stores`) and adds Dokan column types. |
| `Reports\CacheKeyModifier`, `Reports\DataStoreCacheModifier` | `lite:includes/Analytics/Reports/` | Add the Vendor id to `woocommerce_analytics_{entity}_query_args` so WooCommerce report caches are per Vendor. |
| `Analytics\VendorDashboardManager` | `lite:includes/Analytics/VendorDashboardManager.php` | Mounts `#dokan-analytics-app` on the vendor overview, lets Vendors read their own analytics through the WooCommerce Analytics routes, scopes product queries, adjusts revenue-stats schema and performance indicators, adds preload endpoints. |
| `Analytics\Settings`, `Analytics\Assets` | `lite:includes/Analytics/` | Localized WooCommerce-admin-like settings for the frontend analytics bundle and its script registration. |

### 6.4 Execution flow

```mermaid
sequenceDiagram
    autonumber
    participant WC as "WooCommerce Orders\\Stats\\DataStore"
    participant SL as "ScheduleListener"
    participant DS as "Dokan Orders\\Stats\\DataStore"
    participant DB as "dokan_order_stats"
    participant Q as "WooCommerce SqlQuery"
    participant QF as "Dokan QueryFilter"

    WC->>SL: "do_action woocommerce_analytics_update_order_stats(order_id)"
    SL->>DS: "sync_order(order_id) -> update(order)"
    DS->>DS: "OrderType::get_type, OrderCommission (shop_order)"
    DS->>DB: "REPLACE row (filter dokan_analytics_update_order_stats_data)"
    DS-->>DS: "do_action dokan_analytics_update_order_stats"
    WC->>SL: "do_action woocommerce_analytics_delete_order_stats"
    SL->>DS: "delete_order -> do_action dokan_analytics_delete_order_stats"

    Q->>QF: "filter woocommerce_analytics_clauses_join_{context}"
    QF-->>Q: "JOIN dokan_order_stats"
    Q->>QF: "filter woocommerce_analytics_clauses_where_{context}"
    QF-->>Q: "order_type IN (...) AND vendor_id = get_vendor_id()"
```

`BaseQueryFilter::get_vendor_id()` returns 0 for anonymous users, `dokan_get_current_user_id()` for users without `view_woocommerce_reports`, and the `sellers` query parameter for users with it (Store Admins filtering by Vendor).

**Legacy reports (`includes/reports.php`).** Loaded only when the premium add-on's `dokan_pro()` function does not exist. `dokan_get_order_report_data()` is a clone of `WC_Admin_Report::get_order_report_data()` that joins `{prefix}dokan_orders` and restricts to the current Vendor; results are cached with `Cache::set_transient()` in group `report_data_seller_{vendor_id}` for one hour (range ending today) or 24 hours. `dokan_dashboard_sales_overview()` renders the month-to-date chart used by `templates/dashboard/sales-chart-widget.php`. `VendorDashboardController::get_sales_reports` also calls `dokan_get_order_report_data()`.

### 6.5 Hooks

Fired by [Lite]: `dokan_analytics_update_order_stats_data` (filter), `dokan_analytics_update_order_stats`, `dokan_analytics_delete_order_stats`, `dokan_get_order_type` (filter), `dokan_is_analytics_enabled` (filter), `dokan_analytics_reports_settings` (filter), `dokan_reports_get_order_report_query` (filter), `dokan_reports_get_order_report_data` (filter), plus entity-list filters in `CacheKeyModifier::get_entities` and `DataStoreCacheModifier::get_entities`.

Consumed by [Lite] from [WooCommerce]:

| Hook | Callback | Fired in WooCommerce |
|---|---|---|
| `woocommerce_analytics_update_order_stats` | `ScheduleListener::sync_dokan_order` | `wc:src/Admin/API/Reports/Orders/Stats/DataStore.php::update()` |
| `woocommerce_analytics_delete_order_stats` | `ScheduleListener::delete_order` | `wc:src/Admin/API/Reports/Orders/Stats/DataStore.php::delete_order()`, `::delete_refund()` |
| `woocommerce_analytics_clauses_{join,where,select}_{context}` | `QueryFilter` classes | `wc:src/Admin/API/Reports/SqlQuery.php::get_sql_clause()` |
| `woocommerce_analytics_order_excludes`, `woocommerce_analytics_order_includes` | `Orders\QueryFilter::exclude_order_ids` | `wc:src/Admin/API/Reports/DataStore.php::get_filtered_ids()` |
| `woocommerce_admin_report_columns` | `Orders\QueryFilter::modify_admin_report_columns` | `wc:src/Admin/API/Reports/DataStore.php::__construct()` |
| `woocommerce_analytics_{entity}_query_args` | `CacheKeyModifier::apply_seller_filter`, `DataStoreCacheModifier::add_query_param` | `wc:src/Admin/API/Reports/GenericQuery.php::get_data()`, `wc:src/Admin/API/Reports/FilteredGetDataTrait.php::get_data()` |
| `woocommerce_data_stores` | `DataStoreModifier::modify_wc_products_stats_datastore` | `wc:includes/class-wc-data-store.php::__construct()` |
| `woocommerce_rest_reports_column_types` | `DataStoreModifier::add_dokan_column_types` | `wc:src/Admin/API/Reports/DataStore.php::cast_numbers()` |
| `woocommerce_rest_check_permissions` | `VendorDashboardManager::woocommerce_rest_check_permissions` (20) | `wc:includes/wc-rest-functions.php::wc_rest_check_post_permissions()` and siblings |
| `woocommerce_rest_product_object_query` | `VendorDashboardManager::product_query_args` | `wc:includes/rest-api/Controllers/Version3/class-wc-rest-crud-controller.php::prepare_objects_query()` |
| `woocommerce_rest_report_revenue_stats_schema` | `VendorDashboardManager::revenue_stats_schema` | `wc:includes/rest-api/Controllers/Version3/class-wc-rest-controller.php::add_additional_fields_schema()` (`woocommerce_rest_{title}_schema`) |
| `woocommerce_rest_report_sort_performance_indicators` | `VendorDashboardManager::sort_performance_indicators` | `wc:src/Admin/API/Reports/PerformanceIndicators/Controller.php::sort()` |
| `woocommerce_component_settings_preload_endpoints` | `VendorDashboardManager::add_preload_endpoints` (20) | `wc:src/Internal/Admin/Settings.php::add_component_settings()` |

Also consumed: `dokan_dashboard_before_widgets` (20, analytics mount).

### 6.6 Data storage

Table `{prefix}dokan_order_stats`, created by `Installer::create_dokan_order_stats_table()` (`lite:includes/Install/Installer.php::create_dokan_order_stats_table()`):

| Column | Type | Meaning |
|---|---|---|
| `order_id` | bigint unsigned, PK | Order or refund id. |
| `vendor_id` | bigint unsigned, indexed | Owning Vendor (0 for parent orders). |
| `order_type` | tinyint, indexed | `OrderType` constant (0-9). |
| `vendor_earning`, `vendor_gateway_fee`, `vendor_shipping_fee`, `vendor_discount`, `vendor_shipping_tax`, `vendor_order_tax` | double | Vendor side of the split (Earning and fees). |
| `admin_earning`, `admin_commission`, `admin_gateway_fee`, `admin_shipping_fee`, `admin_discount`, `admin_shipping_tax`, `admin_order_tax`, `admin_subsidy` | double | Admin side (Commission and fees). |

Legacy reports read `{prefix}dokan_orders` and cache in Dokan transients (`report_data_seller_{id}` group).

### 6.7 REST / AJAX endpoints

No Dokan routes; Vendors call WooCommerce Analytics routes (`wc-analytics/*`) to read their own analytics.

### 6.8 Permissions & capabilities

Vendors (`dokan_is_user_seller( dokan_get_current_user_id() )`) read their own analytics on the vendor dashboard. Data is restricted to the Vendor by the `vendor_id` WHERE clause; users with `view_woocommerce_reports` can choose a Vendor through `sellers` ([ADR-0095](../0095-a-vendor-sees-only-their-own-vendor-orders-in-analytics-and-only-report-managers-can-choose-a-vendor.md)).

### 6.9 WooCommerce touchpoints

See 6.5. Dokan rows follow WooCommerce's own analytics sync schedule.

### 6.10 Dependencies

Internal: `Commission\OrderCommission`, `ReportUtil`, `Cache`. External: WooCommerce Admin reports API (`Automattic\WooCommerce\Admin\API\Reports\*`).

### 6.11 Extension points

Classify custom orders through `dokan_get_order_type`; add columns to the stats row through `dokan_analytics_update_order_stats_data` (and the table); add entities to per-Vendor cache keys through the `get_entities()` filters.

---

## 7. Dokan Intelligence (AI Assist)

### 7.1 Purpose & ownership

[Lite] provides AI text (and optionally image) generation for Vendors on the vendor dashboard, using a provider/model registry. Lite ships providers `OpenAI` and `Gemini` with their models. The REST controller resolves the provider and model configured by the Store Admin and forwards the prompt to the provider API.

### 7.2 Entry points & bootstrap

| Entry point | Location |
|---|---|
| `Intelligence\Admin\Settings::register_hooks()` | `lite:includes/Intelligence/Admin/Settings.php::register_hooks()` (adds the controller to `dokan_rest_api_class_map`) |
| `AIRequestController::register_routes()` | `lite:includes/Intelligence/REST/AIRequestController.php::register_routes()` |
| `AIRequestController::handle_request()` | `lite:includes/Intelligence/REST/AIRequestController.php::handle_request()` |
| `Intelligence\Manager::is_configured()` | `lite:includes/Intelligence/Manager.php::is_configured()` |
| `Intelligence\Assets::register_hooks()` | `lite:includes/Intelligence/Assets.php::register_hooks()` |

### 7.3 Key classes

| Class | File | Responsibility |
|---|---|---|
| `Intelligence\Manager` | `lite:includes/Intelligence/Manager.php` | Active engine per generation type (`dokan_ai_{prefix}engine`, default `openai`), configured check (API key present), provider registry through `dokan_intelligence_providers`, type prefix (`''`, `image_`, `video_`). |
| `Services\Provider` | `lite:includes/Intelligence/Services/Provider.php` | Base provider; enlists itself on `dokan_intelligence_providers`; collects models through `dokan_intelligence_provider_{id}_models`; `resolve_model()` falls back to a default when a saved model id was retired. |
| `Services\Model` | `lite:includes/Intelligence/Services/Model.php` | Base model; enlists on its provider's models filter; `request()` posts JSON with `wp_remote_post` (60 s timeout) and maps provider errors to exception codes 401/429/500. |
| `Services\Providers\OpenAI`, `Services\Providers\Gemini` and `Services\Models\*` | `lite:includes/Intelligence/Services/` | Concrete providers and models. |
| `Utils\PromptUtils`, `Utils\AISupportedFields` | `lite:includes/Intelligence/Utils/` | Per-field personalized prompt prefix (`dokan_ai_get_prompt`), supported fields (`dokan_ai_get_supported_fields`). |
| `Intelligence\Admin\Settings` | `lite:includes/Intelligence/Admin/Settings.php` | Classic screen section `dokan_ai` and fields; remaps retired model values on read. The React screen uses `SettingsSchema::ai_assist_page()`. |
| `Intelligence\Assets` | `lite:includes/Intelligence/Assets.php` | Enqueues `dokan-ai-script` on the vendor dashboard only when configured. |

### 7.4 Execution flow

```mermaid
flowchart TD
    A["POST dokan/v1/ai/generate {prompt, payload}"] --> B["check_permission: dokandar"]
    B --> C["type = payload.type (default text), field"]
    C --> D{"type image and dokan_ai_image_gen_availability != on?"}
    D -- yes --> E1["400 dokan_ai_not_configured"]
    D -- no --> F{"Manager::is_configured(type)?"}
    F -- no --> E1
    F -- yes --> G["provider = active_engine(type), model id = dokan_ai_{prefix}{provider}_model"]
    G --> H["Provider::resolve_model(type, model id)"]
    H --> I["model->process_{type}(PromptUtils::prepare_prompt(field, prompt), args)"]
    I --> J["wp_remote_post to provider API"]
    J --> K["rest_ensure_response"]
    J -- "error 401/429" --> E2["401 dokan_ai_service_error"]
    J -- "other error" --> E3["403 dokan_ai_service_error"]
```

### 7.5 Hooks

Fired by [Lite]: `dokan_intelligence_providers`, `dokan_intelligence_{type}_supported_providers`, `dokan_intelligence_provider_{id}_models`, `dokan_intelligence_{id}_provider_{model}_model`, `dokan_intelligence_{id}_provider_resolved_model`, `dokan_intelligence_{id}_provider_models_by_type`, `dokan_intelligence_models_supports_generation_type`, `dokan_ai_settings_fields`, `dokan_ai_get_supported_fields`, `dokan_ai_get_prompt`, and the active-engine filter in `Manager::active_engine` (all filters).

Consumed: `dokan_settings_sections`, `dokan_settings_fields`, `dokan_rest_api_class_map`, `dokan_get_settings_values`, `init`, `wp_enqueue_scripts`.

### 7.6 Data storage

Legacy section `dokan_ai` (read with `dokan_get_option( ..., 'dokan_ai' )`, so it passes through the Legacy bridge like any other setting): `dokan_ai_engine`, `dokan_ai_image_engine`, `dokan_ai_{provider}_api_key`, `dokan_ai_image_{provider}_api_key`, `dokan_ai_{provider}_model`, `dokan_ai_image_{provider}_model`, `dokan_ai_image_gen_availability`. No custom tables.

### 7.7 REST / AJAX endpoints

| Route | Method | Permission |
|---|---|---|
| `dokan/v1/ai/generate` | `EDITABLE` (POST/PUT/PATCH) | `VendorAuthorizable::check_permission` → `current_user_can( 'dokandar' )` |

### 7.8 Permissions & capabilities

Only users with `dokandar` (Vendors, and Vendor Staff where granted) can call the endpoint. Image generation additionally requires the Store Admin toggle `dokan_ai_image_gen_availability`, enforced server-side. API keys are stored in settings and sent only to the provider endpoint.

### 7.9 WooCommerce touchpoints

N/A at the PHP level; the frontend uses it on product fields.

### 7.10 Dependencies

Internal: settings store, `DokanBaseVendorController`. External: OpenAI and Google Gemini HTTP APIs.

### 7.11 Extension points

Add a provider by subclassing `Services\Provider` and registering it as a `Hookable` service (it enlists itself); add a model by subclassing `Services\Model` with `get_provider_id()`, `get_url()`, `get_headers()`, `get_payload()` and a `process_{type}()` method.

---

## 8. Emails

### 8.1 Purpose & ownership

[Lite] registers its transactional emails as `WC_Email` subclasses, so they appear in WooCommerce → Settings → Emails and use WooCommerce's mailer, template loader and per-email settings. An add-on may add more email classes through `dokan_email_classes`.

### 8.2 Entry points & bootstrap

| Entry point | Location |
|---|---|
| `Emails\Manager::__construct()` | `lite:includes/Emails/Manager.php::__construct()` (`email` alias, Path B) |
| `Emails\Manager::load_dokan_emails()` | `lite:includes/Emails/Manager.php::load_dokan_emails()` on `woocommerce_email_classes` (35) |
| `Emails\Manager::register_email_actions()` | `lite:includes/Emails/Manager.php::register_email_actions()` on `woocommerce_email_actions` |
| `Emails\Manager::set_email_template_directory()` | `lite:includes/Emails/Manager.php::set_email_template_directory()` on `woocommerce_template_directory` (15) |

WooCommerce fires `woocommerce_email_classes` in `wc:includes/class-wc-emails.php::init()`, `woocommerce_email_actions` in `WC_Emails::init_transactional_emails()` (`wc:includes/class-wc-emails.php::init_transactional_emails()`) and `woocommerce_template_directory` in `wc:includes/emails/class-wc-email.php::get_theme_template_file()` and `::admin_options()`.

### 8.3 Key classes

| WC email key | Class | `id` | Template | Trigger hook (priority) | Recipient |
|---|---|---|---|---|---|
| `Dokan_Email_New_Product` | `NewProduct` | `new_product` | `emails/new-product.php` | `dokan_new_product_added`, `dokan_product_updated` (30) | Admin (`recipient` setting, default `admin_email`) |
| `Dokan_Email_New_Product_Pending` | `NewProductPending` | `new_product_pending` | `emails/new-product-pending.php` | `dokan_new_product_added`, `dokan_product_updated` (30) | Admin |
| `Dokan_Email_Product_Published` | `ProductPublished` | `pending_product_published` | `emails/product-published.php` | `dokan_pending_product_published_notification` (30) | Vendor |
| `Dokan_Email_New_Seller` | `NewSeller` | `dokan_new_seller` | `emails/new-seller-registered.php` | `dokan_new_seller_created` (30) | Admin |
| `Dokan_Email_Vendor_Withdraw_Request` | `VendorWithdrawRequest` | `dokan_vendor_withdraw_request` | `emails/withdraw-new.php` | `dokan_withdraw_created` (30) | Admin |
| `Dokan_Email_Withdraw_Approved` | `WithdrawApproved` | `dokan_vendor_withdraw_approved` | `emails/withdraw-approve.php` | `dokan_withdraw_request_approved` (30) | Vendor |
| `Dokan_Email_Withdraw_Cancelled` | `WithdrawCancelled` | `dokan_vendor_withdraw_cancelled` | `emails/withdraw-cancel.php` | `dokan_withdraw_request_cancelled` (30) | Vendor |
| `Dokan_Email_Contact_Seller` | `ContactSeller` | `dokan_contact_seller` | `emails/contact-seller.php` | `dokan_trigger_contact_seller_mail` (30) | Vendor |
| `Dokan_Email_New_Order` | `VendorNewOrder` | `dokan_vendor_new_order` | `emails/vendor-new-order.php` | `woocommerce_order_status_{pending,failed,cancelled}_to_{processing,completed,on-hold}_notification` (10) | Vendor |
| `Dokan_Email_Completed_Order` | `VendorCompletedOrder` | `dokan_vendor_completed_order` | `emails/vendor-completed-order.php` | `woocommerce_order_status_completed_notification` (10) | Vendor |
| `Dokan_Email_Reverse_Withdrawal_Invoice` | `ReverseWithdrawalInvoice` | `reverse_withdrawal_invoice` | `emails/reverse-withdrawal-invoice.php` | `dokan_reverse_withdrawal_invoice_email_sent` (30) | Vendor |
| `Dokan_Email_Vendor_Product_Review` | `VendorProductReview` | `dokan_product_review` | `emails/vendor-product-review.php` | `wp_set_comment_status`, `comment_post` (35) | Vendor |

Trigger sources in Lite: `dokan_new_product_added` / `dokan_product_updated` from `dokan_save_product()` (`lite:includes/Product/functions.php::dokan_save_product()`), the legacy dashboard form handlers, `REST\Manager` and `ProductControllerV3`; `dokan_new_seller_created` from `Registration` (`lite:includes/Registration.php::save_vendor_info()`) and `lite:includes/functions.php::dokan_user_update_to_seller()`; `dokan_withdraw_created` from `Withdraw::save()` (`lite:includes/Withdraw/Withdraw.php::create()`); `dokan_withdraw_request_{status}` from `lite:includes/Withdraw/Withdraw.php::update()`; `dokan_trigger_contact_seller_mail` from `Ajax` (`lite:includes/Ajax.php::contact_seller()`); `dokan_reverse_withdrawal_invoice_email_sent` from `lite:includes/ReverseWithdrawal/BackgroundProcess/AsyncRequests.php::send_billing_invoice_email()`.

### 8.4 Execution flow

```mermaid
sequenceDiagram
    autonumber
    participant Src as "Dokan code"
    participant WP as "WordPress hook"
    participant WCE as "WC_Emails"
    participant Mgr as "Emails\\Manager"
    participant Mail as "Dokan WC_Email subclass"

    Src->>WP: "do_action dokan_new_product_added(product_id)"
    WP->>WCE: "send_transactional_email (prio 10, action listed in woocommerce_email_actions)"
    WCE->>WCE: "WC_Emails::instance()"
    WCE->>Mgr: "filter woocommerce_email_classes"
    Mgr->>Mail: "new NewProduct() etc. (constructors add_action prio 30)"
    WCE->>WP: "do_action dokan_new_product_added_notification"
    WP->>Mail: "NewProduct::trigger (prio 30 on raw action)"
    Mail->>Mail: "checks, placeholders, send() via WC mailer"
```

Registering an action in `woocommerce_email_actions` makes WooCommerce attach `send_transactional_email` (or `queue_transactional_email` when deferral is on) at priority 10 (`wc:includes/class-wc-emails.php::init_transactional_emails()`). Calling it instantiates `WC_Emails`, which loads Dokan's email objects through `woocommerce_email_classes`; their constructors attach `trigger()` to the raw action at priority 30, which still runs in the same `do_action` pass. `VendorNewOrder` and `VendorCompletedOrder` instead listen to WooCommerce's `*_notification` actions.

Notable trigger rules:

- `NewProduct` sends only when the product is `publish` and its meta `_dokan_new_product_email_sent` is `no`. `Product\Hooks::set_new_product_email_status()` sets `no` on `dokan_new_product_added` priority 1; the email then sets it to `yes`. A missing meta is treated as "already sent" (products created before 3.8.2). `NewProductPending` sends only for `pending` products.
- `VendorNewOrder` skips orders that have Suborders (`has_sub_order` meta); the hook fires again for each Suborder, which is a **Vendor order** ([ADR-0004](../0004-vendor-order-is-authoritative-parent-is-mirror.md)).
- `Emails\Manager` also contains older direct-`wp_mail` helpers (`contact_seller`, `new_withdraw_request`, `withdraw_request_approve`, `new_seller_registered_mail`, `new_product_added`, `product_published`, refund mails) that fire `after_*` actions (for example `after_new_withdraw_request`, `after_withdraw_request_approve`).

### 8.5 Hooks

Fired by [Lite]: `dokan_email_classes`, `dokan_email_list`, `dokan_email_actions`, `dokan_email_admin_mail` (filters); `after_new_withdraw_request`, `after_withdraw_request_approve`, `after_withdraw_request_cancel`, `after_new_seller_registered_mail`, `after_new_product_added`, `after_product_published`, `after_dokan_refund_request`, `dokan_after_refund_seller_mail`, `dokan_contact_seller_email_sent` (actions, from the `wp_mail` helpers).

Consumed: `woocommerce_email_classes` (35), `woocommerce_email_actions`, `woocommerce_template_directory` (15), the trigger hooks in 8.3.

### 8.6 Data storage

Per-email settings in WooCommerce options `woocommerce_{email_id}_settings`. Product meta `_dokan_new_product_email_sent`. Template overrides under `yourtheme/dokan/emails/` for the templates listed in `dokan_email_list` (the email template directory is switched from `woocommerce` to `dokan`).

### 8.7 REST / AJAX endpoints

N/A.

### 8.8 Permissions & capabilities

N/A for sending; email settings are managed in WooCommerce settings (`manage_woocommerce`).

### 8.9 WooCommerce touchpoints

`WC_Email` base class, `WC_Emails` mailer, transactional email action registry, template loader. Order emails ride WooCommerce order status transition notifications.

### 8.10 Dependencies

Internal: `Vendor`, `Withdraw`, `ReverseWithdrawal\Helper`, `OrderUtil`, `dokan_get_vendor_order_details()`. External: WooCommerce emails.

### 8.11 Extension points

Add an email by filtering `dokan_email_classes` with a `WC_Email` subclass; add its trigger action to `dokan_email_actions` so the mailer is loaded when it fires; add its template file name to `dokan_email_list` so overrides are looked up under `dokan/`.

---

## 9. Captcha

### 9.1 Purpose & ownership

[Lite] protects the Vendor contact form and registration forms with a pluggable captcha provider. Lite ships Google reCAPTCHA v3 and Cloudflare Turnstile.

### 9.2 Entry points & bootstrap

`Captcha\Manager::register_hooks()` (`lite:includes/Captcha/Manager.php::register_hooks()`); providers enlist in `AbstractProvider::register_hooks()` (`lite:includes/Captcha/AbstractProvider.php::register_hooks()`). Assets are registered from `Assets` (`lite:includes/Assets.php::enqueue_front_scripts()`).

### 9.3 Key classes

| Class | File | Responsibility |
|---|---|---|
| `Captcha\Manager` | `lite:includes/Captcha/Manager.php` | Collects providers on `init` through `dokan_captcha_providers`, resolves the active provider (`captcha_provider`, default `google_recaptcha_v3`) when it is ready, renders fields, validates tokens, appends provider fields to the classic settings screen. |
| `Captcha\ProviderInterface`, `Captcha\AbstractProvider` | `lite:includes/Captcha/` | Provider contract (`get_slug`, `get_label`, `is_ready`, `register_assets`, `render_field_html`, `validate`, `get_admin_settings_fields`); settings read from `dokan_appearance`. |
| `GoogleRecaptchaV3Provider` | `lite:includes/Captcha/Providers/GoogleRecaptchaV3Provider.php` | Score-based verification against Google `siteverify`; minimum score from `dokan_recaptcha_minimum_eligible_score` (default 0.5). |
| `CloudflareTurnstileProvider` | `lite:includes/Captcha/Providers/CloudflareTurnstileProvider.php` | Verification against Cloudflare Turnstile `siteverify`. |

### 9.4 Execution flow

Registration: `woocommerce_register_form` / `register_form` → `maybe_render_registration_field()`; on submit WooCommerce fires `woocommerce_register_post` (`wc:includes/wc-user-functions.php::wc_create_new_customer()`) → `validate_registration_captcha()`, which only enforces on a real registration form POST (not checkout, REST or WP-CLI) and adds a `dokan_captcha_error` when `validate( 'dokan_registration_recaptcha', $token )` fails. Contact form: `dokan_contact_form` → `maybe_render_contact_form_field()`; `Ajax` validates with context `dokan_contact_seller_recaptcha` before firing `dokan_trigger_contact_seller_mail`.

### 9.5 Hooks

Fired: `dokan_captcha_providers`, `dokan_recaptcha_minimum_eligible_score`. Consumed: `init`, `dokan_contact_form` (20), `register_form` (20), `woocommerce_register_form` (20, fired in the registration form of template `wc:templates/myaccount/form-login.php`), `woocommerce_register_post` (20), `dokan_settings_fields`.

### 9.6 Data storage

Legacy section `dokan_appearance`: `captcha_enable_status` (falls back to `recaptcha_enable_status`), `captcha_provider`, `recaptcha_site_key`, `recaptcha_secret_key`, and provider-specific Turnstile keys from `get_admin_settings_fields()`.

### 9.7 REST / AJAX endpoints

N/A (validation runs inside the contact-form AJAX handler and WooCommerce registration).

### 9.8 Permissions & capabilities

Public forms; the captcha token is verified server-side with the provider before the action proceeds.

### 9.9 WooCommerce touchpoints

My Account registration form and `woocommerce_register_post` validation.

### 9.10 Dependencies

External: Google reCAPTCHA and Cloudflare Turnstile verification endpoints.

### 9.11 Extension points

Implement `ProviderInterface` (or extend `AbstractProvider`), register it as a `Hookable` service so it enlists on `dokan_captcha_providers`, and expose its settings through `get_admin_settings_fields()`.

---

## 10. Dummy data importer

### 10.1 Purpose & ownership

[Lite] can create sample Vendors and products for evaluation and remove them again.

### 10.2 Entry points & bootstrap

`dokan()->dummy_data_importer` (`DummyData\Importer`, `lite:includes/DummyData/Importer.php`), driven by `REST\DummyDataController`.

### 10.3 Key classes

| Class | File | Responsibility |
|---|---|---|
| `DummyData\Importer` | `lite:includes/DummyData/Importer.php` | Extends `WC_Product_Importer` (`wc:includes/import/abstract-wc-product-importer.php`). `lite:includes/DummyData/Importer.php::create_dummy_vendor()` creates a Vendor and marks user meta `dokan_dummy_data` and `dokan_dummy_data_created`, reuses one it created before, and returns a `WP_Error` when the username belongs to any other account or the Vendor cannot be created; `::create_dummy_products_for_vendor()` imports products and marks post meta `dokan_dummy_data`; `::clear_all_dummy_data()` deletes marked products in every status and the Vendors the importer created, whatever their selling status, and queues `dokan_clear_dummy_data_vendor_orders`; `::delete_dummy_vendor_orders()` deletes the Vendor's orders in batches, queueing itself until none are left, and then their rows in `dokan_orders`, `dokan_vendor_balance` and `dokan_withdraw`. |
| `REST\DummyDataController` | `lite:includes/REST/DummyDataController.php` | Status, import and clear endpoints. |

### 10.4 Execution flow

The admin UI posts one Vendor at a time (`vendor_index`, `total_vendors`) to the import endpoint; clearing runs synchronously for products and users and asynchronously (WooCommerce Action Scheduler queue, `WC()->queue()->add()`) for orders. A failed Vendor stops the import with a 400 error before any of its products are imported.

An account counts as a dummy Vendor when it has `dokan_dummy_data` and either `dokan_dummy_data_created` or, for imports made before that mark existed, one of the bundled CSV's Vendor emails. The current user and anyone with `manage_woocommerce` or `manage_options` never count. Clearing keeps every other marked account, with its orders, and reports how many it kept.

### 10.5 Hooks

Fired: `dokan_clear_dummy_data_vendor_orders` (scheduled action). Consumed: the same action (`Importer::delete_dummy_vendor_orders`).

### 10.6 Data storage

User meta and post meta `dokan_dummy_data`; user meta `dokan_dummy_data_created`; option `dokan_dummy_data_import_success` (read by the status endpoint).

### 10.7 REST / AJAX endpoints

| Route | Method | Permission |
|---|---|---|
| `dokan/v1/dummy-data/status` | GET | `get_permissions_check` → `manage_woocommerce` |
| `dokan/v1/dummy-data/import` | POST | same |
| `dokan/v1/dummy-data/clear` | DELETE | same |

### 10.8 Permissions & capabilities

`manage_woocommerce`.

### 10.9 WooCommerce touchpoints

`WC_Product_Importer`, Action Scheduler queue.

### 10.10 Dependencies

Internal: `Vendor\Manager`, `Order\Manager`. External: WooCommerce importer.

### 10.11 Extension points

N/A beyond the scheduled action.

---

## 11. Models

### 11.1 Purpose & ownership

[Lite] provides a small `WC_Data`-based model layer over Dokan tables, used for Vendor Balance entries, order statistics and admin dashboard statistics.

### 11.2 Entry points & bootstrap

`ModelServiceProvider` (non-shared registrations, section 1). Consumers: `AdminDashboardStatsController` (`AdminDashboardStats::get_top_performing_vendors`, `get_vendor_metrics`, `get_monthly_overview`, `VendorOrderStats::get_sales_chart_data`), Balance code (`VendorBalance::update_by_transaction`, `get_total_earning_by_vendor`).

### 11.3 Key classes

| Class | File | Responsibility |
|---|---|---|
| `Models\BaseModel` | `lite:includes/Models/BaseModel.php` | Extends `WC_Data`; `save()` fires `dokan_before_{object_type}_object_save` / `dokan_after_{object_type}_object_save`; `delete()` honours `dokan_pre_delete_{object_type}`; hook prefix `dokan_{object_type}_get_`. |
| `Models\DataStore\BaseDataStore` | `lite:includes/Models/DataStore/BaseDataStore.php` | Extends WooCommerce's `Admin\API\Reports\SqlQuery`; generic create/read/update/delete over `get_table_name()` with `get_fields_with_format()`; hook prefix `dokan_{table}_`. |
| `Models\VendorBalance` + `VendorBalanceStore` | `lite:includes/Models/VendorBalance.php`, `lite:includes/Models/DataStore/VendorBalanceStore.php` | Rows in `{prefix}dokan_vendor_balance` (`vendor_id`, `trn_id`, `trn_type` = `dokan_orders` / `dokan_withdraw` / `dokan_refund`, `perticulars`, `debit`, `credit`, `status`, `trn_date`, `balance_date`). Described in the Withdraw document. |
| `Models\VendorOrderStats` + `VendorOrderStatsStore` | `lite:includes/Models/VendorOrderStats.php`, `lite:includes/Models/DataStore/VendorOrderStatsStore.php` | Rows in `{prefix}dokan_order_stats` (section 6.6); active-vendor counts, top Vendors, sales chart, report data and summaries. |
| `Models\AdminDashboardStats` + `AdminDashboardStatsStore` | `lite:includes/Models/AdminDashboardStats.php`, `lite:includes/Models/DataStore/AdminDashboardStatsStore.php` | Aggregations for the React admin dashboard (new/recurring customers, cancellation rate, new products, active Vendors, monthly overview, Vendor metrics). `get_table_name()` returns `posts`. |

### 11.4 Execution flow

`AdminDashboardStatsController` endpoints compute date ranges and call static model methods, which instantiate a store from the container and run `SqlQuery`-built SQL.

### 11.5 Hooks

Fired: `dokan_before_{object_type}_object_save`, `dokan_after_{object_type}_object_save`, `dokan_pre_delete_{object_type}`, `dokan_{object_type}_get_data_store`, `dokan_{table}_created`, `dokan_{table}_deleted`, `dokan_{table}_insert_data`, `dokan_{table}_insert_data_format`, `dokan_{table}_after_insert`, `dokan_{table}_map_db_raw_to_model_data`, `dokan_vendor_total_balance_order_status`, and the result filters in `AdminDashboardStatsStore` and `VendorOrderStatsStore`.

### 11.6 Data storage

`{prefix}dokan_vendor_balance`, `{prefix}dokan_order_stats`, `{prefix}posts` (read-only aggregation). Earnings cache group `seller_order_data_{vendor_id}` in `VendorBalance::get_total_earning_by_vendor`.

### 11.7 REST / AJAX endpoints

Indirect, through `dokan/v1/admin/dashboard/*` (section 2.7).

### 11.8 – 11.11

Permissions: inherited from callers. WooCommerce touchpoints: `WC_Data`, `SqlQuery`. Extension: override a model's data store through `dokan_{object_type}_get_data_store`.

---

## 12. Consolidated reference

### 12.1 Options and transients introduced by these subsystems

| Key | Subsystem |
|---|---|
| `dokan_admin_settings`, `dokan_admin_settings_legacy_snapshot` | Settings |
| `dokan_general`, `dokan_selling`, `dokan_withdraw`, `dokan_reverse_withdrawal`, `dokan_pages`, `dokan_appearance`, `dokan_privacy`, `dokan_ai` | Settings (Legacy keys) |
| `dokan_new_settings_page_enabled`, `dokan_legacy_{slug}_page` (transient) | Admin switcher |
| `dokan_onboarding`, `dokan_share_essentials`, `dokan_marketplace_goal`, `dokan_admin_setup_wizard_ready`, `dokan_admin_setup_guide_steps_completed`, `dokan_admin_onboarding_setup_step_*_completed`, `_dokan_setup_page_redirect` (transient), `dokan_setup_wizard_no_wc` (transient) | Setup |
| Notice options listed in 2.6 | Notices |
| `dokan_dummy_data_import_success` | Dummy data |

### 12.2 Custom tables touched

| Table | Owner subsystem here | Notes |
|---|---|---|
| `{prefix}dokan_order_stats` | Analytics, Models | Columns in 6.6. |
| `{prefix}dokan_vendor_balance` | Models | Columns in 11.3. |
| `{prefix}dokan_orders` | Legacy reports, Dummy data | Read by `reports.php`, deleted per Vendor by the importer. |
| `{prefix}dokan_withdraw` | Dummy data | Deleted per Vendor by the importer. |

### 12.3 Routes in scope

| Namespace | Routes | Permission |
|---|---|---|
| `dokan/v1/admin` | `settings`, `settings/{page_id}`, `onboarding`, `setup-guide[/{id}]`, `notices/{admin,promo}`, `dashboard/*`, `report/*`, `help`, `option`, `tools/*`, `extensions/install` | `manage_woocommerce` (extensions: own check) |
| `dokan/v1` | `dummy-data/{status,import,clear}` | `manage_woocommerce` |
| `dokan/v1` | `vendor-dashboard[/profile,/sales,/products,/orders]` | `is_user_logged_in`, scoped to `dokan_get_current_user_id()` |
| `dokan/v1` | `vendor-dashboard/preferences` | public |
| `dokan/v1` | `ai/generate` | `dokandar` |

**Related ADRs:** [Reports business rules](../decisions-index.md#reports): [0111](../0111-the-vendor-dashboard-shows-woocommerce-analytics-when-it-is-enabled-and-legacy-counters-and-charts-otherwise.md), [0098](../0098-analytics-count-each-sale-once-at-the-vendor-order-level-and-never-count-parent-orders.md), [0095](../0095-a-vendor-sees-only-their-own-vendor-orders-in-analytics-and-only-report-managers-can-choose-a-vendor.md), [0101](../0101-reports-leave-out-the-order-statuses-excluded-in-woocommerce-analytics-settings.md), [0099](../0099-analytics-date-a-sale-by-the-woocommerce-date-type-but-dokan-dashboard-statistics-use-the-order-creation-date.md), [0100](../0100-commission-and-earning-in-analytics-are-the-vendor-orders-figures-after-refunds-while-refunds-reduce-sales-as-separate-rows.md), [0105](../0105-the-commission-figure-in-reports-includes-shipping-tax-and-fees-routed-to-the-admin-minus-the-admins-gateway-fee.md), [0104](../0104-the-admin-dashboard-total-sales-and-total-commissions-tiles-cover-only-the-last-seven-days.md), [0103](../0103-the-admin-dashboard-total-orders-tile-counts-parent-orders-and-suborders-alike.md), [0102](../0102-the-admin-dashboard-sales-chart-adds-parent-orders-and-suborders-together.md), [0097](../0097-an-active-vendor-on-the-admin-dashboard-is-one-with-a-positive-earning-on-an-order-created-in-the-period.md), [0112](../0112-top-performing-vendors-are-ranked-by-earning-on-orders-created-in-the-month-whatever-their-status.md), [0106](../0106-the-legacy-admin-report-counts-processing-on-hold-and-completed-vendor-orders-and-treats-everything-not-paid-to-the-vendor-as-admin-earning.md), [0107](../0107-the-legacy-dashboard-earning-counter-is-ledger-earnings-in-withdraw-statuses-minus-approved-refunds.md), [0108](../0108-the-legacy-dashboard-net-sales-counter-is-the-order-total-after-refunds-of-processing-on-hold-and-completed-vendor-orders.md), [0109](../0109-the-legacy-dashboard-order-counter-counts-vendor-orders-in-withdraw-statuses-plus-refunded-ones.md), [0110](../0110-the-legacy-vendor-sales-chart-plots-gross-totals-of-processing-on-hold-and-completed-vendor-orders-by-creation-date.md); onboarding [0072](../0072-new-vendors-are-sent-to-the-store-setup-wizard-unless-the-welcome-wizard-is-turned-off.md).

---

## Known gaps

- The per-report `QueryFilter` and `WcDataStore` subclasses under `includes/Analytics/Reports/{Products,Variations,Categories,Taxes,Coupons,Customers,Stock}` were not read individually; only the Orders filter, `BaseQueryFilter`, the modifiers and the Orders stats data store were verified.
- The individual semantics of each `Settings\Migration\Transformer\*` class, and the complete list of canonical field ids and `legacy_key` mappings in `SettingsSchema` (2,899 lines), are not enumerated here beyond the withdraw, refund and product fields in 3.6.
- `Admin\Promotion` and `AdminExtensionsController::check_install_permission` were not read in detail.
- `Emails\Manager::register_email_actions()` registers `dokan_after_withdraw_request`, while `VendorWithdrawRequest` hooks `dokan_withdraw_created`, which is not in that list. Whether the WooCommerce mailer is always instantiated before `dokan_withdraw_created` fires (so the trigger is attached) was not determined from source. Likewise, how deferred transactional emails (`woocommerce_defer_transactional_emails`) interact with Dokan emails that listen on the raw action rather than on `{action}_notification` was not verified. (Deferral is handled for WooCommerce's own customer status emails on synced orders: since 5.3.4 `Order\EmailHooks` checks them at send time through `woocommerce_email_enabled_{id}` and the `_dokan_synced_status` order meta, `lite:includes/Order/EmailHooks.php::__construct()`, `::skip_synced_status_email()`.)
- The JavaScript consumers of `dokan_admin_localize_script`, `dokanAdminDashboardSettings`, `onboardingData` and the React setup guide were not traced; endpoint usage is inferred from PHP route registration only.
- The `AdminSetupGuideController` request/response shapes were not read in detail.
- The legacy wizard redirect targets `index.php?page=dokan-setup` while the hidden page is registered with an empty parent slug; the resulting URL resolution is WordPress behaviour and was not traced further.

_Verified against Lite @863e6f9c5 / WooCommerce 11.2.1 — 2026-11-19._
