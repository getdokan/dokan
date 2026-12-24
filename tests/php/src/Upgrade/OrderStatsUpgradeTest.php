<?php

namespace WeDevs\Dokan\Test\Upgrade;

use Automattic\WooCommerce\Admin\ReportsSync;
use WeDevs\Dokan\Analytics\Reports\Orders\Stats\BackfillNotice;
use WeDevs\Dokan\Analytics\Reports\Orders\Stats\DataStore;
use WeDevs\Dokan\Install\Installer;
use WeDevs\Dokan\Test\DokanTestCase;
use WeDevs\Dokan\Upgrade\Upgrades\V_5_0_0;

/**
 * The 5.0.0 data update changes the order stats table with a single ALTER TABLE,
 * then rebuilds the report data when an order has no row in that table.
 *
 * The statement is captured through the `query` filter instead of being run: DDL would commit
 * the test transaction and change the real table.
 *
 * @group upgrade
 */
class OrderStatsUpgradeTest extends DokanTestCase {

    /**
     * Columns hidden from SHOW COLUMNS, so the upgrader believes they are missing.
     *
     * @var string[]
     */
    private $hidden_columns = [];

    /**
     * ALTER TABLE statements the upgrader sent.
     *
     * @var string[]
     */
    private $alter_statements = [];

    public function set_up() {
        parent::set_up();

        $this->hidden_columns   = [];
        $this->alter_statements = [];

        $this->reset_import_queue();
        add_filter( 'query', [ $this, 'fake_schema_queries' ] );
    }

    public function tear_down() {
        remove_filter( 'query', [ $this, 'fake_schema_queries' ] );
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

    // What a sync leaves while the new columns are missing: WooCommerce's stats row, and no Dokan row.
    private function create_order_synced_before_the_update(): int {
        global $wpdb;

        $order_id = $this->create_single_vendor_order();
        $this->run_all_pending_queue();
        $wpdb->delete( DataStore::get_db_table_name(), [ 'order_id' => $order_id ] );

        return $order_id;
    }

    private function has_stats_row( int $order_id ): bool {
        global $wpdb;

        return (bool) $wpdb->get_var( $wpdb->prepare( 'SELECT order_id FROM ' . DataStore::get_db_table_name() . ' WHERE order_id = %d', $order_id ) ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared
    }

    public function fake_schema_queries( $query ) {
        global $wpdb;

        if ( $this->hidden_columns && 0 === strpos( $query, "SHOW COLUMNS FROM `{$wpdb->prefix}dokan_order_stats`" ) ) {
            return $query . " WHERE Field NOT IN ('" . implode( "','", $this->hidden_columns ) . "')";
        }

        if ( 0 === strpos( $query, 'ALTER TABLE' ) ) {
            $this->alter_statements[] = $query;

            return 'SELECT 1';
        }

        return $query;
    }

    public function table_state_provider() {
        return [
            'table from before 5.0.0' => [ [ 'vendor_shipping_tax', 'vendor_order_tax', 'admin_earning', 'admin_shipping_tax', 'admin_order_tax' ] ],
            'half updated table'      => [ [ 'vendor_order_tax', 'admin_order_tax' ] ],
            'already updated table'   => [ [] ],
        ];
    }

    /**
     * @dataProvider table_state_provider
     */
    public function test_missing_columns_are_added_in_one_statement( array $missing_columns ) {
        global $wpdb;

        $table_name    = $wpdb->prefix . 'dokan_order_stats';
        $fresh_columns = $wpdb->get_col( "SHOW COLUMNS FROM `{$table_name}`", 0 ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared

        $this->hidden_columns = $missing_columns;

        V_5_0_0::alter_dokan_order_stats_table_and_regenerate();

        $this->assertCount( 1, $this->alter_statements );

        $statement = $this->alter_statements[0];

        $this->assertStringStartsWith( "ALTER TABLE `{$table_name}` ", $statement );
        $this->assertSame( count( $missing_columns ), substr_count( $statement, 'ADD COLUMN' ) );
        $this->assertSame( 1, substr_count( $statement, 'MODIFY COLUMN `order_type`' ) );

        foreach ( $missing_columns as $column ) {
            // Each column goes where a fresh install has it.
            $after = $fresh_columns[ array_search( $column, $fresh_columns, true ) - 1 ];

            $this->assertStringContainsString( "ADD COLUMN `{$column}` double NOT NULL DEFAULT '0' AFTER `{$after}`", $statement );
        }
    }

    public function test_an_order_synced_before_the_update_gets_its_row() {
        // An order from before the plugin update keeps its row; the second one was synced while the columns were missing.
        $this->create_single_vendor_order();
        $this->run_all_pending_queue();
        $order_id = $this->create_order_synced_before_the_update();
        $rebuilds = did_action( 'woocommerce_analytics_regenerate_init' );

        V_5_0_0::alter_dokan_order_stats_table_and_regenerate();

        $this->assertSame( $rebuilds + 1, did_action( 'woocommerce_analytics_regenerate_init' ) );
        $this->assertFalse( get_option( Installer::BACKFILL_PENDING_OPTION ) );

        $this->run_all_pending_queue();

        $this->assertTrue( $this->has_stats_row( $order_id ) );
    }

    public function test_nothing_is_rebuilt_when_every_order_has_its_row() {
        $this->create_single_vendor_order();
        $this->run_all_pending_queue();
        $rebuilds = did_action( 'woocommerce_analytics_regenerate_init' );

        V_5_0_0::alter_dokan_order_stats_table_and_regenerate();

        $this->assertSame( $rebuilds, did_action( 'woocommerce_analytics_regenerate_init' ) );
        $this->assertFalse( get_option( Installer::BACKFILL_PENDING_OPTION ) );
        $this->assertFalse( get_option( BackfillNotice::OPTION ) );
    }

    public function test_the_rebuild_is_retried_when_woocommerce_refuses_it() {
        // One order keeps its row: on an empty table the installer would start the rebuild by itself.
        $this->create_single_vendor_order();
        $this->run_all_pending_queue();
        $this->create_order_synced_before_the_update();
        // A new order whose own WooCommerce import is still queued.
        $this->create_single_vendor_order();
        $this->assertTrue( ReportsSync::is_importing() );
        $rebuilds = did_action( 'woocommerce_analytics_regenerate_init' );

        V_5_0_0::alter_dokan_order_stats_table_and_regenerate();

        $this->assertSame( $rebuilds, did_action( 'woocommerce_analytics_regenerate_init' ) );
        $this->assertSame( 1, (int) get_option( Installer::BACKFILL_PENDING_OPTION ) );
        $this->assertTrue( as_has_scheduled_action( Installer::BACKFILL_RETRY_HOOK ) );
    }
}
