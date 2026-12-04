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
                            'action' => admin_url( 'admin.php?page=dokan-dashboard#/status' ),
                        ],
                    ],
                ];
            }

            return $notices;
        }

        $failed = dokan()->upgrades->get_failed_update();

        if ( $failed ) {
            $notices[] = [
                'type'        => 'alert',
                'title'       => __( 'Dokan Data Update Failed', 'dokan-lite' ),
                'description' => sprintf(
                    /* translators: 1: upgrader class name, 2: error message, 3: how many updates have not run yet */
                    _n(
                        'The update stopped at %1$s (%2$s). %3$d more update is waiting. Fix the cause, then run the update again.',
                        'The update stopped at %1$s (%2$s). %3$d more updates are waiting. Fix the cause, then run the update again.',
                        $failed['waiting'],
                        'dokan-lite'
                    ),
                    $failed['upgrader'],
                    $failed['message'],
                    $failed['waiting']
                ),
                'priority'    => 1,
                'scope'       => 'global',
                'actions'     => [
                    [
                        'type'            => 'primary',
                        'text'            => __( 'Run Again', 'dokan-lite' ),
                        'loading_text'    => __( 'Updating...', 'dokan-lite' ),
                        'refresh'         => true,
                        'confirm_message' => __( 'It is strongly recommended that you backup your database before proceeding. Are you sure you wish to run the updater now?', 'dokan-lite' ),
                        'ajax_data'       => [
                            'action'   => 'dokan_do_upgrade',
                            '_wpnonce' => wp_create_nonce( 'dokan_admin' ),
                        ],
                    ],
                    [
                        'type'   => 'secondary',
                        'text'   => __( 'View Log', 'dokan-lite' ),
                        'action' => admin_url( 'admin.php?page=dokan-dashboard#/status' ),
                    ],
                ],
            ];

            return $notices;
        }

        $notices[] = [
            'type'              => 'info',
            'title'             => __( 'Dokan Data Update Required', 'dokan-lite' ),
            'description'       => __( 'Updating your Dokan data is required to continue functional operations. Kindly backup your database before running upgrade for safety.', 'dokan-lite' ),
            'priority'          => 1,
            'scope'             => 'global',
            'actions'           => [
                [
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
                ],
            ],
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

            if ( dokan()->upgrades->has_ongoing_process() ) {
                throw new DokanException( 'dokan_ajax_upgrade_error', __( 'There is an upgrading process going on.', 'dokan-lite' ), 400 );
            }

            if ( ! dokan()->upgrades->is_upgrade_required() ) {
                throw new DokanException( 'dokan_ajax_upgrade_error', __( 'Update is not required.', 'dokan-lite' ), 400 );
            }

            dokan()->upgrades->do_upgrade();

            wp_send_json_success( [ 'success' => true ], 201 );
        } catch ( Exception $e ) {
            self::send_response_error( $e );
        }
    }

    /**
     * Load the toast the data update notices show when the update starts and completes
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public static function enqueue_toast_assets() {
        if ( ! current_user_can( 'update_plugins' ) ) {
            return;
        }

        // The completed toast can also show on the first page loaded after the update finished.
        if ( ! dokan()->upgrades->is_upgrade_required() && ! dokan()->upgrades->has_ongoing_process() && ! get_option( Manager::DONE_OPTION ) ) {
            return;
        }

        // The toast's own styles ship with the notice component; Lite's Tailwind bundle would restyle the form fields of other admin screens.
        wp_enqueue_script( 'wp-element' );
        wp_enqueue_script( 'dokan-ui' );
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

        if ( ! current_user_can( 'update_plugins' ) ) {
            wp_send_json_error( __( 'You are not authorize to perform this operation.', 'dokan-lite' ), 403 );
        }

        delete_option( Manager::DONE_OPTION );

        wp_send_json_success();
    }
}
