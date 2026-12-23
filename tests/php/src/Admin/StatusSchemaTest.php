<?php

namespace WeDevs\Dokan\Test\Admin;

use Exception;
use WeDevs\Dokan\Admin\Status\StatusSchema;
use WeDevs\Dokan\Test\DokanTestCase;
use WeDevs\Dokan\Upgrade\Manager;
use WeDevs\Dokan\Upgrade\StatusSection;
use WeDevs\Dokan\VendorNavMenuChecker;

/**
 * The admin Status page is built from a flat array schema.
 *
 * @group dokan-admin-status
 *
 * @covers \WeDevs\Dokan\Admin\Status\StatusSchema
 * @covers \WeDevs\Dokan\Upgrade\StatusSection::add_section
 * @covers \WeDevs\Dokan\VendorNavMenuChecker::add_status_section
 */
class StatusSchemaTest extends DokanTestCase {

    /**
     * Run get_schema() with the given elements added through the filter.
     *
     * @param array $elements Elements a provider adds.
     *
     * @return array
     */
    protected function get_schema_with( array $elements ): array {
        $provider = function ( $schema ) use ( $elements ) {
            return array_merge( $schema, $elements );
        };

        add_filter( 'dokan_get_admin_status_schema', $provider, 99 );
        $schema = StatusSchema::get_schema();
        remove_filter( 'dokan_get_admin_status_schema', $provider, 99 );

        return $schema;
    }

    /**
     * Find an element by id.
     *
     * @param array  $schema Schema.
     * @param string $id     Element id.
     *
     * @return array|null
     */
    protected function find( array $schema, string $id ): ?array {
        return array_column( $schema, null, 'id' )[ $id ] ?? null;
    }

    public function test_schema_is_a_list_without_invalid_or_repeated_elements() {
        $schema = $this->get_schema_with(
            [
                null,
                'not an element',
                [ 'type' => 'section' ],
                [
                    'id'   => 'probe_section',
                    'type' => 'section',
                ],
                [
                    'id'    => 'probe_section',
                    'type'  => 'paragraph',
                    'title' => 'Repeated id',
                ],
                [
                    'id'         => 5,
                    'type'       => 'paragraph',
                    'section_id' => 'probe_section',
                ],
                [
                    'id'   => (object) [],
                    'type' => 'paragraph',
                ],
            ]
        );

        $this->assertSame( array_keys( $schema ), range( 0, count( $schema ) - 1 ), 'The schema must be a JSON list.' );
        $this->assertSame( 'section', $this->find( $schema, 'probe_section' )['type'], 'The first element with an id wins.' );
        $this->assertSame( 'probe_section', $this->find( $schema, '5' )['section_id'], 'Numeric ids become strings.' );
        $this->assertCount( 2, array_filter( $schema, fn( $element ) => in_array( $element['id'], [ 'probe_section', '5' ], true ) ) );
    }

    public function test_an_element_keeps_only_its_most_specific_parent_key() {
        $schema = $this->get_schema_with(
            [
                [
                    'id'            => 'probe_line',
                    'type'          => 'paragraph',
                    'section_id'    => 'a',
                    'subsection_id' => 'b',
                    'tab_id'        => 'c',
                ],
            ]
        );

        $element = $this->find( $schema, 'probe_line' );

        $this->assertSame( 'b', $element['subsection_id'] );
        $this->assertArrayNotHasKey( 'section_id', $element );
        $this->assertArrayNotHasKey( 'tab_id', $element );
    }

    public function test_table_rows_and_cells_become_lists_of_plain_text() {
        $schema = $this->get_schema_with(
            [
                [
                    'id'      => 'probe_table',
                    'type'    => 'table',
                    'headers' => [
                        'first'  => 'Name',
                        'second' => 'Value',
                    ],
                    'rows'    => [
                        'keyed' => [
                            'name'  => 'Vendor&#8217;s store',
                            'value' => 7,
                        ],
                        [ [ [ 'code' => '/path/to/file.php' ], 'second line' ], null ],
                        [
                            [
                                'text' => 'Failed &amp; logged',
                                'tone' => 'destructive',
                            ],
                        ],
                    ],
                ],
            ]
        );

        $table = $this->find( $schema, 'probe_table' );

        $this->assertSame( [ 'Name', 'Value' ], $table['headers'] );
        $this->assertSame(
            [
                [ "Vendor\u{2019}s store", '7' ],
                [ [ [ 'code' => '/path/to/file.php' ], 'second line' ], '' ],
                [
                    [
                        'text' => 'Failed & logged',
                        'tone' => 'destructive',
                    ],
                ],
            ],
            $table['rows']
        );
    }

