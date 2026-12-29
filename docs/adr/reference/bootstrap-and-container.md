# Bootstrap, Container and Core Infrastructure

This document describes how Dokan Lite starts up. It covers the plugin entry file, the `WeDevs_Dokan` singleton, the dependency-injection container and its service providers, installation and the database upgrader, rewrite rules and query vars, script registration, background processes, the cache helpers, the WP-CLI registry, the Appsero tracker, and the global helper files.

Path prefixes: `lite:` is the Dokan Lite repository root and `wc:` is the WooCommerce plugin root. Ownership tags: **[Lite]**, **[WooCommerce]**, **[Third-party: Appsero]**, **[Third-party: League Container]** (bundled through Mozart under `lite:lib/packages/League/Container`).

---

## 1. Purpose & ownership

| Concern | Owner | What it does |
|---|---|---|
| Plugin entry, constants, activation/deactivation | [Lite] | Loads the Composer autoloader, builds the container, creates the `WeDevs_Dokan` singleton, and wires activation, deactivation and WooCommerce lifecycle hooks. |
| Dependency-injection container | [Lite] on [Third-party: League Container] | Holds every Dokan service. Services are reached through `dokan()->alias`, `dokan_get_container()->get( Class::class )`, or a tag. |
| Installer | [Lite] | Creates roles and capabilities, default pages, custom tables, the daily cron action and initial options. |
| Upgrader | [Lite] | Runs versioned data migrations (`V_x_y_z` classes) when the stored DB version is behind. Dokan Pro attaches its own upgraders through the same filter. |
| Rewrites | [Lite] | Registers Vendor-dashboard endpoints, the Store URL base, product-edit URLs and Store terms-and-conditions URLs, and resolves the matching templates. |
| Assets | [Lite] | Registers every Dokan script and style, then enqueues and localizes them per context (admin, frontend, Vendor dashboard). |
| Background processes | [Lite] on [WooCommerce] | Provides a base class over WooCommerce's bundled `WP_Background_Process` and restores in-flight processes on each request. |
| Cache | [Lite] | Provides a static object-cache and transient wrapper with group-level invalidation through versioned key prefixes. |
| CLI registry | [Lite] | Owns the `wp dokan` command namespace. Extensions contribute commands through a filter ([ADR-0008](../0008-lite-owns-the-wp-dokan-cli-namespace.md)). |
| Tracker | [Lite] on [Third-party: Appsero] | Sends opt-in usage insights and replaces the deactivation-reason list. |

Dokan Lite and Dokan Pro form one bounded context, and Pro depends on Lite, never the reverse ([ADR-0001](../0001-single-bounded-context-across-lite-and-pro.md)). Several seams in this document (`dokan_is_pro_exists`, `dokan_upgrade_upgrades`, `dokan_cli_commands`, `dokan_get_class_container`, `dokan_daily_midnight_cron`) are consumed by Dokan Pro.

**Related ADRs:** [ADR-0016](../0016-services-are-resolved-eagerly-from-a-tagged-container.md) (services resolved eagerly from a tagged container), [ADR-0019](../0019-schema-migrations-are-version-named-upgrader-classes.md) (version-named upgraders), [ADR-0001](../0001-single-bounded-context-across-lite-and-pro.md) (single bounded context), [ADR-0002](../0002-flat-dokan-admin-settings-as-canonical-store.md) and [ADR-0003](../0003-settings-legacy-mirror-mode.md) (settings store), [ADR-0005 (PHPUnit requires a webpack build)](../0005-phpunit-requires-a-webpack-build.md), [ADR-0008](../0008-lite-owns-the-wp-dokan-cli-namespace.md) (`wp dokan` CLI namespace).

---

## 2. Entry points & bootstrap

### 2.1 Entry files

| Step | Location | Behavior |
|---|---|---|
| Autoloader | `lite:dokan.php` (top level, the `vendor/autoload.php` require) | `require_once vendor/autoload.php`. This also loads the Composer `files` autoload entries `includes/functions-rest-api.php` and `includes/functions-dashboard-navigation.php` (`lite:composer.json` (key `autoload.files`)), so those helpers exist from the very start. |
| Singleton class | `lite:dokan.php` (top level, the `dokan-class.php` require) | Loads `dokan-class.php` (`WeDevs_Dokan`). |
| `DOKAN_FILE` | `lite:dokan.php` (top level, the `DOKAN_FILE` define) | Defines the main file constant. |
| Container | `lite:dokan.php` (top level, `$dokan_container`) | `global $dokan_container = new Container()`. |
| Root provider | `lite:dokan.php` (top level, the `addServiceProvider()` call) | `$dokan_container->addServiceProvider( new ServiceProvider() )`. League calls `boot()` on a bootable provider as soon as it is added (`lite:lib/packages/League/Container/ServiceProvider/ServiceProviderAggregate.php::add()`). `ServiceProvider::boot()` adds the 14 child providers. **No service is instantiated at this point.** |
| `dokan_get_container()` | `lite:dokan.php::dokan_get_container()` | Returns the global container. |
| `dokan()` | `lite:dokan.php::dokan()` | Returns `WeDevs_Dokan::init()`. |
| Kick-off | `lite:dokan.php` (top level, the final `dokan()` call) | Calls `dokan()` while the plugin file is being loaded. |

### 2.2 `WeDevs_Dokan` (`lite:dokan-class.php`)

| Method | Location | Hook / trigger | Responsibility |
|---|---|---|---|
| `__construct()` | `lite:dokan-class.php::__construct()` | Plugin file load | Calls `define_constants()`. Registers the activation and deactivation hooks. Consumes `before_woocommerce_init`, `woocommerce_loaded` and `woocommerce_flush_rewrite_rules`. Resolves the `admin_notices` service and the `tracker` service (through `::init_appsero_tracker()`). Adds `woocommerce_not_loaded` on `plugins_loaded` priority 11. |
| `init()` | `lite:dokan-class.php::init()` | — | Singleton accessor. |
| `__get( $prop )` | `lite:dokan-class.php::__get()` | `dokan()->x` | Looks in `$legacy_container` first, which is filled only by the `dokan_get_class_container` filter. Then checks `get_container()->has( $prop )` and returns `get( $prop )`. Returns `null` when neither knows the name. |
| `define_constants()` | `lite:dokan-class.php::define_constants()` | constructor | Defines `DOKAN_PLUGIN_VERSION`, `DOKAN_DIR`, `DOKAN_INC_DIR`, `DOKAN_TEMPLATE_DIR`, `DOKAN_LIB_DIR`, `DOKAN_PLUGIN_ASSEST`, `DOKAN_LOAD_STYLE` and `DOKAN_LOAD_SCRIPTS`. Each is guarded by `defined() \|\|`. |
| `declare_woocommerce_feature_compatibility()` | `lite:dokan-class.php::declare_woocommerce_feature_compatibility()` | `before_woocommerce_init` | Declares compatibility with `custom_order_tables` (HPOS) and `cart_checkout_blocks` through `FeaturesUtil::declare_compatibility` (`wc:src/Utilities/FeaturesUtil.php::declare_compatibility()`). |
| `init_plugin()` | `lite:dokan-class.php::init_plugin()` | `woocommerce_loaded` | Calls `includes()` and `init_hooks()`, then fires `dokan_loaded`. |
| `init_hooks()` | `lite:dokan-class.php::init_hooks()` | from `init_plugin` | Adds `localization_setup` (`init`), `init_classes` (`init` priority 4), `wpdb_table_shortcuts` (`init` priority 1), `after_plugins_loaded` (`plugins_loaded`), plugin action links, the in-plugin update message, and `register_widgets` (`widgets_init`). Then resolves every `Hookable` service and calls `register_hooks()` on each one (the closing `foreach` loop). |
| `includes()` | `lite:dokan-class.php::includes()` | from `init_plugin` | Loads the procedural helper files (see section 10.3). |
| `init_classes()` | `lite:dokan-class.php::init_classes()` | `init` priority 4 | Resolves the tag groups `common-service`, then `admin-service` (when `is_admin()`) or `frontend-service` (otherwise), then `container-service`. Applies `dokan_get_class_container`. Resolves `ajax-service` when `DOING_AJAX`, and `cli-service` when `WP_CLI`. |
| `wpdb_table_shortcuts()` | `lite:dokan-class.php::wpdb_table_shortcuts()` | `init` priority 1 | Sets `$wpdb->dokan_withdraw`, `dokan_orders`, `dokan_announcement`, `dokan_refund` and `dokan_vendor_balance`. |
| `after_plugins_loaded()` | `lite:dokan-class.php::after_plugins_loaded()` | `plugins_loaded` priority 10 | Re-instantiates the background processes recorded in the `dokan_background_processes` option and prunes entries whose file no longer exists (section 4.4). |
| `register_widgets()` | `lite:dokan-class.php::register_widgets()` | `widgets_init` | Resolves the `widgets` service. |
| `is_pro_exists()` | `lite:dokan-class.php::is_pro_exists()` | — | Returns `apply_filters( 'dokan_is_pro_exists', false )`. |
| `activate()` | `lite:dokan-class.php::activate()` | activation hook | Sets the `dokan_wc_missing_notice` transient when WooCommerce is absent. Prints an error and exits when the PHP version is not supported. Otherwise loads `functions.php` and `functions-compatibility.php`, resolves `upgrades`, runs `Installer::do_install()`, and flushes rewrite rules when WooCommerce is present. |
| `deactivate()` | `lite:dokan-class.php::deactivate()` | deactivation hook | Deletes `dokan_wc_missing_notice`. |
| `flush_rewrite_rules()` | `lite:dokan-class.php::flush_rewrite_rules()` | `woocommerce_flush_rewrite_rules`, activation | Calls `rewrite->register_rule()`, then WordPress `flush_rewrite_rules()`. |
| `woocommerce_not_loaded()` | `lite:dokan-class.php::woocommerce_not_loaded()` | `plugins_loaded` priority 11 | In wp-admin only, when `woocommerce_loaded` never fired: loads `functions.php`, follows the setup-wizard redirect transient, and instantiates `Admin\SetupWizardNoWC`. |
| `get_db_version_key()` | `lite:dokan-class.php::get_db_version_key()` | — | Returns `'dokan_theme_version'`, the option that stores the Lite DB version. |

