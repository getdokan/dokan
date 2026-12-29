<?php

namespace WeDevs\Dokan\DummyData;

use \WP_Error;
use \WP_Query;

defined( 'ABSPATH' ) || exit;

/**
 * Include dependencies.
 *
 * @since 3.6.2
 */
if ( ! class_exists( 'WC_Product_Importer', false ) ) {
    include_once WC_ABSPATH . 'includes/import/abstract-wc-product-importer.php';
}

if ( ! function_exists( 'wp_delete_user' ) ) {
    require_once ABSPATH . 'wp-admin/includes/user.php';
}

/**
 * Dokan dummy data importer class.
 *
 * @since 3.6.2
 */
class Importer extends \WC_Product_Importer {

    /**
     * User meta marking an account the importer created itself.
     *
     * @since DOKAN_SINCE
     */
    private const CREATED_META_KEY = 'dokan_dummy_data_created';

    /**
     * Vendor emails in assets/dummy-data/dokan_dummy_data.csv, the same in every release that shipped it.
     *
     * @since DOKAN_SINCE
     */
    private const BUNDLED_VENDOR_EMAILS = [
        'dummy_store1@dokan.com',
        'dummy_store2@dokan.com',
        'dummy_store3@dokan.com',
        'dummy_store4@dokan.com',
        'dummy_store5@dokan.com',
    ];

    /**
     * Products, vendors or orders handled per query while clearing.
     *
     * @since DOKAN_SINCE
     */
    private const CLEAR_BATCH_SIZE = 50;

    /**
     * Created or existing vendor id
     *
     * @var int
     */
    private $vendor_id = null;

    public function __construct() {
        add_action( 'dokan_clear_dummy_data_vendor_orders', [ $this, 'delete_dummy_vendor_orders' ] );
    }

    /**
     * Create and return dummy vendor or if exists return the existing vendor
     *
     * @since 3.6.2
     *
     * @param array $data
     *
     * @return \WeDevs\Dokan\Vendor\Vendor|WP_Error Error when the vendor cannot be created, or the name belongs to an account the importer did not create.
     */
    public function create_dummy_vendor( $data ) {
        $data['name']                    = isset( $data['name'] ) ? sanitize_text_field( $data['name'] ) : '';
        $data['featured']                = isset( $data['featured'] ) ? sanitize_text_field( $data['featured'] ) : '';
        $data['description']             = isset( $data['description'] ) ? sanitize_text_field( $data['description'] ) : '';
        $data['email']                   = isset( $data['email'] ) ? sanitize_text_field( $data['email'] ) : '';
        $data['user_pass']               = isset( $data['user_pass'] ) ? sanitize_text_field( $data['user_pass'] ) : '';
        $data['store_name']              = isset( $data['store_name'] ) ? sanitize_text_field( $data['store_name'] ) : '';
        $data['user_login']              = $data['store_name'];
        $data['social']                  = isset( $data['social'] ) ? json_decode( sanitize_text_field( $data['social'] ), true ) : [];
        $data['payment']                 = isset( $data['payment'] ) ? json_decode( sanitize_text_field( $data['payment'] ), true ) : [];
        $data['phone']                   = isset( $data['phone'] ) ? sanitize_text_field( $data['phone'] ) : '';
        $data['show_email']              = isset( $data['show_email'] ) ? sanitize_text_field( $data['show_email'] ) : '';
        $data['address']                 = isset( $data['address'] ) ? json_decode( sanitize_text_field( $data['address'] ), true ) : [];
        $data['location']                = isset( $data['location'] ) ? sanitize_text_field( $data['location'] ) : '';
        $data['banner']                  = isset( $data['banner'] ) ? sanitize_text_field( $data['banner'] ) : '';
        $data['icon']                    = isset( $data['icon'] ) ? sanitize_text_field( $data['icon'] ) : '';
        $data['gravatar']                = isset( $data['gravatar'] ) ? sanitize_text_field( $data['gravatar'] ) : '';
        $data['show_more_tpab']          = isset( $data['show_more_tpab'] ) ? sanitize_text_field( $data['show_more_tpab'] ) : '';
        $data['show_ppp']                = isset( $data['show_ppp'] ) ? sanitize_text_field( $data['show_ppp'] ) : '';
        $data['enable_tnc']              = isset( $data['enable_tnc'] ) ? sanitize_text_field( $data['enable_tnc'] ) : '';
        $data['store_tnc']               = isset( $data['store_tnc'] ) ? sanitize_text_field( $data['store_tnc'] ) : '';
        $data['show_min_order_discount'] = isset( $data['show_min_order_discount'] ) ? sanitize_text_field( $data['show_min_order_discount'] ) : '';
        $data['store_seo']               = isset( $data['store_seo'] ) ? json_decode( sanitize_text_field( $data['store_seo'] ), true ) : '';
        $data['dokan_store_time']        = isset( $data['dokan_store_time'] ) ? json_decode( sanitize_text_field( $data['dokan_store_time'] ), true ) : [];
        $data['enabled']                 = isset( $data['enabled'] ) ? sanitize_text_field( $data['enabled'] ) : '';
        $data['trusted']                 = isset( $data['trusted'] ) ? sanitize_text_field( $data['trusted'] ) : '';

        // wp_insert_user() stores the strictly sanitized login, so look the account up by the same value.
        $existing_user = get_user_by( 'login', sanitize_user( $data['user_login'], true ) );

        if ( $existing_user ) {
            if ( $this->is_dummy_vendor( $existing_user ) ) {
                return dokan()->vendor->get( $existing_user );
            }

            return $this->get_vendor_error(
                $data['store_name'],
                __( 'a user with this username already exists and is not a dummy vendor.', 'dokan-lite' )
            );
        }

        $vendor = dokan()->vendor->create( $data );

        if ( is_wp_error( $vendor ) ) {
            return $this->get_vendor_error( $data['store_name'], $vendor->get_error_message() );
        }

        add_user_meta( $vendor->get_id(), 'dokan_dummy_data', true, true );
        add_user_meta( $vendor->get_id(), self::CREATED_META_KEY, true, true );

        return $vendor;
    }

