<?php

namespace WeDevs\Dokan\Test\Upgrade;

use Automattic\WooCommerce\Admin\ReportsSync;
use WeDevs\Dokan\Analytics\Reports\Orders\Stats\BackfillNotice;
use WeDevs\Dokan\Analytics\Reports\Orders\Stats\DataStore;
use WeDevs\Dokan\Install\Installer;
use WeDevs\Dokan\Test\DokanTestCase;
use WeDevs\Dokan\Upgrade\Upgrades;
use WeDevs\Dokan\Upgrade\Upgrades\V_5_4_0;

/**
 * The 5.4.0 data update rebuilds the report data when an order stats row is from before 5.0.0.
 *
 * @group upgrade
 * @group analytics
 */
class OrderStatsRebuildUpgradeTest extends DokanTestCase {

    public function set_up() {
        parent::set_up();
        $this->reset_import_queue();
    }

    public function tear_down() {
        $this->reset_import_queue();
        delete_option( BackfillNotice::OPTION );
        delete_option( Installer::BACKFILL_PENDING_OPTION );
        as_unschedule_all_actions( Installer::BACKFILL_RETRY_HOOK );

        parent::tear_down();
    }

    // WooCommerce refuses to rebuild its report data while one of its own imports is queued.
    private function reset_import_queue(): void {
        $this->cancel_all_pending_queue();
        ReportsSync::clear_queued_actions();
    }

    // A row as the 5.0.0 data update left it: the commission of the older version, and 0 in the new columns.
    private function create_order_synced_before_5_0_0(): int {
        global $wpdb;

        $order_id = $this->create_single_vendor_order();
        $this->run_all_pending_queue();
        $wpdb->update(
            DataStore::get_db_table_name(),
            [
                'admin_commission' => 5,
                'admin_earning'    => 0,
            ],
            [ 'order_id' => $order_id ]
        );

        return $order_id;
    }

    private function rows_from_before_5_0_0(): int {
        global $wpdb;

        return (int) $wpdb->get_var( 'SELECT COUNT(*) FROM ' . DataStore::get_db_table_name() . ' WHERE admin_commission <> 0 AND admin_earning = 0' ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    }

    public function test_a_row_from_before_5_0_0_is_rebuilt() {
        // One order was synced by the current version; the other has a row from before 5.0.0.
        $this->create_single_vendor_order();
        $this->run_all_pending_queue();
        $this->create_order_synced_before_5_0_0();
        $rebuilds = did_action( 'woocommerce_analytics_regenerate_init' );

        V_5_4_0::run();

        $this->assertSame( $rebuilds + 1, did_action( 'woocommerce_analytics_regenerate_init' ) );
        $this->assertFalse( get_option( Installer::BACKFILL_PENDING_OPTION ) );
        $this->assertNotEmpty( get_option( BackfillNotice::OPTION ) );

        $this->run_all_pending_queue();

        $this->assertSame( 0, $this->rows_from_before_5_0_0() );
    }

    public function test_nothing_is_rebuilt_without_such_a_row() {
        $this->create_single_vendor_order();
        $this->run_all_pending_queue();
        $rebuilds = did_action( 'woocommerce_analytics_regenerate_init' );

        V_5_4_0::run();

        $this->assertSame( $rebuilds, did_action( 'woocommerce_analytics_regenerate_init' ) );
        $this->assertFalse( get_option( Installer::BACKFILL_PENDING_OPTION ) );
        $this->assertFalse( get_option( BackfillNotice::OPTION ) );
    }

    public function test_the_rebuild_is_retried_when_woocommerce_refuses_it() {
        $this->create_order_synced_before_5_0_0();
        // A new order whose own WooCommerce import is still queued.
        $this->create_single_vendor_order();
        $this->assertTrue( ReportsSync::is_importing() );
        $rebuilds = did_action( 'woocommerce_analytics_regenerate_init' );

        V_5_4_0::run();

        $this->assertSame( $rebuilds, did_action( 'woocommerce_analytics_regenerate_init' ) );
        $this->assertSame( 1, (int) get_option( Installer::BACKFILL_PENDING_OPTION ) );

        // The queued import runs, then the retry finds the row still there and starts the rebuild.
        as_unschedule_all_actions( Installer::BACKFILL_RETRY_HOOK );
        $this->run_all_pending_queue();
        do_action( Installer::BACKFILL_RETRY_HOOK );

        $this->assertSame( $rebuilds + 1, did_action( 'woocommerce_analytics_regenerate_init' ) );
        $this->assertFalse( get_option( Installer::BACKFILL_PENDING_OPTION ) );
    }

    public function test_the_update_is_offered_to_a_site_on_an_older_5_x_version() {
        $version_key = dokan()->get_db_version_key();
        $stored      = get_option( $version_key );
        update_option( $version_key, '5.3.11' );

        $this->assertSame( [ '5.4.0' ], array_keys( Upgrades::get_upgrades() ) );

        V_5_4_0::update_db_version();

        $this->assertSame( '5.4.0', get_option( $version_key ) );
        $this->assertFalse( Upgrades::is_upgrade_required() );

        update_option( $version_key, $stored );
    }
}