`is_supported_php()` (`lite:dokan-class.php::is_supported_php()`) uses `version_compare( PHP_VERSION, $min_php, '<=' )` with `$min_php = '7.4'`.

### 2.3 Initialization sequence

WooCommerce fires `woocommerce_loaded` from `WooCommerce::on_plugins_loaded()` (`wc:includes/class-woocommerce.php::on_plugins_loaded()`), which is hooked to `plugins_loaded` at priority **-1** (`wc:includes/class-woocommerce.php::init_hooks()`). As a result, Dokan's whole `init_plugin()` runs inside the `plugins_loaded` pass, before priority 10. The `after_plugins_loaded` callback it adds at priority 10 still runs in that same pass. `before_woocommerce_init` fires from `WooCommerce::init()` (`wc:includes/class-woocommerce.php::init()`), which is hooked on `init` priority 0 (also in `::init_hooks()`).

```mermaid
sequenceDiagram
    autonumber
    participant WP as WordPress
    participant DF as dokan.php
    participant C as Container
    participant D as WeDevs_Dokan
    participant WC as WooCommerce

    WP->>DF: load plugin file
    DF->>DF: require vendor/autoload.php
    DF->>C: new Container()
    DF->>C: addServiceProvider(ServiceProvider)
    C->>C: ServiceProvider boot() adds 14 child providers
    DF->>D: dokan() calls WeDevs_Dokan::init()
    D->>D: define_constants(), activation and deactivation hooks
    D->>WP: add_action before_woocommerce_init, woocommerce_loaded, woocommerce_flush_rewrite_rules
    D->>C: get admin_notices (first resolution registers ServiceProvider)
    D->>C: get tracker (Appsero client init)
    D->>WP: add_action plugins_loaded woocommerce_not_loaded at priority 11
    WP->>WC: plugins_loaded at priority -1
    WC->>D: woocommerce_loaded calls init_plugin()
    D->>D: includes() loads functions.php and other helper files
    D->>WP: init_hooks() adds init callbacks at priorities 1, 4 and 10
    D->>C: get Hookable::class (registers every provider that provides it)
    C-->>D: array of Hookable services
    D->>D: register_hooks() on each service
    D->>WP: do_action dokan_loaded
    WP->>D: plugins_loaded at priority 10 runs after_plugins_loaded()
    WP->>D: plugins_loaded at priority 11 runs woocommerce_not_loaded() (returns early)
    WP->>WC: init at priority 0 runs WooCommerce::init()
    WC->>D: before_woocommerce_init declares HPOS and blocks compatibility
    WP->>D: init at priority 1 runs wpdb_table_shortcuts()
    WP->>D: init at priority 4 runs init_classes()
    D->>C: get common-service, then admin-service or frontend-service
    D->>C: get container-service (instantiates Core, Assets, Rewrites, and the rest)
    D->>C: get ajax-service if DOING_AJAX, cli-service if WP_CLI
    WP->>D: init at priority 10 runs Assets register_all_scripts and Rewrites register_rule
    WP->>D: init at priority 99 runs CLI Manager register_commands (WP-CLI only)
    WP->>D: wp at priority 99 runs Rewrites maybe_flash_rewrite_rules
```

The ordering matters: several `container-service` classes add their own `init` callbacks at the default priority 10 in their constructors, for example `Assets::register_all_scripts` (`lite:includes/Assets.php::__construct()`) and `Rewrites::register_rule` (`lite:includes/Rewrites.php::__construct()`). Because `init_classes` constructs them at priority 4, those callbacks are attached before `init` reaches priority 10 and still run in the same pass.

### 2.4 `dokan()->name` service map

All entries are registered by `ServiceProvider::register()` (`lite:includes/DependencyManagement/Providers/ServiceProvider.php::register()`) as **shared** definitions tagged `container-service`. The array is `lite:includes/DependencyManagement/Providers/ServiceProvider.php::$services`.

| `dokan()->…` alias | Class |
|---|---|
| `product_block` | `WeDevs\Dokan\Blocks\ProductBlock` |
| `pageview` | `WeDevs\Dokan\PageViews` |
| `seller_wizard` | `WeDevs\Dokan\Vendor\SetupWizard` |
| `core` | `WeDevs\Dokan\Core` |
| `scripts` | `WeDevs\Dokan\Assets` |
| `email` | `WeDevs\Dokan\Emails\Manager` |
| `vendor` | `WeDevs\Dokan\Vendor\Manager` |
| `product` | `WeDevs\Dokan\Product\Manager` |
| `shortcodes` | `WeDevs\Dokan\Shortcodes\Shortcodes` |
| `registration` | `WeDevs\Dokan\Registration` |
| `order` | `WeDevs\Dokan\Order\Manager` |
| `order_controller` | `WeDevs\Dokan\Order\Controller` |
| `api` | `WeDevs\Dokan\REST\Manager` |
| `withdraw` | `WeDevs\Dokan\Withdraw\Manager` |
| `dashboard` | `WeDevs\Dokan\Dashboard\Manager` |
| `commission` | `WeDevs\Dokan\Commission` |
| `fees` | `WeDevs\Dokan\Fees` |
| `customizer` | `WeDevs\Dokan\Customizer` |
| `upgrades` | `WeDevs\Dokan\Upgrade\Manager` |
| `product_sections` | `WeDevs\Dokan\ProductSections\Manager` |
| `reverse_withdrawal` | `WeDevs\Dokan\ReverseWithdrawal\ReverseWithdrawal` |
| `dummy_data_importer` | `WeDevs\Dokan\DummyData\Importer` |
| `catalog_mode` | `WeDevs\Dokan\CatalogMode\Controller` |
| `bg_process` | `WeDevs\Dokan\BackgroundProcess\Manager` |
| `frontend_manager` | `WeDevs\Dokan\Frontend\Frontend` |
| `rewrite` | `WeDevs\Dokan\Rewrites` |
| `widgets` | `WeDevs\Dokan\Widgets\Manager` |
| `admin_notices` | `WeDevs\Dokan\Admin\Notices\Manager` |
| `tracker` | `WeDevs\Dokan\Tracker` |
| `product_editor` | `WeDevs\Dokan\ProductEditor\FormSchema` |

Because the definitions are shared, `dokan()->order` always returns the same `Order\Manager` instance within a request. Because `init_classes()` resolves the whole `container-service` tag at `init` priority 4, every class in this table is constructed on every request, and most of them register their WordPress hooks in their constructors. Accessing `dokan()->x` before `init` priority 4 constructs that one service early. The constructor does exactly this for `admin_notices` and `tracker`.

`__get` also returns any other container id, so class-string ids work too, for example `dokan()->{ SomeClass::class }`. The supported pattern for those is `dokan_get_container()->get( SomeClass::class )`.

### 2.5 Tag groups and where they are resolved

| Tag | Provider | Definition style | Resolved at |
|---|---|---|---|
| `container-service` | `ServiceProvider` (`lite:includes/DependencyManagement/Providers/ServiceProvider.php::TAG`) | `addShared` + tag | `lite:dokan-class.php::init_classes()` |
| `common-service` | `CommonServiceProvider` | `share_with_implements_tags` + tag | `lite:dokan-class.php::init_classes()` |
| `admin-service` | `AdminServiceProvider` | `addShared` + tag | `lite:dokan-class.php::init_classes()`, only when `is_admin()` |
| `frontend-service` | `FrontendServiceProvider` | `addShared` + tag | `lite:dokan-class.php::init_classes()`, only when not `is_admin()` |
| `ajax-service` | `AjaxServiceProvider` | `addShared` + tag | `lite:dokan-class.php::init_classes()`, only when `DOING_AJAX` |
| `cli-service` | `CliServiceProvider` | `addShared` + tag | `lite:dokan-class.php::init_classes()`, only when `WP_CLI` |
| `WeDevs\Dokan\Contracts\Hookable` (interface used as tag) | every provider using `*_with_implements_tags` | tag added per implemented interface | `lite:dokan-class.php::init_hooks()` |
| `analytics-service`, `intelligence-service`, `admin-dashboard-service`, `admin-setup-guide-service`, `admin-settings-service`, `captcha-services`, `commission-service`, `utils` | the respective providers | see section 3 | No `get()` of these tag names exists in Lite. Their members are reached through the `Hookable` tag or by class name. |

---

## 3. Key classes

### 3.1 Container layer

