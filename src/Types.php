<?php
/**
 * The kinds of entry a trail holds.
 *
 * @package SugarCommerce\Activity
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\Activity;

/**
 * One registry of types, filterable, with defaults for what a type leaves
 * out.
 *
 * A type is keyed by the word stored with each entry and says at least its
 * `label`. Two keys mean something here: `unattended` -- written when
 * nobody is signed in (Log::wanted()) -- and `keep` -- never cleared out by
 * retention. Anything else is the plugin's: an icon, a tone, a group, the
 * kind of record it is about. The plugin's `defaults` fill in what a type
 * leaves out, and a key whose default is a bool or a string is made one, so
 * an add-on's `'unattended' => 1` reads as true.
 *
 * Asked each time: a test, or an add-on loaded late, that adds a filter is
 * heard at once.
 *
 * @since 1.0.0
 */
final class Types {

	/**
	 * Keep the trail it belongs to.
	 *
	 * @param Log $log The trail.
	 *
	 * @since 1.0.0
	 */
	public function __construct( private Log $log ) {}

	/**
	 * Every type, by key, through the plugin's `types` filter.
	 *
	 * @return array<string, array<string, mixed>>
	 * @since 1.0.0
	 */
	public function all(): array {
		$types = $this->log->setting( 'types', [] );
		$types = is_callable( $types ) ? $types() : $types;
		$types = (array) $this->log->filter( 'types', (array) $types );
		$clean = [];

		foreach ( $types as $key => $type ) {
			$key = $this->key( (string) $key );

			if ( '' === $key || ! is_array( $type ) ) {
				continue;
			}

			$clean[ $key ] = $this->shape( $key, $type );
		}

		return $clean;
	}

	/**
	 * One type, or null for one nobody registered.
	 *
	 * @param string $key The type.
	 *
	 * @return array<string, mixed>|null
	 * @since 1.0.0
	 */
	public function get( string $key ): ?array {
		return $this->all()[ $key ] ?? null;
	}

	/**
	 * A type nobody registered, as the defaults would have it.
	 *
	 * @param string $key The type.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	public function fallback( string $key ): array {
		return $this->shape( $key, [] );
	}

	/**
	 * The types retention leaves alone.
	 *
	 * @return array<int, string>
	 * @since 1.0.0
	 */
	public function kept(): array {
		return array_keys( array_filter( $this->all(), static fn( array $type ): bool => ! empty( $type['keep'] ) ) );
	}

	/**
	 * A key as it is stored: lower case, and no longer than the plugin's
	 * column holds.
	 *
	 * @param string $key What was given.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function key( string $key ): string {
		$key  = sanitize_key( $key );
		$most = (int) $this->log->setting( 'max_type', 0 );

		return $most > 0 ? substr( $key, 0, $most ) : $key;
	}

	/**
	 * A type over the defaults, each key the kind its default is.
	 *
	 * @param string               $key  The type.
	 * @param array<string, mixed> $type What it says.
	 *
	 * @return array<string, mixed>
	 * @since 1.0.0
	 */
	private function shape( string $key, array $type ): array {
		$defaults = array_merge( [ 'label' => $this->log->label( $key ) ], (array) $this->log->setting( 'defaults', [] ) );
		$type     = array_merge( $defaults, $type );

		foreach ( $defaults as $name => $default ) {
			if ( is_bool( $default ) ) {
				$type[ $name ] = ! empty( $type[ $name ] );
			} elseif ( is_string( $default ) ) {
				$type[ $name ] = is_scalar( $type[ $name ] ) ? (string) $type[ $name ] : $default;
			}
		}

		return $type;
	}
}
