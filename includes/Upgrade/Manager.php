<?php

namespace WeDevs\Dokan\Upgrade;

use WeDevs\Dokan\Abstracts\DokanUpgrader;

class Manager {

    const UPDATE_HOOK = 'dokan_run_update_callback';
    const FINISH_HOOK = 'dokan_run_update_finish';
    const GROUP       = 'dokan-db-updates';
    const DONE_OPTION = 'dokan_data_update_completed';

    private $is_upgrading_db_key = 'dokan_is_upgrading_db';

    /**
     * Checks if update is required or not
     *
     * @since 3.0.0
     *
     * @return bool
     */
    public function is_upgrade_required() {
        /**
         * Filter to upgrade is required or not
         *
         * @since 3.0.0
         *
         * @param bool $is_required Is upgrade required
         */
        return apply_filters( 'dokan_upgrade_is_upgrade_required', false );
    }

    /**
     * Checks for any ongoing process
     *
     * @since 3.0.0
     *
     * @return bool
     */
    public function has_ongoing_process() {
        return as_has_scheduled_action( self::UPDATE_HOOK, null, self::GROUP )
            || as_has_scheduled_action( self::FINISH_HOOK, null, self::GROUP );
    }

    /**
     * Get upgradable upgrades
     *
     * @since 3.0.0
     *
     * @return array
     */
    public function get_upgrades() {
        $upgrades = get_option( $this->is_upgrading_db_key, null );

        if ( ! empty( $upgrades ) ) {
            return $upgrades;
        }

        /**
         * Filter upgrades
         *
         * @since 3.0.0
         *
         * @var array
         */
        $upgrades = apply_filters( 'dokan_upgrade_upgrades', [] );

        uksort(
            $upgrades, function ( $a, $b ) {
				return version_compare( $a, $b );
			}
        );

        update_option( $this->is_upgrading_db_key, $upgrades, false );

        return $upgrades;
    }

    /**
     * Schedule upgrades
     *
     * Queues one background job per upgrader class, one second
     * apart so they run in order, then a last job that finishes
     * the update.
     *
     * @since 3.0.0
     * @since DOKAN_SINCE Upgraders run as background jobs.
     *
     * @return void
     */
    public function do_upgrade() {
        // Build the list from the stored versions, not from one an interrupted run left behind.
        delete_option( $this->is_upgrading_db_key );
        delete_option( self::DONE_OPTION );

        $upgrades       = $this->get_upgrades();
        $scheduled_time = time();
        $loop           = 0;

        foreach ( $upgrades as $version => $upgraders ) {
            foreach ( $upgraders as $upgrader ) {
                $required_version = null;

                if ( is_array( $upgrader ) ) {
                    $required_version = $upgrader['require'];
                    $upgrader         = $upgrader['upgrader'];
                }

                WC()->queue()->schedule_single(
                    $scheduled_time + $loop,
                    self::UPDATE_HOOK,
                    [
                        'upgrader' => $upgrader,
                        'require'  => $required_version,
                    ],
                    self::GROUP
                );
                ++$loop;
            }
        }

        WC()->queue()->schedule_single( $scheduled_time + $loop, self::FINISH_HOOK, [], self::GROUP );
    }

    /**
     * Run one upgrader from its background job
     *
     * This will execute every method found in a
     * upgrader class, execute `run` method defined
     * in `DokanUpgrader` abstract class and then finally,
     * `update_db_version` will update the db version
     * reference in database.
     *
     * @since DOKAN_SINCE
     *
     * @param string      $upgrader         Upgrader class name
     * @param string|null $required_version Required in case of Pro upgraders
     *
     * @return void
     */
    public function run_update_callback( $upgrader, $required_version = null ) {
        // A queued job may only run a Dokan upgrader class.
        if ( ! is_subclass_of( $upgrader, DokanUpgrader::class ) ) {
            return;
        }

        call_user_func( [ $upgrader, 'run' ], $required_version );
        call_user_func( [ $upgrader, 'update_db_version' ] );
    }

    /**
     * Finish the update after the last upgrader job
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function finish_update() {
        // A second queue runner can reach this job while a slow upgrader is still running.
        if ( as_has_scheduled_action( self::UPDATE_HOOK, null, self::GROUP ) ) {
            WC()->queue()->schedule_single( time() + MINUTE_IN_SECONDS, self::FINISH_HOOK, [], self::GROUP );

            return;
        }

        delete_option( $this->is_upgrading_db_key );

        /**
         * Fires after finish the upgrading
         *
         * At this point plugin should update the
         * db version key to version constant like DOKAN_PLUGIN_VERSION
         *
         * @since 3.0.0
         */
        do_action( 'dokan_upgrade_finished' );

        update_option( self::DONE_OPTION, time(), false );
    }
}