| Class | File | Responsibility |
|---|---|---|
| `Container` | `lite:includes/DependencyManagement/Container.php` | Empty subclass of the Mozart-prefixed `League\Container\Container`. |
| `BaseServiceProvider` | `lite:includes/DependencyManagement/BaseServiceProvider.php` | Abstract provider holding `$services` and `$tags`. Its `::provides()` answers true for a listed service, a listed tag, or **any interface implemented by a listed class**. The interface index is a method-level `static` array that is merged on every call and never reset (see Known gaps for how PHP versions scope it). `::add_with_implements_tags()` and `::share_with_implements_tags()` register a definition and tag it with each of its interfaces. `::add_tags()` applies extra tags. |
| `BootableServiceProvider` | `lite:includes/DependencyManagement/BootableServiceProvider.php` | Abstract base that implements League's `BootableServiceProviderInterface`. |
| `Definition` | `lite:includes/DependencyManagement/Definition.php` | League `Definition` subclass. It instantiates with `new $concrete()` and then calls an `init()` method with the resolved arguments (`INJECTION_METHOD = 'init'`). See Known gaps about whether it is wired in. |
| `ContainerException` | `lite:includes/DependencyManagement/ContainerException.php` | Exception type for the container. |
| `Contracts\Hookable` | `lite:includes/Contracts/Hookable.php` | Interface with `register_hooks(): void`. Services that implement it have their hooks registered from `init_hooks()` instead of their constructor. |

### 3.2 Service providers

All providers live in `lite:includes/DependencyManagement/Providers/`. `ServiceProvider::boot()` adds them in this order (`ServiceProvider.php::boot()`).

| Provider | Tag(s) | Shared? | Services |
|---|---|---|---|
| `AdminServiceProvider` | `admin-service` | shared | `Admin\Hooks`, `Admin\Menu`, `Admin\AdminBar`, `Admin\Pointers`, `Admin\Settings`, `Admin\UserProfile`, `Admin\UserList`, `Admin\SetupWizard`. Its `provides()` lists only the tag and `Settings`. |
| `CommonServiceProvider` | `common-service` + interfaces | shared | `Withdraw\Hooks`, `Product\Hooks`, `ProductCategory\Hooks`, `Upgrade\Hooks`, `Vendor\Hooks`, `Vendor\UserSwitch`, `CacheInvalidate`, `Shipping\Hooks`, `Privacy`, `VendorNavMenuChecker`, `Commission\RecalculateCommissions`, `Order\RefundHandler`, `Exceptions\Handler`, `Shortcodes\FullWidthVendorLayout`, `Vendor\ApiMeta`, `Abilities\ProductAbilityScope`, `Abilities\OrderAbilityScope`, `Abilities\DokanAbilityRegistrar` |
| `FrontendServiceProvider` | `frontend-service` | shared | `Vendor\StoreListsFilter`, `ThemeSupport\Manager` |
| `AjaxServiceProvider` | `ajax-service` | shared | `Ajax` |
| `AnalyticsServiceProvider` | `analytics-service` + interfaces | shared | 21 classes under `Analytics\` (the report `QueryFilter`s, `ScheduleListener`, `DataStoreModifier`, `CacheKeyModifier`, `DataStoreCacheModifier`, `Assets`, `VendorDashboardManager`, `Settings`) |
| `UtilsServiceProvider` | `utils` | **not shared** (`add`) | `Utilities\AdminSettings` |
| `CommissionServiceProvider` | `commission-service` + interfaces | **not shared** (`add_with_implements_tags( …, false )`) | `Commission\OrderCommission`, `OrderLineItemCommission`, `OrderRefundCommission`, `ProductCommission`, `Calculator`, `Order\VendorBalanceUpdateHandler` |
| `IntelligenceServiceProvider` | `intelligence-service` + interfaces | shared | `Intelligence\Assets`, `Manager`, `Admin\Settings`, the `OpenAI` and `Gemini` providers, and 12 model classes |
| `AdminDashboardServiceProvider` | `admin-dashboard-service` + interfaces | shared | `Admin\Dashboard\Dashboard`, `LegacySwitcher`, and the pages `Modules`, `Tools`, `Status`, `ProFeatures`, `Withdraw`, `Vendors`, `ReverseWithdrawal`, `Extensions`, `SetupGuide` (constructed with `AdminSetupGuide`) and `Settings` |
| `AdminSetupGuideServiceProvider` | `admin-setup-guide-service` + interfaces | shared | `Admin\OnboardingSetup\AdminSetupGuide` and the steps `BasicStep`, `CommissionStep`, `WithdrawStep`, `AppearanceStep` |
| `ModelServiceProvider` | none applied | **not shared** (`add`) | `Models\VendorBalance`, `VendorOrderStats`, `AdminDashboardStats` and their `DataStore\*Store` classes. The class declares `TAG = 'ajax-service'`, but `register()` never applies it. |
| `AdminSettingsServiceProvider` | `admin-settings-service` + interfaces | shared | `SettingsRegistry`, `SchemaValidator`, `SettingsRepository`, `LegacySettingsBridge`, `LegacySettingsRepository`, `BridgeBootstrap`, `LegacyMirror`. Because the container does not autowire, the provider passes explicit constructor arguments to two definitions (`lite:includes/DependencyManagement/Providers/AdminSettingsServiceProvider.php::register()`): `LegacySettingsBridge` receives the shared `SettingsRepository`, and `LegacySettingsRepository` receives the shared `SettingsRepository` and `LegacySettingsBridge`. At the end of the same `::register()` it also binds `SettingsRepositoryInterface` and `LegacySettingsRepositoryInterface` to the same shared instances. Together these keep the whole settings stack on one repository snapshot instead of letting a class build its own repository when a nullable constructor parameter falls back to `null` ([ADR-0002](../0002-flat-dokan-admin-settings-as-canonical-store.md), [ADR-0003](../0003-settings-legacy-mirror-mode.md)). |
| `CaptchaServiceProvider` | `captcha-services` + interfaces | shared | `Captcha\Manager`, `GoogleRecaptchaV3Provider`, `CloudflareTurnstileProvider` |
| `CliServiceProvider` | `cli-service` | shared | `CLI\Manager` |

### 3.3 Infrastructure classes

| Class | File | Responsibility |
|---|---|---|
| `WeDevs_Dokan` | `lite:dokan-class.php` | Plugin singleton and service locator (section 2.2). |
| `Core` | `lite:includes/Core.php` | Cross-cutting request behavior: blocks wp-admin for Vendors, Customers and Vendor Staff, scopes the media library to the current Vendor, adds body classes, sets Store-page titles, requires login and the Vendor role on the dashboard page, and handles the post-activation setup-wizard redirect. |
| `Install\Installer` | `lite:includes/Install/Installer.php` | Creates roles, capabilities, pages, tables and the cron action, sets the initial options, and queues a one-time `dokan_order_stats` backfill when needed. |
| `Upgrade\Manager` | `lite:includes/Upgrade/Manager.php` | Upgrade orchestrator (`dokan()->upgrades`). |
| `Upgrade\Upgrades` | `lite:includes/Upgrade/Upgrades.php` | Lite's version-to-upgrader registry and version checks. |
| `Upgrade\Hooks` | `lite:includes/Upgrade/Hooks.php` | Wires the registry into the filters and starts the three commission batch upgraders. |
| `Upgrade\AdminNotice` | `lite:includes/Upgrade/AdminNotice.php` | "Data Update Required" notice and its AJAX handler. |
| `Abstracts\DokanUpgrader` | `lite:includes/Abstracts/DokanUpgrader.php` | Base class for `V_x_y_z` upgraders. |
| `Rewrites` | `lite:includes/Rewrites.php` | Endpoints, rewrite rules, query vars, Store, terms-and-conditions and product-edit templates, and the Store product query. |
| `Assets` | `lite:includes/Assets.php` | Script and style registry, enqueueing and localization. |
| `BackgroundProcess\Manager` | `lite:includes/BackgroundProcess/Manager.php` | Chainable container of long-lived background processors (`dokan()->bg_process`). |
| `BackgroundProcess\RewriteVariableProductsAuthor` | `lite:includes/BackgroundProcess/RewriteVariableProductsAuthor.php` | `WC_Background_Process` that realigns variation authors with their parent product. |
| `Abstracts\DokanBackgroundProcesses` | `lite:includes/Abstracts/DokanBackgroundProcesses.php` | Base class over `WP_Background_Process` that registers itself for restoration on later requests. |
| `Cache` | `lite:includes/Cache.php` | Concrete `DokanCache` with group prefix `dokan_cache` and key prefix `dokan`. |
| `Abstracts\DokanCache` | `lite:includes/Abstracts/DokanCache.php` | Uses the `ObjectCache` and `TransientCache` traits. |
| `CacheInvalidate` | `lite:includes/CacheInvalidate.php` | Invalidates per-Vendor comment-count caches on comment changes. |
| `CLI\Manager` | `lite:includes/CLI/Manager.php` | `wp dokan` command registrar. |
| `Tracker` | `lite:includes/Tracker.php` | Appsero insights client. |
| `Admin\Notices\Manager` | `lite:includes/Admin/Notices/Manager.php` | Admin-notice hub (`dokan()->admin_notices`). Resolved in the `WeDevs_Dokan` constructor. |

### 3.4 Component diagram

```mermaid
flowchart TB
    subgraph Entry["Entry (plugin file load)"]
        DF["dokan.php"]
        WD["WeDevs_Dokan singleton"]
    end

    subgraph DI["DependencyManagement"]
        CT["Container (League)"]
        SP["ServiceProvider: container-service map"]
        CP["CommonServiceProvider"]
        AP["AdminServiceProvider"]
        FP["FrontendServiceProvider"]
        XP["AjaxServiceProvider"]
        LP["CliServiceProvider"]
        OP["Analytics, Intelligence, AdminDashboard, AdminSetupGuide, AdminSettings, Captcha, Commission, Utils, Model providers"]
    end

    subgraph Infra["Core infrastructure"]
        CORE["Core"]
        RW["Rewrites"]
        AS["Assets"]
        UPM["Upgrade Manager"]
        UPH["Upgrade Hooks (common-service)"]
        INS["Install Installer"]
        BGM["BackgroundProcess Manager"]
        CA["Cache"]
        CI["CacheInvalidate (common-service)"]
        CLI["CLI Manager"]
        TR["Tracker"]
        AN["Admin Notices Manager"]
    end

    subgraph Domain["Domain managers (see their own docs)"]
        DM["order, product, vendor, withdraw, commission, dashboard, api, email, ..."]
    end

    WCX["WooCommerce"]
    APS["Appsero client"]

    DF --> CT
    DF --> WD
    CT --> SP
    SP --> CP & AP & FP & XP & LP & OP
    WD -->|"__get alias"| CT
    SP --> CORE & RW & AS & UPM & BGM & TR & AN & DM
    CP --> UPH & CI
    LP --> CLI
    WD -->|"activate()"| INS
    INS --> UPM
    UPH --> UPM
    CI --> CA
    TR --> APS
    WCX -->|"woocommerce_loaded"| WD
    WCX -->|"before_woocommerce_init"| WD
    BGM -->|"processors extend WC_Background_Process"| WCX
