<?php

namespace WeDevs\Dokan\Admin\ProPreview;

/**
 * The Dokan Pro features that Dokan Lite shows as previews.
 *
 * Display data only: Lite never stores or runs a Pro setting.
 *
 * @since DOKAN_SINCE
 */
class Catalog {

    /**
     * Features shown inside the settings screen.
     *
     * `kind`       `row` for a Pro module, `setting` for one Pro setting on a free page, `page` for a page only Pro has.
     * `section_id` Put the preview inside this existing card, after the element named in `after`.
     * `subpage_id` Give the preview its own card on this page.
     * `points`     Check list in the popup or card. `list_title` names it.
     * `video`      YouTube ID and length. The cover image comes from YouTube.
     * `animation`  File name in assets/images/pro-preview/animations, and its text for screen readers.
     * `docs`       Last part of the docs address on dokan.co, or a full address.
     * `preview`    Settings elements drawn behind the card of a `page`.
     *
     * @since DOKAN_SINCE
     *
     * @return array<int, array<string, mixed>>
     */
    public static function features(): array {
        $starter      = __( 'Starter', 'dokan-lite' );
        $professional = __( 'Professional', 'dokan-lite' );
        $business     = __( 'Business', 'dokan-lite' );
        $what_you_get = __( 'What you get', 'dokan-lite' );
        $methods      = self::payout_methods();

        return [
            [
                'id'          => 'automatic_vendor_payouts',
                'kind'        => 'row',
                'section_id'  => 'section_withdraw_charge',
                'after'       => 'bank_transfer_withdraw_charges',
                'title'       => __( 'Automatic vendor payouts', 'dokan-lite' ),
                'description' => sprintf(
                    /* translators: 1: payment service, 2: payment service, 3: number of other services */
                    __( 'Pay vendors automatically through %1$s, %2$s and %3$d more.', 'dokan-lite' ),
                    $methods[0]['name'],
                    $methods[1]['name'],
                    count( $methods ) - 2
                ),
                'plan'        => $professional,
                'icon'        => 'payouts',
                'methods'     => $methods,
                'video'       => [ 'TVNlHJ4OzrI', '1:29' ],
                'docs'        => $methods[0]['docs'],
            ],
            [
                'id'          => 'vendor_subscription',
                'kind'        => 'row',
                'subpage_id'  => 'commission',
                'title'       => __( 'Vendor Subscription', 'dokan-lite' ),
                'description' => __( 'Charge vendors a recurring fee to sell on your site.', 'dokan-lite' ),
                'plan'        => $professional,
                'icon'        => 'vendor-subscription',
                'points'      => [
                    __( 'The page where vendors choose a plan', 'dokan-lite' ),
                    __( 'Plans in the vendor registration form', 'dokan-lite' ),
                    __( 'When to email vendors before a plan ends', 'dokan-lite' ),
                    __( 'What happens to products when a plan ends', 'dokan-lite' ),
                ],
                'animation'   => [ 'vendor-subscription', __( 'A vendor buys a monthly plan, and it renews every month.', 'dokan-lite' ) ],
                'docs'        => 'how-to-install-use-dokan-subscription',
            ],
            [
                'id'          => 'live_search',
                'kind'        => 'row',
                'subpage_id'  => 'marketplace',
                'title'       => __( 'Live Search', 'dokan-lite' ),
                'description' => __( 'Show matching products while customers type.', 'dokan-lite' ),
                'plan'        => $professional,
                'icon'        => 'live-search',
                'points'      => [
                    __( 'Results with the product image and price', 'dokan-lite' ),
                    __( 'A category menu beside the search box', 'dokan-lite' ),
                    __( 'Results in a suggestion box or right on the page', 'dokan-lite' ),
                ],
                'list_title'  => $what_you_get,
                'animation'   => [ 'live-search', __( 'Matching products appear while a customer types.', 'dokan-lite' ) ],
                'docs'        => 'how-to-install-configure-use-dokan-live-search',
            ],
            [
                'id'          => 'geolocation',
                'kind'        => 'row',
                'subpage_id'  => 'location',
                'priority'    => 200,
                'title'       => __( 'Geolocation', 'dokan-lite' ),
                'description' => __( 'Let customers find products and stores near them.', 'dokan-lite' ),
                'plan'        => $business,
                'icon'        => 'geolocation',
                'points'      => [
                    __( 'Map position: top, left or right', 'dokan-lite' ),
                    __( 'Search distance in kilometers or miles', 'dokan-lite' ),
                    __( 'Filters before the map', 'dokan-lite' ),
                    __( 'Default location and zoom level', 'dokan-lite' ),
                ],
                'animation'   => [ 'geolocation', __( 'A customer searches within 10 km and stores appear on a map.', 'dokan-lite' ) ],
                'docs'        => 'dokan-geolocation',
            ],
            [
                'id'          => 'live_chat',
                'kind'        => 'row',
                'section_id'  => 'store_contact_form_section',
                'after'       => 'store_contact_form_enabled',
                'title'       => __( 'Live Chat', 'dokan-lite' ),
                'description' => __( 'Let customers chat with a vendor before they buy.', 'dokan-lite' ),
                'plan'        => $business,
                'icon'        => 'live-chat',
                'points'      => [
                    __( 'Chat service: TalkJS, Tawk.to or WhatsApp', 'dokan-lite' ),
                    __( 'Chat button on the store page', 'dokan-lite' ),
                    __( 'Chat button position on product pages', 'dokan-lite' ),
                ],
                'animation'   => [ 'live-chat', __( 'A customer opens a chat on the store page and the vendor replies.', 'dokan-lite' ) ],
                'docs'        => 'dokan-live-chat',
            ],
            [
                'id'          => 'elementor',
                'kind'        => 'row',
                'section_id'  => 'store_template',
                'after'       => 'store_header_template',
                'title'       => __( 'Elementor', 'dokan-lite' ),
                'description' => __( 'Design your own store page with Elementor. Elementor Pro is also needed.', 'dokan-lite' ),
                'plan'        => $professional,
                'icon'        => 'elementor',
                'points'      => [
                    __( 'Place the store banner, name and products where you want', 'dokan-lite' ),
                    __( 'Add coupons, social links and a follow button', 'dokan-lite' ),
                    __( 'Edit the store page in the Elementor editor', 'dokan-lite' ),
                ],
                'list_title'  => $what_you_get,
                'animation'   => [ 'elementor', __( 'Store widgets are placed one by one to build a store page.', 'dokan-lite' ) ],
                'docs'        => 'elementor-dokan',
            ],
            [
                'id'          => 'vendor_import_export',
                'kind'        => 'row',
                'subpage_id'  => 'vendor_capabilities',
                'title'       => __( 'Vendor Import/Export', 'dokan-lite' ),
                'description' => __( 'Let vendors add or export many products at once with a CSV file.', 'dokan-lite' ),
                'plan'        => $business,
                'icon'        => 'export-import',
                'points'      => [
                    __( 'Vendors import products from a CSV file', 'dokan-lite' ),
                    __( 'They can update products they already have', 'dokan-lite' ),
                    __( 'They can export their products to a CSV file', 'dokan-lite' ),
                ],
                'list_title'  => $what_you_get,
                'animation'   => [ 'import-export', __( 'Products appear in a list as a CSV file is imported.', 'dokan-lite' ) ],
                'docs'        => 'how-to-install-and-use-dokan-exportimport-add',
            ],
            [
                'id'          => 'delivery_time',
                'kind'        => 'row',
                'subpage_id'  => 'shipment-setting-page',
                'priority'    => 100,
                'title'       => __( 'Delivery Time', 'dokan-lite' ),
                'description' => __( 'Let customers choose a delivery or pickup date and time at checkout.', 'dokan-lite' ),
                'plan'        => $starter,
                'icon'        => 'delivery-time',
                'points'      => [
                    __( 'Home delivery, store pickup or both', 'dokan-lite' ),
                    __( 'Delivery days and hours', 'dokan-lite' ),
                    __( 'How many orders each time slot can take', 'dokan-lite' ),
                    __( 'Whether vendors can change these for their own store', 'dokan-lite' ),
                ],
                'animation'   => [ 'delivery-time', __( 'A customer picks a delivery date and a time slot at checkout.', 'dokan-lite' ) ],
                'docs'        => 'dokan-delivery-time',
            ],
            [
                'id'          => 'vendor_support',
                'kind'        => 'row',
                'subpage_id'  => 'vendor_capabilities',
                'title'       => __( 'Vendor Support', 'dokan-lite' ),
                'description' => __( 'Let vendors send you support tickets from their dashboard.', 'dokan-lite' ),
                'plan'        => $starter,
                'icon'        => 'vendor-support',
                'points'      => [
                    __( 'Vendors open tickets from their own dashboard', 'dokan-lite' ),
                    __( 'You reply to all vendors in one place', 'dokan-lite' ),
                    __( 'Emails for new tickets and replies', 'dokan-lite' ),
                ],
                'list_title'  => $what_you_get,
                'video'       => [ 'tbkZaArPG_k', '2:41' ],
                'docs'        => 'vendor-support',
            ],
            [
                'id'          => 'store_category',
                'kind'        => 'setting',
                'section_id'  => 'marketplace_settings',
                'after'       => 'catalog_mode_hide_product_price',
                'title'       => __( 'Store Category', 'dokan-lite' ),
                'description' => __( 'Configure how store categories are handled in your marketplace.', 'dokan-lite' ),
                'plan'        => $starter,
                'choices'     => [
                    __( 'None', 'dokan-lite' ),
                    __( 'Single', 'dokan-lite' ),
                    __( 'Multiple', 'dokan-lite' ),
                ],
                'points'      => [
                    __( 'Give each store one category or several', 'dokan-lite' ),
                    __( 'Make your own list of store categories', 'dokan-lite' ),
                    __( 'Customers can filter the store list by category', 'dokan-lite' ),
                ],
                'list_title'  => $what_you_get,
                'animation'   => [ 'store-category', __( 'A customer picks a category and the store list shows only matching stores.', 'dokan-lite' ) ],
                'docs'        => 'https://dokan.co/docs/wordpress/all-vendors/store-category/',
            ],
            [
                'id'          => 'shipment',
                'kind'        => 'page',
                'subpage_id'  => 'shipment-setting-page',
                'priority'    => 200,
                'title'       => __( 'Shipment Tracking', 'dokan-lite' ),
                'description' => __( 'Let customers follow their order until it arrives.', 'dokan-lite' ),
                'plan'        => $starter,
                'points'      => [
                    __( 'Vendors add tracking details to each order', 'dokan-lite' ),
                    __( 'Choose the shipping companies vendors can use', 'dokan-lite' ),
                    __( 'Set your own shipping statuses', 'dokan-lite' ),
                    __( 'Let customers mark an order as received', 'dokan-lite' ),
                ],
                'animation'   => [ 'shipment-tracking', __( 'An order moves from processing to delivered, with its tracking number.', 'dokan-lite' ) ],
                'docs'        => 'https://dokan.co/docs/wordpress/settings/dokan-shipping-status/',
                'preview'     => self::shipment_preview(),
            ],
            [
                'id'          => 'social_onboarding',
                'kind'        => 'page',
                'subpage_id'  => 'vendor_social_onboarding',
                'title'       => __( 'Social Onboarding', 'dokan-lite' ),
                'description' => __( 'Let people sign up or log in with an account they already have.', 'dokan-lite' ),
                'plan'        => $starter,
                'points'      => [
                    __( 'Connect Facebook, X, Google, LinkedIn and Apple', 'dokan-lite' ),
                    __( 'Show the buttons on the login and registration forms', 'dokan-lite' ),
                    __( 'New people join as customers and can then become vendors', 'dokan-lite' ),
                ],
                'animation'   => [ 'social-onboarding', __( 'A person clicks the Google button on the registration form and is signed in.', 'dokan-lite' ) ],
                'docs'        => 'https://dokan.co/docs/wordpress/settings/dokan-social-login/',
                'preview'     => self::social_onboarding_preview(),
            ],
            [
                'id'          => 'email_verification',
                'kind'        => 'page',
                'subpage_id'  => 'email-verification-page',
                'title'       => __( 'Email Verification', 'dokan-lite' ),
                'description' => __( 'Ask new people to confirm their email before they log in.', 'dokan-lite' ),
                'plan'        => $starter,
                'points'      => [
                    __( 'Send a confirmation email after registration', 'dokan-lite' ),
                    __( 'Block login until the email is confirmed', 'dokan-lite' ),
                    __( 'Write your own registration and login notices', 'dokan-lite' ),
                ],
                'animation'   => [ 'email-verification', __( 'A new person confirms their email from a message and can then log in.', 'dokan-lite' ) ],
                'docs'        => '',
                'preview'     => self::email_verification_preview(),
            ],
            [
                'id'          => 'color_customizer',
                'kind'        => 'page',
                'subpage_id'  => 'dashboard-color-customizer-page',
                'title'       => __( 'Color Customizer', 'dokan-lite' ),
                'description' => __( 'Match the vendor dashboard to your brand colors.', 'dokan-lite' ),
                'plan'        => $starter,
                'points'      => [
                    __( 'Pick a ready-made color palette', 'dokan-lite' ),
                    __( 'Or choose your own colors', 'dokan-lite' ),
                    __( 'Change the menu, buttons and links', 'dokan-lite' ),
                ],
                'animation'   => [ 'color-customizer', __( 'The vendor dashboard changes from purple to blue when another palette is picked.', 'dokan-lite' ) ],
                'docs'        => 'color-scheme',
                'preview'     => self::color_customizer_preview(),
            ],
            [
                'id'          => 'vendor_verification',
                'kind'        => 'page',
                'subpage_id'  => 'vendor-verification-page',
                'title'       => __( 'Vendor Verification', 'dokan-lite' ),
                'description' => __( 'Check a vendor\'s ID and address before they sell.', 'dokan-lite' ),
                'plan'        => $professional,
                'points'      => [
                    __( 'Ask for an ID, proof of address or company papers', 'dokan-lite' ),
                    __( 'Let vendors connect Facebook, X, Google or LinkedIn', 'dokan-lite' ),
                    __( 'Show a verified icon on approved stores', 'dokan-lite' ),
                ],
                'animation'   => [ 'vendor-verification', __( 'The admin approves a vendor ID and the store gets a verified icon.', 'dokan-lite' ) ],
                'docs'        => 'dokan-seller-verification-admin-settings',
                'preview'     => self::vendor_verification_preview(),
            ],
        ];
    }

