<?php

namespace WeDevs\Dokan\Admin\ProPreview;

use DateTimeZone;
use WeDevs\Dokan\Cache;

/**
 * The sale offer shown on the Pro previews while a campaign runs.
 *
 * @since DOKAN_SINCE
 */
class Campaign {

    /**
     * Where the upgrade buttons go when no campaign brings its own page.
     *
     * @since DOKAN_SINCE
     *
     * @var string
     */
    public const UPGRADE_URL = 'https://dokan.co/wordpress/upgrade-to-pro/';

    /**
     * The running campaign, or null.
     *
     * Only plain text, a date, a dokan.co link and icon names are taken from the feed; the icons themselves ship with the plugin.
     *
     * @since DOKAN_SINCE
     *
     * @return array<string, mixed>|null
     */
    public static function current(): ?array {
        foreach ( self::feed() as $item ) {
            $offer = is_array( $item ) && is_array( $item['lock_promo'] ?? null ) ? $item['lock_promo'] : null;

            if ( null === $offer ) {
                continue;
            }

            $label = self::text( $offer['label'] ?? '' );
            $start = self::text( $item['start_date'] ?? '' );
            $end   = strtotime( self::text( $item['end_date'] ?? '' ) );

            // A long label would not fit on the buttons, and an offer without an end date would never stop.
            if ( '' === $label || mb_strlen( $label ) > 20 || ! $end || $end < time() ) {
                continue;
            }

            if ( '' !== $start && ( ! strtotime( $start ) || strtotime( $start ) > time() ) ) {
                continue;
            }

            $url  = esc_url_raw( self::text( $item['action_url'] ?? '' ), [ 'https' ] );
            $note = self::text( $offer['note'] ?? '' );
            $ends = wp_date( _x( 'M j', 'campaign end date', 'dokan-lite' ), $end, new DateTimeZone( '-05:00' ) );

            return [
                'label' => $label,
                'note'  => '' === $note || mb_strlen( $note ) > 40
                    /* translators: %s: date */
                    ? sprintf( __( 'Ends %s', 'dokan-lite' ), $ends )
                    /* translators: 1: campaign name, 2: date */
                    : sprintf( __( '%1$s, ends %2$s', 'dokan-lite' ), $note, $ends ),
                'show'  => 'always' === ( $offer['show'] ?? '' ) ? 'always' : 'hover',
                'icons' => CampaignIcons::resolve( array_map( 'sanitize_key', array_filter( (array) ( $offer['icon'] ?? [] ), 'is_string' ) ) ),
                'url'   => 'dokan.co' === wp_parse_url( $url, PHP_URL_HOST ) ? $url : '',
            ];
        }

        return null;
    }

    /**
     * The upgrade page address, tagged so the clicks on each preview can be counted.
     *
     * @since DOKAN_SINCE
     *
     * @param string                    $feature_id Feature the button belongs to.
     * @param array<string, mixed>|null $campaign   The running campaign, which can bring its own page.
     *
     * @return string
     */
    public static function upgrade_url( string $feature_id, ?array $campaign = null ): string {
        return add_query_arg(
            [
                'utm_source'   => 'plugin',
                'utm_medium'   => 'wp-admin',
                'utm_campaign' => 'locked-module',
                'utm_content'  => str_replace( '_', '-', $feature_id ),
            ],
            ! empty( $campaign['url'] ) ? $campaign['url'] : self::UPGRADE_URL
        );
    }

    /**
     * The dokan.co promotions feed as the sale banner last saved it; this never contacts dokan.co itself.
     *
     * @since DOKAN_SINCE
     *
     * @return array<int, mixed>
     */
    protected static function feed(): array {
        $feed = Cache::get_transient( 'promo_notices' );
        $feed = is_string( $feed ) ? json_decode( $feed, true ) : [];

        return is_array( $feed ) ? $feed : [];
    }

    /**
     * Plain text from a feed value.
     *
     * @since DOKAN_SINCE
     *
     * @param mixed $value Feed value.
     *
     * @return string
     */
    protected static function text( $value ): string {
        return is_string( $value ) ? sanitize_text_field( $value ) : '';
    }
}
