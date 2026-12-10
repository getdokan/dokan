<?php

namespace WeDevs\Dokan\Test;

/**
 * @group core-feature
 * @group dashboard-nav-url
 */
class DashboardNavUrlTest extends DokanTestCase {

    public function set_up() {
        parent::set_up();
        wp_set_current_user( $this->seller_id1 );
        add_filter( 'dokan_is_analytics_enabled', '__return_true' );
    }

    /**
     * Mimic WPML "language as a parameter" mode.
     */
    public function append_lang( string $url ): string {
        return add_query_arg( 'lang', 'bn', $url );
    }

    public function test_dashboard_url_gets_analytics_path_without_existing_query(): void {
        $url = dokan_get_dashboard_nav()['dashboard']['url'];

        $this->assertSame( 1, substr_count( $url, '?' ) );
        $this->assertStringEndsWith( '?path=/analytics/Overview', $url );
    }

    public function test_dashboard_url_keeps_existing_query_args(): void {
        add_filter( 'dokan_get_navigation_url', [ $this, 'append_lang' ] );

        $url = dokan_get_dashboard_nav()['dashboard']['url'];

        $this->assertSame( 1, substr_count( $url, '?' ) );

        wp_parse_str( (string) wp_parse_url( $url, PHP_URL_QUERY ), $args );
        $this->assertSame( 'bn', $args['lang'] );
        $this->assertSame( '/analytics/Overview', $args['path'] );
    }

    public function test_dashboard_url_is_untouched_when_analytics_is_disabled(): void {
        add_filter( 'dokan_is_analytics_enabled', '__return_false', 20 );
        add_filter( 'dokan_get_navigation_url', [ $this, 'append_lang' ] );

        $url = dokan_get_dashboard_nav()['dashboard']['url'];

        $this->assertStringNotContainsString( 'path=', $url );
        $this->assertStringEndsWith( '?lang=bn', $url );
    }
}
