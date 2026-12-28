<?php

namespace WeDevs\Dokan\Test\Upgrade;

use ActionScheduler;
use ActionScheduler_QueueCleaner;
use ActionScheduler_Store;
use Exception;
use WeDevs\Dokan\Abstracts\DokanUpgrader;
use WeDevs\Dokan\Admin\Tools\ToolsActions;
use WeDevs\Dokan\Test\DokanTestCase;
use WeDevs\Dokan\Upgrade\AdminNotice;
use WeDevs\Dokan\Upgrade\Manager;

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound, PEAR.NamingConventions.ValidClassName.Invalid

/**
 * A test upgrader with its own version key, so Dokan's stored version is not touched.
 */
class V_9_9_1 extends DokanUpgrader {

    /**
     * Error message the first upgrader fails with, or empty to let it pass.
     *
     * @var string
     */
    public static $error = '';

    public static function mark_as_run() {
        if ( self::$error && self::class === static::class ) {
            throw new Exception( esc_html( self::$error ) );
        }

        update_option( 'dokan_test_upgrader_ran', static::class );
    }

    public static function get_db_version_key() {
        return 'dokan_test_db_version';
    }
}

class V_9_9_2 extends V_9_9_1 {}

/**
 * Data updates run as background jobs, one upgrader at a time.
 *
 * @group dokan-upgrade
 *
 * @covers \WeDevs\Dokan\Upgrade\Manager
 * @covers \WeDevs\Dokan\Upgrade\AdminNotice::show_notice
 * @covers \WeDevs\Dokan\Abstracts\DokanUpgrader::update_db_version
 */
class ManagerTest extends DokanTestCase {

    public function set_up() {
        parent::set_up();

        V_9_9_1::$error = '';
        update_option( 'dokan_test_db_version', '9.9.0' );

        add_filter( 'dokan_upgrade_is_upgrade_required', [ $this, 'is_required' ], 999 );
        add_filter( 'dokan_upgrade_upgrades', [ $this, 'get_test_upgrades' ], 999 );
    }

    public function is_required() {
        return (bool) $this->get_test_upgrades();
    }

    /**
     * The test upgraders that are pending: as in Dokan, an upgrader waits while the stored version is below its own.
     *
     * @return array
     */
    public function get_test_upgrades() {
        $upgrades = [
            '9.9.2' => [ V_9_9_2::class ],
            '9.9.1' => [
                [
                    'upgrader' => V_9_9_1::class,
                    'require'  => null,
                ],
            ],
        ];

        return array_filter(
            $upgrades,
            fn( $version ) => version_compare( get_option( 'dokan_test_db_version' ), $version, '<' ),
            ARRAY_FILTER_USE_KEY
        );
    }

    /**
     * Get the pending jobs of a hook, oldest first.
     *
     * @param string $hook Job hook.
     *
     * @return int[]
     */
    protected function get_pending( string $hook ): array {
        return array_values(
            as_get_scheduled_actions(
                [
                    'hook'     => $hook,
                    'group'    => Manager::GROUP,
                    'status'   => 'pending',
                    'orderby'  => 'date',
                    'order'    => 'ASC',
                    'per_page' => -1,
                ],
                'ids'
            )
        );
    }

    /**
     * Run a queued job the way Action Scheduler's queue runner does.
     *
     * @param int $action_id Job id.
     *
     * @return void
     */
    protected function run_job( int $action_id ): void {
        ActionScheduler::runner()->process_action( $action_id, 'test' );
    }

    /**
     * Get the upgrader a job runs.
     *
     * @param int $action_id Job id.
     *
     * @return string
     */
    protected function get_job_upgrader( int $action_id ): string {
        return ActionScheduler::store()->fetch_action( $action_id )->get_args()['upgrader'];
    }

    /**
     * Get the titles of the data update notices the current user sees.
     *
     * @return string[]
     */
    protected function get_notice_titles(): array {
        return array_column( AdminNotice::show_notice( [] ), 'title' );
    }

    public function test_update_queues_only_the_first_upgrader() {
        update_option( 'dokan_is_upgrading_db', [ 'left by a crashed run' ], false );
        $this->assertFalse( dokan()->upgrades->has_ongoing_process(), 'The old flag no longer means an update is running.' );

        dokan()->upgrades->do_upgrade();

        $jobs = $this->get_pending( Manager::UPDATE_HOOK );

        $this->assertCount( 1, $jobs );
        $this->assertSame( V_9_9_1::class, $this->get_job_upgrader( $jobs[0] ), 'The lowest version runs first.' );
        $this->assertSame( [], $this->get_pending( Manager::FINISH_HOOK ) );
        $this->assertTrue( dokan()->upgrades->has_ongoing_process() );
        $this->assertFalse( get_option( 'dokan_is_upgrading_db' ) );
    }

