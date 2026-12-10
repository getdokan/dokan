# Schema and data migrations are version-named upgrader classes, run once from a stored DB version

Status: Accepted (retroactive — documents existing code)

## Context

Dokan's custom tables ([ADR-0014](./0014-marketplace-money-lives-in-custom-tables-not-post-types.md)), its options and its meta keys have changed shape many times since version 1.2: columns added, money columns converted to `DECIMAL(19,4)`, new tables, Commission settings rewritten. A WordPress plugin update replaces files but does not run the activation hook, so Dokan needs its own mechanism to detect that stored data is older than the code and to bring it forward exactly once. Dokan Pro has the same need and shares the mechanism.

## Decision

**[Lite]** Each migration step is a class named after the version that introduced it, listed in a static registry, and run in version order against a stored DB version.

- **Stored version.** The option `dokan_theme_version` (`lite:dokan-class.php::get_db_version_key()`) holds the Lite data version. `Installer::do_install()` (`lite:includes/Install/Installer.php::do_install()`) sets it to `DOKAN_PLUGIN_VERSION` on a fresh install.
- **Registry.** `Upgrade\Upgrades::$upgrades` (`lite:includes/Upgrade/Upgrades.php::$upgrades`) maps a version string to an upgrader class, from `'1.2' => V_1_2` to `'5.0.0' => V_5_0_0` at this revision. `Upgrades::is_upgrade_required()` (`lite:includes/Upgrade/Upgrades.php::is_upgrade_required()`) returns true only when the stored version is set **and** lower than the newest registry key, so a fresh install never runs upgraders. `Upgrades::get_upgrades()` (`::get_upgrades()`) returns every registry entry newer than the stored version.
- **Extensible list.** `Upgrade\Hooks` (`lite:includes/Upgrade/Hooks.php::__construct()`) contributes Lite's list to the `dokan_upgrade_upgrades` filter at priority 1 and answers `dokan_upgrade_is_upgrade_required`. Other plugins add their own upgraders to the same filter, optionally as `[ 'upgrader' => Class, 'require' => lite_version ]` so that they wait for a minimum Lite data version; this seam is consumed by Dokan Pro.
- **Runner.** `Upgrade\Manager::do_upgrade()` (`lite:includes/Upgrade/Manager.php::do_upgrade()`) takes the list from the filter, sorted with `version_compare`, and queues one Action Scheduler job per upgrader (hook `dokan_run_update_callback`, group `dokan-db-updates`), one second apart, followed by one `dokan_run_update_finish` job. This is the shape of WooCommerce's `WC_Install::update()`. Each upgrader job (`Manager::run_update_callback()`) accepts only a `DokanUpgrader` subclass, calls its `run()` and then `update_db_version()`, and fails with a message for any other class. The finish job (`Manager::finish_update()`) waits while an upgrader job is still pending or running, then fires `dokan_upgrade_finished`, on which `Upgrades::update_db_dokan_version()` raises the stored version to `DOKAN_PLUGIN_VERSION`, and saves `dokan_data_update_completed`. When an upgrader is still pending by then (a plugin was updated during the run and brought a new one), it fires nothing, so the stored versions stay and the notice asks for that update. WooCommerce covers the same case by passing its target version to its finish job. `do_upgrade()` queues nothing while an update is already in the queue.
- **Failure.** When an upgrader job fails (`action_scheduler_failed_execution`, or `action_scheduler_unexpected_shutdown` for a fatal error), `Manager::stop_after_failure()` cancels the jobs still waiting and saves the upgrader and its error in `dokan_data_update_failed`. No later upgrader raises the stored version past the failed one, so the next update queues it again. This differs from WooCommerce, which runs the remaining callbacks and marks the update complete.
- **Progress and log.** Whether an update is running is read from the job queue (`Manager::has_ongoing_process()`), never from a stored flag. `AdminNotice::show_notice()` therefore has four states: "Dokan Data Update Required" with the Update button, "Dokan Data Update In Progress" with a link to WooCommerce → Status → Scheduled Actions searched for `dokan_run_update`, "Dokan Data Update Failed" with the upgrader, its error, Run Again and View Log, and "Dokan Data Update Complete" until an administrator dismisses it. `Upgrade\StatusSection` lists the group's jobs with their Action Scheduler logs on Dokan → Status. Unlike WooCommerce, whose notices change only on a page load, the Update button fetches the notices again instead of reloading, the In Progress notice has them fetched every 10 seconds (`refresh_interval`), and the In Progress and Complete notices carry a `toast` ("Dokan data update started." / "Dokan data update completed."). The React dashboard shows each toast once per browser, remembered in `localStorage`, with the dokan-ui toast it already loads. Only its home route lists the notices, so the layout follows the global notices on every route (`NoticeToasts` in `src/admin/dashboard/components/Layout.tsx`). Other admin screens show no toast, only the notice changing: the toast's styles come from Lite's Tailwind bundle, which is not loaded there because it restyles the form fields of other admin screens.
- **Upgrader classes.** `Abstracts\DokanUpgrader::run()` (`lite:includes/Abstracts/DokanUpgrader.php::run()`) first returns early if a `require` version was given and the stored Lite version is lower, then calls statically every method that `get_class_methods( static::class )` returns except `run` and `update_db_version`, so each method is one migration step. Because the call is made from `DokanUpgrader`'s own scope, that list contains the subclass's public and protected methods (and the inherited `get_db_version_key()`), not its private ones. `DokanUpgrader::update_db_version()` derives the version from the class's short name (`V_3_14_0` becomes `3.14.0`) and stores it when it is higher than the stored one, so progress is recorded per upgrader and jobs that finish out of order cannot lower it.
- **Triggers.** Upgrades are queued from the "Dokan Data Update Required" admin notice, whose AJAX handler `AdminNotice::do_upgrade()` (`wp_ajax_dokan_do_upgrade`) verifies the `dokan_admin` nonce and the `manage_woocommerce` capability (the one every Dokan → Tools button needs) and refuses to start while another update is in progress. Dokan → Tools → Run Database Updater (`POST dokan/v1/admin/tools/run-db-updater`, `Admin\Tools\ToolsActions::run_db_updater()`) queues the same update. `Installer::do_install()` (`lite:includes/Install/Installer.php::do_install()`) also calls `do_upgrade()` on activation when an upgrade is required.
- **Long-running steps.** Upgraders that touch many rows hand the work to background processes. Those processes record themselves in the `dokan_background_processes` option, and `WeDevs_Dokan::after_plugins_loaded()` (`lite:dokan-class.php::after_plugins_loaded()`) re-instantiates them on every request until they finish. The Commission meta migrations from `V_3_14_0` run as Action Scheduler batches: `V_3_14_0::update_commission()` queues them through `WC()->queue()`, and `Upgrade\Hooks` registers the batch handlers (`init_hooks()` on the three `Commission\Upugrader` schedulers) on every request.

