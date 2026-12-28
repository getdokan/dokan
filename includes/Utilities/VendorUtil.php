<?php
namespace WeDevs\Dokan\Utilities;

class VendorUtil {

    /**
     * Get the vendor default store banner URL.
     *
     * @since 4.0.6
     *
     * @return string The default store banner URL.
     */
    public static function get_vendor_default_banner_url(): string {
        // Define the default store banner URL from plugin assets
        $default_store_banner = DOKAN_PLUGIN_ASSEST . '/images/default-store-banner.png';

        // Retrieve the default banner URL from Dokan settings, with fallback to the plugin's default banner.
        // A removed image is stored as an empty string, which also means the plugin's default.
        $banner_url = dokan_get_option( 'default_store_banner', 'dokan_appearance', $default_store_banner );
        $banner_url = empty( $banner_url ) ? $default_store_banner : $banner_url;

        /**
         * Filters for the default store banner URL.
         *
         * Allows overriding of the default store banner URL via external plugins or themes.
         * This is particularly useful if there is a need to dynamically change the banner based on specific conditions or configurations.
         *
         * @since 4.0.6
         */
        return apply_filters( 'dokan_get_vendor_default_banner_url', $banner_url );
    }

    /**
     * Get the vendor default store avatar URL.
     *
     * @since 4.0.6
     *
     * @return string
     */
    public static function get_vendor_default_avatar_url(): string {
        // Define the default avatar URL from plugin assets.
        $default_store_avatar = DOKAN_PLUGIN_ASSEST . '/images/mystery-person.jpg';

        // Retrieve the default avatar URL from Dokan settings, with fallback to the plugin's default avatar.
        // A removed image is stored as an empty string, which also means the plugin's default.
        $avatar_url = dokan_get_option( 'default_store_profile', 'dokan_appearance', $default_store_avatar );
        $avatar_url = empty( $avatar_url ) ? $default_store_avatar : $avatar_url;

        /**
         * Filters for the default store avatar URL.
         *
         * Allows overriding of the default store avatar URL via external plugins or themes.
         * This is particularly useful if there is a need to dynamically change the avatar based on specific conditions or configurations.
         *
         * @since 4.0.6
         */
        return apply_filters( 'dokan_get_vendor_default_avatar_url', $avatar_url );
    }


    /**
     * Get the vendor/store ID associated with a user.
     *
     * This method determines the vendor ID based on the user's role:
     * - Vendors: Returns their own user ID as the vendor ID
     * - Vendor staff: Returns their parent vendor's ID (stored in user meta)
     * - Other users: Returns 0 if not associated with any vendor
     *
     * @since 4.2.5
     *
     * @param int $user_id Optional. The user ID to get the vendor ID for. Defaults to 0 (current user).
     *
     * @return int The vendor/store ID. Returns 0 if the user is not a vendor or vendor staff,
     *             or if vendor ID cannot be determined.
     */
    public static function get_vendor_id_for_user( int $user_id = 0 ): int {
        if ( empty( $user_id ) ) {
            $user_id = dokan_get_current_user_id();
        }

        if ( dokan_is_user_seller( $user_id, true ) ) {
            return (int) $user_id;
        }

        if ( user_can( $user_id, 'vendor_staff' ) ) {
            $vendor_id = (int) get_user_meta( $user_id, '_vendor_id', true );

            return $vendor_id;
        }

        return 0;
    }

    /**
     * Normalize a shop URL the way wp_update_user() normalizes a nicename.
     *
     * @since 5.3.4
     *
     * @param string $shop_url Raw shop URL.
     *
     * @return string
     */
    public static function sanitize_shop_url( string $shop_url ): string {
        return sanitize_title( sanitize_user( $shop_url, true ) );
    }

    /**
     * Check whether a shop URL is free to use as a user nicename.
     *
     * @since 5.3.4
     *
     * @param string $shop_url        Raw shop URL.
     * @param int    $exclude_user_id User allowed to keep this nicename.
     *
     * @return bool
     */
    public static function is_shop_url_available( string $shop_url, int $exclude_user_id = 0 ): bool {
        $shop_url = self::sanitize_shop_url( $shop_url );

        // wp_insert_user() refuses both, and the callers that ignore that error would save a URL the user never chose.
        if ( '' === $shop_url || mb_strlen( $shop_url ) > 50 ) {
            return false;
        }

        $owner     = get_user_by( 'slug', $shop_url );
        $available = ! $owner || $owner->ID === $exclude_user_id;

        /**
         * Filter whether a shop URL may be used, so reserved slugs can be refused.
         *
         * @since 5.3.4
         *
         * @param bool   $available       Whether the URL is free.
         * @param string $shop_url        Normalized shop URL.
         * @param int    $exclude_user_id User allowed to keep this nicename.
         */
        return (bool) apply_filters( 'dokan_is_shop_url_available', $available, $shop_url, $exclude_user_id );
    }

    /**
     * Check whether the current user may see a vendor's store address.
     *
     * A hidden store address stays visible only to the Store Admin, the Vendor and their Vendor Staff.
     *
     * @since 5.3.8
     *
     * @param int $vendor_id Vendor ID.
     *
     * @return bool
     */
    public static function current_user_can_view_store_address( int $vendor_id ): bool {
        if ( ! dokan_is_vendor_info_hidden( 'address' ) || current_user_can( 'manage_woocommerce' ) ) {
            return true;
        }

        return $vendor_id > 0 && dokan_get_current_user_id() === $vendor_id;
    }

    /**
     * Check whether the current user may manage the given user's vendor account on this site.
     *
     * @since 5.3.3
     *
     * @param int $user_id Target user ID.
     *
     * @return bool
     */
    public static function current_user_can_manage_vendor( int $user_id ): bool {
        if ( ! is_multisite() || is_super_admin() ) {
            return true;
        }

        // User meta is network-wide, so a subsite admin must stay within their own site's members.
        return is_user_member_of_blog( $user_id ) && ! is_super_admin( $user_id );
    }
}