    /**
     * Build the error for a dummy vendor that could not be created.
     *
     * @since DOKAN_SINCE
     *
     * @param string $store_name Store name of the vendor.
     * @param string $reason     Why it failed.
     *
     * @return WP_Error
     */
    private function get_vendor_error( string $store_name, string $reason ): WP_Error {
        return new WP_Error(
            'dokan_dummy_vendor_not_created',
            sprintf(
                /* translators: 1: store name 2: reason of the failure */
                __( 'Could not create the dummy vendor "%1$s": %2$s', 'dokan-lite' ),
                $store_name,
                $reason
            ),
            [ 'status' => 400 ]
        );
    }

    /**
     * Whether the importer created this account, so it may be reused and deleted.
     *
     * Imports before DOKAN_SINCE also tagged existing accounts that shared a store's name, so the tag alone
     * proves nothing: without the created mark, only the bundled sample stores count.
     *
     * @since DOKAN_SINCE
     *
     * @param \WP_User $user User to check.
     *
     * @return bool
     */
    private function is_dummy_vendor( \WP_User $user ): bool {
        if ( ! get_user_meta( $user->ID, 'dokan_dummy_data', true ) ) {
            return false;
        }

        if ( get_current_user_id() === $user->ID || user_can( $user, 'manage_woocommerce' ) || user_can( $user, 'manage_options' ) ) {
            return false;
        }

        return get_user_meta( $user->ID, self::CREATED_META_KEY, true )
            || in_array( strtolower( $user->user_email ), self::BUNDLED_VENDOR_EMAILS, true );
    }

    /**
     * Creates dummy vendors and products.
     *
     * @since 3.6.2
     *
     * @param int $vendor_id
     * @param array $products
     *
     * @return array
     */
    public function create_dummy_products_for_vendor( $vendor_id, $products ) {
        foreach ( $products as $product_key => $product ) {
            $products[ $product_key ]['category_ids']          = $this->formate_product_categories_or_tags( $product, 'product_cat', 'category_ids' );
            $products[ $product_key ]['tag_ids']               = $this->formate_product_categories_or_tags( $product, 'product_tag', 'tag_ids' );
            $products[ $product_key ]['raw_gallery_image_ids'] = $this->formate_string_by_separator( $product['raw_gallery_image_ids'] );
        }

        $this->parsed_data = $products;
        $this->vendor_id = $vendor_id;

        return $this->import();
    }

    /**
     * Formats category / tags ids for products
     *
     * @since 3.6.2
     *
     * @param array $value
     *
     * @return array
     */
    private function formate_product_categories_or_tags( $value, $taxonomy, $category_or_tag ) {
        $all_category_or_tags = $this->formate_string_by_separator( $value[ $category_or_tag ] );
        $all_ids              = [];

        foreach ( $all_category_or_tags as $item ) {
            $term = term_exists( $item, $taxonomy );

            if ( ! $term && ! empty( $item ) ) {
                $term = wp_insert_term( $item, $taxonomy );
            } elseif ( empty( $item ) ) {
                continue;
            }

            array_push( $all_ids, $term['term_id'] );
        }

        return $all_ids;
    }

