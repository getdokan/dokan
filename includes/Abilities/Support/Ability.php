<?php

namespace WeDevs\Dokan\Abilities\Support;

use WP_Ability;

defined( 'ABSPATH' ) || exit;

/**
 * The class WordPress builds Dokan's own abilities from (`ability_class`).
 *
 * @since DOKAN_SINCE
 */
class Ability extends WP_Ability {

    /**
     * Read a call without input as an empty object.
     *
     * @since DOKAN_SINCE
     *
     * @param mixed $input Ability input.
     *
     * @return mixed
     */
    public function normalize_input( $input = null ) {
        // Done here and not with a schema `default`: MCP clients would be shown that default as [], which is not an object.
        return parent::normalize_input( $input ?? [] );
    }
}
