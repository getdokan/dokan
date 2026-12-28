<?php

namespace WeDevs\Dokan\Upgrade\Upgrades;

use WeDevs\Dokan\Abstracts\DokanUpgrader;
use WeDevs\Dokan\Install\Installer;

/**
 * Upgrade class for version 5.4.0.
 *
 * @since DOKAN_SINCE
 */
class V_5_4_0 extends DokanUpgrader {

    /**
     * Rebuild the order stats of orders synced before the 5.0.0 data update.
     *
     * @since DOKAN_SINCE
     *
     * @return void
     */
    public static function rebuild_order_stats_from_before_5_0_0() {
        // Those rows still have 0 in the 5.0.0 columns, so the backfill is marked as owed and rebuilds the data if it finds one.
        update_option( Installer::BACKFILL_PENDING_OPTION, 0, false );
        ( new Installer() )->maybe_backfill_order_stats();
    }
}
