<?php

namespace WeDevs\Dokan\Test\Upgrade;

use Exception;
use WeDevs\Dokan\Abstracts\DokanUpgrader;
use WeDevs\Dokan\Test\DokanTestCase;
use WeDevs\Dokan\Upgrade\AdminNotice;
use WeDevs\Dokan\Upgrade\Manager;

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, PEAR.NamingConventions.ValidClassName.Invalid

/**
 * A test upgrader with its own version key, so Dokan's stored version is not touched.
 */
class V_9_9_1 extends DokanUpgrader {

    public static function mark_as_run() {
        update_option( 'dokan_test_upgrader_ran', static::class );
    }

    public static function get_db_version_key() {
        return 'dokan_test_db_version';
    }
}

class V_9_9_2 extends V_9_9_1 {}

/**
 * Data updates run as background jobs.
 *
 * @group dokan-upgrade
 *
 * @covers \WeDevs\Dokan\Upgrade\Manager
 * @covers \WeDevs\Dokan\Upgrade\AdminNotice::show_notice
 * @covers \WeDevs\Dokan\Abstracts\DokanUpgrader::update_db_version
 */
class ManagerTest extends DokanTestCase {

    /**
     * Whether the test upgraders are pending.
     *
     * @var bool
     */
    protected $required = true;

    public function setUp(): void {
        parent::setUp();

        add_filter( 'dokan_upgrade_is_upgrade_required', [ $this, 'is_required' ], 999 );
        add_filter( 'dokan_upgrade_upgrades', [ $this, 'get_test_upgrades' ], 999 );
    }

    public function is_required() {
        return $this->required;
    }

    public function get_test_upgrades() {
        return [
            '9.9.2' => [ V_9_9_2::class ],
            '9.9.1' => [
                [
                    'upgrader' => V_9_9_1::class,
                    'require'  => null,
                ],
            ],
        ];
    }

    /**
     * Get the arguments of the pending finish jobs.
     *
     * @return array[]
     */
    protected function get_finish_args(): array {
        return array_map(
            fn( $id ) => \ActionScheduler::store()->fetch_action( $id )->get_args(),
            as_get_scheduled_actions(
                [
                    'hook'     => Manager::FINISH_HOOK,
                    'group'    => Manager::GROUP,
                    'status'   => 'pending',
                    'per_page' => -1,
                ],
                'ids'
            )
        );
    }

    /**
     * Count the pending jobs of a hook.
     *
     * @param string $hook Job hook.
     *
     * @return int
     */
    protected function count_pending( string $hook ): int {
        return count(
            as_get_scheduled_actions(
                [
                    'hook'     => $hook,
                    'group'    => Manager::GROUP,
                    'status'   => 'pending',
                    'per_page' => -1,
                ],
                'ids'
            )
        );
    }

    public function test_update_queues_a_job_per_upgrader_and_a_finish_job() {
        update_option( 'dokan_is_upgrading_db', [ 'left by a crashed run' ], false );
        $this->assertFalse( dokan()->upgrades->has_ongoing_process(), 'The old flag no longer means an update is running.' );

        dokan()->upgrades->do_upgrade();

        $this->assertSame( 2, $this->count_pending( Manager::UPDATE_HOOK ) );
        $this->assertSame( 1, $this->count_pending( Manager::FINISH_HOOK ) );
        $this->assertTrue( dokan()->upgrades->has_ongoing_process() );
        $this->assertFalse( get_option( 'dokan_is_upgrading_db' ) );
        $this->assertSame(
            [ [ 'queued' => [ crc32( V_9_9_1::class ), crc32( V_9_9_2::class ) ] ] ],
            $this->get_finish_args(),
            'The finish job knows which upgraders this update queued.'
        );
    }

    public function test_a_job_runs_its_upgrader_and_records_the_version() {
        dokan()->upgrades->run_update_callback( V_9_9_1::class );

        $this->assertSame( V_9_9_1::class, get_option( 'dokan_test_upgrader_ran' ) );
        $this->assertSame( '9.9.1', get_option( 'dokan_test_db_version' ) );
    }

    public function test_a_job_for_a_class_that_is_not_an_upgrader_fails() {
        $this->expectException( Exception::class );

        dokan()->upgrades->run_update_callback( self::class );
    }

