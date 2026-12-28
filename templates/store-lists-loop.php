<?php
/**
 * The template for displaying the store listing loop
 *
 * This template can be overridden by copying it to yourtheme/dokan/store-lists-loop.php
 *
 * HOWEVER, on occasion WooCommerce will need to update template files and you
 * (the theme developer) will need to copy the new files to your theme to
 * maintain compatibility. We try to do this as little as possible, but it does
 * happen. When this occurs the version of the template file will be bumped and
 * the readme will list any important changes.
 *
 * Note for overrides: the store list block passes its card settings through
 * $args. A copy of this template that predates them keeps working, but it renders
 * every card element and silently ignores those block settings.
 *
 * @see     https://docs.woocommerce.com/document/template-structure/
 * @package Dokan/Templates
 * @version 5.3.7
 *
 * @var array $sellers Seller query result.
 * @var int   $per_row Cards per row.
 * @var array $args    Optional card display overrides, see the defaults below.
 */

defined( 'ABSPATH' ) || exit;

// Only the store listing block passes these; every other caller gets the full card.
$card = wp_parse_args(
    isset( $args ) ? $args : [],
    [
        'show_avatar'        => true,
        'show_featured'      => true,
        'show_open_close'    => true,
        'show_rating'        => true,
        'show_address'       => true,
        'show_phone'         => true,
        'default_store_name' => '',
        // Text and icon overrides; empty keeps today's wording and icons.
        'featured_text'      => '',
        'open_text'          => '',
        'closed_text'        => '',
        'visit_store_text'   => '',
        'no_vendor_text'     => '',
        'prev_text'          => '',
        'next_text'          => '',
        'phone_icon'         => 'fas fa-phone-alt',
        'address_icon'       => '',
        'address_label'      => '',
    ]
);