    /**
     * Pages and subpages Lite does not have, with the ids and places they have in Pro.
     *
     * @since DOKAN_SINCE
     *
     * @return array<int, array<string, mixed>>
     */
    public static function shells(): array {
        return [
            [
                'id'          => 'vendor_social_onboarding',
                'type'        => 'subpage',
                'page_id'     => 'vendor',
                'title'       => __( 'Social Onboarding', 'dokan-lite' ),
                'description' => __( 'Define settings to allow vendors to use their social profiles to register or log in to the marketplace.', 'dokan-lite' ),
                'priority'    => 200,
            ],
            [
                'id'       => 'verification',
                'type'     => 'page',
                'title'    => __( 'Verification', 'dokan-lite' ),
                'icon'     => 'Shield',
                'priority' => 500,
            ],
            [
                'id'       => 'vendor-verification-page',
                'type'     => 'subpage',
                'page_id'  => 'verification',
                'title'    => __( 'Vendor Verification', 'dokan-lite' ),
                'priority' => 100,
            ],
            [
                'id'       => 'email-verification-page',
                'type'     => 'subpage',
                'page_id'  => 'verification',
                'title'    => __( 'Email Verification', 'dokan-lite' ),
                'priority' => 200,
            ],
            [
                'id'          => 'dashboard-color-customizer-page',
                'type'        => 'subpage',
                'page_id'     => 'appearance',
                'title'       => __( 'Color Customizer', 'dokan-lite' ),
                'description' => __( 'Customize the colors and appearance of vendor dashboards to match your brand.', 'dokan-lite' ),
                'priority'    => 200,
            ],
            [
                'id'       => 'shipment',
                'type'     => 'page',
                'title'    => __( 'Shipment', 'dokan-lite' ),
                'icon'     => 'Truck',
                'priority' => 800,
            ],
            [
                'id'       => 'shipment-setting-page',
                'type'     => 'subpage',
                'page_id'  => 'shipment',
                'title'    => __( 'Shipment Settings', 'dokan-lite' ),
                'priority' => 100,
            ],
        ];
    }

