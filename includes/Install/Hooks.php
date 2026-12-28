<?php

namespace WeDevs\Dokan\Install;

use WeDevs\Dokan\Contracts\Hookable;

/**
 * Keeps what the installer scheduled in place after activation.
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
        // Re-create the daily cron if Action Scheduler stopped it.
        add_action( 'action_scheduler_ensure_recurring_actions', [ $this, 'ensure_cron_jobs' ] );
        add_action( 'admin_init', [ $this, 'ensure_cron_jobs_from_admin' ] );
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