    public function test_the_stored_version_is_never_lowered() {
        update_option( 'dokan_test_db_version', '9.9.2' );

        V_9_9_1::update_db_version();

        $this->assertSame( '9.9.2', get_option( 'dokan_test_db_version' ) );
    }

    public function test_finish_waits_for_an_upgrader_that_has_not_run() {
        dokan()->upgrades->do_upgrade();
        dokan()->upgrades->finish_update( [ crc32( V_9_9_1::class ), crc32( V_9_9_2::class ) ] );

        $this->assertFalse( get_option( Manager::DONE_OPTION ) );
        $this->assertSame( 2, $this->count_pending( Manager::FINISH_HOOK ), 'The finish job is queued again.' );

        $args = $this->get_finish_args();
        $this->assertSame( $args[0], $args[1], 'The finish job queued again keeps the queued upgraders.' );
    }

    public function test_finish_completes_the_update() {
        dokan()->upgrades->finish_update( [ crc32( V_9_9_1::class ), crc32( V_9_9_2::class ) ] );

        $this->assertSame( 1, did_action( 'dokan_upgrade_finished' ) );
        $this->assertNotEmpty( get_option( Manager::DONE_OPTION ) );
    }

    public function test_finish_leaves_an_upgrader_that_was_not_queued() {
        $finished = did_action( 'dokan_upgrade_finished' );

        // V_9_9_2 came with a plugin update while the queued upgrader ran.
        dokan()->upgrades->finish_update( [ crc32( V_9_9_1::class ) ] );

        $this->assertSame( $finished, did_action( 'dokan_upgrade_finished' ) );
        $this->assertFalse( get_option( Manager::DONE_OPTION ) );
    }

    public function test_notice_follows_the_update() {
        wp_set_current_user( $this->admin_id );
        grant_super_admin( $this->admin_id );

        $title = fn() => implode( '|', array_column( AdminNotice::show_notice( [] ), 'title' ) );

        $this->assertSame( 'Dokan Data Update Required', $title() );

        dokan()->upgrades->do_upgrade();
        $this->assertSame( 'Dokan Data Update In Progress', $title() );

        as_unschedule_all_actions( '', [], Manager::GROUP );
        $this->required = false;
        update_option( Manager::DONE_OPTION, time(), false );
        $this->assertSame( 'Dokan Data Update Complete', $title() );
    }

    public function test_a_failed_job_stops_the_update_and_keeps_its_error() {
        wp_set_current_user( $this->admin_id );
        grant_super_admin( $this->admin_id );

        dokan()->upgrades->do_upgrade();

        $first = as_get_scheduled_actions(
            [
                'hook'     => Manager::UPDATE_HOOK,
                'group'    => Manager::GROUP,
                'status'   => 'pending',
                'orderby'  => 'date',
                'order'    => 'ASC',
                'per_page' => 1,
            ],
            'ids'
        );

        dokan()->upgrades->stop_after_failure( reset( $first ), new Exception( 'Broken upgrader' ) );

        $this->assertSame( 0, $this->count_pending( Manager::UPDATE_HOOK ), 'No later upgrader runs past the failed one.' );
        $this->assertSame( 0, $this->count_pending( Manager::FINISH_HOOK ), 'The versions stay where they are.' );
        $this->assertSame(
            [
                'upgrader' => V_9_9_1::class,
                'message'  => 'Broken upgrader',
                'waiting'  => 1,
            ],
            dokan()->upgrades->get_failed_update()
        );
        $this->assertSame( 'Dokan Data Update Failed', implode( '|', array_column( AdminNotice::show_notice( [] ), 'title' ) ) );

        dokan()->upgrades->do_upgrade();
        $this->assertFalse( get_option( Manager::FAILED_OPTION ), 'Running again clears the failure.' );
    }

    public function test_a_failed_job_of_another_plugin_is_ignored() {
        dokan()->upgrades->do_upgrade();
        $other = as_schedule_single_action( time(), 'some_other_hook' );

        dokan()->upgrades->stop_after_failure( $other, new Exception( 'Not ours' ) );

        $this->assertSame( 2, $this->count_pending( Manager::UPDATE_HOOK ) );
        $this->assertFalse( get_option( Manager::FAILED_OPTION ) );
    }
}
