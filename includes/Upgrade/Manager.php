<?php

namespace WeDevs\Dokan\Upgrade;

use Exception;
use Throwable;
use WeDevs\Dokan\Abstracts\DokanUpgrader;

class Manager {

    const UPDATE_HOOK   = 'dokan_run_update_callback';
    const FINISH_HOOK   = 'dokan_run_update_finish';
    const GROUP         = 'dokan-db-updates';
    const DONE_OPTION   = 'dokan_data_update_completed';
    const FAILED_OPTION = 'dokan_data_update_failed';
    const QUEUE_OPTION  = 'dokan_data_update_queue';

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
     * Saves the upgraders to run and queues a background job for the first one.
     * Each job queues the next one when it is done, and the last one queues
     * the job that finishes the update.
     *
     * @since 3.0.0
     * @since DOKAN_SINCE Upgraders run as background jobs.
     *
     * @return void
     */
    public function do_upgrade() {
        // A plugin re-activation during an update must not queue the same upgraders twice.
        if ( $this->has_ongoing_process() ) {
            return;
        }

        delete_option( self::DONE_OPTION );
        delete_option( self::FAILED_OPTION );

        // A crashed run of the one-request updater before DOKAN_SINCE left this flag behind.
        delete_option( 'dokan_is_upgrading_db' );

        // A run that stopped continues with the upgraders it has left, so none is skipped.
        $jobs = $this->get_unfinished_jobs();

        if ( ! $jobs ) {
            $jobs = $this->get_pending_jobs();
        }

        update_option( self::QUEUE_OPTION, $jobs, false );

        $this->queue_next_job( true );
    }

    /**
     * Get a job for every pending upgrader, in the order they run
     *
     * @since DOKAN_SINCE
     *
     * @return array
     */
    protected function get_pending_jobs() {
        $jobs = [];

        foreach ( $this->get_upgrades() as $upgraders ) {
            foreach ( $upgraders as $upgrader ) {
                $required_version = null;

                if ( is_array( $upgrader ) ) {
                    $required_version = $upgrader['require'];
                    $upgrader         = $upgrader['upgrader'];
                }

                $jobs[] = [
                    'upgrader' => $upgrader,
                    'require'  => $required_version,
                ];
            }
        }

        return $jobs;
    }

    /**
     * Get the jobs a stopped run has left, the one it stopped at first
     *
     * @since DOKAN_SINCE
     *
     * @return array
     */
    protected function get_unfinished_jobs() {
        $jobs = (array) get_option( self::QUEUE_OPTION, [] );

        // An upgrader whose plugin was removed after the run stopped cannot run any more.
        return array_values(
            array_filter(
                $jobs,
                function ( $job ) {
                    return $this->is_upgrader( $job['upgrader'] ?? null );
                }
            )
        );
    }

    /**
     * Check that a queued job names a Dokan upgrader class
     *
     * @since DOKAN_SINCE
     *
     * @param mixed $upgrader Upgrader class name
     *
     * @return bool
     */
    protected function is_upgrader( $upgrader ) {
        return is_string( $upgrader ) && is_subclass_of( $upgrader, DokanUpgrader::class );
    }

    /**
     * Queue the job of the next upgrader, or the finish job after the last one
     *
     * @since DOKAN_SINCE
     *
     * @param bool $is_first Whether this is the first job of the update
     *
     * @return void
     */
    protected function queue_next_job( $is_first = false ) {
        $jobs = (array) get_option( self::QUEUE_OPTION, [] );
        $hook = $jobs ? self::UPDATE_HOOK : self::FINISH_HOOK;
        $args = $jobs ? reset( $jobs ) : [];

        // One upgrader at a time, so none runs past a failed one. The first job is unique, so two requests starting the update queue it once.
        as_schedule_single_action( time(), $hook, $args, self::GROUP, $is_first );
    }

    /**
     * Take a finished upgrader off the saved list and queue the next job
     *
     * @since DOKAN_SINCE
     *
     * @param string $upgrader Upgrader class name
     *
     * @return void
     */
    protected function queue_job_after( $upgrader ) {
        $jobs = (array) get_option( self::QUEUE_OPTION, [] );
        $next = reset( $jobs );

        // A job run again by hand from Scheduled Actions is not the next on the list, so it queues nothing.
        if ( ! $next || $upgrader !== $next['upgrader'] ) {
            return;
        }

        array_shift( $jobs );
        update_option( self::QUEUE_OPTION, $jobs, false );

        // A job that outlived Action Scheduler's time limit was reported as failed, but it did finish.
        delete_option( self::FAILED_OPTION );

        $this->queue_next_job();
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
        if ( ! $this->is_upgrader( $upgrader ) ) {
            $name = is_string( $upgrader ) ? $upgrader : gettype( $upgrader );
            /* translators: %s: upgrader class name */
            throw new Exception( esc_html( sprintf( __( '%s is not a Dokan upgrader.', 'dokan-lite' ), $name ) ) );
        }

        call_user_func( [ $upgrader, 'run' ], $required_version );
        call_user_func( [ $upgrader, 'update_db_version' ] );

        $this->queue_job_after( $upgrader );
    }

