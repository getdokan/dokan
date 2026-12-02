<?php

namespace WeDevs\Dokan\Admin\Status;

/**
 * Flat array schema for the admin Status page.
 *
 * Like the admin settings schema, every element is a plain array and names
 * its parent with exactly one of `page_id`, `tab_id`, `section_id` or
 * `subsection_id`; an element without one is top level. Ids must be unique
 * across providers. Element types and their keys:
 *
 * - `page`, `tab`, `section`, `subsection`: `title`, `description`.
 * - `heading`: `title`, `description`.
 * - `paragraph`: `title`.
 * - `link`: `title`, `url`.
 * - `button`: `title`, `endpoint`, `request` (`GET` or `POST`), `payload`.
 * - `table`: `headers`, and `rows` where each row is a list of cells and a
 *   cell is a text or a list of text lines.
 *
 * All text is plain text; the page escapes it.
 *
 * Extension point: `apply_filters( 'dokan_get_admin_status_schema', $elements )`
 *
 * @since DOKAN_SINCE
 */
class StatusSchema {

    /**
     * Get the Status page schema.
     *
     * @since DOKAN_SINCE
     *
     * @return array Flat array of status elements.
     */
    public static function get_schema(): array {
        /**
         * Filter the admin Status page schema.
         *
         * Lite, Pro and extensions append their elements to this array.
         *
         * @since DOKAN_SINCE
         *
         * @param array $elements Flat array of status elements.
         */
        return array_values( (array) apply_filters( 'dokan_get_admin_status_schema', [] ) );
    }
}
