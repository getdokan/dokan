<?php

namespace WeDevs\Dokan\Upgrade;

class Manager {

    /**
     * Action Scheduler group and hook of the background data update.
     */
    const QUEUE_GROUP = 'dokan-db-updates';
    const QUEUE_HOOK  = 'dokan_db_upgrade_run';

    private $is_upgrading_db_key = 'dokan_is_upgrading_db';

    private $queue_key = 'dokan_db_upgrade_queue';

    private $done_key = 'dokan_db_upgrade_done';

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
        return (bool) get_option( $this->is_upgrading_db_key, false );
    }

    /**
     * Whether a background data update job is waiting or running.
     *
     * @since DOKAN_SINCE
     *
     * @return bool
     */
    public function has_queued_upgrade(): bool {
        return (bool) as_has_scheduled_action( self::QUEUE_HOOK, null, self::QUEUE_GROUP );
    }

    /**
     * Queue the pending upgraders as background jobs, one at a time.
     *
     * Each job queues the next only after its upgrader succeeds. A failed upgrader stops the run before a
     * later one can move the version past it, and running again starts from the failed one.
     *
     * @since DOKAN_SINCE
     *
     * @return bool False when a run is already queued.
     */
    public function queue_upgrades(): bool {
        if ( $this->has_queued_upgrade() ) {
            return false;
        }

        $upgrades = apply_filters( 'dokan_upgrade_upgrades', [] );
        uksort( $upgrades, 'version_compare' );

        $queue = [];
        foreach ( $upgrades as $upgraders ) {
            foreach ( $upgraders as $upgrader ) {
                $queue[] = is_array( $upgrader ) ? $upgrader : [
					'upgrader' => $upgrader,
					'require' => null,
				];
            }
        }

        // A one-request run that died leaves its list behind, and that list blocks the update notice.
        delete_option( $this->is_upgrading_db_key );
        delete_option( $this->done_key );
        update_option( $this->queue_key, $queue, false );

        $this->queue_next_upgrade();

        return true;
    }

    /**
     * Run one queued upgrader, then queue the next one.
     *
     * An exception is left to Action Scheduler, which marks the job failed and keeps its message.
     *
     * @since DOKAN_SINCE
     *
     * @param string $upgrader Upgrader class name.
     *
     * @return void
     */
    public function run_queued_upgrade( $upgrader ) {
        $queue = get_option( $this->queue_key, [] );

        if ( empty( $queue ) || $queue[0]['upgrader'] !== $upgrader ) {
            return;
        }

        call_user_func( [ $upgrader, 'run' ], $queue[0]['require'] );
        call_user_func( [ $upgrader, 'update_db_version' ] );

        array_shift( $queue );
        update_option( $this->queue_key, $queue, false );

        $this->queue_next_upgrade();
    }

    /**
     * The upgrader a failed run stopped at, with its error, or null.
     *
     * @since DOKAN_SINCE
     *
     * @return array|null
     */
    public function get_stopped_upgrade() {
        $queue = get_option( $this->queue_key, [] );

        if ( empty( $queue ) || $this->has_queued_upgrade() ) {
            return null;
        }

        $failed = as_get_scheduled_actions(
            [
                'hook'     => self::QUEUE_HOOK,
                'group'    => self::QUEUE_GROUP,
                'args'     => [ 'upgrader' => $queue[0]['upgrader'] ],
                'status'   => \ActionScheduler_Store::STATUS_FAILED,
                'orderby'  => 'date',
                'order'    => 'DESC',
                'per_page' => 1,
            ],
            'ids'
        );

        // Action Scheduler prefixes the error with "action failed via <runner>: "; the admin only needs the error.
        $message = $failed ? $this->get_last_log( reset( $failed ) )['message'] : '';

        return [
            'upgrader' => $queue[0]['upgrader'],
            'message'  => preg_replace( '/^action failed via [^:]+: /', '', $message ),
            'waiting'  => count( $queue ) - 1,
        ];
    }

    /**
     * Whether the last run finished and its notice is not dismissed yet.
     *
     * @since DOKAN_SINCE
     *
     * @return bool
     */
    public function is_upgrade_done(): bool {
        return (bool) get_option( $this->done_key, false );
    }

    /**
     * Dismiss the "update complete" notice.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public function dismiss_upgrade_done() {
        delete_option( $this->done_key );
    }

    /**
     * One page of the background update jobs, newest first.
     *
     * @since DOKAN_SINCE
     *
     * @param int $page     Page number.
     * @param int $per_page Jobs per page.
     *
     * @return array
     */
    public function get_upgrade_log( int $page = 1, int $per_page = 10 ): array {
        $store = \ActionScheduler::store();
        $query = [
            'hook'    => self::QUEUE_HOOK,
            'group'   => self::QUEUE_GROUP,
            'status'  => '',
            'orderby' => 'action_id',
            'order'   => 'DESC',
        ];

        $total = (int) $store->query_actions( $query, 'count' );
        $ids   = $store->query_actions(
            $query + [
				'per_page' => $per_page,
				'offset' => ( $page - 1 ) * $per_page,
			]
        );
        $items = [];

        foreach ( $ids as $id ) {
            $args    = $store->fetch_action( $id )->get_args();
            $items[] = array_merge(
                [
                    'id'       => (int) $id,
                    'upgrader' => $args['upgrader'] ?? '',
                    'status'   => $store->get_status( $id ),
                ],
                $this->get_last_log( $id )
            );
        }

        return [
            'items' => $items,
            'total' => $total,
            'pages' => (int) ceil( $total / $per_page ),
        ];
    }

    /**
     * Queue the next upgrader, or finish the run when none is left.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    private function queue_next_upgrade() {
        $queue = get_option( $this->queue_key, [] );

        if ( ! empty( $queue ) ) {
            as_schedule_single_action( time(), self::QUEUE_HOOK, [ 'upgrader' => $queue[0]['upgrader'] ], self::QUEUE_GROUP );
            return;
        }

        delete_option( $this->queue_key );
        update_option( $this->done_key, time(), false );

        /** This action is documented in includes/Upgrade/Manager.php */
        do_action( 'dokan_upgrade_finished' );
    }

    /**
     * The newest log entry of a background job.
     *
     * @since DOKAN_SINCE
     *
     * @param int $action_id Action Scheduler action ID.
     *
     * @return array
     */
    private function get_last_log( $action_id ): array {
        $logs = \ActionScheduler_Logger::instance()->get_logs( $action_id );
        $last = end( $logs );

        return [
            'date'    => $last ? wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), $last->get_date()->getTimestamp() ) : '',
            'message' => $last ? $last->get_message() : '',
        ];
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
     * Run upgrades
     *
     * This will execute every method found in a
     * upgrader class, execute `run` method defined
     * in `DokanUpgrader` abstract class and then finally,
     * `update_db_version` will update the db version
     * reference in database.
     *
     * @since 3.0.0
     *
     * @return void
     */
    public function do_upgrade() {
        $upgrades = $this->get_upgrades();

        foreach ( $upgrades as $version => $upgraders ) {
            foreach ( $upgraders as $upgrader ) {
                $required_version = null;

                if ( is_array( $upgrader ) ) {
                    $required_version = $upgrader['require'];
                    $upgrader         = $upgrader['upgrader'];
                }

                call_user_func( [ $upgrader, 'run' ], $required_version );
                call_user_func( [ $upgrader, 'update_db_version' ] );
            }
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
    }
}
