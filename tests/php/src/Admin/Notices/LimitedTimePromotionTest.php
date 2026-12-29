<?php

namespace WeDevs\Dokan\Test\Admin\Notices;

use WeDevs\Dokan\Admin\Notices\LimitedTimePromotion;
use WeDevs\Dokan\Test\DokanTestCase;

/**
 * The React admin dashboard lists the promotions itself, so the Vue list must not mount there too.
 *
 * @group admin-notices
 */
class LimitedTimePromotionTest extends DokanTestCase {

    /**
     * @var string|null
     */
    private $original_plugin_page;

    public function set_up() {
        parent::set_up();
        $this->original_plugin_page = $GLOBALS['plugin_page'] ?? null;
    }

    public function tear_down() {
        $GLOBALS['plugin_page'] = $this->original_plugin_page; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited
        parent::tear_down();
    }

    private function render( ?string $page ): string {
        $GLOBALS['plugin_page'] = $page; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited

        ob_start();
        ( new LimitedTimePromotion() )->render_promo_notices_html();

        return ob_get_clean();
    }

    public function test_mount_is_skipped_on_the_react_dashboard() {
        $this->assertSame( '', $this->render( 'dokan-dashboard' ) );
    }

    /**
     * @dataProvider other_screens
     */
    public function test_mount_is_kept_on_other_admin_screens( ?string $page ) {
        $this->assertStringContainsString( 'id="dokan-promo-notices"', $this->render( $page ) );
    }

    public function other_screens(): array {
        return [
            'legacy Vue pages'    => [ 'dokan' ],
            'another plugin page' => [ 'wc-settings' ],
            'a core screen'       => [ null ],
        ];
    }
}