    /**
     * Finish the update after the last upgrader job
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function finish_update() {
        // The last upgrader queues this job; run by hand while an upgrader still waits, it does nothing.
        if ( as_has_scheduled_action( self::UPDATE_HOOK, null, self::GROUP ) ) {
            return;
        }

        delete_option( self::QUEUE_OPTION );

        // A plugin updated during the run can bring a new upgrader; the versions stay, so the notice asks to update again.
        if ( $this->get_upgrades() ) {
            dokan_log( 'Dokan data update: an upgrader is still pending after the run, so the update stays open and asks to run again.', 'warning' );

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
     * Stop the update when one of its jobs fails or is cancelled
     *
     * A later upgrader would raise the stored version past the failed one,
     * and the failed one would never run again. A finish job that fails
     * would leave the update without its last step and without a notice.
     *
     * @since DOKAN_SINCE
     *
     * @param int                      $action_id Action Scheduler action ID
     * @param Throwable|array|int|null $error     The exception, the fatal error from error_get_last(), the seconds a stuck job was given, or nothing for a cancelled job
     *
     * @return void
     */
    public function stop_after_failure( $action_id, $error = null ) {
        $action = \ActionScheduler::store()->fetch_action( $action_id );

        if ( ! in_array( $action->get_hook(), [ self::UPDATE_HOOK, self::FINISH_HOOK ], true ) ) {
            return;
        }

        // The first failure of a run is the one to show; a job that outlived its time limit can fail again later.
        if ( get_option( self::FAILED_OPTION ) ) {
            return;
        }

        // The finish job has no upgrader: every upgrader ran and only the last step is left.
        $upgrader = $action->get_args()['upgrader'] ?? '';

        // The notice words a job that may still be running, or was cancelled, differently from an error.
        $reason = 'error';

        if ( is_numeric( $error ) ) {
            $reason = 'timeout';
        } elseif ( null === $error ) {
            $reason = 'cancelled';
        }

        $failed = [
            'upgrader' => is_string( $upgrader ) ? $upgrader : '',
            'message'  => $this->get_failure_message( $error ),
            'reason'   => $reason,
        ];

        update_option( self::FAILED_OPTION, $failed, false );

        as_unschedule_all_actions( '', [], self::GROUP );
    }

    /**
     * Get one short line that says why an upgrader job failed
     *
     * @since DOKAN_SINCE
     *
     * @param Throwable|array|int|null $error What Action Scheduler passed to the failure hook
     *
     * @return string
     */
    protected function get_failure_message( $error ) {
        if ( $error instanceof Throwable ) {
            $message = $error->getMessage();
        } elseif ( is_array( $error ) ) {
            $message = $error['message'] ?? '';
        } elseif ( is_numeric( $error ) ) {
            /* translators: %d: number of seconds */
            $message = sprintf( __( 'The job did not finish within %d seconds.', 'dokan-lite' ), $error );
        } else {
            $message = __( 'The job was cancelled.', 'dokan-lite' );
        }

        // The notice shows one short line of plain text; the job's log keeps the whole error.
        $first_line = (string) strtok( $message, "\r\n" );
        $line       = trim( wp_html_excerpt( $first_line, 200, '...' ) );

        // An error can come without a message, and the notice must not end on an empty reason.
        return '' === $line ? __( 'Unknown error', 'dokan-lite' ) : $line;
    }

    /**
     * Get the upgrader a failed update stopped at, its error, why it stopped and how many upgraders wait after it
     *
     * The upgrader is empty when the finish job is the one that failed.
     *
     * @since DOKAN_SINCE
     *
     * @return array|null
     */
    public function get_failed_update() {
        // Queueing an update again clears the failure, so a saved one always belongs to the last run.
        $failed = get_option( self::FAILED_OPTION );

        if ( ! is_array( $failed ) ) {
            $failed = $this->get_deleted_update();
        }

        if ( ! $failed ) {
            return null;
        }

        // The failed upgrader is first on the list the run has left, so it is not counted as waiting.
        $failed['waiting'] = max( 0, count( $this->get_unfinished_jobs() ) - 1 );

        return $failed;
    }

    /**
     * Get the stop of an update whose job was deleted from Scheduled Actions
     *
     * Deleting a job reports no failure. The saved list stays until the
     * finish job runs, so a list without a job is an update that stopped.
     *
     * @since DOKAN_SINCE
     *
     * @return array|null
     */
    protected function get_deleted_update() {
        $jobs = get_option( self::QUEUE_OPTION );

        if ( ! is_array( $jobs ) || $this->has_ongoing_process() ) {
            return null;
        }

        // An empty list means every upgrader ran, so the deleted job is the finish job.
        $next = reset( $jobs );

        return [
            'upgrader' => $next['upgrader'] ?? '',
            'message'  => __( 'The job was deleted.', 'dokan-lite' ),
            'reason'   => 'deleted',
        ];
    }

    /**
     * Check whether an update can be started: an upgrader is pending, or a run stopped before its end
     *
     * @since DOKAN_SINCE
     *
     * @return bool
     */
    public function can_start_update() {
        return $this->is_upgrade_required() || null !== $this->get_failed_update();
    }
}