```

---

## 4. Execution flow

### 4.1 Service resolution and the `Hookable` pass

League resolves `get( $id )` in a fixed order (`lite:lib/packages/League/Container/Container.php::resolve()`):

1. If a definition with that id exists, resolve it.
2. Otherwise, if a tag with that id exists, resolve every definition with that tag and return an array.
3. Otherwise, if any provider's `provides( $id )` is true, call `register()` on **every** not-yet-registered provider that provides it (`ServiceProviderAggregate.php::register()`), then retry.
4. Otherwise, try the delegate containers. If nothing matches, throw `NotFoundException`.

`init_hooks()` calls `get( Hookable::class )`. No definition or tag exists yet for that name, so step 3 runs. `BaseServiceProvider::provides()` reports true once `Hookable` appears in its accumulated interface index, so every not-yet-registered provider that uses the base `provides()` and answers true registers (`AdminServiceProvider` and `ModelServiceProvider` override `provides()` and only answer for their own lists). Their `*_with_implements_tags` definitions are tagged with `Hookable`, and step 2 then returns all of them. The effect is that every `Hookable` service in Common, Analytics, Intelligence, AdminDashboard (for example `Admin\Dashboard\Dashboard`, which `implements Hookable`), AdminSetupGuide, AdminSettings, Captcha and Commission is instantiated and has `register_hooks()` called during `plugins_loaded` priority -1. This happens on every request, whether or not it is an admin request. Classes registered with plain `addShared` (the `container-service` map, `AdminServiceProvider`, `FrontendServiceProvider`) are not interface-tagged, so they register their hooks in their constructors when `init_classes()` resolves their tag.

### 4.2 Activation and installation

```mermaid
flowchart TD
    A["Plugin activated: WeDevs_Dokan::activate()"] --> B{"WooCommerce class exists?"}
    B -->|"No"| B1["set_transient dokan_wc_missing_notice"]
    B -->|"Yes"| C
    B1 --> C{"PHP supported?"}
    C -->|"No"| C1["wc_print_notice error, then exit"]
    C -->|"Yes"| D["require functions.php and functions-compatibility.php"]
    D --> E["get upgrades service"]
    E --> F["Installer::do_install()"]
    F --> F1["add_version_info: dokan_installed_time"]
    F1 --> F2["user_roles: seller role and Dokan caps"]
    F2 --> F3["setup_pages: Dashboard, Store List, My Orders, Vendor Onboarding"]
    F3 --> F4["woocommerce_settings: enable My Account registration"]
    F4 --> F5["create_tables: 7 custom tables via dbDelta"]
    F5 --> F6["reverse withdrawal base product, product_design, dokan_store_name for admins"]
    F6 --> F7["schedule_cron_jobs: dokan_daily_midnight_cron"]
    F7 --> F8["maybe_backfill_order_stats: WC Analytics import if dokan_order_stats is empty"]
    F8 --> G{"WC active and upgrade required?"}
    G -->|"Yes"| G1["upgrades->do_upgrade()"]
    G -->|"No"| H
    G1 --> H["new Rewrites, register_rule(), flush_rewrite_rules()"]
    H --> I{"dokan_theme_version option empty?"}
    I -->|"Yes (fresh install)"| I1["set dokan_theme_version, dokan_admin_setup_wizard_ready=false, transient _dokan_setup_page_redirect, dokan_new_settings_page_enabled=yes"]
    I -->|"No"| J
    I1 --> J["activate(): flush_rewrite_rules() again if WC present"]
```

Notes, each taken from `Installer::do_install()` (`lite:includes/Install/Installer.php::do_install()`):

- `::setup_pages()` returns early once `dokan_pages_created` is set. It saves the created page IDs through `dokan_save_legacy_settings_section( 'dokan_pages', … )`, which writes through the settings repository ([ADR-0002](../0002-flat-dokan-admin-settings-as-canonical-store.md)).
- `::user_roles()` adds the `seller` role. `seller` is the legacy WordPress role name for a **Vendor** (see `CONTEXT.md`). The role gets WordPress post, product and term capabilities plus `dokandar`. `dokandar` is also added to `administrator` and `shop_manager`. Every capability returned by `dokan_get_all_caps()` is added to `seller`, `administrator` and `shop_manager`.
- `::schedule_cron_jobs()` removes any existing `dokan_daily_midnight_cron` Action Scheduler action and schedules it again through `::ensure_cron_jobs()` (`as_schedule_cron_action( midnight, '0 0 * * *', 'dokan_daily_midnight_cron', [], 'dokan', true )`). Lite registers only a no-op callback (`__return_null`, in `Install\Hooks::register_hooks()`, `lite:includes/Install/Hooks.php::register_hooks()`) so the action completes instead of failing with "no callbacks are registered" when nothing else hooks it; the real work is done by Dokan Pro. The same class removes the action when Lite is deactivated (`::unschedule_cron_jobs()` on WordPress's `deactivate_<plugin file>` hook), because it has no callback while Lite is inactive. Both need WooCommerce loaded, like every `Hookable` class.
- The schedule is also re-created after activation if it goes missing, for example after Action Scheduler stops a recurring action that kept failing. `Installer::ensure_cron_jobs()` (`lite:includes/Install/Installer.php::ensure_cron_jobs()`) runs on Action Scheduler's daily `action_scheduler_ensure_recurring_actions` hook, registered by the `Hookable` class `Install\Hooks` (`lite:includes/Install/Hooks.php::register_hooks()`), and, when no `dokan_daily_midnight_cron` is pending, schedules it with `as_schedule_cron_action( midnight, '0 0 * * *', 'dokan_daily_midnight_cron', [], 'dokan', true )` (unique). When Action Scheduler does not support that hook (`as_supports( 'ensure_recurring_actions_hook' )` is false, before 3.9.3), `Installer::ensure_cron_jobs_from_admin()` runs the same check on `admin_init`, skipping AJAX requests, at most every 12 hours (transient `dokan_cron_jobs_checked`).
- Action Scheduler evaluates the `0 0 * * *` expression in UTC: the timestamp passed in (site-local midnight) is only the starting point, and each run is the next 00:00 UTC after it. A newly scheduled or re-created action therefore first runs at the next 00:00 UTC, which may already be past (it then runs on the next queue run) or later the same day, depending on the site's offset from UTC.
- `::maybe_backfill_order_stats()` runs only when WooCommerce Analytics is enabled and the filter `dokan_analytics_backfill_order_stats_on_activation` (default `true`) allows it. If WooCommerce has orders but `dokan_order_stats` is empty, it starts a full `ReportsSync::regenerate_report_data()` import. When WooCommerce refuses because another import is queued, it records the attempt count in `dokan_order_stats_backfill_pending` and retries through the `dokan_order_stats_backfill_retry` Action Scheduler action with doubling delays, giving up after 8 attempts.
- On a fresh install, the `_dokan_setup_page_redirect` transient (30 seconds) makes `Core::redirect_after_activate` (`admin_init` priority 999) send the Site Admin to the setup wizard.

### 4.3 Database upgrades

```mermaid
flowchart TD
    N["admin notices: dokan_admin_notices filter"] --> S["AdminNotice::show_notice"]
    S --> S1{"current_user_can update_plugins and no ongoing process?"}
    S1 -->|"No"| X["return notices unchanged"]
    S1 -->|"Yes"| U1["filter dokan_upgrade_is_upgrade_required, Lite callback Upgrades::is_upgrade_required"]
    U1 --> S2{"stored dokan_theme_version below last registry key, or a filter returned true?"}
    S2 -->|"No"| S3["do_action dokan_upgrade_is_not_required: bump dokan_theme_version to DOKAN_PLUGIN_VERSION"]
    S2 -->|"Yes"| S4["show 'Dokan Data Update Required' notice with nonce dokan_admin"]
    S4 --> A["AJAX wp_ajax_dokan_do_upgrade: AdminNotice::do_upgrade"]
    A --> A1["check_ajax_referer dokan_admin, require manage_woocommerce, no ongoing process, an update can start"]
    A1 --> M["Manager::do_upgrade()"]
    M --> M1["get_upgrades(): build via dokan_upgrade_upgrades filter, sort by version"]
    M1 --> M2["save the job list, queue the first upgrader's job: run(required) then update_db_version(), then queue the next"]
    M2 --> M3["the last upgrader queues the finish job: Manager::finish_update()"]
    M3 --> M4["do_action dokan_upgrade_finished: bump dokan_theme_version to DOKAN_PLUGIN_VERSION"]
