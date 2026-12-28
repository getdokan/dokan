<?php

namespace WeDevs\Dokan\Admin\Status;

use Throwable;

/**
 * Flat array schema for the admin Status page.
 *
 * Like the admin settings schema, every element is a plain array and names
 * its parent with one of `tab_id`, `section_id` or `subsection_id`; an
 * element without one is top level. Top level tabs show as one tab row, and
 * the other top level elements show in the first tab. Element types and
 * their keys:
 *
 * - `tab`, `section`, `subsection`: `title`, `description`.
 * - `heading`: `title`, `description`.
 * - `paragraph`: `title`.
 * - `link`: `title`, `url`.
 * - `button`: `title`, `endpoint`, `request` (`GET` or `POST`), `payload`.
 * - `table`: `headers`, and `rows` where each row is a list of cells. A cell
 *   is a line or a list of lines, and a line is a text, `[ 'code' => text ]`,
 *   a coloured `[ 'text' => text, 'tone' => tone ]` or a pill
 *   `[ 'badge' => text, 'tone' => tone ]` (tone `success`, `warning`,
 *   `destructive` or `secondary`; anything else is neutral). A table can page
 *   its rows on the server: it sets `total`, `page` and `per_page`, and the
 *   provider reads the requested page with get_table_page().
 *
 * Any element can set `priority` (default 10) to change its place among the
 * others. All text is plain text; the page escapes it.
 *
 * Extension point: `apply_filters( 'dokan_get_admin_status_schema', $elements, $args )`
 *
 * @since DOKAN_SINCE
 */
class StatusSchema {

    /**
     * Parent keys from the most to the least specific
     *
     * @since DOKAN_SINCE
     */
    const PARENT_KEYS = [ 'subsection_id', 'section_id', 'tab_id' ];

    /**
     * Get the Status page schema.
     *
     * @since DOKAN_SINCE
     *
     * @param array $args Request arguments, e.g. `tables` with each table's page
     *
     * @return array Flat array of status elements.
     */
    public static function get_schema( array $args = [] ): array {
        $schema = [];

        foreach ( self::get_elements( $args ) as $element ) {
            if ( ! self::is_element( $element ) ) {
                continue;
            }

            $id = (string) $element['id'];

            // The first element with an id wins.
            if ( ! isset( $schema[ $id ] ) ) {
                $schema[ $id ] = self::normalize( $element );
            }
        }

        return self::sort_by_priority( array_values( $schema ) );
    }

    /**
     * Collect the elements Lite, Pro and extensions add
     *
     * @since DOKAN_SINCE
     *
     * @param array $args Request arguments
     *
     * @return array
     */
    protected static function get_elements( array $args ): array {
        // The Status page fired this action before the flat schema; its callbacks no longer run.
        if ( has_action( 'dokan_status_after_describing_elements' ) ) {
            _deprecated_hook( 'dokan_status_after_describing_elements', 'DOKAN_SINCE', 'dokan_get_admin_status_schema' );
        }

        try {
            /**
             * Filter the admin Status page schema.
             *
             * Lite, Pro and extensions append their elements to this array.
             *
             * @since DOKAN_SINCE
             *
             * @param array $elements Flat array of status elements.
             * @param array $args     Request arguments; read a table's page with get_table_page().
             */
            return (array) apply_filters( 'dokan_get_admin_status_schema', [], $args );
        } catch ( Throwable $e ) {
            dokan_log( sprintf( 'Dokan Status page: %s in %s:%d', $e->getMessage(), $e->getFile(), $e->getLine() ), 'error' );

            // A failing provider must not take the page down, and the page must not read as up to date.
            return [
                [
                    'id'          => 'status_error',
                    'type'        => 'section',
                    'title'       => __( 'Status could not be loaded', 'dokan-lite' ),
                    'description' => __( 'A status section failed while loading. The error is in the Dokan log.', 'dokan-lite' ),
                ],
            ];
        }
    }

    /**
     * Check that a provider's value is an element: an array with an id and a type
     *
     * @since DOKAN_SINCE
     *
     * @param mixed $element Value a provider added
     *
     * @return bool
     */
    protected static function is_element( $element ): bool {
        return is_array( $element ) && self::is_key( $element['id'] ?? null ) && self::is_key( $element['type'] ?? null );
    }