    /**
     * Pro pages shown in the Dokan menu, after Vendors.
     *
     * @since DOKAN_SINCE
     *
     * @return array<string, array<string, mixed>>
     */
    public static function menu_items(): array {
        $starter         = __( 'Starter', 'dokan-lite' );
        $what_you_can_do = __( 'What you can do', 'dokan-lite' );

        return [
            'refunds' => [
                'title'       => __( 'Refunds', 'dokan-lite' ),
                'description' => __( 'Review the refund requests your vendors send you.', 'dokan-lite' ),
                'plan'        => $starter,
                'points'      => [
                    __( 'Approve or cancel each request', 'dokan-lite' ),
                    __( 'See the order, vendor, amount and reason in one list', 'dokan-lite' ),
                ],
                'list_title'  => $what_you_can_do,
                'picture'     => 'refunds',
                'docs'        => 'https://dokan.co/docs/wordpress/refund/',
            ],
            'reports' => [
                'title'       => __( 'Reports', 'dokan-lite' ),
                'description' => __( 'See what your marketplace sells and earns.', 'dokan-lite' ),
                'plan'        => $starter,
                'points'      => [
                    __( 'Compare sales and commission by month, year or vendor', 'dokan-lite' ),
                    __( 'See what you and the vendor earned on each order', 'dokan-lite' ),
                    __( 'Export the order log', 'dokan-lite' ),
                ],
                'list_title'  => $what_you_can_do,
                'video'       => [ '9sNqLRSD5vs', '4:15' ],
                'docs'        => 'https://dokan.co/docs/wordpress/earning-reports/reports/',
            ],
        ];
    }