    /**
     * Formats string by a separator
     *
     * @since 3.6.2
     *
     * @param string $data
     *
     * @param string $separator
     *
     * @return array
     */
    private function formate_string_by_separator( $data = '', $separator = ',' ) {
        return explode( $separator, $data );
    }

    /**
     * Process importer.
     *
     * Do not import products with IDs or SKUs that already exist if option
     * update existing is false, and likewise, if updating products, do not
     * process rows which do not exist if an SKU is provided.
     *
     * @since 3.6.2
     *
     * @return array
     */
    public function import() {
        $index            = 0;
        $update_existing  = false;
        $data             = array(
            'imported' => array(),
            'failed'   => array(),
            'updated'  => array(),
            'skipped'  => array(),
        );

        foreach ( $this->parsed_data as $parsed_data_key => $parsed_data ) {
            unset( $parsed_data['id'] );
            $sku        = isset( $parsed_data['sku'] ) ? $parsed_data['sku'] : '';
            $sku_exists = false;

            if ( $sku ) {
                $id_from_sku = wc_get_product_id_by_sku( $sku );
                $product     = $id_from_sku ? wc_get_product( $id_from_sku ) : false;
                $sku_exists  = $product ? true : false;
            }

            if ( $sku_exists && ! $this->is_my_product( $product ) ) {
                $data['skipped'][] = new WP_Error(
                    'woocommerce_product_importer_error',
                    __( 'A product with this SKU already exists in another vendor.', 'dokan-lite' ),
                    array(
                        'sku'  => $sku,
                        'item' => $parsed_data,
                    )
                );
                continue;
            }

            if ( $sku_exists && ! $update_existing ) {
                $data['skipped'][] = new WP_Error(
                    'woocommerce_product_importer_error',
                    esc_html__( 'A product with this SKU already exists.', 'dokan-lite' ),
                    array(
                        'sku'  => esc_attr( $sku ),
                        'item' => $parsed_data,
                    )
                );
                continue;
            }

            if ( $update_existing && isset( $parsed_data['sku'] ) && ! $sku_exists ) {
                $data['skipped'][] = new WP_Error(
                    'woocommerce_product_importer_error',
                    esc_html__( 'No matching product exists to update.', 'dokan-lite' ),
                    array(
                        'sku'  => esc_attr( $sku ),
                        'item' => $parsed_data,
                    )
                );
                continue;
            }

            $result = $this->process_item( $parsed_data );

            if ( is_wp_error( $result ) ) {
                $data['failed'][] = [
                    'error_data' => $result->get_error_message(),
                    'item'       => $parsed_data,
                ];
            } elseif ( $result['updated'] ) {
                $data['updated'][] = $result['id'];
            } else {
                $data['imported'][] = $result['id'];

                add_post_meta( $result['id'], 'dokan_dummy_data', true, true );
                wp_update_post(
                    array(
                        'ID'          => $result['id'],
                        'post_author' => $this->vendor_id,
                    )
                );
            }

            $index ++;
        }

        return $data;
    }

    /**
     * Check if the product is from my store
     *
     * @param int|WC_Product $product
     *
     * @return bool
     */
    private function is_my_product( $product ) {
        return $this->vendor_id === dokan_get_vendor_by_product( $product, true );
    }

    /**
     * Remove the products and vendors the importer created.
     *
     * Accounts tagged as dummy data that the importer did not verifiably create are kept and counted in the message.
     *
     * @since 3.6.2
     *
     * @return string
     */
    public function clear_all_dummy_data() {
        $this->delete_dummy_products();

        $kept = $this->delete_dummy_vendors();

        if ( $kept > 0 ) {
            return sprintf(
                /* translators: %d: number of accounts */
                _n(
                    'Cleared the dummy data. %d account marked as dummy data was kept because the importer may not have created it. Please review it manually.',
                    'Cleared the dummy data. %d accounts marked as dummy data were kept because the importer may not have created them. Please review them manually.',
                    $kept,
                    'dokan-lite'
                ),
                $kept
            );
        }

        return __( 'Cleared all dummy data successfully.', 'dokan-lite' );
    }

