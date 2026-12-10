<?php

namespace WeDevs\Dokan\Test;

use WeDevs\Dokan\Admin\Dashboard\LegacySwitcher;
use WeDevs\Dokan\Tracker;

/**
 * Appsero reports which screen (classic or new) each admin page uses.
 *
 * @group dokan-admin-dashboard
 *
 * @covers \WeDevs\Dokan\Tracker::get_admin_page_ui
 */
class TrackerTest extends DokanTestCase {

    public function tear_down() {
        delete_option( LegacySwitcher::NEW_SETTINGS_OPTION );
        delete_transient( 'dokan_legacy_withdraw_page' );
        delete_transient( 'dokan_legacy_refunds_page' );

        parent::tear_down();
    }

    public function test_admin_page_ui_reports_each_page_screen() {
        update_option( LegacySwitcher::NEW_SETTINGS_OPTION, 'yes' );
        set_transient( 'dokan_legacy_withdraw_page', true );
        set_transient( 'dokan_legacy_refunds_page', true );

        $tracker = dokan()->tracker;
        $lite_ui = $tracker->get_admin_page_ui();

        $this->assertSame( Tracker::ADMIN_PAGES, array_keys( $lite_ui ) );
        $this->assertSame( 'legacy', $lite_ui['withdraw'] );
        $this->assertSame( 'new', $lite_ui['settings'] );
        $this->assertSame( 'new', $lite_ui['dashboard'] );
        $this->assertSame( [ 'refund' => 'legacy', 'reports' => 'new' ], $tracker->get_admin_page_ui( [ 'refund', 'reports' ] ) );
    }
}
