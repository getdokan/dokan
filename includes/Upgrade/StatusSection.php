<?php

namespace WeDevs\Dokan\Upgrade;

use ActionScheduler;

class StatusSection {

    /**
     * How many of the latest data update jobs the Status page lists
     *
     * @since DOKAN_SINCE
     */
    const JOBS_LIMIT = 100;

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
     *
     * @return array
     */
    public static function add_section( array $elements ): array {
        $action_ids = self::get_action_ids();

        if ( empty( $action_ids ) ) {
            return $elements;
        }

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
            'rows'       => array_map( [ self::class, 'get_row' ], $action_ids ),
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
     * Get the latest data update jobs, in the order they run
     *
     * @since DOKAN_SINCE
     *
     * @return int[]
     */
    protected static function get_action_ids() {
        $action_ids = as_get_scheduled_actions(
            [
                'group'    => Manager::GROUP,
                'per_page' => self::JOBS_LIMIT,
                'orderby'  => 'date',
                'order'    => 'DESC',
            ],
            'ids'
        );

        return array_reverse( $action_ids );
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
    protected static function get_upgrader_label( $upgrader ) {
        $namespace = explode( '\\', ltrim( $upgrader, '\\' ) );
        $plugin    = in_array( 'DokanPro', $namespace, true ) ? 'Dokan Pro' : 'Dokan Lite';
        $version   = str_replace( [ 'V_', '_' ], [ '', '.' ], end( $namespace ) );

        return $plugin . ' ' . $version;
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
        $date   = $action->get_schedule()->get_date();
        $status = $store->get_status( $action_id );
        $labels = $store->get_status_labels();

        return [
            isset( $args['upgrader'] ) ? self::get_upgrader_label( $args['upgrader'] ) : __( 'Finish update', 'dokan-lite' ),
            $labels[ $status ] ?? $status,
            $date ? dokan_format_datetime( $date->getTimestamp() ) : '',
            self::get_log( $action_id ),
        ];
    }
}