    /**
     * Payment services that pay vendors automatically, with the one that fits the store's currency first.
     *
     * @since DOKAN_SINCE
     *
     * @return array<int, array<string, string>>
     */
    public static function payout_methods(): array {
        $logos        = DOKAN_PLUGIN_ASSEST . '/images/';
        $professional = __( 'Professional', 'dokan-lite' );
        $methods      = [
            'stripe'   => [
                'name' => 'Stripe',
                'logo' => $logos . 'admin-settings-icons/transaction/stripe.svg',
                'plan' => $professional,
                'docs' => 'dokan-stripe-express-module',
            ],
            'paypal'   => [
                'name' => 'PayPal',
                'logo' => $logos . 'admin-settings-icons/transaction/paypal.svg',
                'plan' => __( 'Business', 'dokan-lite' ),
                'docs' => 'paypal-marketplace',
            ],
            'mangopay' => [
                'name' => 'MangoPay',
                'logo' => $logos . 'modules/mangopay.svg',
                'plan' => $professional,
                'docs' => 'dokan-mangopay',
            ],
            'razorpay' => [
                'name' => 'Razorpay',
                'logo' => $logos . 'admin-settings-icons/transaction/razorpay.svg',
                'plan' => $professional,
                'docs' => 'dokan-razorpay',
            ],
            'paystack' => [
                'name' => 'Paystack',
                'logo' => $logos . 'admin-settings-icons/transaction/paystack.svg',
                'plan' => $professional,
                'docs' => 'paystack',
            ],
        ];

        $currency = get_woocommerce_currency();
        $first    = 'stripe';

        if ( 'INR' === $currency ) {
            $first = 'razorpay';
        } elseif ( in_array( $currency, [ 'NGN', 'GHS', 'KES', 'ZAR', 'XOF', 'EGP', 'RWF' ], true ) ) {
            $first = 'paystack';
        }

        return array_values( array_merge( [ $first => $methods[ $first ] ], $methods ) );
    }

