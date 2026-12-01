<?php

namespace WeDevs\Dokan\Upgrade;

use ActionScheduler;
use WeDevs\Dokan\Admin\Status\Status;
use WeDevs\Dokan\Admin\Status\StatusElementFactory;
use WeDevs\Dokan\Admin\Status\TableRow;

class StatusSection {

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
     * Get a readable name for an upgrader class, e.g. Dokan Pro 5.1.3
     *
     * @since DOKAN_SINCE
     *
     * @param string $upgrader Upgrader class name
     *
     * @return string
     */
    public static function get_upgrader_label( $upgrader ) {
        $upgrader = ltrim( $upgrader, '\\' );
        $class    = substr( strrchr( '\\' . $upgrader, '\\' ), 1 );

        if ( 0 !== strpos( $class, 'V_' ) ) {
            return $class;
        }

        $version = str_replace( [ 'V_', '_' ], [ '', '.' ], $class );

        if ( 0 === strpos( $upgrader, 'WeDevs\\DokanPro\\' ) ) {
            return 'Dokan Pro ' . $version;
        }

        if ( 0 === strpos( $upgrader, 'WeDevs\\Dokan\\' ) ) {
            return 'Dokan Lite ' . $version;
        }

        return $version;
    }

    /**
     * Show the data update jobs and their logs on the Dokan Status page
     *
     * @since DOKAN_SINCE
     *
     * @param Status $status
     *
     * @return void
     */
    public static function add_section( Status $status ) {
        $action_ids = as_get_scheduled_actions(
            [
                'group'    => Manager::GROUP,
                'per_page' => 30,
                'orderby'  => 'date',
                'order'    => 'DESC',
            ],
            'ids'
        );

        if ( empty( $action_ids ) ) {
            return;
        }

        // Oldest first, so the table reads in the order the updates ran.
        sort( $action_ids, SORT_NUMERIC );

        $date_format = get_option( 'date_format' ) . ' ' . get_option( 'time_format' );
        $table       = StatusElementFactory::table( 'data_update_jobs' )
            ->set_headers(
                [
                    __( 'Update', 'dokan-lite' ),
                    __( 'Status', 'dokan-lite' ),
                    __( 'Date', 'dokan-lite' ),
                    __( 'Log', 'dokan-lite' ),
                ]
            );

        foreach ( $action_ids as $action_id ) {
            $action     = ActionScheduler::store()->fetch_action( $action_id );
            $job_status = ActionScheduler::store()->get_status( $action_id );
            $args       = $action->get_args();
            $date       = $action->get_schedule()->get_date();
            $log        = [];

            foreach ( ActionScheduler::logger()->get_logs( $action_id ) as $entry ) {
                $log[] = esc_html( wp_date( 'H:i:s', $entry->get_date()->getTimestamp() ) . ' ' . $entry->get_message() );
            }

            // The last entry of a failed job holds its error.
            if ( 'failed' === $job_status && $log ) {
                $log[] = '<strong style="color:#cf222e">' . array_pop( $log ) . '</strong>';
            }

            $table->add(
                self::get_row(
                    'job_' . $action_id,
                    isset( $args['upgrader'] ) ? self::get_upgrader_label( $args['upgrader'] ) : __( 'Finish update', 'dokan-lite' ),
                    $job_status,
                    $date ? wp_date( $date_format, $date->getTimestamp() ) : '',
                    implode( '<br>', $log )
                )
            );
        }

        $status->add(
            StatusElementFactory::section( 'data_updates' )
                ->set_title( __( 'Data Updates', 'dokan-lite' ) )
                ->set_description( __( 'Dokan data updates run in the background. This is the log of their jobs.', 'dokan-lite' ) )
                ->add( $table )
                ->add(
                    StatusElementFactory::link( 'data_update_scheduled_actions' )
                        ->set_title( __( 'View in Scheduled Actions', 'dokan-lite' ) )
                        ->set_url( self::get_progress_url() )
                )
        );
    }

    /**
     * Build one row of the data update table
     *
     * @since DOKAN_SINCE
     *
     * @param string $id         Row id
     * @param string $label      Update name
     * @param string $job_status Job status
     * @param string $date       Formatted date
     * @param string $log        Log lines as escaped HTML
     *
     * @return TableRow
     */
    protected static function get_row( $id, $label, $job_status, $date, $log ) {
        $statuses = [
            'complete'    => [ __( 'Complete', 'dokan-lite' ), '#1a7f37' ],
            'failed'      => [ __( 'Failed', 'dokan-lite' ), '#cf222e' ],
            'in-progress' => [ __( 'Running', 'dokan-lite' ), '#0969da' ],
            'pending'     => [ __( 'Pending', 'dokan-lite' ), '#9a6700' ],
            'canceled'    => [ __( 'Canceled', 'dokan-lite' ), '#57606a' ],
        ];

        list( $status_label, $color ) = $statuses[ $job_status ] ?? [ $job_status, '#57606a' ];

        // Table cells are printed as HTML, so every dynamic part is escaped here.
        $cells = [
            'update' => '<strong>' . esc_html( $label ) . '</strong>',
            'status' => sprintf( '<strong style="color:%1$s">%2$s</strong>', esc_attr( $color ), esc_html( $status_label ) ),
            'date'   => esc_html( $date ),
            'log'    => '<div style="white-space:normal;min-width:280px">' . $log . '</div>',
        ];

        $row = StatusElementFactory::table_row( $id );

        foreach ( $cells as $key => $html ) {
            $row->add( StatusElementFactory::table_column( $id . '_' . $key )->set_title( $html ) );
        }

        return $row;
    }
}