```

Details:

- `Upgrades::is_upgrade_required()` (`lite:includes/Upgrade/Upgrades.php::is_upgrade_required()`) compares the stored `dokan_theme_version` with the **last key of `Upgrades::$upgrades`** (currently `5.0.0`, `::$upgrades`), not with `DOKAN_PLUGIN_VERSION`. When no DB version is stored, it returns the incoming filter value.
- `Upgrades::get_upgrades()` (`::get_upgrades()`) adds every registry entry whose version is greater than the stored DB version, as `$upgrades[ $version ][] = ClassName`. The filter also accepts an entry of the form `[ 'require' => <lite version>, 'upgrader' => Class ]`. `DokanUpgrader::run()` skips such an entry while the Lite DB version is below `require` (the `require` check in `lite:includes/Abstracts/DokanUpgrader.php::run()`). Dokan Pro uses this form.
- `Manager::get_upgrades()` (`lite:includes/Upgrade/Manager.php::get_upgrades()`) builds the sorted pending list on every call. `::do_upgrade()` saves the run's job list in `dokan_data_update_queue` and queues one Action Scheduler job at a time in the group `dokan-db-updates`: each upgrader's job queues the next. `::has_ongoing_process()` is true while that group has a pending or running job.
- `DokanUpgrader::run()` statically calls every method returned by `get_class_methods( static::class )` except `run` and `update_db_version` (the method loop in `lite:includes/Abstracts/DokanUpgrader.php::run()`), so migration steps are written as public static methods. `::update_db_version()` derives the version from the class short name (`V_3_7_19` becomes `3.7.19`) and writes it to `static::get_db_version_key()`. The source docblock states that this method is meant to be overridden by Dokan Pro.
- Long-running migrations dispatch `DokanBackgroundProcesses` subclasses in `lite:includes/Upgrade/Upgrades/BackgroundProcesses/` (`V_2_8_3_VendorBalance`, `V_2_9_4_OrderPostAuthor`, `V_2_9_16_StoreSettings`, `V_2_9_23_StoreName`, `V_3_0_10_ProductAttributesAuthorId`, `V_3_1_1_RefundTableUpdate`, `V_3_3_8_VendorStoreTimes`, `V_3_6_2_UpdateProductCategories`, `V_3_7_19_UpdateOrderMeta`).
- `Upgrade\Hooks` (`lite:includes/Upgrade/Hooks.php::__construct()`) also calls `init_hooks()` on `Commission\Upugrader\Update_Product_Commission`, `Update_Vendor_Commission` and `Update_Category_Commission`. These consume the actions `process_product_batch_creator`, `process_product_batch`, `process_product_item`, `process_vendor_batch_creator`, `process_vendor_batch`, `process_vendor_item`, `process_category_batch_creator`, `process_category_batch` and `process_category_item`. The directory name `Upugrader` is spelled that way in the source.

### 4.4 Background-process restoration

`DokanBackgroundProcesses::dispatch_process()` (`lite:includes/Abstracts/DokanBackgroundProcesses.php::dispatch_process()`) saves and dispatches the queue. It then records `static::class => <class file path>` in the `dokan_background_processes` option (autoload off). On every later request, `WeDevs_Dokan::after_plugins_loaded()` (`lite:dokan-class.php::after_plugins_loaded()`) reads that option, `include_once`s each recorded file and instantiates the class. The `WP_Background_Process` constructor then re-attaches its AJAX and cron handlers. Entries whose file no longer exists are removed. `complete()` and `cancel_process()` call `clear_process()` (`lite:includes/Abstracts/DokanBackgroundProcesses.php::clear_process()`) to remove the entry. The action name defaults to `'dokan_' . md5( static::class )` (`::set_action()`). When the bundled classes are missing, the base class loads WooCommerce's `includes/libraries/wp-async-request.php` and `wp-background-process.php`.

`BackgroundProcess\Manager` (`lite:includes/BackgroundProcess/Manager.php::__construct()`) is a separate, always-on mechanism. Its constructor puts `RewriteVariableProductsAuthor` and `Vendor\ChangeProductStatus` into a `ChainableContainer` and exposes them through `dokan_background_process_container`. It also adds a one-time success notice keyed on the `dokan_variable_products_author_updated` transient.

### 4.5 Rewrites and request routing

`Rewrites::register_rule()` (`lite:includes/Rewrites.php::register_rule()`, on `init` priority 10):

- **Endpoints (`EP_PAGES`)**: from the `dokan_query_var_filter` filter, defaulting to `products`, `new-product`, `orders`, `withdraw`, `withdraw-requests`, `reverse-withdrawal`, `settings`, `edit-account` and `account-migration`. Because these are page endpoints, they resolve under the Vendor dashboard page (for example `/dashboard/orders/`).
- **Product edit**: `{product_base}/{slug}(/{page})?/edit/` maps to `product=…&edit=true`. When the WooCommerce product base contains `product_cat`, the rule uses `{cat_base}/{cat}/{slug}/edit` instead. The base comes from the `woocommerce_permalinks` option.
- **Store URLs**: the base is `custom_store_url` from `dokan_general`, defaulting to `store`. The rules are:
  - `{store}/{nicename}/`
  - `/page/{n}`
  - `/section/{term}` and `/section/{term}/page/{n}`, which set `term_section=true`
  - `/toc` and `/toc/page/{n}`, which set `toc=true`
- Fires `dokan_rewrite_rules_loaded` with the Store base.

`::register_query_var()` adds the Store base, `edit`, `term_section`, `toc` and every endpoint to WordPress `query_vars`. `::resolve_wc_query_conflict()` (filter `woocommerce_get_query_vars`) removes WooCommerce's `orders` and `edit-account` My Account endpoints when the current page is the Vendor dashboard page, so the two sets of endpoints do not collide.

Templates, all on `template_include` priority 99:

- `::store_template()` returns `store.php` when the Store query var names a user who exists, is not Vendor Staff (unless a super admin), and passes `dokan_is_user_seller()`. Otherwise it returns the 404 template.
- `::store_toc_template()` returns `store-toc.php`.
- `::product_edit_template()` returns `products/edit-product-single.php` only when the user can `dokan_edit_product`. The result passes through `dokan_get_product_edit_template`.

`lite:includes/Rewrites.php::store_query_filter()` (`pre_get_posts`) turns the main query on a Store page into a product query for that Vendor. It applies `dokan_store_products_per_page`, attribute and section filters and WooCommerce's hide-out-of-stock visibility, fires `dokan_store_page_query_filter`, and filters the tax query through `dokan_store_tax_query`.

`::maybe_flash_rewrite_rules()` (`wp` priority 99) flushes once when `dokan_rewrite_rules_needs_flashing` is missing or `yes`, then stores `no`.

### 4.6 Assets pipeline

`Assets::__construct()` (`lite:includes/Assets.php::__construct()`):

- `init` priority 10 → `::register_all_scripts()` registers every handle from `::get_styles()` and `::get_scripts()`. It uses `wp_register_style`/`wp_register_script` with `wp_set_script_translations( …, 'dokan-lite' )`, then fires `dokan_register_scripts`.
- In admin: `admin_enqueue_scripts` priority 5 → `load_dokan_global_scripts`, priority 8 → `load_dokan_admin_notices_scripts`, priority 10 → `::enqueue_admin_scripts()` (which fires `dokan-vue-admin-scripts` and `dokan_enqueue_admin_scripts`).
- On the frontend: `wp_enqueue_scripts` priority 5 → `::load_dokan_global_scripts()`, default priority → `::enqueue_front_scripts()` (which fires `dokan_enqueue_scripts`). `init` → `register_wc_admin_scripts`.
- The Vendor dashboard bundles load only when `dokan_is_seller_dashboard()` is true, when the request is a product edit page, or when `dokan_forced_load_scripts` returns true (the `dokan_dashboard_scripts()` guard in `::enqueue_front_scripts()`).
- Script versions default to `DOKAN_PLUGIN_VERSION`. Some styles use `filemtime`. The `.min` suffix is dropped when `SCRIPT_DEBUG` is set (`::get_prefix()`).

### 4.7 Cache

`Cache` (static API from the `ObjectCache` and `TransientCache` traits):

- `Cache::get/set/delete( $key, $group )` store keys as `dokan_{timePrefix}_{key}` in group `dokan_cache_{group}`. The time prefix is kept in object-cache entry `{group}_prefix`. `Cache::invalidate_group( $group )` (`lite:includes/Traits/ObjectCache.php::invalidate_group()`) rewrites only that prefix, so earlier keys become unreachable. The source comment explains that it deliberately avoids `wp_cache_flush_group()` because a group flush scans the whole keyspace on Redis and Memcached.
- `Cache::get_transient/set_transient/delete_transient` work the same way. The version marker is the transient `dokan_cache_{group}-transient-version`, whose lifetime is filterable through `dokan_cache_transient_version_expiration` (default `MONTH_IN_SECONDS`, `lite:includes/Traits/TransientCache.php::get_transient_version()`). `::invalidate_transient_group()` regenerates the marker.
- A key with no group is stored as `dokan_{key}` with no versioning.

`CacheInvalidate` (`lite:includes/CacheInvalidate.php::__construct()`) consumes `comment_post`, `edit_comment`, `delete_comment` and `wp_set_comment_status`. It calls `Cache::invalidate_group( "count_{post_type}_comments_{author_id}" )` for the commented post's author (the Vendor).

### 4.8 CLI

`CLI\Manager` (`lite:includes/CLI/Manager.php`) is constructed only when `cli-service` is resolved, which happens only under `WP_CLI`. Its constructor (`::__construct()`) returns early if `WP_CLI` is not defined. On `init` priority 99, `::register_commands()` reads `apply_filters( 'dokan_cli_commands', [] )`, a map of `'dokan <command>' => HandlerClass`, and calls `WP_CLI::add_command()` for each entry. Lite currently contributes no commands of its own. Rationale, priority and the capability stance are recorded in [ADR-0008](../0008-lite-owns-the-wp-dokan-cli-namespace.md).

### 4.9 Tracker

`Tracker::appsero_init_tracker_dokan()` (`lite:includes/Tracker.php::appsero_init_tracker_dokan()`) builds an `\Appsero\Client` for `DOKAN_FILE` (the client identifier is the first `\Appsero\Client` constructor argument in the same method). It adds extra payload fields: `products`, `orders` (from `::get_order_count()`, a count of `dokan_orders` rows in completed, processing, on-hold or refunded status), `is_pro`, `wc_version` and `dokan_version`. It then calls `insights->init_plugin()`, which leaves opt-in and data sending to Appsero. It also filters `appsero_custom_deactivation_reasons`, replacing the reasons only when the client slug is `dokan-lite`.

---

## 5. Hooks

### 5.1 Hooks fired by this subsystem

| Hook | Type | Fired in | Arguments / purpose |
|---|---|---|---|
| `dokan_loaded` | action | `WeDevs_Dokan::init_plugin` | After the helper files are loaded and the `Hookable` services are registered. Fired during `woocommerce_loaded`. |
| `dokan_get_class_container` | filter | `WeDevs_Dokan::init_classes` | `array $legacy_container`. Fills the legacy `dokan()->x` lookup. |
| `dokan_is_pro_exists` | filter | `WeDevs_Dokan::is_pro_exists` | `bool false`. Dokan Pro returns true. |
| `dokan_template_path` | filter | `WeDevs_Dokan::template_path` | Theme override directory, default `dokan/`. |
| `dokan_upgrade_is_upgrade_required` | filter | `Upgrade\Manager::is_upgrade_required` | `bool`. |
| `dokan_upgrade_upgrades` | filter | `Upgrade\Manager::get_upgrades` | `array [ version => [ Class \| [require, upgrader] ] ]`. |
| `dokan_upgrade_finished` | action | `Upgrade\Manager::finish_update` | From the finish job, after all upgrader jobs ran. |
| `dokan_upgrade_is_not_required` | action | `Upgrade\AdminNotice::show_notice` | When no upgrade is pending. |
| `dokan_query_var_filter` | filter | `Rewrites::register_rule` | Dashboard endpoint list. |
| `dokan_rewrite_rules_loaded` | action | `Rewrites::register_rule` | `string $custom_store_url`. |
| `dokan_get_dashboard_page_id`, `dokan_get_current_page_id` | filter | `Rewrites::resolve_wc_query_conflict` | Page-id resolution, for example for translation plugins. |
| `dokan_get_product_edit_template` | filter | `Rewrites::product_edit_template` | Template path. |
| `dokan_store_page_query_filter` | action | `Rewrites::store_query_filter` | `WP_Query $query, array $store_info`. |
| `dokan_store_products_per_page`, `dokan_store_tax_query`, `dokan_default_catalog_orderby`, `dokan_get_store_products_ordering_args` | filter | `Rewrites` | Store product listing. |
| `dokan_force_page_redirect` | filter | `Core::redirect_if_not_logged_seller` | Forces the login and Vendor checks on other pages. |
| `dokan_register_scripts` | action | `Assets::register_all_scripts` | After all handles are registered. |
| `dokan_enqueue_scripts` | action | `Assets::enqueue_front_scripts` | Frontend enqueue. |
| `dokan_enqueue_admin_scripts`, `dokan-vue-admin-scripts` | action | `Assets::enqueue_admin_scripts` | Admin enqueue. |
| `dokan_localized_args`, `dokan_react_frontend_localized_args`, `dokan_helper_localize_script`, `dokan-admin-routes`, `dokan-frontend-routes`, `dokan_forced_load_scripts`, `dokan_force_load_extra_args`, `dokan_product_types`, `DokanValidateMsg_args` | filter | `Assets` | Localization payloads and load conditions. |
| `dokan_background_process_container` | filter | `BackgroundProcess\Manager::init_classes` | Processor map. |
| `{identifier}_cron_interval` | filter | `DokanBackgroundProcesses::schedule_cron_healthcheck` | Only on WooCommerce versions below 3.5.0. |
| `dokan_cache_transient_version_expiration` | filter | `TransientCache::get_transient_version` | `int $expiration, string $group`. |
| `dokan_cli_commands` | filter | `CLI\Manager::register_commands` | `array [ 'dokan <cmd>' => Handler ]`. |
| `dokan_daily_midnight_cron` | Action Scheduler hook | scheduled by `Installer::schedule_cron_jobs`, re-created by `Installer::ensure_cron_jobs`, removed by `Install\Hooks::unschedule_cron_jobs` on deactivation | Daily at 00:00 UTC, group `dokan`. Lite hooks a no-op; Dokan Pro does the work. |
| `dokan_get_all_cap` | filter | `dokan_get_all_caps()` | Dokan capability catalogue. |
| `dokan_get_template_part`, `dokan_set_template_path`, `dokan_locate_template` | filter | template helpers in `functions.php` | Template resolution. |
| `dokan_before_template_part`, `dokan_after_template_part` | action | `dokan_get_template()` | Around template output. |

### 5.2 Hooks consumed by this subsystem

| Hook | Owner / where fired | Callback |
|---|---|---|
| `woocommerce_loaded` | [WooCommerce] `wc:includes/class-woocommerce.php::on_plugins_loaded()` (inside `plugins_loaded` priority -1) | `WeDevs_Dokan::init_plugin` |
| `before_woocommerce_init` | [WooCommerce] `wc:includes/class-woocommerce.php::init()` (`init` priority 0) | `WeDevs_Dokan::declare_woocommerce_feature_compatibility` |
| `woocommerce_flush_rewrite_rules` | [WooCommerce] `wc:includes/class-wc-install.php::install()` and `wc:includes/wc-core-functions.php::flush_rewrite_rules_on_shop_page_save()` | `WeDevs_Dokan::flush_rewrite_rules` |
| `woocommerce_get_query_vars` | [WooCommerce] `wc:includes/class-wc-query.php::get_query_vars()` | `Rewrites::resolve_wc_query_conflict` |
| `woocommerce_get_breadcrumb` | [WooCommerce] `wc:includes/class-wc-breadcrumb.php::get_breadcrumb()` | `Rewrites::store_page_breadcrumb` |
| `plugins_loaded` priority 10 / 11 | WordPress | `after_plugins_loaded` / `woocommerce_not_loaded` |
| `init` priorities 1, 4, 10, 99 | WordPress | `wpdb_table_shortcuts`, `init_classes`, `localization_setup` and `Assets::register_all_scripts` and `Rewrites::register_rule`, `CLI\Manager::register_commands` |
| `widgets_init` | WordPress | `register_widgets` |
| `plugin_action_links_{basename}` | WordPress | `plugin_action_links` |
| `in_plugin_update_message-dokan-lite/dokan.php` | WordPress | `Installer::in_plugin_update_message` |
| `admin_init` | WordPress | `Core::block_admin_access`, `Core::redirect_after_activate` (priority 999), `Install\Hooks::ensure_cron_jobs_from_admin` (calls the `Installer` method; only acts with Action Scheduler < 3.9.3, not on AJAX requests) |
| `action_scheduler_ensure_recurring_actions` | [WooCommerce: Action Scheduler] `ActionScheduler_RecurringActionScheduler::run_recurring_scheduler_hook()` (daily) | `Install\Hooks::ensure_cron_jobs` (calls the `Installer` method) |
| `dokan_daily_midnight_cron` | [Lite] Action Scheduler, daily | `__return_null` (registered in `Install\Hooks::register_hooks()`); Dokan Pro adds the real callbacks |
| `posts_where` | WordPress | `Core::hide_others_uploads` |
| `body_class` (99), `wp_title` (20) | WordPress | `Core` |
| `template_redirect` (11) | WordPress | `Core::redirect_if_not_logged_seller` |
| `pre_get_posts`, `query_vars`, `template_include` (99), `tiny_mce_before_init`, `wp` (99) | WordPress | `Rewrites` |
| `admin_enqueue_scripts`, `wp_enqueue_scripts` | WordPress | `Assets` |
| `comment_post`, `edit_comment`, `delete_comment`, `wp_set_comment_status` | WordPress | `CacheInvalidate` |
| `dokan_admin_notices` | [Lite] `Admin\Notices\Helper` | `Upgrade\AdminNotice::show_notice`, `BackgroundProcess\Manager::show_variable_products_author_updated_notice` |
| `dokan_upgrade_is_upgrade_required`, `dokan_upgrade_upgrades` (priority 1) | [Lite] `Upgrade\Manager` | `Upgrades::is_upgrade_required`, `Upgrades::get_upgrades` |
| `dokan_upgrade_is_not_required`, `dokan_upgrade_finished` | [Lite] | `Upgrades::update_db_dokan_version` |
| `wp_ajax_dokan_do_upgrade` | WordPress | `Upgrade\AdminNotice::do_upgrade` |
| `appsero_custom_deactivation_reasons` | [Third-party: Appsero] | `Tracker::get_custom_deactivation_reasons` |

---

## 6. Data storage

### 6.1 Custom tables created by `Installer::create_tables()` (`lite:includes/Install/Installer.php::create_tables()`)

All tables use `CREATE TABLE IF NOT EXISTS … ENGINE=InnoDB` with the site charset and collation, run through `dbDelta`.

| Table | Columns | Keys |
|---|---|---|
| `{prefix}dokan_withdraw` | `id` bigint PK AI, `user_id` bigint, `amount` decimal(19,4), `date` timestamp, `status` int(1), `method` varchar(30), `note` text, `details` longtext NULL, `ip` varchar(50) | PK `id` |
| `{prefix}dokan_orders` | `id` bigint PK AI, `order_id` bigint, `seller_id` bigint, `order_total` decimal(19,4), `net_amount` decimal(19,4), `order_status` varchar(30) | PK, `order_id`, `seller_id` |
| `{prefix}dokan_announcement` | `id` bigint PK AI, `user_id` bigint, `post_id` bigint(11), `status` varchar(30) | PK |
| `{prefix}dokan_refund` | `id` PK AI, `order_id`, `seller_id`, `refund_amount` decimal(19,4), `refund_reason` text, `item_qtys` varchar(200), `item_totals` text, `item_tax_totals` text, `restock_items` varchar(10), `date` timestamp, `status` int(1), `method` varchar(30) | PK |
| `{prefix}dokan_vendor_balance` | `id` PK AI, `vendor_id`, `trn_id`, `trn_type` varchar(30), `perticulars` text, `debit` decimal(19,4), `credit` decimal(19,4), `status` varchar(30), `trn_date` timestamp, `balance_date` timestamp | PK |
| `{prefix}dokan_reverse_withdrawal` | `id` PK AI, `trn_id`, `trn_type` varchar(200) default `order_commission`, `vendor_id`, `note` mediumtext, `debit`, `credit` decimal(19,4), `trn_date` int unsigned | PK, `trn_date`, `vendor_id_trn_date`, `vendor_id`, `trn_id_type`, `vendor_id_trn_date_type`. Created by `ReverseWithdrawal\InstallerHelper::create_reverse_withdrawal_table`. |
| `{prefix}dokan_order_stats` | `order_id` PK, `vendor_id`, `order_type` tinyint (0 to 9, documented in the column comment), `vendor_earning`, `vendor_gateway_fee`, `vendor_shipping_fee`, `vendor_discount`, `vendor_shipping_tax`, `vendor_order_tax`, `admin_earning`, `admin_commission`, `admin_gateway_fee`, `admin_shipping_fee`, `admin_discount`, `admin_shipping_tax`, `admin_order_tax`, `admin_subsidy` (all double) | PK, `vendor_id`, `order_type`. Created by `lite:includes/Install/Installer.php::create_dokan_order_stats_table()`. The `V_5_0_0` upgrader adds the newer columns on older installs. |

`seller_id` and `vendor_id` both refer to the **Vendor**'s user ID. `seller_id` is a legacy column name. `$wpdb->dokan_withdraw`, `dokan_orders`, `dokan_announcement`, `dokan_refund` and `dokan_vendor_balance` are shortcut properties set on `init` priority 1.

### 6.2 Options

| Option | Written by | Meaning |
|---|---|---|
| `dokan_theme_version` | `Installer::do_install` (fresh install), `DokanUpgrader::update_db_version`, `Upgrades::update_db_dokan_version` | Lite DB schema version (`get_db_version_key()`). |
| `dokan_installed_time` | `Installer::add_version_info`, or `PluginReview` when it is missing | First install timestamp. |
| `dokan_pages_created` | `Installer::setup_pages` | Guard against creating the pages twice. |
| `dokan_pages` | `Installer::setup_pages` through `dokan_save_legacy_settings_section` | Page IDs: `dashboard`, `store_listing`, `my_orders`, `vendor_onboarding`. |
| `dokan_admin_setup_wizard_ready` | `Installer::do_install` | Set to `false` on a fresh install. |
| `dokan_new_settings_page_enabled` | `Installer::do_install` (`LegacySwitcher::NEW_SETTINGS_OPTION`) | Set to `yes` on fresh installs so they start on the new settings UI. |
| `woocommerce_enable_myaccount_registration` | `Installer::woocommerce_settings` | WooCommerce option set to `yes`. |
| `dokan_data_update_completed` | `Upgrade\Manager::finish_update` | Unix time the last data update finished; shows the "Dokan Data Update Complete" notice. Deleted when the notice is dismissed or a new update starts. |
| `dokan_data_update_queue` | `Upgrade\Manager::do_upgrade`, `::queue_job_after` | The upgraders the current data update has left, in run order; a stopped run continues from it. A list with no job in the queue means the job was deleted, and shows the "Needs Attention" notice. Deleted by the finish job. |
| `dokan_data_update_failed` | `Upgrade\Manager::stop_after_failure` | The upgrader a data update stopped at (empty for the finish job), one line of its error and the kind of stop; shows the "Dokan Data Update Needs Attention" notice. Deleted when the update is queued again or the job finishes after all. |
| `dokan_background_processes` | `DokanBackgroundProcesses::dispatch_process` / `clear_process` | `[ Class => file ]` of processes to restore. |
| `dokan_rewrite_rules_needs_flashing` | `Rewrites::maybe_flash_rewrite_rules` | `no` after the one-time flush. |
| `dokan_general` (`custom_store_url`, `admin_access`, `store_products_per_page`) | settings | Read by `Rewrites` and `Core` through `dokan_get_option()`. |

### 6.3 Transients

| Transient | Set by | Purpose |
|---|---|---|
| `dokan_wc_missing_notice` | `activate()` | WooCommerce-missing notice. Deleted in `deactivate()`. |
| `_dokan_setup_page_redirect` (30 s) | `Installer::do_install` | Redirect to the setup wizard after a fresh install. |
| `dokan_setup_wizard_no_wc` (15 min), `dokan_theme_version_for_updater` | `Installer::do_install` when WooCommerce is absent | Supports the no-WooCommerce setup path. |
| `dokan_upgrade_notice_{version}` (1 day) | `Installer::in_plugin_update_message` | Parsed upgrade notice from the wordpress.org readme. |
| `dokan_variable_products_author_updated` | `RewriteVariableProductsAuthor` | One-time success notice. |
| `dokan_cache_{group}-transient-version` | `TransientCache` | Group version marker. |
| `dokan_cron_jobs_checked` (12 h) | `Installer::ensure_cron_jobs_from_admin` | Limits the `admin_init` daily-cron check (Action Scheduler < 3.9.3 only) to once every 12 hours. |

### 6.4 User meta

| Key | Where | Meaning |
|---|---|---|
| `dokan_store_name` | `Installer::add_store_name_meta_key_for_admin_users` | Filled with the display name for `administrator` and `shop_manager` users, because those users are treated as Vendors by default and SQL queries depend on this key. |
| `_vendor_id` | read by `dokan_get_current_user_id()` | Maps a Vendor Staff user to their Vendor. |

No post types are registered by the classes in this document.

---

## 7. REST / AJAX / CLI endpoints

| Endpoint | Method | Handler | Permission |
|---|---|---|---|
| `admin-ajax.php?action=dokan_do_upgrade` | POST | `lite:includes/Upgrade/AdminNotice.php::do_upgrade()` | `check_ajax_referer( 'dokan_admin' )` and `current_user_can( 'manage_woocommerce' )`. Rejected with HTTP 400 while an upgrade is running, or when none is required and no run has stopped. |
| `wp dokan <command>` | CLI | registered by `CLI\Manager::register_commands` | No Dokan capability gate. Shell access is the boundary ([ADR-0008](../0008-lite-owns-the-wp-dokan-cli-namespace.md)). |

REST routes are registered by the `api` service (`REST\Manager`) and are out of scope here. AJAX handlers other than the upgrader belong to the `ajax-service` (`WeDevs\Dokan\Ajax`) and are documented with their domains.

---

## 8. Permissions & capabilities

- **Roles and capabilities**: `Installer::user_roles()` creates the `seller` role (a Vendor) and grants `dokandar` and every capability from `dokan_get_all_caps()` (`lite:includes/functions.php::dokan_get_all_caps()`, filter `dokan_get_all_cap`) to `seller`, `administrator` and `shop_manager`.
- **Store Admin**: `manage_woocommerce` is the canonical admin capability for Vendor authorization ([ADR-0005](../0005-canonical-admin-capability.md)). `Core::hide_others_uploads` skips media scoping for that capability. For `dokandar` users on `upload.php` and `media-upload.php`, it limits attachments to `post_author = dokan_get_current_user_id()`.
- **wp-admin access**: `Core::block_admin_access` redirects users whose first role is `seller`, `customer` or `vendor_staff` to the home page when the `admin_access` setting is `on`. With HPOS enabled the setting is always treated as `on`. `admin-ajax.php`, `admin-post.php`, `async-upload.php` and `media-upload.php` stay reachable, and the check is skipped under `WP_CLI`.
- **Vendor dashboard**: `Core::redirect_if_not_logged_seller` calls `dokan_redirect_login()` and `dokan_redirect_if_not_seller()` on the dashboard page, or on any page where `dokan_force_page_redirect` returns true.
- **Product edit template**: requires `dokan_edit_product`.
- **Store page**: renders only for users who pass `dokan_is_user_seller()` and are not Vendor Staff.
- **Upgrades**: the `update_plugins` capability and the `dokan_admin` nonce are required.
- **Vendor Staff**: `dokan_get_current_user_id()` (`lite:includes/functions.php::dokan_get_current_user_id()`) resolves a `vendor_staff` user to their Vendor through `_vendor_id`, so ownership checks act on the Vendor.
- **CLI**: no capability check ([ADR-0008](../0008-lite-owns-the-wp-dokan-cli-namespace.md)).

---

## 9. WooCommerce touchpoints

- Dokan's `init_plugin()` is gated on `woocommerce_loaded`. Without WooCommerce, only the constructor work (container, admin notices, tracker) and `woocommerce_not_loaded()` run. The plugin header also declares `Requires Plugins: woocommerce` (`lite:dokan.php` (plugin header `Requires Plugins`)).
- HPOS (`custom_order_tables`) and Cart/Checkout Blocks compatibility are declared on `before_woocommerce_init`.
- Rewrite rules are rebuilt whenever WooCommerce fires `woocommerce_flush_rewrite_rules`.
- The product-edit rule reads WooCommerce's `woocommerce_permalinks['product_base']`.
- `Rewrites::resolve_wc_query_conflict` removes WooCommerce's `orders` and `edit-account` My Account endpoints on the Vendor dashboard page.
- The Store page alters the WooCommerce breadcrumb and respects `woocommerce_hide_out_of_stock_items` and `woocommerce_default_catalog_orderby`.
- The Installer enables My Account registration (`woocommerce_enable_myaccount_registration = yes`) and schedules `dokan_daily_midnight_cron` through `as_schedule_cron_action()` (Action Scheduler). `Installer::ensure_cron_jobs()` re-creates it the same way when it is missing.
- Background processes build on WooCommerce's bundled `WP_Background_Process` and `WC_Background_Process` libraries.
- `Assets` uses `WC()->plugin_url()` for shared libraries such as `accounting.min.js`, and maps legacy WooCommerce script handles through `Assets::get_wc_handler()`.

---

## 10. Dependencies

### 10.1 External

- **WooCommerce** 8.5.0 or later (plugin header): lifecycle hooks, Action Scheduler, background-process libraries, `FeaturesUtil`.
- **League Container** (Mozart-namespaced under `WeDevs\Dokan\ThirdParty\Packages\League\Container`): DI container, definitions, tags and service-provider aggregation.
- **Appsero client**: `\Appsero\Client` for the Tracker.
- **WordPress**: rewrite API, roles API, transients and object cache, `dbDelta`.

### 10.2 Internal

- `dokan_get_option()` routes reads through the container's `LegacySettingsRepository` and falls back to a raw `get_option()` when the container is unavailable ([ADR-0002](../0002-flat-dokan-admin-settings-as-canonical-store.md), [ADR-0003](../0003-settings-legacy-mirror-mode.md)). The bootstrap classes in this document depend on it.
- `ReverseWithdrawal\InstallerHelper` supplies the reverse-withdrawal table and base product at install time.
- `Admin\Dashboard\LegacySwitcher` provides the new-settings option name.

### 10.3 Helper files (`functions*.php`)

| File | Loaded | Major helpers |
|---|---|---|
| `includes/functions-rest-api.php` | Composer `files` autoload, always (the `vendor/autoload.php` require in `dokan.php`) | `dokan_rest_validate_store_id`, `dokan_rest_validate_order_id` |
| `includes/functions-dashboard-navigation.php` | Composer `files` autoload, always | `dokan_get_dashboard_nav`, `dokan_dashboard_nav`, `dokan_check_menu_permission`, `dokan_nav_sort_by_pos` |
| `includes/functions.php` (`lite:includes/functions.php`) | `WeDevs_Dokan::includes()` on `woocommerce_loaded`; also in `activate()` and `woocommerce_not_loaded()` | **Identity:** `dokan_get_current_user_id`, `dokan_is_user_seller`, `dokan_is_user_customer`, `dokan_is_seller_enabled`, `dokan_is_seller_trusted`, `dokan_get_vendor`. **Context:** `dokan_is_seller_dashboard`, `dokan_is_store_page`, `dokan_is_product_edit_page`, `dokan_is_store_listing`. **Redirects:** `dokan_redirect_login`, `dokan_redirect_if_not_seller`, `dokan_redirect_to_admin_setup_wizard`. **Settings:** `dokan_get_option`, `dokan_save_legacy_settings_section`. **Templates:** `dokan_get_template_part`, `dokan_get_template`, `dokan_locate_template`. **URLs:** `dokan_get_page_url`, `dokan_get_navigation_url`, `dokan_get_store_url`, `dokan_edit_product_url`, `dokan_get_admin_page_url`. **Store data:** `dokan_get_store_info`, `dokan_get_store_tabs`, `dokan_get_seller_address`. **Capabilities:** `dokan_get_all_caps`, `dokan_get_all_cap_labels`. **Date and time:** `dokan_current_datetime`, `dokan_format_datetime`, `dokan_wp_timezone`. **Counts:** `dokan_count_posts`, `dokan_get_seller_count`. **Utilities:** `dokan_log`, `dokan_parse_args`, `dokan_remove_hook_for_anonymous_class`, `dokan_clear_product_caches`. |
| `includes/functions-compatibility.php` | `includes()`, `activate()` | WooCommerce CRUD compatibility wrappers: `dokan_wc_get_product`, `dokan_get_prop`, `dokan_get_date_created`, `dokan_get_metadata`, `dokan_save_product_price`, `dokan_process_product_file_download_paths_permission` |
| `includes/reports.php` | `includes()` only when `dokan_pro()` is not defined | Lite-only reports helpers |
| `includes/Order/functions.php`, `Product/functions.php`, `Withdraw/functions.php`, `wc-functions.php`, `wc-template.php`, `store-functions.php` | `includes()` | Domain helpers, documented with their domains |
| `includes/Admin/functions.php` / `includes/template-tags.php` | `includes()`, admin requests / non-admin requests respectively | Admin helpers / frontend template tags |

---

## 11. Extension points

- **Read a service**: `dokan()->order`, `dokan()->vendor` and the other aliases (section 2.4), or `dokan_get_container()->get( SomeClass::class )`.
- **Register a new Lite service**: add the class to an existing provider's `$services`, or create a provider that extends `BaseServiceProvider` and add it in `ServiceProvider::boot()`. To have hooks registered automatically from `init_hooks()`, implement `Contracts\Hookable` and register the class with `share_with_implements_tags()` so it receives the `Hookable` tag. The existing [`docs/container.md`](../../container.md) walks through this.
- **Override or extend a service from another plugin**: use League's `dokan_get_container()->extend( $id )`, which registers a lazy provider first if needed (`Container::extend`), or add your own provider with `dokan_get_container()->addServiceProvider()` before the service is first resolved. The legacy route is the `dokan_get_class_container` filter, which adds entries to the `dokan()->x` lookup.
- **Run after Dokan loads**: `add_action( 'dokan_loaded', … )`.
- **Dashboard endpoints**: add slugs through `dokan_query_var_filter`, then flush rewrite rules. Add custom rules on `dokan_rewrite_rules_loaded`.
- **Templates**: override in the theme under `dokan/` (filter `dokan_template_path`), or redirect resolution with `dokan_locate_template` and `dokan_get_template_part`.
- **Upgrades**: add `[ version => [ YourUpgrader::class ] ]` through `dokan_upgrade_upgrades`. `YourUpgrader` extends `DokanUpgrader`, is named `V_x_y_z`, exposes public static migration methods, and overrides `get_db_version_key()` if it tracks a separate version. Use `[ 'require' => <lite version>, 'upgrader' => Class ]` to wait for a minimum Lite DB version. Also return true from `dokan_upgrade_is_upgrade_required` when your upgraders are pending.
- **Background work**: extend `DokanBackgroundProcesses` and call `dispatch_process()` so the process survives across requests. Add always-on processors through `dokan_background_process_container`.
- **Caching**: use `WeDevs\Dokan\Cache::get/set/invalidate_group` and the transient equivalents. Tune the marker lifetime with `dokan_cache_transient_version_expiration`.
- **Assets**: enqueue against registered handles after `dokan_register_scripts`. Extend localized data through `dokan_localized_args`, `dokan_react_frontend_localized_args` and `dokan_helper_localize_script`. Force dashboard assets on custom pages with `dokan_forced_load_scripts`.
- **CLI**: add `'dokan <command>' => Handler::class` to `dokan_cli_commands` before `init` priority 99.
- **Capabilities**: extend the catalogue through `dokan_get_all_cap`. New capabilities are granted to roles only when `Installer::user_roles()` runs, which happens on activation.

---

## Known gaps

- `WeDevs\Dokan\DependencyManagement\Definition` (with its `init()` injection method) exists, but no code was found that installs it into the container. League's `DefinitionAggregate` instantiates its own `Definition` class (`lite:lib/packages/League/Container/Definition/DefinitionAggregate.php::add()`). Whether any service relies on `init()` injection could not be confirmed from source.
- `BaseServiceProvider::provides()` keeps its interface index in a method-level `static` array. Since PHP 8.1, method statics are shared across inheriting classes, so which providers answer true for an interface id can depend on the PHP version and on resolution order. The practical effect on registration order was not traced.
- The script and style handle inventory in `Assets::get_scripts()` and `get_styles()` (more than 1,000 lines) is not listed here. Only the registration and enqueue pipeline is documented.
- The `dokan_get_class_container` filter has no consumer inside Lite. Which external callers still depend on the legacy lookup was not determined.
- Lite's only callback for `dokan_daily_midnight_cron` is a no-op. The work it triggers is Pro-side and out of scope for this public document.
- The internals of the Analytics, Intelligence, Captcha, Abilities, Admin Dashboard and Settings services that this container registers are deferred to their own documents.
- The specific data changes made by each `V_x_y_z` upgrader and upgrade background process are not documented individually.
- `Installer::create_page()` looks for an existing page with `get_page_by_path( $page['post_title'] )` (by title, not slug). How this behaves with localized titles was not verified.
- The callbacks attached to the commission batch hooks (`process_product_batch` and the others) and the code that schedules them were not traced further.

_Verified against Lite @fbae0ce7d / WooCommerce 11.2.1 — 2026-11-19. `dokan_daily_midnight_cron` no-op callback and schedule re-creation updated — 2026-12-15._
