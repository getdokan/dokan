<?php

namespace WeDevs\Dokan\Upgrade;

use ActionScheduler;
use ActionScheduler_Store;
use Throwable;
use UnexpectedValueException;
use WeDevs\Dokan\Admin\Status\StatusSchema;

/**
 * The Data Updates section of the Dokan Status page: the data update jobs and their logs.
 *
 * @since DOKAN_SINCE
 */
class StatusSection {

    /**
     * How many data update jobs the Status page lists per page
     *
     * @since DOKAN_SINCE
     */
    const PER_PAGE = 10;

    /**
     * Get the Scheduled Actions page that lists the data update jobs
     *
     * @since DOKAN_SINCE
     *
     * @return string
     */
    public static function get_progress_url() {
        return admin_url( 'admin.php?page=wc-status&tab=action-scheduler&s=dokan_run_update' );
    }

    /**
     * Show the data update jobs and their logs on the Dokan Status page
     *
     * @since DOKAN_SINCE
     *
     * @param array $elements Status page elements
     * @param array $args     Status request arguments, with this table's page
     *
     * @return array
     */
    public static function add_section( array $elements, array $args = [] ): array {
        $total = (int) ActionScheduler::store()->query_actions( [ 'group' => Manager::GROUP ], 'count' );

        // No data update has run, so there is nothing to show.
        if ( ! $total ) {
            return $elements;
        }

        $page       = min( StatusSchema::get_table_page( $args, 'data_update_jobs' ), (int) ceil( $total / self::PER_PAGE ) );
        $action_ids = as_get_scheduled_actions(
            [
                'group'    => Manager::GROUP,
                'per_page' => self::PER_PAGE,
                'offset'   => ( $page - 1 ) * self::PER_PAGE,
                // Newest first by id: a job and the next one it queues often share the same second.
                'orderby'  => 'action_id',
                'order'    => 'DESC',
            ],
            'ids'
        );

        $elements[] = [
            'id'          => 'data_updates',
            'type'        => 'section',
            'title'       => __( 'Data Updates', 'dokan-lite' ),
            'description' => __( 'Dokan data updates run in the background. This is the log of their jobs.', 'dokan-lite' ),
        ];
        $elements[] = [
            'id'         => 'data_update_jobs',
            'type'       => 'table',
            'section_id' => 'data_updates',
            'headers'    => [
                __( 'Update', 'dokan-lite' ),
                __( 'Status', 'dokan-lite' ),
                __( 'Date', 'dokan-lite' ),
                __( 'Log', 'dokan-lite' ),
            ],
            'rows'       => self::get_rows( $action_ids ),
            'total'      => $total,
            'page'       => $page,
            'per_page'   => self::PER_PAGE,
        ];
        $elements[] = [
            'id'         => 'data_update_scheduled_actions',
            'type'       => 'link',
            'section_id' => 'data_updates',
            'title'      => __( 'View in Scheduled Actions', 'dokan-lite' ),
            'url'        => self::get_progress_url(),
        ];

        return $elements;
    }

    /**
     * Get the table rows of the given jobs
     *
     * @since DOKAN_SINCE
     *
     * @param int[] $action_ids Scheduled action ids
     *
     * @return array
     */
    protected static function get_rows( array $action_ids ) {
        $rows = [];

        foreach ( $action_ids as $action_id ) {
            try {
                $rows[] = self::get_row( $action_id );
            } catch ( Throwable $e ) {
                // The job was deleted after it was listed, or its arguments are not an upgrader's.
                continue;
            }
        }

        return $rows;
    }

    /**
     * Get the log lines of a job, each with the time it was written
     *
     * @since DOKAN_SINCE
     *
     * @param int $action_id Scheduled action id
     *
     * @return string[]
     */
    protected static function get_log( $action_id ) {
        return array_map(
            function ( $entry ) {
                return dokan_format_time( $entry->get_date()->getTimestamp(), 'H:i:s' ) . ' ' . $entry->get_message();
            },
            ActionScheduler::logger()->get_logs( $action_id )
        );
    }

    /**
     * Get a readable name for an upgrader class, e.g. Dokan Pro 5.1.3
     *
     * @since DOKAN_SINCE
     *
     * @param string $upgrader Upgrader class name
     *
     * @return string
     */
    public static function get_upgrader_label( $upgrader ) {
        $class     = ltrim( $upgrader, '\\' );
        $namespace = explode( '\\', $class );
        $plugins   = [
            'Dokan'    => 'Dokan Lite',
            'DokanPro' => 'Dokan Pro',
        ];

        // An upgrader of another plugin is listed by its class name, so it is not taken for Dokan's own.
        if ( 'WeDevs' !== $namespace[0] || ! isset( $namespace[1], $plugins[ $namespace[1] ] ) ) {
            return $class;
        }

        $version = str_replace( [ 'V_', '_' ], [ '', '.' ], end( $namespace ) );

        return $plugins[ $namespace[1] ] . ' ' . $version;
    }

    /**
     * Get the table row of a job: update, status, date and log lines
     *
     * @since DOKAN_SINCE
     *
     * @param int $action_id Scheduled action id
     *
     * @return array
     */
    protected static function get_row( $action_id ) {
        $store  = ActionScheduler::store();
        $action = $store->fetch_action( $action_id );
        $args   = $action->get_args();
        $finish = Manager::FINISH_HOOK === $action->get_hook();

        // get_rows() leaves out a job whose arguments are not an upgrader's.
        if ( ! $finish && ! is_string( $args['upgrader'] ?? null ) ) {
            throw new UnexpectedValueException( 'Not a data update job.' );
        }

        $date   = $action->get_schedule()->get_date();
        $status = $store->get_status( $action_id );
        $labels = $store->get_status_labels();
        $tones  = [
            ActionScheduler_Store::STATUS_COMPLETE => 'success',
            ActionScheduler_Store::STATUS_FAILED   => 'destructive',
            ActionScheduler_Store::STATUS_RUNNING  => 'secondary',
            ActionScheduler_Store::STATUS_PENDING  => 'warning',
        ];

        $log = self::get_log( $action_id );

        // A failed job's last log line is the failure.
        if ( ActionScheduler_Store::STATUS_FAILED === $status && $log ) {
            $log[] = [
                'text' => array_pop( $log ),
                'tone' => 'destructive',
            ];
        }

        return [
            $finish ? __( 'Finish update', 'dokan-lite' ) : self::get_upgrader_label( $args['upgrader'] ),
            [
                'badge' => $labels[ $status ] ?? $status,
                'tone'  => $tones[ $status ] ?? '',
            ],
            $date ? dokan_format_datetime( $date->getTimestamp() ) : '',
            $log,
        ];
    }
}
