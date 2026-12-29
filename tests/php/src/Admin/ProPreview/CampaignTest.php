<?php

namespace WeDevs\Dokan\Test\Admin\ProPreview;

use WeDevs\Dokan\Admin\ProPreview\Campaign;
use WeDevs\Dokan\Test\DokanTestCase;

/**
 * @group pro-preview
 *
 * @covers \WeDevs\Dokan\Admin\ProPreview\Campaign
 * @covers \WeDevs\Dokan\Admin\ProPreview\CampaignIcons
 */
class CampaignTest extends DokanTestCase {

    protected $is_unit_test = true;

    /**
     * The feed the sale banner would have saved.
     *
     * @var array
     */
    private $feed = [];

    public function set_up() {
        parent::set_up();

        add_filter( 'pre_transient_dokan_promo_notices', [ $this, 'get_feed' ] );
    }

    public function tear_down() {
        remove_filter( 'pre_transient_dokan_promo_notices', [ $this, 'get_feed' ] );

        parent::tear_down();
    }

    public function get_feed() {
        return wp_json_encode( $this->feed );
    }

    public function test_there_is_no_campaign_without_an_offer_in_the_feed(): void {
        $this->feed = [ $this->get_item( [ 'lock_promo' => null ] ) ];

        $this->assertNull( Campaign::current() );
    }

    public function test_a_running_campaign_is_read_from_the_feed(): void {
        $this->feed = [ $this->get_item() ];

        $campaign = Campaign::current();

        $this->assertSame( 'New Year 40% off', $campaign['label'] );
        $this->assertSame( 'hover', $campaign['show'] );
        $this->assertStringStartsWith( 'Ends ', $campaign['note'] );
        $this->assertSame( 'https://dokan.co/wordpress/pricing/', $campaign['url'] );
        $this->assertSame( [ 'burst', 'party', 'star' ], wp_list_pluck( $campaign['icons'], 'name' ) );
        $this->assertSame( 'ray', $campaign['icons'][0]['move'] );
        $this->assertNotEmpty( $campaign['icons'][0]['paths'] );
    }

    /**
     * @dataProvider get_rejected_items
     */
    public function test_an_offer_that_breaks_a_rule_is_not_shown( array $changes, array $offer ): void {
        $this->feed = [ $this->get_item( $changes, $offer ) ];

        $this->assertNull( Campaign::current() );
    }

    public function get_rejected_items(): array {
        return [
            'no label'             => [ [], [ 'label' => '' ] ],
            'label over 20 chars'  => [ [], [ 'label' => 'New Year sale 40% off!' ] ],
            'label is not text'    => [ [], [ 'label' => [ 'New Year' ] ] ],
            'no end date'          => [ [ 'end_date' => '' ], [] ],
            'ended'                => [ [ 'end_date' => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) . ' EST' ], [] ],
            'not started'          => [ [ 'start_date' => gmdate( 'Y-m-d H:i:s', time() + DAY_IN_SECONDS ) . ' EST' ], [] ],
            'start date not valid' => [ [ 'start_date' => 'someday' ], [] ],
        ];
    }

    public function test_the_first_valid_campaign_wins(): void {
        $this->feed = [
            $this->get_item( [], [ 'label' => '' ] ),
            $this->get_item( [], [ 'label' => 'Second' ] ),
            $this->get_item( [], [ 'label' => 'Third' ] ),
        ];

        $this->assertSame( 'Second', Campaign::current()['label'] );
    }

    public function test_only_text_and_known_icons_are_taken_from_the_feed(): void {
        $this->feed = [
            $this->get_item(
                [ 'action_url' => 'https://example.com/pricing/' ],
                [
                    'label' => '<b>40% off</b><script>x</script>',
                    'icon'  => [ 'gift', 'no-such-icon', '<svg onload=x>', 'bell', 'tag', 'star', 'moon' ],
                    'show'  => 'always',
                    'note'  => 'Sale',
                ]
            ),
        ];

        $campaign = Campaign::current();

        $this->assertSame( '40% off', $campaign['label'] );
        $this->assertSame( 'always', $campaign['show'] );
        $this->assertStringStartsWith( 'Sale, ends ', $campaign['note'] );
        // A link to another site falls back to the normal upgrade page.
        $this->assertSame( '', $campaign['url'] );
        // Unknown names are skipped, and four icons is the most one campaign shows.
        $this->assertSame( [ 'gift', 'bell', 'tag', 'star' ], wp_list_pluck( $campaign['icons'], 'name' ) );
    }

    public function test_upgrade_link_is_tagged_per_feature(): void {
        $this->assertSame(
            'https://dokan.co/wordpress/upgrade-to-pro/?utm_source=plugin&utm_medium=wp-admin&utm_campaign=locked-module&utm_content=live-search',
            Campaign::upgrade_url( 'live_search' )
        );
    }

    public function test_upgrade_link_goes_to_the_page_of_a_running_campaign(): void {
        $this->feed = [ $this->get_item() ];

        $this->assertStringStartsWith(
            'https://dokan.co/wordpress/pricing/?utm_source=plugin',
            Campaign::upgrade_url( 'menu_refunds', Campaign::current() )
        );
    }

    private function get_item( array $changes = [], array $offer = [] ): array {
        return array_merge(
            [
                'key'          => 'new-year',
                'title'        => 'New Year sale',
                'content'      => 'Save 40% on Dokan Pro.',
                'start_date'   => gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS ) . ' EST',
                'end_date'     => gmdate( 'Y-m-d H:i:s', time() + WEEK_IN_SECONDS ) . ' EST',
                'action_url'   => 'https://dokan.co/wordpress/pricing/',
                'action_title' => 'Upgrade to Pro',
                'lite_only'    => 1,
                'lock_promo'   => array_merge(
                    [
                        'label' => 'New Year 40% off',
                        'icon'  => 'newyear',
                    ],
                    $offer
                ),
            ],
            $changes
        );
    }
}
