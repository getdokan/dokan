<?php

namespace WeDevs\Dokan\Upgrade;

use ActionScheduler;
use WeDevs\Dokan\Abstracts\StatusElement;
use WeDevs\Dokan\Admin\Status\Status;
use WeDevs\Dokan\Admin\Status\StatusElementFactory;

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
     * @param Status $status
     *
     * @return void
     */
    public static function add_section( Status $status ) {
        $action_ids = self::get_action_ids();

        if ( empty( $action_ids ) ) {
            return;
        }

        $table = StatusElementFactory::table( 'data_update_jobs' )
            ->set_headers(
                [
                    __( 'Update', 'dokan-lite' ),
                    __( 'Status', 'dokan-lite' ),
                    __( 'Date', 'dokan-lite' ),
                    __( 'Log', 'dokan-lite' ),
                ]
            );

        foreach ( $action_ids as $action_id ) {
            $table->add( self::get_row( $action_id ) );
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
     * Build the table row of a job
     *
     * @since DOKAN_SINCE
     *
     * @param int $action_id Scheduled action id
     *
     * @return StatusElement
     */
    protected static function get_row( $action_id ) {
        $store  = ActionScheduler::store();
        $action = $store->fetch_action( $action_id );
        $args   = $action->get_args();
        $date   = $action->get_schedule()->get_date();
        $status = $store->get_status( $action_id );
        $labels = $store->get_status_labels();

        return StatusElementFactory::table_row( 'job_' . $action_id )
            ->add( self::get_column( 'update', [ isset( $args['upgrader'] ) ? self::get_upgrader_label( $args['upgrader'] ) : __( 'Finish update', 'dokan-lite' ) ] ) )
            ->add( self::get_column( 'status', [ $labels[ $status ] ?? $status ] ) )
            ->add( self::get_column( 'date', [ $date ? dokan_format_datetime( $date->getTimestamp() ) : '' ] ) )
            ->add( self::get_column( 'log', self::get_log( $action_id ) ) );
    }

    /**
     * Build a table column that shows one paragraph per line
     *
     * @since DOKAN_SINCE
     *
     * @param string   $id    Column id
     * @param string[] $lines Plain text lines
     *
     * @return StatusElement
     */
    protected static function get_column( $id, array $lines ) {
        $column = StatusElementFactory::table_column( $id );

        foreach ( $lines as $index => $line ) {
            // The Status page prints a paragraph title as HTML.
            $column->add( StatusElementFactory::paragraph( $id . '_' . $index )->set_title( esc_html( $line ) ) );
        }

        return $column;
    }
}