    /**
     * Give an element the shape the page expects
     *
     * @since DOKAN_SINCE
     *
     * @param array $element Status element
     *
     * @return array
     */
    protected static function normalize( array $element ): array {
        $parent = self::get_parent( $element );

        foreach ( self::PARENT_KEYS as $key ) {
            unset( $element[ $key ] );
        }

        $element['id']   = (string) $element['id'];
        $element['type'] = (string) $element['type'];

        foreach ( [ 'title', 'description' ] as $key ) {
            if ( isset( $element[ $key ] ) ) {
                $element[ $key ] = self::text( $element[ $key ] );
            }
        }

        if ( isset( $element['url'] ) ) {
            $element['url'] = esc_url_raw( is_scalar( $element['url'] ) ? (string) $element['url'] : '' );
        }

        if ( 'table' === $element['type'] ) {
            $element = self::normalize_table( $element );
        }

        return array_merge( $element, $parent );
    }

    /**
     * Get the one parent key an element keeps, so it renders once
     *
     * @since DOKAN_SINCE
     *
     * @param array $element Status element
     *
     * @return array The most specific parent key and its id, or an empty array for a top level element
     */
    protected static function get_parent( array $element ): array {
        // Tabs are top level only.
        if ( 'tab' === (string) $element['type'] ) {
            return [];
        }

        foreach ( self::PARENT_KEYS as $key ) {
            if ( self::is_key( $element[ $key ] ?? null ) ) {
                return [ $key => (string) $element[ $key ] ];
            }
        }

        return [];
    }

    /**
     * Turn a table's headers, rows and paging numbers into lists and integers
     *
     * @since DOKAN_SINCE
     *
     * @param array $table Table element
     *
     * @return array
     */
    protected static function normalize_table( array $table ): array {
        $table['headers'] = array_map( [ self::class, 'text' ], array_values( (array) ( $table['headers'] ?? [] ) ) );
        $table['rows']    = array_map(
            fn( $row ) => array_map( [ self::class, 'cell' ], array_values( (array) $row ) ),
            array_values( (array) ( $table['rows'] ?? [] ) )
        );

        foreach ( [ 'total', 'page', 'per_page' ] as $key ) {
            if ( isset( $table[ $key ] ) ) {
                $table[ $key ] = absint( $table[ $key ] );
            }
        }

        return $table;
    }

    /**
     * Turn a table cell into a line or a list of lines
     *
     * @since DOKAN_SINCE
     *
     * @param mixed $cell Table cell
     *
     * @return string|array
     */
    protected static function cell( $cell ) {
        if ( is_array( $cell ) && ! isset( $cell['code'] ) && ! isset( $cell['text'] ) && ! isset( $cell['badge'] ) ) {
            return array_map( [ self::class, 'line' ], array_values( $cell ) );
        }

        return self::line( $cell );
    }

    /**
     * Turn a table cell line into a text, a code line, a coloured text or a badge
     *
     * @since DOKAN_SINCE
     *
     * @param mixed $line Cell line
     *
     * @return string|array
     */
    protected static function line( $line ) {
        if ( ! is_array( $line ) ) {
            return self::text( $line );
        }

        if ( isset( $line['code'] ) ) {
            return [ 'code' => self::text( $line['code'] ) ];
        }

        foreach ( [ 'text', 'badge' ] as $key ) {
            if ( isset( $line[ $key ] ) ) {
                return [
                    $key   => self::text( $line[ $key ] ),
                    'tone' => self::text( $line['tone'] ?? '' ),
                ];
            }
        }

        return self::text( $line );
    }

    /**
     * Get a table's requested page
     *
     * @since DOKAN_SINCE
     *
     * @param array  $args     Request arguments get_schema() passed to the filter
     * @param string $table_id Table element id
     *
     * @return int From 1
     */
    public static function get_table_page( array $args, string $table_id ): int {
        $tables = (array) ( $args['tables'] ?? [] );

        return max( 1, absint( $tables[ $table_id ] ?? 1 ) );
    }

    /**
     * Check that a value can be an id, a type or a parent key
     *
     * @since DOKAN_SINCE
     *
     * @param mixed $value Value
     *
     * @return bool
     */
    protected static function is_key( $value ): bool {
        return is_scalar( $value ) && '' !== (string) $value;
    }

    /**
     * Turn a value into plain text
     *
     * @since DOKAN_SINCE
     *
     * @param mixed $text Text
     *
     * @return string
     */
    protected static function text( $text ): string {
        // The page escapes the text, so entities from translations become characters here.
        return html_entity_decode( is_scalar( $text ) ? (string) $text : '', ENT_QUOTES | ENT_HTML5, 'UTF-8' );
    }

    /**
     * Sort elements by priority, keeping the order they were added in for equal priorities
     *
     * @since DOKAN_SINCE
     *
     * @param array $elements Status elements
     *
     * @return array
     */
    protected static function sort_by_priority( array $elements ): array {
        $priorities = array_map( fn( $element ) => (int) ( $element['priority'] ?? 10 ), $elements );
        $order      = array_keys( $elements );

        array_multisort( $priorities, SORT_NUMERIC, $order, SORT_NUMERIC, $elements );

        return $elements;
    }
}