    /**
     * Delete the imported products in every status, trash included.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    private function delete_dummy_products(): void {
        $kept = 0;

        do {
            $query = new WP_Query(
                [
                    'post_type'      => 'product',
                    'posts_per_page' => self::CLEAR_BATCH_SIZE,
                    'offset'         => $kept,
                    'orderby'        => 'ID',
                    'order'          => 'ASC',
                    'post_status'    => array_values( get_post_stati() ), // 'any' leaves out the trash.
                    'fields'         => 'ids',
                    'no_found_rows'  => true,
                    'meta_key'       => 'dokan_dummy_data', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                    'meta_value'     => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                ]
            );

            foreach ( $query->posts as $product_id ) {
                wp_delete_post( $product_id, true );

                // A product a plugin refuses to delete is stepped over, or the loop would never end.
                if ( get_post( $product_id ) ) {
                    ++$kept;
                }
            }
        } while ( count( $query->posts ) === self::CLEAR_BATCH_SIZE );
    }

    /**
     * Delete the vendors the importer created, whatever their selling status, and queue the removal of their orders.
     *
     * @since DOKAN_SINCE
     *
     * @return int Number of tagged vendors that were kept.
     */
    private function delete_dummy_vendors(): int {
        $kept = 0;

        do {
            $user_ids = dokan()->vendor->get_vendors(
                [
                    'role__in'   => [ 'seller' ],
                    'status'     => 'all',
                    'number'     => self::CLEAR_BATCH_SIZE,
                    'offset'     => $kept,
                    'fields'     => 'ID',
                    'meta_key'   => 'dokan_dummy_data', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key
                    'meta_value' => '1', // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_value
                ]
            );

            foreach ( $user_ids as $user_id ) {
                $user = get_userdata( (int) $user_id );

                // A kept account must not get an order job either.
                if ( ! $user || ! $this->is_dummy_vendor( $user ) || ! wp_delete_user( $user->ID ) ) {
                    ++$kept;
                    continue;
                }

                $this->queue_order_removal( $user->ID );
            }
        } while ( count( $user_ids ) === self::CLEAR_BATCH_SIZE );

        return $kept;
    }

    /**
     * Queue the removal of a deleted dummy vendor's orders.
     *
     * @since DOKAN_SINCE
     *
     * @param int $vendor_id Vendor ID.
     *
     * @return void
     */
    private function queue_order_removal( int $vendor_id ): void {
        WC()->queue()->add(
            'dokan_clear_dummy_data_vendor_orders',
            [
                [
                    'task'      => 'clear_dummy_vendors_orders',
                    'vendor_id' => $vendor_id,
                ],
            ]
        );
    }

    /**
     * Delete orders data of a dummy vendors from database.
     *
     * Handles one batch of orders per run and queues itself again until none are left.
     *
     * @since 3.6.2
     *
     * @param array $args
     *
     * @return void
     */
    public function delete_dummy_vendor_orders( $args ) {
        // Validating args.
        if ( ! isset( $args['task'] ) || 'clear_dummy_vendors_orders' !== $args['task'] ) {
            return;
        }

        $vendor_id = isset( $args['vendor_id'] ) ? $args['vendor_id'] : '';
        if ( empty( $vendor_id ) ) {
            return;
        }

        $orders = dokan()->order->all(
            [
                'seller_id' => $vendor_id,
                // Without a status, trashed and draft orders are left out.
                'status'    => array_merge( array_keys( wc_get_order_statuses() ), [ 'wc-checkout-draft', 'auto-draft', 'trash' ] ),
                'limit'     => self::CLEAR_BATCH_SIZE,
                'return'    => 'objects',
            ]
        );
        $deleted = 0;

        // Deleting vendors orders.
        foreach ( $orders as $order ) {
            if ( $order->delete( true ) ) {
                ++$deleted;
            }
        }

        // Stop when nothing could be deleted, or the job would queue itself forever.
        if ( $deleted > 0 && count( $orders ) === self::CLEAR_BATCH_SIZE ) {
            $this->queue_order_removal( (int) $vendor_id );

            return;
        }

        global $wpdb;

        // Deleting orders from dokan orders table.
        $wpdb->delete(
            $wpdb->prefix . 'dokan_orders',
            [ 'seller_id' => $vendor_id ],
            [ '%d' ]
        );

        // Deleting orders from dokan vendors balance table.
        $wpdb->delete(
            $wpdb->prefix . 'dokan_vendor_balance',
            [ 'vendor_id' => $vendor_id ],
            [ '%d' ]
        );

        // Deleting orders from dokan withdraw table.
        $wpdb->delete(
            $wpdb->prefix . 'dokan_withdraw',
            [ 'user_id' => $vendor_id ],
            [ '%d' ]
        );
    }
}