    public function test_text_entities_become_characters() {
        $schema = $this->get_schema_with(
            [
                [
                    'id'          => 'probe_text',
                    'type'        => 'heading',
                    'title'       => 'Tom &amp; Jerry',
                    'description' => 'Next &rarr;',
                ],
            ]
        );

        $element = $this->find( $schema, 'probe_text' );

        $this->assertSame( 'Tom & Jerry', $element['title'] );
        $this->assertSame( "Next \u{2192}", $element['description'] );
    }

    public function test_elements_are_ordered_by_priority_then_by_the_order_they_were_added() {
        $schema = $this->get_schema_with(
            [
                [
                    'id'       => 'probe_late',
                    'type'     => 'section',
                    'priority' => 20,
                ],
                [
                    'id'   => 'probe_default_1',
                    'type' => 'section',
                ],
                [
                    'id'       => 'probe_early',
                    'type'     => 'section',
                    'priority' => 5,
                ],
                [
                    'id'   => 'probe_default_2',
                    'type' => 'section',
                ],
            ]
        );

        $ids = array_values( array_filter( array_column( $schema, 'id' ), fn( $id ) => 0 === strpos( $id, 'probe_' ) ) );

        $this->assertSame( [ 'probe_early', 'probe_default_1', 'probe_default_2', 'probe_late' ], $ids );
    }

    public function test_a_failing_provider_shows_an_error_section_instead_of_breaking_the_page() {
        $provider = function () {
            throw new Exception( 'Provider failed' );
        };

        add_filter( 'dokan_get_admin_status_schema', $provider );
        $schema = StatusSchema::get_schema();
        remove_filter( 'dokan_get_admin_status_schema', $provider );

        $this->assertSame( [ 'status_error' ], array_column( $schema, 'id' ), 'An empty schema would read as "up-to-date".' );
        $this->assertSame( 'section', $schema[0]['type'] );
    }

    public function test_a_callback_on_the_removed_action_is_reported_as_deprecated() {
        $this->setExpectedDeprecated( 'dokan_status_after_describing_elements' );

        add_action( 'dokan_status_after_describing_elements', '__return_null' );
        StatusSchema::get_schema();
        remove_action( 'dokan_status_after_describing_elements', '__return_null' );
    }

    public function test_status_route_returns_the_schema_to_admins_only() {
        $provider = function ( $schema ) {
            $schema[] = [
                'id'    => 'probe_route',
                'type'  => 'section',
                'title' => 'Probe',
            ];

            return $schema;
        };
        add_filter( 'dokan_get_admin_status_schema', $provider );

        wp_set_current_user( $this->admin_id );
        $response = $this->get_request( 'admin/dashboard/status' );

        $this->assertSame( 200, $response->get_status() );
        $this->assertSame( 'Probe', $this->find( $response->get_data(), 'probe_route' )['title'] );

        wp_set_current_user( $this->seller_id1 );
        $response = $this->get_request( 'admin/dashboard/status' );

        $this->assertContains( $response->get_status(), [ 401, 403 ] );

        remove_filter( 'dokan_get_admin_status_schema', $provider );
    }

    public function test_data_update_jobs_are_listed_as_one_table() {
        as_schedule_single_action(
            time(),
            Manager::UPDATE_HOOK,
            [
                'upgrader' => 'WeDevs\Dokan\Upgrade\Upgrades\V_5_0_0',
                'require'  => null,
            ],
            Manager::GROUP
        );
        as_schedule_single_action( time() + 1, Manager::FINISH_HOOK, [], Manager::GROUP );

        $elements = StatusSection::add_section( [] );

        $this->assertSame( [ 'data_updates', 'data_update_jobs', 'data_update_scheduled_actions' ], array_column( $elements, 'id' ) );
        $this->assertSame( 'Finish update', $elements[1]['rows'][0][0], 'The newest job comes first.' );
        $this->assertSame( 'Dokan Lite 5.0.0', $elements[1]['rows'][1][0] );
        $this->assertSame( 'warning', $elements[1]['rows'][0][1]['tone'], 'A pending job shows a warning badge.' );
        $this->assertIsArray( $elements[1]['rows'][0][3], 'The log cell is a list of lines.' );

        as_unschedule_all_actions( '', [], Manager::GROUP );
    }

