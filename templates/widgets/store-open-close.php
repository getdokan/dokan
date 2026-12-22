<?php
/**
 * Dokan Store Open Close Time Widget
 *
 * @since   2.7.3
 * @version 5.3.7
 *
 * @package dokan
 *
 * @var int    $seller_id
 * @var array  $dokan_store_time
 * @var array  $dokan_days
 * @var string $off_day_text Optional wording for a closed day, from the opening hours block; empty keeps today's.
 */

defined( 'ABSPATH' ) || exit;

$off_day_text = \WeDevs\Dokan\Blocks\Styles::text( $off_day_text ?? '', __( 'Off Day', 'dokan-lite' ) );
?>
<div class="dokan-store-open-close">
    <?php foreach ( $dokan_days as $day => $value ) : ?>
        <?php
        if ( ! isset( $dokan_store_time[ $day ] ) || ( isset( $dokan_store_time[ $day ]['status'] ) && 'close' === $dokan_store_time[ $day ]['status'] ) ) {
            printf(
                '<div class="open-close-day %1$s-time"><div class="working-day">%2$s</div> : <div class="store-times"> %3$s </div></div>',
                esc_attr( $day ),
                esc_html( ucfirst( dokan_get_translated_days( $day ) ) ),
                esc_html( $off_day_text )
            );
            continue;
        }

        // Get store opening time.
        $opening_times = ! empty( $dokan_store_time[ $day ]['opening_time'] ) ? $dokan_store_time[ $day ]['opening_time'] : [];

        // If dokan pro doesn't exists then show single item.
        if ( ! dokan()->is_pro_exists() ) {
            // Get single time.
            $opening_times = ! empty( $opening_times ) && is_array( $opening_times ) ? $opening_times[0] : [];
        }

        $times_length = ! empty( $opening_times ) ? count( (array) $opening_times ) : 0;

        // Return if opening time length is zero.
        if ( empty( $times_length ) ) {
            continue;
        }
        ?>

        <div class="open-close-day <?php echo esc_attr( $day ) . '-time'; ?>">
            <div class="working-day"><?php echo esc_html( ucfirst( dokan_get_translated_days( $day ) ) ); ?></div>
            :
            <div class="store-times">
                <?php
                // Get formatted store times.
                for ( $index = 0; $index < $times_length; $index++ ) :
                    if ( empty( $dokan_store_time[ $day ]['opening_time'][ $index ] ) ) {
                        continue;
                    }

                    $formatted_opening_time = dokan_format_date( $dokan_store_time[ $day ]['opening_time'][ $index ], wc_time_format() );
                    $formatted_closing_time = dokan_format_date( $dokan_store_time[ $day ]['closing_time'][ $index ], wc_time_format() );

                    printf(
                        '<div class="store-time">%1$s <span class="separator">-</span> %2$s</div>',
                        esc_html( $formatted_opening_time ),
                        esc_html( $formatted_closing_time )
                    );
                endfor;
                ?>
            </div>
        </div>
    <?php endforeach; ?>
</div>

<style>
    .dokan-store-open-close .open-close-day {
        display: flex;
    }

    .dokan-store-open-close .working-day {
        width: 100px;
    }

    .dokan-store-open-close .store-times {
        display: flex;
        flex-direction: column;
        padding-left: 10px;
        white-space: nowrap;
    }

    .dokan-store-open-close .open-close-day {
        padding-top: 10px;
    }

    .dokan-store-open-close .store-time .separator {
        padding: 0 5px;
    }
</style>
