<?php

namespace WeDevs\Dokan\Install;

use WeDevs\Dokan\Contracts\Hookable;

/**
 * Looks after the daily cron the installer schedules: a callback, a daily check and the cleanup on deactivation.
 *
 * @since DOKAN_SINCE
 */
class Hooks implements Hookable {

    /**
     * Register hooks.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function register_hooks(): void {
        // Keep the daily cron from failing when no add-on hooks into it.
        add_action( 'dokan_daily_midnight_cron', '__return_null' );

        // Re-create the daily cron if Action Scheduler stopped it.
        add_action( 'action_scheduler_ensure_recurring_actions', [ $this, 'ensure_cron_jobs' ] );
        add_action( 'admin_init', [ $this, 'ensure_cron_jobs_from_admin' ] );

        // The daily cron has no callback while Dokan is inactive and would fail every day; activation schedules it again.
        add_action( 'deactivate_' . plugin_basename( DOKAN_FILE ), [ $this, 'unschedule_cron_jobs' ] );
    }

    /**
     * Remove the daily cron when Dokan is deactivated.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function unschedule_cron_jobs() {
        if ( function_exists( 'as_unschedule_all_actions' ) ) {
            as_unschedule_all_actions( 'dokan_daily_midnight_cron' );
        }
    }

    /**
     * Schedule the daily cron again when it is missing.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function ensure_cron_jobs() {
        ( new Installer() )->ensure_cron_jobs();
    }

    /**
     * Run the same check from wp-admin, for Action Scheduler versions without the daily hook.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function ensure_cron_jobs_from_admin() {
        ( new Installer() )->ensure_cron_jobs_from_admin();
    }
}
