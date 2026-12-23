<?php

namespace WeDevs\Dokan\Test\Analytics;

use WeDevs\Dokan\Analytics\Settings;
use WeDevs\Dokan\Test\DokanTestCase;

/**
 * @group analytics
 */
class SettingsTest extends DokanTestCase {

    public function test_settings_carry_the_saved_dashboard_preferences(): void {
        update_user_meta( $this->seller_id1, 'woocommerce_admin_dashboard_chart_interval', 'week' );
        wp_set_current_user( $this->seller_id1 );

        $user = ( new Settings() )->get_settings( [] )['currentUserData'];

        $this->assertSame( $this->seller_id1, $user['id'] );
        $this->assertSame( 'week', $user['woocommerce_meta']['dashboard_chart_interval'] );
    }
}