    /**
     * Background of the Shipment Tracking preview.
     *
     * @since DOKAN_SINCE
     *
     * @return array<int, array<string, mixed>>
     */
    protected static function shipment_preview(): array {
        $providers = [
            self::switch_field( 'DHL', '', true ),
            self::switch_field( 'DPD', '', true ),
            self::switch_field( 'FedEx', '', true ),
            self::switch_field( 'UPS', '', true ),
            self::switch_field( 'USPS', '', true ),
            self::switch_field( 'Australia Post', '', false ),
            self::switch_field( 'Canada Post', '', false ),
            self::switch_field( 'Royal Mail', '', false ),
        ];

        return self::build_preview(
            'shipment',
            [
                [
                    'fields' => [
                        self::switch_field( __( 'Allow Shipment Tracking', 'dokan-lite' ), __( 'Allow vendors to provide tracking information for customer orders.', 'dokan-lite' ), true ),
                        self::switch_field( __( 'Allow Mark as Received', 'dokan-lite' ), __( 'Permit customers to confirm delivery completion.', 'dokan-lite' ), true ),
                    ],
                ],
                [
                    'title'       => __( 'Shipping Providers', 'dokan-lite' ),
                    'description' => __( 'Select shipping providers that vendors can offer to customers.', 'dokan-lite' ),
                    'fields'      => $providers,
                ],
                [
                    'title'       => __( 'Shipping Status', 'dokan-lite' ),
                    'description' => __( 'Define shipping statuses that vendors can use to update customers.', 'dokan-lite' ),
                    'fields'      => [
                        [
                            'variant'   => 'repeater',
                            'addable'   => false,
                            'deletable' => false,
                            'value'     => [
                                [
                                    'id'    => 'processing',
                                    'title' => __( 'Processing', 'dokan-lite' ),
                                ],
                                [
                                    'id'    => 'ready_for_pickup',
                                    'title' => __( 'Ready for Pickup', 'dokan-lite' ),
                                ],
                                [
                                    'id'    => 'on_the_way',
                                    'title' => __( 'On the way', 'dokan-lite' ),
                                ],
                                [
                                    'id'    => 'delivered',
                                    'title' => __( 'Delivered', 'dokan-lite' ),
                                ],
                            ],
                        ],
                    ],
                ],
            ]
        );
    }

