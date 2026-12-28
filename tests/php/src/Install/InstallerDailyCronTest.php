<?php

namespace WeDevs\Dokan\Test\Install;

use ActionScheduler;
use ActionScheduler_CronSchedule;
use ActionScheduler_Store;
use WeDevs\Dokan\Install\Hooks;
use WeDevs\Dokan\Install\Installer;
use WeDevs\Dokan\Test\DokanTestCase;

/**
 * The daily cron completes without add-ons and is scheduled again when Action Scheduler drops it (getdokan/dokan-pro#6563).
 *
 * @group install
 *
 * @covers \WeDevs\Dokan\Install\Installer::ensure_cron_jobs
 * @covers \WeDevs\Dokan\Install\Installer::ensure_cron_jobs_from_admin
 */
class InstallerDailyCronTest extends DokanTestCase {

    /**
     * The daily cron hook.
     */
    const HOOK = 'dokan_daily_midnight_cron';

    public function set_up() {
        parent::set_up();
        as_unschedule_all_actions( self::HOOK );
        delete_transient( 'dokan_cron_jobs_checked' );
    }

    public function tear_down() {
        as_unschedule_all_actions( self::HOOK );
        delete_transient( 'dokan_cron_jobs_checked' );
        remove_filter( 'wp_doing_ajax', '__return_true' );
        parent::tear_down();
    }

    /**
     * IDs of the pending daily cron actions.
     *
     * @return int[]
     */
    protected function pending_ids(): array {
        return array_map(
            'intval',
            as_get_scheduled_actions(
                [
                    'hook'     => self::HOOK,
                    'status'   => ActionScheduler_Store::STATUS_PENDING,
                    'per_page' => -1,
                ],
                'ids'
            )
        );
    }

    /**
     * An Installer that behaves as on Action Scheduler older than 3.9.3, which has no daily recurring hook.
     *
     * @return Installer
     */
    protected function legacy_installer(): Installer {
        return new class() extends Installer {
            protected function has_daily_recurring_hook(): bool {
                return false;
            }
        };
    }

    public function test_noop_callback_is_registered(): void {
        $this->assertNotFalse( has_action( self::HOOK, '__return_null' ) );
    }

    public function test_daily_action_completes_without_add_on_callbacks(): void {
        ( new Installer() )->ensure_cron_jobs();
        $ids = $this->pending_ids();
        $this->assertCount( 1, $ids );

        ActionScheduler::runner()->process_action( $ids[0] );

        $this->assertSame( ActionScheduler_Store::STATUS_COMPLETE, ActionScheduler::store()->get_status( $ids[0] ) );
    }

    public function test_missing_schedule_is_created_as_a_daily_cron(): void {
        ( new Installer() )->ensure_cron_jobs();

        $ids = $this->pending_ids();
        $this->assertCount( 1, $ids );

        $action   = ActionScheduler::store()->fetch_action( $ids[0] );
        $schedule = $action->get_schedule();
        $this->assertInstanceOf( ActionScheduler_CronSchedule::class, $schedule );
        $this->assertSame( '0 0 * * *', $schedule->get_recurrence() );
        $this->assertSame( 'dokan', $action->get_group() );
    }

    public function test_existing_schedule_is_kept(): void {
        WC()->queue()->schedule_cron( time(), '0 0 * * *', self::HOOK, [], 'dokan' );
        $before = $this->pending_ids();

        ( new Installer() )->ensure_cron_jobs();

        $this->assertSame( $before, $this->pending_ids() );
    }

    public function test_repeated_calls_create_one_schedule(): void {
        $installer = new Installer();
        $installer->ensure_cron_jobs();
        $installer->ensure_cron_jobs();
        $installer->ensure_cron_jobs();

        $this->assertCount( 1, $this->pending_ids() );
    }

    public function test_action_scheduler_daily_hook_restores_the_schedule(): void {
        do_action( 'action_scheduler_ensure_recurring_actions' );

        $this->assertCount( 1, $this->pending_ids() );
    }

    public function test_admin_fallback_does_nothing_on_current_action_scheduler(): void {
        ( new Installer() )->ensure_cron_jobs_from_admin();

        $this->assertCount( 0, $this->pending_ids() );
        $this->assertFalse( get_transient( 'dokan_cron_jobs_checked' ) );
    }

    public function test_admin_fallback_restores_the_schedule_on_old_action_scheduler(): void {
        $this->legacy_installer()->ensure_cron_jobs_from_admin();

        $this->assertCount( 1, $this->pending_ids() );
        $this->assertNotFalse( get_transient( 'dokan_cron_jobs_checked' ) );
    }

    public function test_admin_fallback_waits_for_the_transient(): void {
        set_transient( 'dokan_cron_jobs_checked', 1, HOUR_IN_SECONDS );

        $this->legacy_installer()->ensure_cron_jobs_from_admin();

        $this->assertCount( 0, $this->pending_ids() );
    }

    public function test_admin_fallback_skips_ajax_requests(): void {
        add_filter( 'wp_doing_ajax', '__return_true' );

        $this->legacy_installer()->ensure_cron_jobs_from_admin();

        $this->assertCount( 0, $this->pending_ids() );
        $this->assertFalse( get_transient( 'dokan_cron_jobs_checked' ) );
    }

    public function test_deactivation_removes_the_schedule(): void {
        ( new Installer() )->ensure_cron_jobs();
        $this->assertCount( 1, $this->pending_ids() );

        do_action( 'deactivate_' . plugin_basename( DOKAN_FILE ) );

        $this->assertCount( 0, $this->pending_ids() );
    }

    /**
     * @dataProvider boot_hooks
     */
    public function test_the_check_is_hooked_at_boot( string $hook, string $method ): void {
        global $wp_filter;

        $found = false;
        foreach ( $wp_filter[ $hook ]->callbacks ?? [] as $callbacks ) {
            foreach ( $callbacks as $callback ) {
                $function = $callback['function'];
                $found    = $found || ( is_array( $function ) && $function[0] instanceof Hooks && $method === $function[1] );
            }
        }

        $this->assertTrue( $found );
    }

    public function boot_hooks(): array {
        return [
            'Action Scheduler daily hook' => [ 'action_scheduler_ensure_recurring_actions', 'ensure_cron_jobs' ],
            'admin_init fallback'         => [ 'admin_init', 'ensure_cron_jobs_from_admin' ],
        ];
    }

    public function test_activation_leaves_one_daily_schedule(): void {
        $installer = new Installer();
        $installer->do_install();
        $installer->do_install();

        $this->assertCount( 1, $this->pending_ids() );
    }
}
