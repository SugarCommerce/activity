<?php
/**
 * A trail kept by two functions.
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
 * A store made of the plugin's own functions, for a plugin that would
 * rather not write a class: Log takes `[ 'add' => ..., 'sweep' => ... ]`
 * in place of a Store and makes one of these.
 *
 * Either may be left out: a plugin that writes its own rows and asks the
 * library only for retention gives `sweep` alone, and add() writes nothing.
 *
 * @since 1.0.0
 */
final class Callbacks implements Store {

	/**
	 * Keep the callbacks.
	 *
	 * @param callable|null $add   `( array $entry ): int`.
	 * @param callable|null $sweep `( string $before, array $keep, int $limit ): int`.
	 *
	 * @since 1.0.0
	 */
	public function __construct( private $add = null, private $sweep = null ) {}

	/**
	 * {@inheritDoc}
	 *
	 * @param array<string, mixed> $entry The columns.
	 *
	 * @return int
	 */
	public function add( array $entry ): int {
		return is_callable( $this->add ) ? (int) ( $this->add )( $entry ) : 0;
	}

	/**
	 * {@inheritDoc}
	 *
	 * @param string             $before Older entries go.
	 * @param array<int, string> $keep   Types never removed.
	 * @param int                $limit  At most this many.
	 *
	 * @return int
	 */
	public function sweep( string $before, array $keep, int $limit ): int {
		return is_callable( $this->sweep ) ? (int) ( $this->sweep )( $before, $keep, $limit ) : 0;
	}
}