    /**
     * Background of the Social Onboarding preview.
     *
     * @since DOKAN_SINCE
     *
     * @return array<int, array<string, mixed>>
     */
    protected static function social_onboarding_preview(): array {
        $icons     = DOKAN_PLUGIN_ASSEST . '/images/admin-settings-icons/social-onboarding/';
        $providers = [
            'facebook'  => 'Facebook',
            'x-twitter' => 'X',
            'google'    => 'Google',
            'linkedin'  => 'LinkedIn',
            'apple'     => 'Apple',
        ];
        $fields    = [
            self::switch_field(
                __( 'Social Login', 'dokan-lite' ),
                __( 'Enabling this will add Social Icons under registration form to allow users to login or register using Social Profiles.', 'dokan-lite' ),
                true
            ),
        ];

        foreach ( $providers as $icon => $name ) {
            $fields[] = [
                'variant'     => 'collapsible_switch',
                /* translators: %s: social network */
                'title'       => sprintf( __( 'Connect to %s', 'dokan-lite' ), $name ),
                /* translators: %s: social network */
                'description' => sprintf( __( 'Configure your %s API settings.', 'dokan-lite' ), $name ),
                'image_url'   => $icons . $icon . '.svg',
                'value'       => true,
            ];
        }

        return self::build_preview( 'social_onboarding', [ [ 'fields' => $fields ] ] );
    }

