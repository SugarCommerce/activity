<?php
/**
 * How long a trail is kept.
 *
 * @package SugarCommerce\Activity
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\Activity;

use SugarCommerce\CustomTables\Retention as Tables;

/**
 * Entries older than so many days cleared out, a bounded batch at a time.
 *
 * The trail's settings over sugarcommerce/custom-tables's Retention, as one table
 * whose sweep is the store's: the batches, the limit, the budget, the hold
 * and the daily job are that registry's, so a trail is cleared out the way
 * every other table is.
 *
 * Settings, each optional:
 *
 * - `days`: how many days are kept, an int or `( ): int`; 365. Through the
 *   plugin's `retention_days` filter; 0 keeps everything;
 * - `paused`: `( ): bool`, nothing is removed while it says so -- a legal
 *   hold, a table not installed;
 * - `batch`: the most rows one sweep of the store removes; 1,000;
 * - `limit`: the most rows one run removes; 0 for as many as the budget
 *   allows;
 * - `budget`: the most seconds one run spends; 20. A run stops starting
 *   new batches once it is spent;
 * - `job`: the daily WP-Cron hook, `{context}_activity_prune` unless it
 *   says. Nothing is scheduled unless the plugin calls schedule();
 * - `clock`: `( ): float`, seconds now; microtime(). For tests.
 *
 * Types registered `keep` are never removed, however old.
 *
 * @since 1.0.0
 */
final class Retention {

	/**
	 * The registry the trail is cleared out by, made when first asked for.
	 *
	 * @var Tables|null
	 */
	private ?Tables $tables = null;

	/**
	 * Keep the trail it belongs to.
	 *
	 * @param Log $log The trail.
	 *
	 * @since 1.0.0
	 */
	public function __construct( private Log $log ) {}

	/**
	 * Hook the daily job to prune(), and keep it scheduled: a site restored
	 * without its cron, or updated without reactivating, still gets its
	 * clear-out.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function listen(): void {
		$this->tables()->listen( [ $this, 'prune' ] );
	}

	/**
	 * The daily job's hook.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function job(): string {
		return (string) $this->log->setting( 'job', $this->log->context() . '_activity_prune' );
	}

	/**
	 * Start the daily run, if it is not already.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function schedule(): void {
		$this->tables()->schedule();
	}

	/**
	 * Stop the daily run, and any catching up.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function unschedule(): void {
		$this->tables()->unschedule();
	}

	/**
	 * How many days an entry is kept.
	 *
	 * @return int 0 for ever.
	 * @since 1.0.0
	 */
	public function days(): int {
		$days = $this->log->setting( 'days', 365 );
		$days = is_callable( $days ) ? $days() : $days;

		return max( 0, (int) $this->log->filter( 'retention_days', (int) $days ) );
	}

	/**
	 * Whether nothing may be removed now.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function paused(): bool {
		$paused = $this->log->setting( 'paused' );

		return is_callable( $paused ) && (bool) $paused();
	}

	/**
	 * The most rows one sweep of the store removes.
	 *
	 * @return int
	 * @since 1.0.0
	 */
	public function batch(): int {
		return max( 1, (int) $this->log->setting( 'batch', 1000 ) );
	}

	/**
	 * Remove what is past the period: a batch at a time, until none is
	 * left, the limit is reached or the budget is spent.
	 *
	 * When the daily job is hooked and a run stopped with a full batch
	 * behind it, the job runs again in a minute rather than in a day, so a
	 * site that has just shortened the period catches up without one run
	 * holding a lock on a large table.
	 *
	 * @param mixed $more `more` when the job is catching up; unused.
	 *
	 * @return int How many went.
	 * @since 1.0.0
	 */
	public function prune( mixed $more = null ): int {
		return $this->tables()->sweep( $more );
	}

	/**
	 * The trail as one table of data's Retention: its store's sweep, with
	 * the kinds kept, and the trail's settings.
	 *
	 * @return Tables
	 * @since 1.0.0
	 */
	private function tables(): Tables {
		if ( null !== $this->tables ) {
			return $this->tables;
		}

		$log = $this->log;

		$this->tables = new Tables(
			$log->context(),
			[
				'job'   => $this->job(),
				'clock' => $log->setting( 'clock' ),
			]
		);

		return $this->tables->register(
			'activity',
			[
				'sweep'  => static fn( string $before, int $limit ): int => $log->store()->sweep( $before, $log->types()->kept(), $limit ),
				'days'   => [ $this, 'days' ],
				'paused' => [ $this, 'paused' ],
				'batch'  => $this->batch(),
				'limit'  => max( 0, (int) $log->setting( 'limit', 0 ) ),
				'budget' => max( 0.0, (float) $log->setting( 'budget', 20 ) ),
			]
		);
	}
}
