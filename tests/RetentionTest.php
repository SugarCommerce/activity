<?php
/**
 * How long entries are kept.
 *
 * @package SugarCommerce\Activity
 */

declare( strict_types=1 );

namespace SugarCommerce\Activity\Tests;

use SugarCommerce\Activity\Stores\Memory;

/**
 * Inside the window kept, outside it gone, a batch at a time, within the
 * limit and the budget.
 */
final class RetentionTest extends TestCase {

	public function test_entries_inside_the_window_stay_and_those_outside_go(): void {
		$this->trail( [ 'days' => 30 ] );

		$old     = $this->aged( 31 );
		$edge    = $this->aged( 29 );
		$fresh   = $this->aged( 0 );
		$kept    = $this->aged( 400, 'consent' );
		$ancient = $this->aged( 400, 'edited' );

		$this->assertSame( 2, $this->log->retention()->prune() );

		$left = array_keys( $this->store->all() );

		$this->assertNotContains( $old, $left );
		$this->assertNotContains( $ancient, $left );
		$this->assertContains( $edge, $left );
		$this->assertContains( $fresh, $left );
		$this->assertContains( $kept, $left, 'A type registered `keep` is never removed.' );
	}

	public function test_days_come_from_the_plugin_through_its_filter_and_nought_keeps_everything(): void {
		$days = 10;
		$this->trail(
			[
				'days' => static function () use ( &$days ): int {
					return $days;
				},
			]
		);

		$this->assertSame( 10, $this->log->retention()->days() );

		add_filter( 'test_activity_retention_days', static fn( int $days ): int => $days * 2 );
		$this->assertSame( 20, $this->log->retention()->days() );

		$this->aged( 1000 );
		$days = 0;

		$this->assertSame( 0, $this->log->retention()->days() );
		$this->assertSame( 0, $this->log->retention()->prune(), 'Nought keeps everything.' );
		$this->assertCount( 1, $this->store->all() );
		$this->assertSame( 0, $this->store->sweeps, 'And never asks the store.' );
	}

	public function test_nothing_goes_while_paused(): void {
		$hold = true;
		$this->trail(
			[
				'days'   => 30,
				'paused' => static function () use ( &$hold ): bool {
					return $hold;
				},
			]
		);

		$this->aged( 100 );

		$this->assertSame( 0, $this->log->retention()->prune() );
		$this->assertCount( 1, $this->store->all() );

		$hold = false;
		$this->assertSame( 1, $this->log->retention()->prune() );
	}

	public function test_a_backlog_goes_a_batch_at_a_time_up_to_the_limit(): void {
		$this->trail(
			[
				'days'  => 30,
				'batch' => 3,
				'limit' => 7,
			]
		);

		for ( $i = 0; $i < 10; $i++ ) {
			$this->aged( 40 + $i );
		}

		$this->assertSame( 7, $this->log->retention()->prune() );
		$this->assertSame( 3, $this->store->sweeps, 'Three, three and one.' );
		$this->assertSame( 3, $this->log->retention()->prune() );
		$this->assertSame( 0, $this->log->retention()->prune() );
	}

	public function test_a_run_starts_no_batch_once_its_budget_is_spent(): void {
		$now = 1000.0;
		$this->trail(
			[
				'days'   => 30,
				'batch'  => 2,
				'budget' => 5,
				'clock'  => static function () use ( &$now ): float {
					// Each batch takes three seconds.
					$now += 3;

					return $now;
				},
			]
		);

		for ( $i = 0; $i < 10; $i++ ) {
			$this->aged( 40 + $i );
		}

		$this->assertSame( 4, $this->log->retention()->prune(), 'Two batches: the second ends past the budget.' );
		$this->assertCount( 6, $this->store->all() );
	}

	public function test_the_daily_job_is_scheduled_and_a_cut_short_run_asks_for_more(): void {
		$this->trail(
			[
				'days'  => 30,
				'batch' => 2,
				'limit' => 2,
				'job'   => 'test_prune',
			]
		);

		$retention = $this->log->retention();

		for ( $i = 0; $i < 5; $i++ ) {
			$this->aged( 40 + $i );
		}

		$this->assertSame( 2, $retention->prune() );
		$this->assertFalse( wp_next_scheduled( 'test_prune', [ 'more' ] ), 'Not hooked: nothing scheduled behind the plugin’s back.' );

		$retention->listen();
		do_action( 'admin_init' );
		$this->assertNotFalse( wp_next_scheduled( 'test_prune' ) );

		do_action( 'test_prune' );
		$this->assertNotFalse( wp_next_scheduled( 'test_prune', [ 'more' ] ), 'A full batch: more in a minute.' );
		$this->assertCount( 1, $this->store->all() );

		$retention->unschedule();
		$this->assertFalse( wp_next_scheduled( 'test_prune' ) );
		$this->assertFalse( wp_next_scheduled( 'test_prune', [ 'more' ] ) );

		$this->assertSame( 'test_activity_prune', $this->trail()->retention()->job() );
	}

	public function test_a_store_is_handed_the_moment_the_kept_types_and_the_batch(): void {
		$asked = [];
		$this->log = new \SugarCommerce\Activity\Log(
			'test',
			[
				'sweep' => static function ( string $before, array $keep, int $limit ) use ( &$asked ): int {
					$asked[] = [ $before, $keep, $limit ];

					return 0;
				},
			],
			[
				'days'  => 1,
				'batch' => 50,
				'types' => [ 'consent' => [ 'keep' => true ] ],
			]
		);

		$this->log->retention()->prune();

		$this->assertCount( 1, $asked );
		$this->assertEqualsWithDelta( time() - DAY_IN_SECONDS, strtotime( $asked[0][0] . ' UTC' ), 2 );
		$this->assertSame( [ 'consent' ], $asked[0][1] );
		$this->assertSame( 50, $asked[0][2] );
	}

	public function test_memory_sweeps_the_oldest_first(): void {
		$store = new Memory();
		$new   = $store->add( [ 'date_created' => '2020-01-02 00:00:00' ] );
		$old   = $store->add( [ 'date_created' => '2020-01-01 00:00:00' ] );

		$this->assertSame( 1, $store->sweep( '2021-01-01 00:00:00', [], 1 ) );
		$this->assertSame( [ $new ], array_keys( $store->all() ) );
		$this->assertNotSame( $old, $new );
	}
}