    /**
     * Background of the Email Verification preview.
     *
     * @since DOKAN_SINCE
     *
     * @return array<int, array<string, mixed>>
     */
    protected static function email_verification_preview(): array {
        $notice = __( 'Please check your email and complete email verification to login.', 'dokan-lite' );

        return self::build_preview(
            'email_verification',
            [
                [
                    'fields' => [
                        self::switch_field(
                            __( 'Email Verification', 'dokan-lite' ),
                            __( 'Requiring email verification after registration helps reduce fraudulent accounts.', 'dokan-lite' ),
                            true
                        ),
                    ],
                ],
                [
                    'fields' => [
                        [
                            'variant' => 'textarea',
                            'title'   => __( 'Registration Notice', 'dokan-lite' ),
                            'value'   => $notice,
                        ],
                    ],
                ],
                [
                    'fields' => [
                        [
                            'variant' => 'textarea',
                            'title'   => __( 'Login Notice', 'dokan-lite' ),
                            'value'   => $notice,
                        ],
                    ],
                ],
            ]
        );
    }

    /**
     * Background of the Vendor Verification preview.
     *
     * @since DOKAN_SINCE
     *
     * @return array<int, array<string, mixed>>
     */
    protected static function vendor_verification_preview(): array {
        return self::build_preview(
            'vendor_verification',
            [
                [
                    'fields' => [
                        [
                            'variant'     => 'select',
                            'title'       => __( 'Verified Icon', 'dokan-lite' ),
                            'description' => __( 'Select an icon to display for verified vendors.', 'dokan-lite' ),
                            'value'       => 'check_circle_solid',
                            'options'     => [
                                [
                                    'label' => __( 'Check Circle (Solid)', 'dokan-lite' ),
                                    'value' => 'check_circle_solid',
                                ],
                            ],
                        ],
                    ],
                ],
                [
                    'fields' => [
                        self::switch_field( __( 'Passport', 'dokan-lite' ), __( 'Upload a scanned copy or photo of your valid passport.', 'dokan-lite' ), true ),
                        self::switch_field( __( 'National ID', 'dokan-lite' ), __( 'Please upload a scanned copy or photo of your national identification card.', 'dokan-lite' ), true ),
                        self::switch_field( __( 'Driving License', 'dokan-lite' ), __( 'Please upload a scanned copy or photo of your driving license.', 'dokan-lite' ), true ),
                        self::switch_field( __( 'Address', 'dokan-lite' ), __( 'Upload a document file with your address. Make sure the document with the address is up-to-date.', 'dokan-lite' ), true ),
                        self::switch_field( __( 'Company', 'dokan-lite' ), __( 'Upload your company\'s registration documents.', 'dokan-lite' ), true ),
                        [
                            'variant'      => 'pro_preview_action',
                            'title'        => __( 'New Verification Method', 'dokan-lite' ),
                            'description'  => __( 'Create a new way for your vendors to verify their accounts.', 'dokan-lite' ),
                            'button_label' => __( '+ Add New', 'dokan-lite' ),
                        ],
                    ],
                ],
                [
                    'title'       => __( 'Social Connect', 'dokan-lite' ),
                    'description' => __( 'You can authenticate your vendors by authorizing vendors to connect their social profiles to their storefront.', 'dokan-lite' ),
                    'fields'      => [
                        self::switch_field( 'Facebook', __( 'Configure your Facebook API settings to let vendors verify with Facebook.', 'dokan-lite' ), false ),
                        self::switch_field( 'X (Twitter)', __( 'Configure your X (Twitter) API settings to let vendors verify with X.', 'dokan-lite' ), false ),
                        self::switch_field( 'Google', __( 'Configure your Google API settings to let vendors verify with Google.', 'dokan-lite' ), false ),
                        self::switch_field( 'LinkedIn', __( 'Configure your LinkedIn API settings to let vendors verify with LinkedIn.', 'dokan-lite' ), false ),
                    ],
                ],
            ]
        );
    }