```mermaid
flowchart TD
    A["Activation or admin clicks Data Update"] --> B{"Stored dokan_theme_version set and older than newest registry key?"}
    B -- no --> Z["No upgrade; when the admin notice is evaluated, dokan_upgrade_is_not_required raises stored version to plugin version"]
    B -- yes --> C["dokan_upgrade_upgrades: Lite list plus contributed lists"]
    C --> D["Sort by version_compare, queue one dokan_run_update_callback job per upgrader plus dokan_run_update_finish"]
    D --> E["Each job: V_x_y_z run() every non-private method"]
    E --> F["update_db_version(): stored version = x.y.z"]
    F --> G["Finish job: fire dokan_upgrade_finished"]
    G --> H["stored version = DOKAN_PLUGIN_VERSION, notice shows Complete"]
```

## Consequences

- A migration is added by writing one class and one registry line; its version comes from its name, so there is no separate bookkeeping.
- Upgrades on plugin update are opt-in and visible: a user with `manage_woocommerce` sees a notice and starts them, with a prompt to back up first.
- The stored version advances after each upgrader. A later run builds its list from the stored versions, so it queues only the upgraders that have not recorded their version yet.
- An upgrader that throws marks its job failed in Action Scheduler, with the message in the job's log, and stops the update: the remaining jobs are cancelled and the stored versions stay, so Run Again queues the failed upgrader and the ones after it. A job that Action Scheduler fails for running longer than its time limit does not stop the update.
- Fresh installs reach the current schema directly through the installer's `CREATE TABLE` statements, so the installer DDL and the upgraders must describe the same end state. The one recorded divergence is the nullability history of `dokan_withdraw.details` (see `docs/adr/reference/database.md`).
- `dokan_theme_version` is also the gate for contributed upgraders that declare a minimum Lite version.

## Risks

- **Every non-private method runs.** `DokanUpgrader::run()` iterates `get_class_methods()` from the parent class's scope, which includes public and protected methods. A helper declared `public` or `protected` in an upgrader class is executed as a migration step; only `private` helpers are skipped.
- **A skipped upgrader is still recorded as done.** When a contributed upgrader's `require` version is not yet met, `DokanUpgrader::run()` returns without running any step (the `require` early return in `lite:includes/Abstracts/DokanUpgrader.php::run()`), but `Upgrade\Manager::run_update_callback()` calls `update_db_version()` for it right afterwards regardless (`lite:includes/Upgrade/Manager.php::run_update_callback()`). Its version is stored, so later runs no longer list it and its steps never run.
- **Name-derived versions.** A misnamed class (for example `V_3_14` for `3.14.0`) stores a different version from its registry key, which affects later comparisons.
- **Data updates wait for a click.** Between a plugin update and the administrator running the upgrade, new code runs against old data. Code paths that depend on a new column or table must tolerate its absence until then.
- **Jobs can overlap.** Action Scheduler runs one queue at a time by default, but a site can allow more (WooCommerce Subscriptions raises the limit to 2). A second runner can then start the next upgrader while a slow one is still running. The finish job waits for running upgraders; the upgraders themselves do not wait for each other. An overlap is one more way for a contributed upgrader to start before its `require` version is stored, in which case it is skipped and still recorded as done (see above).
- **Background processes are restored from file paths.** `after_plugins_loaded()` includes the file stored in `dokan_background_processes`; entries whose file no longer exists are pruned, which silently abandons an unfinished migration after a file move.

## Recommendations

- Keep upgrader methods idempotent, since a resumed or repeated run may call them again, and keep helpers `private` (a `protected` helper is still called by `run()`).
- When adding a column or table, change the installer DDL and add an upgrader in the same change, and note any intended difference between the two.
- Consider holding the stored version back when an upgrader job failed, and a way to run that upgrader again.
- Code that reads a newly added column should check for it, or be guarded by the stored DB version, until the upgrade has run.

## Known gaps

- The individual effect of every upgrader is summarised in `docs/adr/reference/database.md` only for schema-relevant steps; data-only upgraders were not audited.
- How contributed (non-Lite) upgraders interleave with Lite's when both are pending was not traced beyond the shared `version_compare` sort.

_Verified against Lite @fbae0ce7d / WooCommerce 11.2.1 — 2026-11-19._
