<?php

namespace WeDevs\Dokan\Test;

/**
 * The classic store header marks the tab being viewed.
 *
 * @group store
 */
class StoreHeaderActiveTabTest extends DokanTestCase {

    /**
     * @var string
     */
    private $store_var;

    public function set_up() {
        parent::set_up();

        $this->store_var = dokan_get_option( 'custom_store_url', 'dokan_general', 'store' );
    }

    public function tear_down() {
        set_query_var( $this->store_var, '' );
        set_query_var( 'author', '' );
        set_query_var( 'toc', '' );

        parent::tear_down();
    }

    /**
     * Render the classic store header for a vendor's store page.
     *
     * @param bool $toc Whether the Terms and Conditions tab is open.
     *
     * @return string
     */
    private function render_header( bool $toc = false ): string {
        $seller_id = $this->factory()->seller->create();

        // The Terms tab only shows when the vendor has terms and the setting allows it.
        update_option( 'dokan_general', array_merge( (array) get_option( 'dokan_general', [] ), [ 'seller_enable_terms_and_conditions' => 'on' ] ) );
        update_user_meta(
            $seller_id, 'dokan_profile_settings', array_merge(
                (array) get_user_meta( $seller_id, 'dokan_profile_settings', true ), [
					'enable_tnc' => 'on',
					'store_tnc' => 'Be nice.',
				]
            )
        );

        set_query_var( 'author', $seller_id );
        set_query_var( $this->store_var, get_user_by( 'id', $seller_id )->user_nicename );
        set_query_var( 'toc', $toc ? 'true' : '' );

        ob_start();
        dokan_get_template_part( 'store-header' );

        return (string) ob_get_clean();
    }

    /**
     * Tab titles marked active in the header markup.
     *
     * @param string $html Header markup.
     *
     * @return array
     */
    private function active_tabs( string $html ): array {
        preg_match_all( '#<li class="is-active"><a href="[^"]*" aria-current="page">([^<]+)</a></li>#', $html, $matches );

        return $matches[1];
    }

    public function test_the_products_tab_is_active_on_the_store_page(): void {
        $this->assertSame( [ 'Products' ], $this->active_tabs( $this->render_header() ) );
    }

    public function test_the_terms_tab_is_active_on_the_terms_page(): void {
        $this->assertSame( [ 'Terms and Conditions' ], $this->active_tabs( $this->render_header( true ) ) );
    }
}
