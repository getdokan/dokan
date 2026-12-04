<?php

namespace WeDevs\Dokan\Upgrade;

use Exception;
use Throwable;
use WeDevs\Dokan\Abstracts\DokanUpgrader;

class Manager {

    const UPDATE_HOOK = 'dokan_run_update_callback';
    const FINISH_HOOK = 'dokan_run_update_finish';
    const GROUP       = 'dokan-db-updates';
    const DONE_OPTION = 'dokan_data_update_completed';
    const FAILED_OPTION = 'dokan_data_update_failed';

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
        // The group holds only the update and finish jobs.
        return as_has_scheduled_action( '', null, self::GROUP );
    }

    /**
     * Get upgradable upgrades
     *
     * @since 3.0.0
     *
     * @return array
     */
    public function get_upgrades() {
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
        delete_option( self::DONE_OPTION );
        delete_option( self::FAILED_OPTION );

        // The flag of the runner before DOKAN_SINCE; a crashed run left it behind.
        delete_option( 'dokan_is_upgrading_db' );

        $scheduled_time = time();
        $queued         = [];

        foreach ( $this->get_upgrades() as $upgraders ) {
            foreach ( $upgraders as $upgrader ) {
                $required_version = null;

                if ( is_array( $upgrader ) ) {
                    $required_version = $upgrader['require'];
                    $upgrader         = $upgrader['upgrader'];
                }

                WC()->queue()->schedule_single(
                    $scheduled_time + count( $queued ),
                    self::UPDATE_HOOK,
                    [
                        'upgrader' => $upgrader,
                        'require'  => $required_version,
                    ],
                    self::GROUP
                );

                $queued[] = self::get_upgrader_id( $upgrader );
            }
        }

        // The finish job gets the queued upgraders, so it can tell them from ones a plugin update adds during the run.
        WC()->queue()->schedule_single( $scheduled_time + count( $queued ), self::FINISH_HOOK, [ 'queued' => $queued ], self::GROUP );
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
        // A queued job may only run a Dokan upgrader class; the exception marks the job failed with this message.
        if ( ! is_string( $upgrader ) || ! is_subclass_of( $upgrader, DokanUpgrader::class ) ) {
            /* translators: %s: upgrader class name */
            throw new Exception( esc_html( sprintf( __( '%s is not a Dokan upgrader.', 'dokan-lite' ), is_string( $upgrader ) ? $upgrader : gettype( $upgrader ) ) ) );
        }

        call_user_func( [ $upgrader, 'run' ], $required_version );
        call_user_func( [ $upgrader, 'update_db_version' ] );
    }

    /**
     * Finish the update after the last upgrader job
     *
     * @since DOKAN_SINCE
     *
     * @param int[]|null $queued Ids of the upgraders this update queued, see get_upgrader_id()
     *
     * @return void
     */
    public function finish_update( $queued = null ) {
        // A second queue runner can reach this job while a slow upgrader is still running.
        if ( as_has_scheduled_action( self::UPDATE_HOOK, null, self::GROUP ) ) {
            WC()->queue()->schedule_single( time() + MINUTE_IN_SECONDS, self::FINISH_HOOK, [ 'queued' => $queued ], self::GROUP );

            return;
        }

        // A plugin updated during the run can add upgraders that were not queued; the versions stay, so the notice asks for them.
        $not_queued = is_array( $queued ) ? $this->get_upgrader_outside( $queued ) : '';

        if ( $not_queued ) {
            dokan_log( sprintf( 'Dokan data update: %s was added while the update ran, so the update stays open and asks to run again.', $not_queued ), 'warning' );

            return;
        }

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

    /**
     * Stop the update when one of its upgrader jobs fails
     *
     * A later upgrader would raise the stored version past the failed one, and the failed one would never
     * run again. So the jobs still waiting are cancelled, the versions stay, and the failure is kept for the notice.
     *
     * @since DOKAN_SINCE
     *
     * @param int             $action_id Action Scheduler action ID
     * @param Throwable|array $error     The exception, or the fatal error from error_get_last()
     *
     * @return void
     */
    public function stop_after_failure( $action_id, $error = null ) {
        $action = \ActionScheduler::store()->fetch_action( $action_id );

        if ( self::UPDATE_HOOK !== $action->get_hook() ) {
            return;
        }

        if ( $error instanceof Throwable ) {
            $message = $error->getMessage();
        } else {
            $message = is_array( $error ) ? (string) ( $error['message'] ?? '' ) : '';
        }

        update_option(
            self::FAILED_OPTION, [
                'upgrader' => (string) ( $action->get_args()['upgrader'] ?? '' ),
                'message'  => $message,
            ], false
        );

        as_unschedule_all_actions( '', [], self::GROUP );
    }

    /**
     * Get the upgrader a failed update stopped at, its error and how many upgraders wait after it
     *
     * @since DOKAN_SINCE
     *
     * @return array|null
     */
    public function get_failed_update() {
        $failed = get_option( self::FAILED_OPTION );

        if ( ! is_array( $failed ) || $this->has_ongoing_process() ) {
            return null;
        }

        $failed['waiting'] = max( 0, array_sum( array_map( 'count', $this->get_upgrades() ) ) - 1 );

        return $failed;
    }

    /**
     * Get a short id of an upgrader class for the finish job's arguments
     *
     * @since DOKAN_SINCE
     *
     * @param string $upgrader Upgrader class name
     *
     * @return int
     */
    protected static function get_upgrader_id( $upgrader ) {
        // Class names of a long upgrader list would not fit in a job's arguments.
        return crc32( ltrim( (string) $upgrader, '\\' ) );
    }

    /**
     * Get a pending upgrader that is not among the given ones
     *
     * @since DOKAN_SINCE
     *
     * @param int[] $queued Upgrader ids, see get_upgrader_id()
     *
     * @return string Upgrader class name, or '' when every pending upgrader was queued
     */
    protected function get_upgrader_outside( array $queued ) {
        foreach ( $this->get_upgrades() as $upgraders ) {
            foreach ( $upgraders as $upgrader ) {
                $upgrader = is_array( $upgrader ) ? $upgrader['upgrader'] : $upgrader;

                if ( ! in_array( self::get_upgrader_id( $upgrader ), $queued, true ) ) {
                    return (string) $upgrader;
                }
            }
        }

        return '';
    }
}