    public function test_an_update_that_is_running_is_not_queued_again() {
        dokan()->upgrades->do_upgrade();
        dokan()->upgrades->do_upgrade();

        $this->assertCount( 1, $this->get_pending( Manager::UPDATE_HOOK ) );
    }

    public function test_each_job_queues_the_next_and_the_last_one_queues_the_finish_job() {
        dokan()->upgrades->do_upgrade();

        $this->run_job( $this->get_pending( Manager::UPDATE_HOOK )[0] );

        $jobs = $this->get_pending( Manager::UPDATE_HOOK );

        $this->assertCount( 1, $jobs );
        $this->assertSame( V_9_9_2::class, $this->get_job_upgrader( $jobs[0] ) );
        $this->assertSame( [], $this->get_pending( Manager::FINISH_HOOK ), 'The update does not finish before its last upgrader.' );

        $this->run_job( $jobs[0] );

        $this->assertSame( [], $this->get_pending( Manager::UPDATE_HOOK ) );
        $this->assertCount( 1, $this->get_pending( Manager::FINISH_HOOK ) );

        $this->run_job( $this->get_pending( Manager::FINISH_HOOK )[0] );

        $this->assertSame( '9.9.2', get_option( 'dokan_test_db_version' ) );
        $this->assertNotEmpty( get_option( Manager::DONE_OPTION ) );
        $this->assertFalse( get_option( Manager::QUEUE_OPTION ) );
        $this->assertFalse( dokan()->upgrades->has_ongoing_process() );
    }

    public function test_a_job_runs_its_upgrader_and_records_the_version() {
        dokan()->upgrades->run_update_callback( V_9_9_1::class );

        $this->assertSame( V_9_9_1::class, get_option( 'dokan_test_upgrader_ran' ) );
        $this->assertSame( '9.9.1', get_option( 'dokan_test_db_version' ) );
    }

