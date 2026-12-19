<?php
/**
 * Where a plugin keeps its trail.
 *
 * @package SugarCommerce\Activity
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\Activity;

/**
 * The plugin's half: its table. The library never reads or writes storage
 * any other way, and knows none of its columns but the ones an entry is
 * handed over with.
 *
 * Two things are asked of it. `add()` keeps one entry -- `type`,
 * `object_type`, `object_id`, `content`, `user_id` and `via`, and whatever
 * else the plugin handed Log::record() -- and `sweep()` removes what is past
 * its time, a bounded batch at a time, so a first run on a big table never
 * holds a lock for a minute. A table on sugarcommerce/custom-tables has that in one
 * line: its query's own `sweep()`.
 *
 * @since 1.0.0
 */
interface Store {

	/**
	 * Keep an entry.
	 *
	 * @param array<string, mixed> $entry The columns.
	 *
	 * @return int The new entry's id, or 0 when nothing was written.
	 * @since 1.0.0
	 */
	public function add( array $entry ): int;

	/**
	 * Remove a batch of entries written before a moment.
	 *
	 * @param string             $before `Y-m-d H:i:s`, UTC: older entries go.
	 * @param array<int, string> $keep   Types never removed, however old.
	 * @param int                $limit  At most this many.
	 *
	 * @return int How many went.
	 * @since 1.0.0
	 */
	public function sweep( string $before, array $keep, int $limit ): int;
}