$featured_text    = \WeDevs\Dokan\Blocks\Styles::text( $card['featured_text'], __( 'Featured', 'dokan-lite' ) );
$open_text        = \WeDevs\Dokan\Blocks\Styles::text( $card['open_text'], __( 'Open', 'dokan-lite' ) );
$closed_text      = \WeDevs\Dokan\Blocks\Styles::text( $card['closed_text'], __( 'Closed', 'dokan-lite' ) );
$visit_store_text = \WeDevs\Dokan\Blocks\Styles::text( $card['visit_store_text'], __( 'Visit Store', 'dokan-lite' ) );
$no_vendor_text   = \WeDevs\Dokan\Blocks\Styles::text( $card['no_vendor_text'], __( 'No vendor found!', 'dokan-lite' ) );
$prev_text        = \WeDevs\Dokan\Blocks\Styles::text( $card['prev_text'], __( '&larr; Previous', 'dokan-lite' ) );
$next_text        = \WeDevs\Dokan\Blocks\Styles::text( $card['next_text'], __( 'Next &rarr;', 'dokan-lite' ) );
?>
<div id="dokan-seller-listing-wrap" class="grid-view">
    <div class="seller-listing-content">
        <?php if ( $sellers['users'] ) : ?>
            <ul class="dokan-seller-wrap">
                <?php
                foreach ( $sellers['users'] as $seller ) {
                    $vendor                   = dokan()->vendor->get( $seller->ID );
                    $store_name               = $vendor->get_shop_name();
                    $store_name               = '' !== $store_name ? $store_name : $card['default_store_name'];
                    $store_url                = $vendor->get_shop_url();
                    // Uncached per-card SQL, so it is only paid for when the stars are shown.
                    $store_rating             = $card['show_rating'] ? $vendor->get_rating() : [
						'rating' => 0,
						'count' => 0,
					];
                    $is_store_featured        = $vendor->is_featured();
                    $store_phone              = $vendor->get_phone();
                    $store_info               = dokan_get_store_info( $seller->ID );
                    $store_address            = dokan_get_seller_short_address( $seller->ID );
                    $store_banner_url         = $vendor->get_banner();
                    $banner_id                = $vendor->get_banner_id();
                    $banner_image_alt         = $banner_id ? get_post_meta( $banner_id, '_wp_attachment_image_alt', true ) : '';
                    $store_banner_alt         = ! empty( $banner_image_alt ) ? $banner_image_alt : $store_name;
                    $show_store_open_close    = dokan_get_option( 'store_open_close', 'dokan_appearance', 'on' );
                    $dokan_store_time_enabled = isset( $store_info['dokan_store_time_enabled'] ) ? $store_info['dokan_store_time_enabled'] : '';
                    $store_open_close_visible = $card['show_open_close'] && 'on' === $show_store_open_close && 'yes' === $dokan_store_time_enabled;
                    $store_open_is_on         = ( $store_open_close_visible && ! $is_store_featured ) ? 'store_open_is_on' : '';
                    ?>

                    <li class="dokan-single-seller woocommerce coloum-<?php echo esc_attr( $per_row ); ?>">
                        <div class="store-wrapper">
                            <div class="store-header">
                                <div class="store-banner">
                                    <a href="<?php echo esc_url( $store_url ); ?>">
                                        <img src="<?php echo is_array( $store_banner_url ) ? esc_url( $store_banner_url[0] ) : esc_url( $store_banner_url ); ?>" alt="<?php echo esc_attr( $store_banner_alt ); ?>">
                                    </a>
                                </div>
                            </div>

                            <div class="store-content">
                                <div class="store-data-container">
                                    <div class="featured-favourite">
                                        <?php if ( $is_store_featured && $card['show_featured'] ) : ?>
                                            <div class="featured-label"><?php echo esc_html( $featured_text ); ?></div>
                                        <?php endif ?>

                                        <?php do_action( 'dokan_seller_listing_after_featured', $seller, $store_info ); ?>
                                    </div>
                                    <?php if ( $store_open_close_visible ) : ?>
                                        <?php if ( dokan_is_store_open( $seller->ID ) ) { ?>
                                            <span class="dokan-store-is-open-close-status dokan-store-is-open-status" title="<?php esc_attr_e( 'Store is Open', 'dokan-lite' ); ?>"><?php echo esc_html( $open_text ); ?></span>
                                        <?php } else { ?>
                                            <span class="dokan-store-is-open-close-status dokan-store-is-closed-status" title="<?php esc_attr_e( 'Store is Closed', 'dokan-lite' ); ?>"><?php echo esc_html( $closed_text ); ?></span>
                                        <?php } ?>
                                    <?php endif ?>

                                    <div class="store-data <?php echo esc_attr( $store_open_is_on ); ?>">
                                        <h2><a href="<?php echo esc_attr( $store_url ); ?>"><?php echo esc_html( $store_name ); ?></a> <?php do_action( 'dokan_store_list_loop_after_store_name', $vendor ); ?></h2>

                                        <?php if ( $card['show_rating'] && ! empty( $store_rating['count'] ) ) : ?>
                                            <div class="dokan-seller-rating"
                                                title="
                                                <?php
                                                    printf(
                                                        // translators: 1) seller rating
                                                        esc_attr__( 'Rated %s out of 5', 'dokan-lite' ), esc_html( number_format_i18n( $store_rating['rating'], 2 ) )
                                                    );
                                                ?>
                                                ">
                                                <?php echo wp_kses_post( dokan_generate_ratings( $store_rating['rating'], 5 ) ); ?>
                                                <p class="rating">
                                                    <?php
                                                    printf(
                                                        // translators: 1) seller rating
                                                        esc_html__( '%s out of 5', 'dokan-lite' ), esc_html( number_format_i18n( $store_rating['rating'], 2 ) )
                                                    );
                                                    ?>
                                                </p>
                                            </div>
                                        <?php endif ?>

                                        <?php if ( $card['show_address'] && ! dokan_is_vendor_info_hidden( 'address' ) && $store_address ) : ?>
                                            <?php
                                            $allowed_tags = [
                                                'span' => [
                                                    'class' => [],
                                                ],
                                                'br'   => [],
                                            ];

                                            // Built first so the paragraph holds no stray whitespace; list view shows it inline.
                                            $address_html  = '' !== $card['address_icon'] ? '<i class="' . esc_attr( $card['address_icon'] ) . '" aria-hidden="true"></i>' : '';
                                            $address_html .= '' !== $card['address_label'] ? '<span class="store-address-label">' . esc_html( $card['address_label'] ) . '</span>' : '';
                                            $address_html .= wp_kses( $store_address, $allowed_tags );
                                            ?>
                                            <p class="store-address<?php echo '' !== $card['address_icon'] ? ' has-address-icon' : ''; ?>"><?php echo $address_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each part is escaped above. ?></p>
                                        <?php endif ?>

                                        <?php if ( $card['show_phone'] && ! dokan_is_vendor_info_hidden( 'phone' ) && $store_phone ) { ?>
                                            <?php $phone_html = ( '' !== $card['phone_icon'] ? '<i class="' . esc_attr( $card['phone_icon'] ) . '" aria-hidden="true"></i> ' : '' ) . esc_html( $store_phone ); ?>
                                            <p class="store-phone"><?php echo $phone_html; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each part is escaped above. ?></p>
                                        <?php } ?>

                                        <?php do_action( 'dokan_seller_listing_after_store_data', $seller, $store_info ); ?>
                                    </div>
                                </div>
                            </div>

                            <div class="store-footer">
                                <?php if ( $card['show_avatar'] ) : ?>
                                    <div class="seller-avatar">
                                        <a href="<?php echo esc_url( $store_url ); ?>">
                                            <img src="<?php echo esc_url( $vendor->get_avatar() ); ?>"
                                                alt="<?php echo esc_attr( $store_name ); ?>"
                                                size="150" />
                                        </a>
                                    </div>
                                <?php endif; ?>
                                <a href="<?php echo esc_url( $store_url ); ?>" title="<?php echo esc_attr( $visit_store_text ); ?>" aria-label="<?php echo esc_attr( $visit_store_text ); ?>">
                                    <span class="dashicons dashicons-arrow-right-alt2 dokan-btn-theme dokan-btn-round"></span>
                                </a>
                                <?php do_action( 'dokan_seller_listing_footer_content', $seller, $store_info ); ?>
                            </div>
                        </div>
                    </li>

                <?php } ?>
                <div class="dokan-clearfix"></div>
            </ul> <!-- .dokan-seller-wrap -->

            <?php
            $user_count   = $sellers['count'];
            $num_of_pages = ceil( $user_count / $limit );

            if ( $num_of_pages > 1 ) {
                echo '<div class="pagination-container clearfix">';

                $pagination_args = [
                    'current'   => $paged,
                    'total'     => $num_of_pages,
                    'base'      => $pagination_base,
                    'type'      => 'array',
                    'prev_text' => $prev_text,
                    'next_text' => $next_text,
                ];

                if ( ! empty( $search_query ) ) {
                    $pagination_args['add_args'] = [
                        'dokan_seller_search' => $search_query,
                    ];
                }

                $page_links = paginate_links( $pagination_args );

                if ( $page_links ) {
                    $pagination_links = '<div class="pagination-wrap">';
                    $pagination_links .= '<ul class="pagination"><li>';
                    $pagination_links .= join( "</li>\n\t<li>", $page_links );
                    $pagination_links .= "</li>\n</ul>\n";
                    $pagination_links .= '</div>';

                    // The links repeat the request's query string, so square brackets in them are percent-encoded to stay plain text.
                    $pagination_links = strtr(
                        wp_kses_post( $pagination_links ),
                        [
                            '['     => '%5B',
                            ']'     => '%5D',
                            // The same brackets as HTML entities, which WordPress turns back into brackets.
                            '&#91;' => '%5B',
                            '&#93;' => '%5D',
                        ]
                    );

                    echo $pagination_links; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped by wp_kses_post() above.
                }

                echo '</div>';
            }
            ?>

        <?php else : ?>
            <p class="dokan-error"><?php echo esc_html( $no_vendor_text ); ?></p>
        <?php endif; ?>
    </div>
</div>
