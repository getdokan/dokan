<?php

namespace WeDevs\Dokan\Analytics;

use Exception;
use WeDevs\Dokan\Contracts\Hookable;
use WeDevs\Dokan\Utilities\ReportUtil;

/**
 * Load the settings for the vendor analytics reports.
 */
class Settings implements Hookable {
    /**
     * @inheritDoc
     */
    public function register_hooks(): void {
        add_filter( 'dokan_analytics_reports_settings', [ $this,  'get_settings' ] );
    }

    /**
     * Get the analytics settings for the vendor dashboard.
     *
     * @param array $settings
     * @return array
     */
    public function get_settings( array $settings ): array {
        $settings['vendorBalance']      = dokan_get_seller_balance( dokan_get_current_user_id() );
        $settings['stockStatuses']      = wc_get_product_stock_status_options();
        $settings['isAnalyticsEnabled'] = ReportUtil::is_analytics_enabled();
        $settings['lastDayOfTheMonth']  = dokan_current_datetime()->format( 'Y-m-d' );
        $settings['firstDayOfTheMonth'] = dokan_current_datetime()->modify( 'first day of this month' )->format( 'Y-m-d' );
        $settings['preloadOptions']     = $this->get_preload_options();
        $settings['currentUserData']    = $this->get_current_user_data();
        $settings = array_merge( $settings, $this->load_data_endpoints() );

        return $settings;
    }

    /**
     * Get the options hydrated into the client side options data store.
     *
     * WooCommerce resolves these options through `/wc-admin/options`, an endpoint
     * vendors are not permitted to read. Hydrating the store on page load keeps the
     * values available without the REST round trip.
     *
     * @since 5.1.3
     *
     * @return array Option name => option value.
     */
    protected function get_preload_options(): array {
        /**
         * Filters the option names hydrated into the vendor analytics options store.
         *
         * @since 5.1.3
         *
         * @param array $option_names Option names to preload.
         */
        $option_names = apply_filters(
            'dokan_analytics_reports_preload_options',
            [
                'woocommerce_admin_install_timestamp',
                'woocommerce_date_type',
            ]
        );

        $preloaded = [];

        foreach ( $option_names as $option_name ) {
            $preloaded[ $option_name ] = get_option( $option_name );
        }

        return $preloaded;
    }

    /**
     * Get the current user with their saved dashboard preferences, e.g. the chart interval and the visible cards.
     *
     * WordPress loads the current user without these preferences, so the dashboard would start from its defaults on every visit.
     *
     * @since DOKAN_SINCE
     *
     * @return array|null User data as the REST API returns it, or null when the site blocks that route.
     */
    protected function get_current_user_data(): ?array {
        $get_analytics = [ '\Automattic\WooCommerce\Internal\Admin\Analytics', 'get_instance' ];
        $add_fields    = is_callable( $get_analytics ) ? [ call_user_func( $get_analytics ), 'add_user_data_fields' ] : null;

        // Both belong to a WooCommerce internal class: if it changes, the dashboard starts from its defaults instead of failing.
        if ( ! is_callable( $add_fields ) ) {
            return null;
        }

        // WooCommerce adds its report preferences only in wp-admin and REST requests; the hook stays, as removing it would also remove WooCommerce's own.
        add_filter( 'woocommerce_admin_get_user_data_fields', $add_fields );

        $endpoint = '/wp/v2/users/me?context=edit';
        $preload  = rest_preload_api_request( [], $endpoint );

        return $preload[ $endpoint ]['body'] ?? null;
    }

    /**
     * Get the analytics data endpoints.
     *
     * @return array
     */
    protected function load_data_endpoints(): array {
        $preload_data = [];
        $settings = [];

        /**
         * Wrapped with the try-catch since the WooCommerce may update their source code at any time.
         */
        try {
			$analytics_instances = \Automattic\WooCommerce\Internal\Admin\Analytics::get_instance();

			/**
			 * WooCommerce Source @see https://github.com/woocommerce/woocommerce/blob/17bf0b56214cf69ca01117193c591e904b19d97b/plugins/woocommerce/src/Internal/Admin/Settings.php#L154-L159
			 */
			$preload_data_endpoints = apply_filters( 'woocommerce_component_settings_preload_endpoints', $analytics_instances->add_preload_endpoints( [] ) );

			if ( ! empty( $preload_data_endpoints ) ) {
				$preload_data = array_reduce(
                    array_values( $preload_data_endpoints ),
                    'rest_preload_api_request'
				);
			}

			/**
			 * WooCommerce Source @see https://github.com/woocommerce/woocommerce/blob/17bf0b56214cf69ca01117193c591e904b19d97b/plugins/woocommerce/src/Internal/Admin/Settings.php#L226-L238
			 */
			if ( ! empty( $preload_data_endpoints ) ) {
				$settings['dataEndpoints'] = isset( $settings['dataEndpoints'] )
				? $settings['dataEndpoints']
				: array();
				foreach ( $preload_data_endpoints as $key => $endpoint ) {
					// Handle error case: rest_do_request() doesn't guarantee success.
					if ( empty( $preload_data[ $endpoint ] ) ) {
						$settings['dataEndpoints'][ $key ] = array();
					} else {
						$settings['dataEndpoints'][ $key ] = $preload_data[ $endpoint ]['body'];
					}
				}
			}
		} catch ( Exception $exp ) {
            dokan_log( 'Dokan Vendor analytics dataEndpoints error:' . $exp->getMessage() );
        }

        return $settings;
    }
}
