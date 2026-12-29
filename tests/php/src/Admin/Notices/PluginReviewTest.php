<?php

namespace WeDevs\Dokan\Test\Admin\Notices;

use WeDevs\Dokan\Admin\Notices\PluginReview;
use WeDevs\Dokan\Test\DokanTestCase;

/**
 * The review notice waits for the initial delay, counted from the install time.
 *
 * @group admin-notices
 */
class PluginReviewTest extends DokanTestCase {

    public function set_up() {
        parent::set_up();
        wp_set_current_user( $this->admin_id );
        delete_option( 'dokan_review_notice_hidden' );
        delete_option( 'dokan_review_notice_postponed' );
    }

    private function is_shown(): bool {
        return [] !== ( new PluginReview() )->show_ask_for_review_notice( [] );
    }

    public function test_hidden_on_the_install_day() {
        update_option( 'dokan_installed_time', time() );

        $this->assertFalse( $this->is_shown() );
    }

    public function test_hidden_until_the_delay_passes() {
        update_option( 'dokan_installed_time', time() - 9 * DAY_IN_SECONDS );
        $this->assertFalse( $this->is_shown() );

        update_option( 'dokan_installed_time', time() - 11 * DAY_IN_SECONDS );
        $this->assertTrue( $this->is_shown() );
    }

    public function test_delay_filter_counts_from_the_install_time() {
        update_option( 'dokan_installed_time', time() - 3 * DAY_IN_SECONDS );

        $delay = static function () {
            return 2;
        };
        add_filter( 'dokan_ask_for_review_admin_notice_initial_delay_days', $delay );
        $shown = $this->is_shown();
        remove_filter( 'dokan_ask_for_review_admin_notice_initial_delay_days', $delay );

        $this->assertTrue( $shown );
    }

    public function test_missing_install_time_starts_the_delay_now() {
        delete_option( 'dokan_installed_time' );

        $this->assertFalse( $this->is_shown() );
        $this->assertEqualsWithDelta( time(), (int) get_option( 'dokan_installed_time' ), 5 );
    }

    public function test_stored_install_time_is_not_overwritten() {
        $installed = time() - 3 * DAY_IN_SECONDS;
        update_option( 'dokan_installed_time', $installed );

        $this->is_shown();

        $this->assertSame( $installed, (int) get_option( 'dokan_installed_time' ) );
    }

    public function test_dismissed_and_postponed_notices_stay_hidden_on_old_sites() {
        update_option( 'dokan_installed_time', time() - YEAR_IN_SECONDS );

        update_option( 'dokan_review_notice_postponed', time() + DAY_IN_SECONDS );
        $this->assertFalse( $this->is_shown() );

        update_option( 'dokan_review_notice_postponed', time() - DAY_IN_SECONDS );
        $this->assertTrue( $this->is_shown() );

        update_option( 'dokan_review_notice_hidden', 'yes' );
        $this->assertFalse( $this->is_shown() );
    }
}