    public function test_a_job_run_again_by_hand_queues_nothing() {
        // No update is running, so the job is not on a saved list.
        dokan()->upgrades->run_update_callback( V_9_9_1::class );

        $this->assertFalse( dokan()->upgrades->has_ongoing_process() );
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

    public function test_finish_completes_the_update() {
        $finished = did_action( 'dokan_upgrade_finished' );

        // Every upgrader has run, so none is pending.
        update_option( 'dokan_test_db_version', '9.9.2' );

        dokan()->upgrades->finish_update();

        $this->assertSame( $finished + 1, did_action( 'dokan_upgrade_finished' ) );
        $this->assertNotEmpty( get_option( Manager::DONE_OPTION ) );
    }

    public function test_finish_leaves_an_upgrader_that_is_still_pending() {
        $finished = did_action( 'dokan_upgrade_finished' );

        // The test upgraders came with a plugin update while the queued ones ran.
        dokan()->upgrades->finish_update();

        $this->assertSame( $finished, did_action( 'dokan_upgrade_finished' ) );
        $this->assertFalse( get_option( Manager::DONE_OPTION ) );
    }

    public function test_finish_run_by_hand_during_an_update_does_nothing() {
        dokan()->upgrades->do_upgrade();
        dokan()->upgrades->finish_update();

        $this->assertCount( 2, get_option( Manager::QUEUE_OPTION ), 'The upgraders that wait are still on the list.' );
        $this->assertFalse( get_option( Manager::DONE_OPTION ) );
    }

    public function test_notice_follows_the_update() {
        wp_set_current_user( $this->admin_id );

        $this->assertSame( [ 'Dokan Data Update Required' ], $this->get_notice_titles() );

        dokan()->upgrades->do_upgrade();
        $this->assertSame( [ 'Dokan Data Update In Progress' ], $this->get_notice_titles() );

        $this->run_job( $this->get_pending( Manager::UPDATE_HOOK )[0] );
        $this->run_job( $this->get_pending( Manager::UPDATE_HOOK )[0] );
        $this->assertSame( [ 'Dokan Data Update In Progress' ], $this->get_notice_titles(), 'The finish job still waits.' );

        $this->run_job( $this->get_pending( Manager::FINISH_HOOK )[0] );
        $this->assertSame( [ 'Dokan Data Update Complete' ], $this->get_notice_titles() );
    }

    public function test_the_notice_needs_the_capability_of_the_tools_buttons() {
        wp_set_current_user( $this->factory()->user->create( [ 'role' => 'shop_manager' ] ) );
        $this->assertSame( [ 'Dokan Data Update Required' ], $this->get_notice_titles() );

        wp_set_current_user( $this->factory()->user->create( [ 'role' => 'seller' ] ) );
        $this->assertSame( [], $this->get_notice_titles() );
    }

    public function test_a_failed_job_stops_the_update_and_keeps_its_error() {
        wp_set_current_user( $this->admin_id );

        V_9_9_1::$error = 'Could not add the vendor_earning column to the dokan_vendor_balance table.';

        dokan()->upgrades->do_upgrade();

        $first = $this->get_pending( Manager::UPDATE_HOOK )[0];

        $this->run_job( $first );

        $this->assertSame( ActionScheduler_Store::STATUS_FAILED, ActionScheduler::store()->get_status( $first ) );
        $this->assertFalse( dokan()->upgrades->has_ongoing_process(), 'No later upgrader runs past the failed one.' );
        $this->assertSame( '9.9.0', get_option( 'dokan_test_db_version' ), 'The versions stay where they are.' );
        $this->assertSame(
            [
                'upgrader' => V_9_9_1::class,
                'message'  => 'Could not add the vendor_earning column to the dokan_vendor_balance table.',
                'reason'   => 'error',
                'waiting'  => 1,
            ],
            dokan()->upgrades->get_failed_update()
        );
        $this->assertSame( [ 'Dokan Data Update Needs Attention' ], $this->get_notice_titles() );

        dokan()->upgrades->do_upgrade();
        $this->assertFalse( get_option( Manager::FAILED_OPTION ), 'Running again clears the failure.' );
    }

    public function test_running_again_continues_from_the_upgrader_the_update_stopped_at() {
        wp_set_current_user( $this->admin_id );

        V_9_9_1::$error = 'Could not add the vendor_earning column to the dokan_vendor_balance table.';

        dokan()->upgrades->do_upgrade();
        $this->run_job( $this->get_pending( Manager::UPDATE_HOOK )[0] );

        // Another upgrader of the same plugin raised the stored version past the failed one.
        update_option( 'dokan_test_db_version', '9.9.2' );

        $this->assertSame( [ 'Dokan Data Update Needs Attention' ], $this->get_notice_titles(), 'The stopped run still shows.' );
        $this->assertTrue( dokan()->upgrades->can_start_update() );

        V_9_9_1::$error = '';

        dokan()->upgrades->do_upgrade();

        $this->assertSame( V_9_9_1::class, $this->get_job_upgrader( $this->get_pending( Manager::UPDATE_HOOK )[0] ), 'The failed upgrader is not skipped.' );
    }

    public function test_a_job_whose_process_was_killed_stops_the_update() {
        wp_set_current_user( $this->admin_id );

        dokan()->upgrades->do_upgrade();

        $first = $this->get_pending( Manager::UPDATE_HOOK )[0];

        // The process dies mid-job: the job stays "in progress" until Action Scheduler's cleaner fails it.
        ActionScheduler::store()->log_execution( $first );
        add_filter( 'action_scheduler_failure_period', '__return_zero' );
        ( new ActionScheduler_QueueCleaner() )->mark_failures();
        remove_filter( 'action_scheduler_failure_period', '__return_zero' );

        $this->assertSame( ActionScheduler_Store::STATUS_FAILED, ActionScheduler::store()->get_status( $first ) );
        $this->assertFalse( dokan()->upgrades->has_ongoing_process() );
        $this->assertSame( '9.9.0', get_option( 'dokan_test_db_version' ) );
        $this->assertSame( V_9_9_1::class, dokan()->upgrades->get_failed_update()['upgrader'] );
        $this->assertSame( [ 'Dokan Data Update Needs Attention' ], $this->get_notice_titles() );

        $description = AdminNotice::show_notice( [] )[0]['description'];

        $this->assertStringContainsString( 'The update at Dokan Lite 9.9.1 is taking longer than expected and may still be running.', $description );
        $this->assertStringContainsString( 'If this notice is still here after a few minutes, click Run Again to continue from Dokan Lite 9.9.1.', $description );
        $this->assertStringNotContainsString( 'Fix the error', $description, 'A second click while the job still runs would run the upgrader twice.' );

        // The job was only slow: its process finishes after Action Scheduler gave up on it.
        dokan()->upgrades->run_update_callback( V_9_9_1::class );

        $this->assertFalse( get_option( Manager::FAILED_OPTION ), 'A job that did finish is not a failure.' );
        $this->assertSame( V_9_9_2::class, $this->get_job_upgrader( $this->get_pending( Manager::UPDATE_HOOK )[0] ) );
    }

    public function test_a_cancelled_job_stops_the_update() {
        wp_set_current_user( $this->admin_id );

        dokan()->upgrades->do_upgrade();

        // An admin cancels the job on the Scheduled Actions screen.
        ActionScheduler::store()->cancel_action( $this->get_pending( Manager::UPDATE_HOOK )[0] );

        $this->assertFalse( dokan()->upgrades->has_ongoing_process() );
        $this->assertSame( '9.9.0', get_option( 'dokan_test_db_version' ) );
        $this->assertSame( V_9_9_1::class, dokan()->upgrades->get_failed_update()['upgrader'] );
        $this->assertSame( [ 'Dokan Data Update Needs Attention' ], $this->get_notice_titles() );

        $description = AdminNotice::show_notice( [] )[0]['description'];

        $this->assertStringContainsString( 'The update stopped at Dokan Lite 9.9.1 because its job was cancelled. The 1 update after it has not run yet, so it changed nothing. Click Run Again to continue from Dokan Lite 9.9.1.', $description );
        $this->assertStringNotContainsString( 'Fix the error', $description, 'A cancelled job has no error to fix.' );
    }

    public function test_a_deleted_job_stops_the_update() {
        wp_set_current_user( $this->admin_id );

        dokan()->upgrades->do_upgrade();

        // An admin deletes the job on the Scheduled Actions screen, which reports no failure.
        ActionScheduler::store()->delete_action( $this->get_pending( Manager::UPDATE_HOOK )[0] );

        // Another upgrader of the same plugin raised the stored version past the deleted one.
        update_option( 'dokan_test_db_version', '9.9.2' );

        $this->assertSame( [ 'Dokan Data Update Needs Attention' ], $this->get_notice_titles() );
        $this->assertStringContainsString(
            'The update stopped at Dokan Lite 9.9.1 because its job was deleted. The 1 update after it has not run yet, so it changed nothing. Click Run Again to continue from Dokan Lite 9.9.1.',
            AdminNotice::show_notice( [] )[0]['description']
        );

        dokan()->upgrades->do_upgrade();

        $this->assertSame( V_9_9_1::class, $this->get_job_upgrader( $this->get_pending( Manager::UPDATE_HOOK )[0] ), 'The deleted upgrader is not skipped.' );
    }

    public function test_a_deleted_finish_job_can_be_run_again() {
        wp_set_current_user( $this->admin_id );

        dokan()->upgrades->do_upgrade();
        $this->run_job( $this->get_pending( Manager::UPDATE_HOOK )[0] );
        $this->run_job( $this->get_pending( Manager::UPDATE_HOOK )[0] );

        ActionScheduler::store()->delete_action( $this->get_pending( Manager::FINISH_HOOK )[0] );

        $this->assertSame( [ 'Dokan Data Update Needs Attention' ], $this->get_notice_titles(), 'The update does not end without a notice.' );
        $this->assertStringContainsString(
            'Every update ran, but the last step did not finish: The job was deleted. Click Run Again to finish the update.',
            AdminNotice::show_notice( [] )[0]['description']
        );
        $this->assertTrue( dokan()->upgrades->can_start_update() );

        dokan()->upgrades->do_upgrade();

        $this->assertSame( [], $this->get_pending( Manager::UPDATE_HOOK ), 'No upgrader runs a second time.' );

        $this->run_job( $this->get_pending( Manager::FINISH_HOOK )[0] );

        $this->assertSame( [ 'Dokan Data Update Complete' ], $this->get_notice_titles() );
        $this->assertNull( dokan()->upgrades->get_failed_update() );
    }

    public function test_a_finish_job_that_fails_can_be_run_again() {
        wp_set_current_user( $this->admin_id );

        dokan()->upgrades->do_upgrade();
        $this->run_job( $this->get_pending( Manager::UPDATE_HOOK )[0] );
        $this->run_job( $this->get_pending( Manager::UPDATE_HOOK )[0] );

        // Another plugin's callback throws on the finished hook, so the finish job fails after every upgrader ran.
        $throw = function () {
            throw new Exception( 'Could not refresh the vendor dashboard cache.' );
        };

        add_action( 'dokan_upgrade_finished', $throw );
        $this->run_job( $this->get_pending( Manager::FINISH_HOOK )[0] );
        remove_action( 'dokan_upgrade_finished', $throw );

        $this->assertFalse( get_option( Manager::DONE_OPTION ) );
        $this->assertSame( [ 'Dokan Data Update Needs Attention' ], $this->get_notice_titles(), 'The update does not end without a notice.' );
        $this->assertStringContainsString(
            'Every update ran, but the last step did not finish: Could not refresh the vendor dashboard cache. Click Run Again to finish the update.',
            AdminNotice::show_notice( [] )[0]['description']
        );
        $this->assertTrue( dokan()->upgrades->can_start_update() );

        dokan()->upgrades->do_upgrade();

        $this->assertSame( [], $this->get_pending( Manager::UPDATE_HOOK ), 'No upgrader runs a second time.' );

        $this->run_job( $this->get_pending( Manager::FINISH_HOOK )[0] );

        $this->assertSame( [ 'Dokan Data Update Complete' ], $this->get_notice_titles() );
    }

    public function test_a_failed_job_of_another_plugin_is_ignored() {
        dokan()->upgrades->do_upgrade();
        $other = as_schedule_single_action( time(), 'some_other_hook' );

        dokan()->upgrades->stop_after_failure( $other, new Exception( 'Could not send the scheduled report email.' ) );

        $this->assertCount( 1, $this->get_pending( Manager::UPDATE_HOOK ) );
        $this->assertFalse( get_option( Manager::FAILED_OPTION ) );
    }

    public function test_the_failed_notice_prints_the_error_as_one_line_of_text() {
        wp_set_current_user( $this->admin_id );

        // Only the last upgrader is pending, so nothing waits after it.
        update_option( 'dokan_test_db_version', '9.9.1' );

        dokan()->upgrades->do_upgrade();
        dokan()->upgrades->stop_after_failure(
            $this->get_pending( Manager::UPDATE_HOOK )[0],
            // A database error as WordPress prints it: markup, then the failed query on the next line.
            new Exception( "<strong>WordPress database error:</strong> [Table wp_dokan_vendor_balance does not exist]\nALTER TABLE wp_dokan_vendor_balance ADD vendor_earning decimal(19,4)" )
        );

        $description = AdminNotice::show_notice( [] )[0]['description'];

        $this->assertStringNotContainsString( '<', $description, 'The notice prints its description as HTML.' );
        $this->assertStringContainsString( 'The update stopped at Dokan Lite 9.9.2 with this error: WordPress database error: [Table wp_dokan_vendor_balance does not exist].', $description );
        $this->assertStringContainsString( 'click Run Again to continue from Dokan Lite 9.9.2.', $description );
        $this->assertStringNotContainsString( 'ALTER TABLE', $description );
        $this->assertStringNotContainsString( 'have not run yet', $description, 'Nothing waits after the last upgrader.' );
    }

    public function test_an_error_without_a_message_is_named_unknown() {
        wp_set_current_user( $this->admin_id );

        dokan()->upgrades->do_upgrade();
        dokan()->upgrades->stop_after_failure( $this->get_pending( Manager::UPDATE_HOOK )[0], new Exception() );

        $this->assertStringContainsString(
            'The update stopped at Dokan Lite 9.9.1 with this error: Unknown error.',
            AdminNotice::show_notice( [] )[0]['description']
        );
    }

    public function test_the_tools_button_says_what_it_did() {
        $tools = new ToolsActions();

        $this->assertStringContainsString( 'started', $tools->run_db_updater()['message'] );
        $this->assertCount( 1, $this->get_pending( Manager::UPDATE_HOOK ) );

        $this->assertStringContainsString( 'already running', $tools->run_db_updater()['message'] );
        $this->assertCount( 1, $this->get_pending( Manager::UPDATE_HOOK ) );

        $this->run_job( $this->get_pending( Manager::UPDATE_HOOK )[0] );
        $this->run_job( $this->get_pending( Manager::UPDATE_HOOK )[0] );
        $this->run_job( $this->get_pending( Manager::FINISH_HOOK )[0] );

        $this->assertStringContainsString( 'up to date', $tools->run_db_updater()['message'] );
    }
}
