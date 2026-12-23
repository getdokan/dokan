<?php

namespace WeDevs\Dokan\CJDropshipping\Shipping;

use WeDevs\Dokan\CJDropshipping\Settings;
use WC_Shipping_Method;

/**
 * The single shipping line for a vendor's CJ items, priced live by CJ.
 *
 * @since DOKAN_SINCE
 */
class Method extends WC_Shipping_Method {

    public const ID = 'dokan_cj_shipping';

    // Suffix of the "Faster shipping" rate id when the buyer chooses the warehouse.
    public const FASTER = ':faster';

    /**
     * Constructor.
     *
     * @since DOKAN_SINCE
     *
     * @param int $instance_id Instance id.
     */
    public function __construct( $instance_id = 0 ) {
        parent::__construct( $instance_id );

        $this->id                 = self::ID;
        $this->method_title       = __( 'CJ Dropshipping shipping', 'dokan-lite' );
        $this->method_description = __( 'Shipping for CJ products, priced by CJ for the buyer\'s address.', 'dokan-lite' );
        $this->title              = __( 'Standard shipping', 'dokan-lite' );
        $this->enabled            = 'yes';

        // Not a zone method: added only to CJ packages, like Printful's.
        $this->supports = [];
    }

    /**
     * Add the CJ rate for a CJ package.
     *
     * @since DOKAN_SINCE
     *
     * @param array $package Shipping package.
     *
     * @return void
     */
    public function calculate_shipping( $package = [] ) {
        if ( empty( $package[ Checkout::PACKAGE_KEY ] ) ) {
            return;
        }

        $quote = Checkout::quote_for_package( $package );

        if ( is_wp_error( $quote ) ) {
            return;
        }

        $rate_id  = self::ID . ':' . (int) $package['seller_id'];
        $standard = (float) $quote['price_usd'];
        $free     = self::vendor_free_shipping( $package );

        $this->add_cj_rate( $rate_id, $quote, $package, false, $free ? 0.0 : $standard );

        // Buyer chooses: a second rate when another warehouse arrives sooner; a free-shipping coupon leaves only the difference.
        if ( ! empty( $quote['faster'] ) ) {
            $faster = (float) $quote['faster']['price_usd'];

            $this->add_cj_rate( $rate_id . self::FASTER, $quote['faster'], $package, true, $free ? max( 0.0, $faster - $standard ) : $faster );
        }
    }

    /**
     * Whether the vendor's own free-shipping coupon covers this CJ package; admin coupons never do (B4).
     *
     * @since DOKAN_SINCE
     *
     * @param array $package Shipping package.
     *
     * @return bool
     */
    public static function vendor_free_shipping( array $package ): bool {
        $seller_id = (int) ( $package['seller_id'] ?? 0 );

        foreach ( (array) ( $package['applied_coupons'] ?? [] ) as $code ) {
            $coupon = new \WC_Coupon( $code );

            if ( ! $coupon->get_id() || ! $coupon->get_free_shipping() ) {
                continue;
            }

            // Dokan Pro marks marketplace coupons, including ones the admin makes for a vendor.
            // Pro saves 'no' on vendor coupons edited in WP admin, so only 'yes' marks an admin coupon.
            if ( 'yes' === $coupon->get_meta( 'is_admin_coupon' ) || 'yes' === $coupon->get_meta( 'admin_coupons_enabled_for_vendor' ) ) {
                continue;
            }

            if ( $seller_id && (int) get_post_field( 'post_author', $coupon->get_id() ) === $seller_id ) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether a rate id is the "Faster shipping" rate.
     *
     * @since DOKAN_SINCE
     *
     * @param string $rate_id Rate id.
     *
     * @return bool
     */
    public static function is_faster( string $rate_id ): bool {
        return 0 === strpos( $rate_id, self::ID . ':' ) && substr( $rate_id, -strlen( self::FASTER ) ) === self::FASTER;
    }

    /**
     * Add one CJ rate with its delivery time and buyer notes.
     *
     * @since DOKAN_SINCE
     *
     * @param string $rate_id Rate id.
     * @param array  $quote   Quote of this plan.
     * @param array  $package Shipping package.
     * @param bool   $faster  Whether this is the "Faster shipping" rate.
     * @param float  $price   What the buyer pays, in USD.
     *
     * @return void
     */
    protected function add_cj_rate( string $rate_id, array $quote, array $package, bool $faster, float $price ): void {
        $this->add_rate(
            [
                'id'      => $rate_id,
                'label'   => self::label( $quote, $faster ),
                'cost'    => wc_format_decimal( Settings::to_store_currency( $price ), wc_get_price_decimals() ),
                'package' => $package,
            ]
        );

        // Description and delivery time are what the cart, checkout and Store API show buyers.
        if ( isset( $this->rates[ $rate_id ] ) ) {
            $this->rates[ $rate_id ]->set_description( self::notes( $quote ) );

            if ( $quote['days'][1] > 0 ) {
                $this->rates[ $rate_id ]->set_delivery_time(
                    sprintf(
                        /* translators: 1: fewest days, 2: most days */
                        __( '%1$d–%2$d days', 'dokan-lite' ),
                        $quote['days'][0],
                        $quote['days'][1]
                    )
                );
            }
        }
    }

    /**
     * Buyer notes: separate parcels, import duties and no returns; never warehouses or CJ (C1).
     *
     * @since DOKAN_SINCE
     *
     * @param array $quote Quote.
     *
     * @return string
     */
    public static function notes( array $quote ): string {
        $notes = [];

        if ( count( $quote['groups'] ) > 1 ) {
            $notes[] = __( 'May arrive in separate parcels.', 'dokan-lite' );
        }

        // One note: duties still owed for any parcel win over fees already paid (E5). Older cached quotes only know cross_border.
        if ( $quote['duties_owed'] ?? $quote['cross_border'] ) {
            $notes[] = __( 'Import duties may apply.', 'dokan-lite' );
        } elseif ( ! empty( $quote['import_fees'] ) ) {
            $notes[] = __( 'Includes import fees.', 'dokan-lite' );
        }

        $items    = count( array_merge( ...array_column( $quote['groups'], 'vids' ) ) );
        $no_cover = $quote['no_cover'] ?? '';

        if ( 'country' === $no_cover ) {
            $notes[] = _n( 'Returns aren\'t available for this item when shipped to your country.', 'Returns aren\'t available for these items when shipped to your country.', $items, 'dokan-lite' );
        } elseif ( 'method' === $no_cover ) {
            // Buyers never see or pick CJ's method, so don't give it as the reason.
            $notes[] = _n( 'Returns aren\'t available for this item.', 'Returns aren\'t available for these items.', $items, 'dokan-lite' );
        }

        return implode( ' ', $notes );
    }

    /**
     * "Standard shipping" or "Faster shipping", or "Ships from <country>" for one warehouse when the admin allows.
     *
     * @since DOKAN_SINCE
     *
     * @param array $quote  Quote.
     * @param bool  $faster Whether this is the "Faster shipping" rate.
     *
     * @return string
     */
    public static function label( array $quote, bool $faster = false ): string {
        if ( Settings::shows_warehouse_country() && 1 === count( $quote['groups'] ) ) {
            $country = $quote['groups'][0]['warehouse'];
            $name    = WC()->countries->get_countries()[ $country ] ?? $country;

            /* translators: %s: country name */
            return sprintf( __( 'Ships from %s', 'dokan-lite' ), $name );
        }

        return $faster ? __( 'Faster shipping', 'dokan-lite' ) : __( 'Standard shipping', 'dokan-lite' );
    }
}
