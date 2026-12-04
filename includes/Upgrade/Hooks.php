<?php

namespace WeDevs\Dokan\Upgrade;

use WeDevs\Dokan\Commission\Upugrader\Update_Category_Commission;
use WeDevs\Dokan\Commission\Upugrader\Update_Product_Commission;
use WeDevs\Dokan\Commission\Upugrader\Update_Vendor_Commission;
use WeDevs\Dokan\Admin\Status\Status;
use WeDevs\Dokan\Admin\Status\StatusElementFactory;

class Hooks {

    /**
     * Class constructor
     *
     * @since 3.0.0
     *
     * @return void
     */
    public function __construct() {
        add_filter( 'dokan_upgrade_is_upgrade_required', [ Upgrades::class, 'is_upgrade_required' ], 1 );
        add_filter( 'dokan_upgrade_upgrades', [ Upgrades::class, 'get_upgrades' ], 1 );
        add_filter( 'dokan_admin_notices', [ AdminNotice::class, 'show_notice' ] );
        add_action( 'wp_ajax_dokan_do_upgrade', [ AdminNotice::class, 'do_upgrade' ] );
        add_action( 'wp_ajax_dokan_dismiss_db_upgrade_notice', [ AdminNotice::class, 'dismiss_done_notice' ] );
        add_action( Manager::QUEUE_HOOK, [ $this, 'run_queued_upgrade' ] );
        add_action( 'dokan_status_after_describing_elements', [ $this, 'add_update_log_to_status' ] );
        add_action( 'dokan_upgrade_is_not_required', [ Upgrades::class, 'update_db_dokan_version' ] );
        add_action( 'dokan_upgrade_finished', [ Upgrades::class, 'update_db_dokan_version' ] );

        $p_scheduler = new Update_Product_Commission();
        $v_scheduler = new Update_Vendor_Commission();
        $c_scheduler = new Update_Category_Commission();

        $p_scheduler->init_hooks();
        $v_scheduler->init_hooks();
        $c_scheduler->init_hooks();
    }

    /**
     * Run one background data update job.
     *
     * @since DOKAN_SINCE
     *
     * @param string $upgrader Upgrader class name.
     *
     * @return void
     */
    public function run_queued_upgrade( $upgrader ) {
        dokan()->upgrades->run_queued_upgrade( $upgrader );
    }

    /**
     * Add the data update log to the Dokan Status page.
     *
     * @since DOKAN_SINCE
     *
     * @param Status $status Status page.
     *
     * @return void
     */
    public function add_update_log_to_status( Status $status ) {
        $status->add(
            StatusElementFactory::section( 'dokan_db_update_log' )
                ->set_title( __( 'Data Update Log', 'dokan-lite' ) )
                ->set_description( __( 'Every background data update job, newest first, with its result.', 'dokan-lite' ) )
                ->add( StatusElementFactory::paragraph( 'dokan_db_update_log_table' )->set_type( 'db-update-log' ) )
        );
    }
}
