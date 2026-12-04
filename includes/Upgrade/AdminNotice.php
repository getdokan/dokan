<?php

namespace WeDevs\Dokan\Upgrade;

use Exception;
use WeDevs\Dokan\Exceptions\DokanException;
use WeDevs\Dokan\Traits\AjaxResponseError;

class AdminNotice {

    use AjaxResponseError;

    /**
     * Show admin notice to upgrade Dokan
     *
     * @since 3.0.0
     *
     * @param array $notices
     *
     * @return array
     */
    public static function show_notice( $notices ) {
        if ( ! current_user_can( 'update_plugins' ) ) {
            return $notices;
        }

        $upgrades = dokan()->upgrades;
        $log_url  = admin_url( 'admin.php?page=dokan-dashboard#/status' );
        $nonce    = wp_create_nonce( 'dokan_admin' );

        if ( $upgrades->has_queued_upgrade() ) {
            $notices[] = [
                'type'        => 'info',
                'title'       => __( 'Dokan Data Update in Progress', 'dokan-lite' ),
                'description' => __( 'Dokan is updating your data in the background. This may take a little while.', 'dokan-lite' ),
                'priority'    => 1,
                'scope'       => 'global',
                'actions'     => [
                    [
                        'type'   => 'primary',
                        'text'   => __( 'View Progress', 'dokan-lite' ),
                        'action' => admin_url( 'admin.php?page=wc-status&tab=action-scheduler&s=' . Manager::QUEUE_HOOK ),
                    ],
                ],
            ];

            return $notices;
        }

        if ( ! $upgrades->is_upgrade_required() ) {
            /**
             * Fires when upgrade is not required
             *
             * @since 3.0.0
             */
            do_action( 'dokan_upgrade_is_not_required' );

            if ( $upgrades->is_upgrade_done() ) {
                $notices[] = [
                    'type'        => 'info',
                    'title'       => __( 'Dokan Data Update Complete', 'dokan-lite' ),
                    'description' => __( 'All pending Dokan data updates have run. The log lists every update job and its result.', 'dokan-lite' ),
                    'priority'    => 1,
                    'scope'       => 'global',
                    'actions'     => [
                        [
                            'type'   => 'primary',
                            'text'   => __( 'View Log', 'dokan-lite' ),
                            'action' => $log_url,
                        ],
                        [
                            'type'      => 'secondary',
                            'text'      => __( 'Dismiss', 'dokan-lite' ),
                            'ajax_data' => [
                                'action'   => 'dokan_dismiss_db_upgrade_notice',
                                '_wpnonce' => $nonce,
                            ],
                        ],
                    ],
                ];
            }

            return $notices;
        }

        $run_action = [
            'type'            => 'primary',
            'text'            => __( 'Update', 'dokan-lite' ),
            'reload'          => true,
            'confirm_message' => __( 'It is strongly recommended that you backup your database before proceeding. Are you sure you wish to run the updater now?', 'dokan-lite' ),
            'ajax_data'       => [
                'action'   => 'dokan_do_upgrade',
                '_wpnonce' => $nonce,
            ],
        ];

        $stopped = $upgrades->get_stopped_upgrade();

        if ( $stopped ) {
            $notices[] = [
                'type'        => 'alert',
                'title'       => __( 'Dokan Data Update Failed', 'dokan-lite' ),
                'description' => sprintf(
                    /* translators: 1: upgrader class name, 2: error message, 3: how many updates have not run yet */
                    _n(
                        'The update stopped at %1$s (%2$s). %3$d more update is waiting. Fix the cause, then run the update again.',
                        'The update stopped at %1$s (%2$s). %3$d more updates are waiting. Fix the cause, then run the update again.',
                        $stopped['waiting'],
                        'dokan-lite'
                    ),
                    $stopped['upgrader'],
                    $stopped['message'],
                    $stopped['waiting']
                ),
                'priority'    => 1,
                'scope'       => 'global',
                'actions'     => [
                    array_merge( $run_action, [ 'text' => __( 'Run Again', 'dokan-lite' ) ] ),
                    [
                        'type'   => 'secondary',
                        'text'   => __( 'View Log', 'dokan-lite' ),
                        'action' => $log_url,
                    ],
                ],
            ];

            return $notices;
        }

        $notices[] = [
            'type'        => 'info',
            'title'       => __( 'Dokan Data Update Required', 'dokan-lite' ),
            'description' => __( 'Updating your Dokan data is required to continue functional operations. Kindly backup your database before running upgrade for safety.', 'dokan-lite' ),
            'priority'    => 1,
            'scope'       => 'global',
            'actions'     => [ $run_action ],
        ];

        return $notices;
    }

    /**
     * Ajax handler method to initiate Dokan upgrade process
     *
     * @since 3.0.0
     *
     * @return void
     */
    public static function do_upgrade() {
        check_ajax_referer( 'dokan_admin' );

        try {
            if ( ! current_user_can( 'update_plugins' ) ) {
                throw new DokanException( 'dokan_ajax_upgrade_error', __( 'You are not authorize to perform this operation.', 'dokan-lite' ), 403 );
            }

            if ( dokan()->upgrades->has_queued_upgrade() ) {
                throw new DokanException( 'dokan_ajax_upgrade_error', __( 'There is an upgrading process going on.', 'dokan-lite' ), 400 );
            }

            if ( ! dokan()->upgrades->is_upgrade_required() ) {
                throw new DokanException( 'dokan_ajax_upgrade_error', __( 'Update is not required.', 'dokan-lite' ), 400 );
            }

            dokan()->upgrades->queue_upgrades();

            wp_send_json_success( [ 'success' => true ], 201 );
        } catch ( Exception $e ) {
            self::send_response_error( $e );
        }
    }

    /**
     * Ajax handler to dismiss the "update complete" notice.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public static function dismiss_done_notice() {
        check_ajax_referer( 'dokan_admin' );

        if ( ! current_user_can( 'update_plugins' ) ) {
            wp_send_json_error( __( 'You are not authorize to perform this operation.', 'dokan-lite' ), 403 );
        }

        dokan()->upgrades->dismiss_upgrade_done();

        wp_send_json_success();
    }
}