    /**
     * Background of the Color Customizer preview.
     *
     * @since DOKAN_SINCE
     *
     * @return array<int, array<string, mixed>>
     */
    protected static function color_customizer_preview(): array {
        return self::build_preview(
            'color_customizer',
            [
                [
                    'title'       => __( 'Store Colors', 'dokan-lite' ),
                    'description' => __( 'Select a color palette for your store.', 'dokan-lite' ),
                    'fields'      => [
                        [
                            'variant'            => 'pro_preview_color_customizer',
                            'template_label'     => __( 'Pre-defined Color Palette', 'dokan-lite' ),
                            'template_text'      => __( 'By choosing anyone from these color palettes to colorize your vendor dashboard; it\'s a time saving tool.', 'dokan-lite' ),
                            'custom_label'       => __( 'Custom Color Palette', 'dokan-lite' ),
                            'custom_text'        => __( 'You can color your vendor dashboard by choosing any color as your brand identity or as your wish.', 'dokan-lite' ),
                            'preview_label'      => __( 'Preview', 'dokan-lite' ),
                            'dashboard_mock_url' => DOKAN_PLUGIN_ASSEST . '/images/pro-preview/pictures/color-customizer-dashboard.svg',
                            'palettes'           => [
                                [
                                    'title'  => __( 'Purple Pulse', 'dokan-lite' ),
                                    'colors' => [ '#322067', '#7047EB', '#DACEFF82', '#502BBF' ],
                                ],
                                [
                                    'title'  => __( 'Majestic Orange', 'dokan-lite' ),
                                    'colors' => [ '#1B233B', '#F05025', '#FFCBBC', '#DD3B0F' ],
                                ],
                                [
                                    'title'  => __( 'Petal Party', 'dokan-lite' ),
                                    'colors' => [ '#870A30', '#D43790', '#F4BECF', '#C33385' ],
                                ],
                                [
                                    'title'  => __( 'Pinky', 'dokan-lite' ),
                                    'colors' => [ '#B52E5F', '#FF0080', '#FFCAE4', '#FF21E1' ],
                                ],
                                [
                                    'title'  => __( 'Ocean', 'dokan-lite' ),
                                    'colors' => [ '#38748C', '#34ABDB', '#C6EFFF', '#2FA3D1' ],
                                ],
                                [
                                    'title'  => __( 'Sweety', 'dokan-lite' ),
                                    'colors' => [ '#FB4570', '#C61740', '#FFC8D5', '#FB4570' ],
                                ],
                                [
                                    'title'  => __( 'Summer Splash', 'dokan-lite' ),
                                    'colors' => [ '#29A0B1', '#167D7F', '#BDECF2', '#228D9C' ],
                                ],
                                [
                                    'title'  => __( 'Tree', 'dokan-lite' ),
                                    'colors' => [ '#1BAC9E', '#167067', '#ABF5EE', '#1CB6A7' ],
                                ],
                            ],
                        ],
                    ],
                ],
            ]
        );
    }

    /**
     * A switch row for a preview background.
     *
     * @since DOKAN_SINCE
     *
     * @param string $title       Row title.
     * @param string $description Row description.
     * @param bool   $on          Whether the switch is drawn as on.
     *
     * @return array<string, mixed>
     */
    protected static function switch_field( string $title, string $description, bool $on ): array {
        return [
            'variant'     => 'switch',
            'title'       => $title,
            'description' => $description,
            'value'       => $on,
        ];
    }

    /**
     * Turns sections and their fields into the flat element list the settings screen draws.
     *
     * @since DOKAN_SINCE
     *
     * @param string                           $feature_id Feature the background belongs to.
     * @param array<int, array<string, mixed>> $sections   Sections, each with its `fields`.
     *
     * @return array<int, array<string, mixed>>
     */
    protected static function build_preview( string $feature_id, array $sections ): array {
        $root     = 'pro_preview_' . $feature_id . '_root';
        $elements = [
            [
                'id'   => $root,
                'type' => 'page',
            ],
        ];

        foreach ( $sections as $section_index => $section ) {
            $section_id = $root . '_section_' . $section_index;
            $fields     = $section['fields'];
            unset( $section['fields'] );

            $elements[] = array_merge(
                [
                    'id'      => $section_id,
                    'type'    => 'section',
                    'page_id' => $root,
                ],
                $section
            );

            foreach ( $fields as $field_index => $field ) {
                $elements[] = array_merge(
                    [
                        'id'         => $section_id . '_field_' . $field_index,
                        'type'       => 'field',
                        'section_id' => $section_id,
                        'disabled'   => true,
                    ],
                    $field
                );
            }
        }

        return $elements;
    }
}
