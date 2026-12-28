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
        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            return $notices;
        }

        $log_url = admin_url( 'admin.php?page=dokan-dashboard#/status' );

        if ( dokan()->upgrades->has_ongoing_process() ) {
            $notices[] = [
                'type'             => 'info',
                'title'            => __( 'Dokan Data Update In Progress', 'dokan-lite' ),
                'description'      => __( 'Dokan is updating your data in the background. The update may take a little while, so please be patient.', 'dokan-lite' ),
                'priority'         => 1,
                'scope'            => 'global',
                'toast'            => __( 'Dokan data update started.', 'dokan-lite' ),
                'refresh_interval' => 10,
                'actions'          => [
                    [
                        'type'   => 'primary',
                        'text'   => __( 'In Progress', 'dokan-lite' ),
                        'action' => StatusSection::get_progress_url(),
                    ],
                ],
            ];

            return $notices;
        }

        $update_action = [
            'type'            => 'primary',
            'text'            => __( 'Update', 'dokan-lite' ),
            'loading_text'    => __( 'Updating...', 'dokan-lite' ),
            'competed_text'   => __( 'Updated', 'dokan-lite' ),
            'refresh'         => true,
            'confirm_message' => __( 'It is strongly recommended that you backup your database before proceeding. Are you sure you wish to run the updater now?', 'dokan-lite' ),
            'ajax_data'       => [
                'action'   => 'dokan_do_upgrade',
                '_wpnonce' => wp_create_nonce( 'dokan_admin' ),
            ],
        ];

        // A stopped run shows first: the stored versions can already say that nothing is pending.
        $failed = dokan()->upgrades->get_failed_update();

        if ( $failed ) {
            // A warning, not an alert: the store keeps working, and Run Again picks up from here.
            $notices[] = [
                'type'        => 'warning',
                'title'       => __( 'Dokan Data Update Needs Attention', 'dokan-lite' ),
                // The notice description is printed as HTML, and an error message can hold any text.
                'description' => esc_html( self::get_stopped_description( $failed ) ),
                'priority'    => 1,
                'scope'       => 'global',
                'actions'     => [
                    array_merge( $update_action, [ 'text' => __( 'Run Again', 'dokan-lite' ) ] ),
                    [
                        'type'   => 'secondary',
                        'text'   => __( 'View Log', 'dokan-lite' ),
                        'action' => $log_url,
                    ],
                ],
            ];

            return $notices;
        }

        if ( ! dokan()->upgrades->is_upgrade_required() ) {
            /**
             * Fires when upgrade is not required
             *
             * @since 3.0.0
             */
            do_action( 'dokan_upgrade_is_not_required' );

            if ( get_option( Manager::DONE_OPTION ) ) {
                $notices[] = [
                    'type'              => 'success',
                    'title'             => __( 'Dokan Data Update Complete', 'dokan-lite' ),
                    'description'       => __( 'Dokan data update complete. Thank you for updating to the latest version!', 'dokan-lite' ),
                    'priority'          => 1,
                    'scope'             => 'global',
                    'show_close_button' => true,
                    'toast'             => __( 'Dokan data update completed.', 'dokan-lite' ),
                    'ajax_data'         => [
                        'action' => 'dokan_dismiss_data_update_notice',
                        'nonce'  => wp_create_nonce( 'dokan_admin' ),
                    ],
                    'actions'           => [
                        [
                            'type'   => 'primary',
                            'text'   => __( 'View Log', 'dokan-lite' ),
                            'action' => $log_url,
                        ],
                    ],
                ];
            }

            return $notices;
        }

        $notices[] = [
            'type'              => 'info',
            'title'             => __( 'Dokan Data Update Required', 'dokan-lite' ),
            'description'       => __( 'Updating your Dokan data is required to continue functional operations. Kindly backup your database before running upgrade for safety.', 'dokan-lite' ),
            'priority'          => 1,
            'scope'             => 'global',
            'actions'           => [ $update_action ],
        ];

        return $notices;
    }

    /**
     * Say where a stopped update stopped, why, and how to carry on
     *
     * Calm and exact, so an administrator can act on it without fearing for the store.
     *
     * @since DOKAN_SINCE
     *
     * @param array $failed The stopped update, from Manager::get_failed_update()
     *
     * @return string
     */
    protected static function get_stopped_description( array $failed ) {
        $message = rtrim( $failed['message'], '.' );

        // The finish job names no upgrader: every update ran and only the last step is left.
        if ( '' === $failed['upgrader'] ) {
            return sprintf(
                /* translators: %s: error message */
                __( 'Every update ran, but the last step did not finish: %s. Click Run Again to finish the update.', 'dokan-lite' ),
                $message
            );
        }

        $upgrader = StatusSection::get_upgrader_label( $failed['upgrader'] );
        $reason   = $failed['reason'] ?? 'error';

        if ( 'timeout' === $reason ) {
            // A job past Action Scheduler's time limit may still be running, and Run Again would run the same update twice.
            $stopped = sprintf(
                /* translators: %s: update name, e.g. Dokan Lite 5.0.0 */
                __( 'The update at %s is taking longer than expected and may still be running.', 'dokan-lite' ),
                $upgrader
            );
            $next = sprintf(
                /* translators: %s: update name, e.g. Dokan Lite 5.0.0 */
                __( 'If it finishes, the update carries on by itself. If this notice is still here after a few minutes, click Run Again to continue from %s.', 'dokan-lite' ),
                $upgrader
            );
        } elseif ( in_array( $reason, [ 'cancelled', 'deleted' ], true ) ) {
            // A cancelled or deleted job has no error to fix.
            $stopped = sprintf(
                'deleted' === $reason
                    /* translators: %s: update name, e.g. Dokan Lite 5.0.0 */
                    ? __( 'The update stopped at %s because its job was deleted.', 'dokan-lite' )
                    /* translators: %s: update name, e.g. Dokan Lite 5.0.0 */
                    : __( 'The update stopped at %s because its job was cancelled.', 'dokan-lite' ),
                $upgrader
            );
            $next = sprintf(
                /* translators: %s: update name, e.g. Dokan Lite 5.0.0 */
                __( 'Click Run Again to continue from %s.', 'dokan-lite' ),
                $upgrader
            );
        } else {
            $stopped = sprintf(
                /* translators: 1: update name, e.g. Dokan Lite 5.0.0, 2: error message */
                __( 'The update stopped at %1$s with this error: %2$s.', 'dokan-lite' ),
                $upgrader,
                $message
            );
            $next = sprintf(
                /* translators: %s: update name, e.g. Dokan Lite 5.0.0 */
                __( 'Fix the error, then click Run Again to continue from %s.', 'dokan-lite' ),
                $upgrader
            );
        }

        $waiting = '';

        if ( $failed['waiting'] ) {
            $waiting = ' ' . sprintf(
                /* translators: %d: how many updates have not run yet */
                _n(
                    'The %d update after it has not run yet, so it changed nothing.',
                    'The %d updates after it have not run yet, so they changed nothing.',
                    $failed['waiting'],
                    'dokan-lite'
                ),
                $failed['waiting']
            );
        }

        return $stopped . $waiting . ' ' . $next;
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
            if ( ! current_user_can( 'manage_woocommerce' ) ) {
                throw new DokanException( 'dokan_ajax_upgrade_error', __( 'You are not authorize to perform this operation.', 'dokan-lite' ), 403 );
            }

            if ( dokan()->upgrades->has_ongoing_process() ) {
                throw new DokanException( 'dokan_ajax_upgrade_error', __( 'There is an upgrading process going on.', 'dokan-lite' ), 400 );
            }

            if ( ! dokan()->upgrades->can_start_update() ) {
                throw new DokanException( 'dokan_ajax_upgrade_error', __( 'Update is not required.', 'dokan-lite' ), 400 );
            }

            dokan()->upgrades->do_upgrade();

            wp_send_json_success( [ 'success' => true ], 201 );
        } catch ( Exception $e ) {
            self::send_response_error( $e );
        }
    }

    /**
     * Ajax handler method to dismiss the update complete notice
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public static function dismiss_done_notice() {
        check_ajax_referer( 'dokan_admin', 'nonce' );

        if ( ! current_user_can( 'manage_woocommerce' ) ) {
            wp_send_json_error( __( 'You are not authorize to perform this operation.', 'dokan-lite' ), 403 );
        }

        delete_option( Manager::DONE_OPTION );

        wp_send_json_success();
    }
}