    public function test_a_failed_job_shows_its_failure_in_red() {
        $id = as_schedule_single_action( time(), Manager::FINISH_HOOK, [], Manager::GROUP );
        \ActionScheduler::store()->mark_failure( $id );
        \ActionScheduler::logger()->log( $id, 'action failed via Async Request: probe' );

        $row = StatusSection::add_section( [] )[1]['rows'][0];
        $log = $row[3];

        $this->assertSame( 'destructive', $row[1]['tone'] );
        $this->assertSame( 'destructive', end( $log )['tone'] );
        $this->assertStringEndsWith( 'action failed via Async Request: probe', end( $log )['text'] );
        $this->assertIsString( $log[0], 'The lines before the failure stay plain.' );

        as_unschedule_all_actions( '', [], Manager::GROUP );
    }

    public function test_data_update_jobs_are_paged_newest_first() {
        for ( $i = 0; $i < StatusSection::PER_PAGE + 3; $i++ ) {
            as_schedule_single_action(
                time() + $i,
                Manager::UPDATE_HOOK,
                [
                    'upgrader' => 'WeDevs\Dokan\Upgrade\Upgrades\V_9_0_' . $i,
                    'require'  => null,
                ],
                Manager::GROUP
            );
        }

        $table = fn( $page ) => $this->find( StatusSection::add_section( [], [ 'tables' => [ 'data_update_jobs' => $page ] ] ), 'data_update_jobs' );

        $second = $table( 2 );
        $this->assertSame( StatusSection::PER_PAGE + 3, $second['total'] );
        $this->assertSame( 2, $second['page'] );
        $this->assertSame( StatusSection::PER_PAGE, $second['per_page'] );
        $this->assertSame( [ 'Dokan Lite 9.0.2', 'Dokan Lite 9.0.1', 'Dokan Lite 9.0.0' ], array_column( $second['rows'], 0 ), 'The oldest jobs come last.' );
        $this->assertSame( 'Dokan Lite 9.0.12', $table( 1 )['rows'][0][0] );
        $this->assertSame( 2, $table( 99 )['page'], 'A page past the end shows the last page.' );

        as_unschedule_all_actions( '', [], Manager::GROUP );
    }

    public function test_a_job_the_log_cannot_read_is_skipped() {
        as_schedule_single_action(
            time(),
            Manager::UPDATE_HOOK,
            [
                'upgrader' => [ 'not a class name' ],
                'require'  => null,
            ],
            Manager::GROUP
        );
        as_schedule_single_action( time() + 1, Manager::FINISH_HOOK, [], Manager::GROUP );

        $table = $this->find( StatusSection::add_section( [] ), 'data_update_jobs' );

        $this->assertSame( [ 'Finish update' ], array_column( $table['rows'], 0 ), 'The readable job is still listed.' );

        as_unschedule_all_actions( '', [], Manager::GROUP );
    }

    public function test_table_page_is_a_page_number() {
        $this->assertSame( 3, StatusSchema::get_table_page( [ 'tables' => [ 'probe' => '-3' ] ], 'probe' ) );
        $this->assertSame( 1, StatusSchema::get_table_page( [], 'probe' ) );
    }

    public function test_overridden_templates_show_their_path_as_code() {
        $resolutions = function ( $resolutions ) {
            $resolutions['withdraw'][] = '/theme/dokan/withdraw/withdraw-dashboard.php';

            return $resolutions;
        };
        add_filter( 'dokan_get_dashboard_nav_template_dependency_resolutions', $resolutions );

        $elements = ( new VendorNavMenuChecker() )->add_status_section( [] );
        $table    = $this->find( $elements, 'override_templates_table' );

        $this->assertSame( 'overridden_features', $elements[0]['id'] );
        $this->assertSame( [ 'code' => '/theme/dokan/withdraw/withdraw-dashboard.php' ], $table['rows'][0][0][0] );

        remove_filter( 'dokan_get_dashboard_nav_template_dependency_resolutions', $resolutions );
    }
}
