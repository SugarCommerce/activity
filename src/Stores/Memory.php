<?php
/**
 * A trail kept in memory.
 *
 * @package SugarCommerce\Activity\Stores
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\Activity\Stores;

use SugarCommerce\Activity\Store;

/**
 * A store with no storage, for tests: an entry is the array it was added
 * as, with its `id` and -- unless it said one -- a `date_created` of now.
 *
 * @since 1.0.0
 */
final class Memory implements Store {

	/**
	 * The entries, by id.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $rows = [];

	/**
	 * The last id handed out.
	 *
	 * @var int
	 */
	private int $last = 0;

	/**
	 * How many times sweep() was asked.
	 *
	 * @var int
	 */
	public int $sweeps = 0;

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $entry The columns.
	 *
	 * @return int
	 */
	public function add( array $entry ): int {
		$entry['id']           = ++$this->last;
		$entry['date_created'] = (string) ( $entry['date_created'] ?? gmdate( 'Y-m-d H:i:s' ) );

		$this->rows[ $this->last ] = $entry;

		return $this->last;
	}

	/**
	 * {@inheritDoc}
	 *
	 * Oldest first, as an index on the date would give them.
	 *
	 * @param string             $before Older entries go.
	 * @param array<int, string> $keep   Types never removed.
	 * @param int                $limit  At most this many.
	 *
	 * @return int
	 */
	public function sweep( string $before, array $keep, int $limit ): int {
		++$this->sweeps;

		$old = array_filter(
			$this->rows,
			static fn( array $row ): bool => (string) $row['date_created'] < $before
				&& ! in_array( (string) ( $row['type'] ?? '' ), $keep, true )
		);

		uasort( $old, static fn( array $a, array $b ): int => strcmp( (string) $a['date_created'], (string) $b['date_created'] ) );

		$gone = array_slice( array_keys( $old ), 0, max( 0, $limit ) );

		foreach ( $gone as $id ) {
			unset( $this->rows[ $id ] );
		}

		return count( $gone );
	}

	/**
	 * Every entry kept, by id.
	 *
	 * @return array<int, array<string, mixed>>
	 * @since 1.0.0
	 */
	public function all(): array {
		return $this->rows;
	}

	/**
	 * The newest entry, or null.
	 *
	 * @return array<string, mixed>|null
	 * @since 1.0.0
	 */
	public function last(): ?array {
		return [] !== $this->rows ? $this->rows[ array_key_last( $this->rows ) ] : null;
	}
}
