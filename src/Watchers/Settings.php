<?php
/**
 * The trail of a settings option.
 *
 * @package SugarCommerce\Activity\Watchers
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\Activity\Watchers;

use SugarCommerce\Activity\Log;

/**
 * A save of a plugin's settings, one entry a setting changed.
 *
 * Settings are one option, written by a settings screen, a wizard, the API
 * and anything else that updates it. So this listens to the option and
 * compares the two versions of it, which catches every one of them -- and
 * only a person's: nobody signed in writing the option is the plugin
 * working something out, not a change anybody made.
 *
 * A secret -- a key, a password, a token, a signing secret -- is said by
 * name only: "Changed Live secret key". Its value, old or new, is never
 * handed to the trail. Anything else is said old and new, a switch as on
 * and off, a value too long for a line by name.
 *
 * A setting that is a list of rows with ids -- webhook endpoints, say --
 * is said a row at a time: added, changed (in the fields the plugin names)
 * and removed.
 *
 * Settings, `option` required:
 *
 * - `option`: the option's name;
 * - `type`: the entry's type; `settings_changed`;
 * - `object_type`: what the entries are about; `settings`;
 * - `labels`: a setting's label, by key, or `( string $key ): string`;
 *   the trail's label() for the rest;
 * - `values`: what a setting's values are called -- a choice's label,
 *   not what is stored ("Sale −25%", not `saving`): by setting, value =>
 *   name, or `( string $key, string $value ): ?string`, null to say the
 *   value as it is;
 * - `sentences`: `( string $key, mixed $old, mixed $current, string $was,
 *   string $now ): string|array|null`, a setting's own line ("Turned off
 *   the Sale badge"), or lines, one entry each -- a list of rows saying
 *   what changed in each -- handed both values and both as they would be
 *   said ('' for a value too big for a line); null for the usual one, ''
 *   or none to write nothing (a value that only moved from unset to its
 *   default). Never asked about a secret;
 * - `secrets`: settings that are secrets whatever they are called;
 * - `secret_pattern`: what a secret's name looks like;
 * - `sealed`: `( mixed $value ): bool`, whether a value is one stored
 *   encrypted, which makes its setting a secret;
 * - `skip`: `( ): bool`, nothing is written while it says so -- the plugin
 *   moving its own secrets to new keys;
 * - `lists`: by setting, how a list is said: `id` (the field naming a row;
 *   `id`), `name` (`( array $row ): string`, what a row is called),
 *   `fields` (field => `[ 'label' => …, 'say' => 'from'|'name'|'switch' ]`:
 *   "address from …", "events", "switched on" -- and `show`,
 *   `( string ): string`, for the value `from` quotes; a field not named
 *   here, its secret, is never compared or said), `types` (`added`, `changed`,
 *   `removed` => the entry's type), `object_type`, and `words` (`added`,
 *   `changed`, `removed`).
 *
 * @since 1.0.0
 */
final class Settings {

	/**
	 * What a secret's name looks like, unless the plugin says.
	 *
	 * @since 1.0.0
	 */
	public const SECRET = '/secret|password|token|_key$|^key$|api_key/';

	/**
	 * Keep the trail and the settings.
	 *
	 * @param Log                  $log    The trail.
	 * @param array<string, mixed> $config The settings.
	 *
	 * @since 1.0.0
	 */
	public function __construct( private Log $log, private array $config ) {}

	/**
	 * Hook the option: updated, and added by its first save of all.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function listen(): void {
		$option = (string) ( $this->config['option'] ?? '' );

		if ( '' === $option ) {
			return;
		}

		add_action( 'update_option_' . $option, [ $this, 'changed' ], 20, 2 );
		add_action( 'add_option_' . $option, fn( $name, $value ) => $this->changed( [], $value ), 20, 2 );
	}

	/**
	 * Log what a save changed.
	 *
	 * @param mixed $before The settings as they were.
	 * @param mixed $after  The settings as saved.
	 *
	 * @return int How many entries were written.
	 * @since 1.0.0
	 */
	public function changed( mixed $before, mixed $after ): int {
		$skip = $this->config['skip'] ?? null;

		if ( get_current_user_id() < 1 || ( is_callable( $skip ) && $skip() ) ) {
			return 0;
		}

		$before  = is_array( $before ) ? $before : [];
		$after   = is_array( $after ) ? $after : [];
		$lists   = (array) ( $this->config['lists'] ?? [] );
		$written = 0;

		foreach ( array_unique( array_merge( array_keys( $before ), array_keys( $after ) ) ) as $key ) {
			$key = (string) $key;
			$old = $before[ $key ] ?? null;
			$current = $after[ $key ] ?? null;

			if ( self::norm( $old ) === self::norm( $current ) ) {
				continue;
			}

			// Off, said as nothing, as false or as nought, is still off.
			if ( self::is_switch( $old ) && self::is_switch( $current ) && empty( $old ) === empty( $current ) ) {
				continue;
			}

			if ( isset( $lists[ $key ] ) ) {
				$written += $this->rows( (array) $lists[ $key ], (array) $old, (array) $current );
				continue;
			}

			foreach ( $this->describe( $key, $old, $current ) as $sentence ) {
				$written += (int) ( $this->log->record(
					(string) ( $this->config['type'] ?? 'settings_changed' ),
					(string) ( $this->config['object_type'] ?? 'settings' ),
					0,
					$sentence
				) > 0 );
			}
		}

		return $written;
	}

	/**
	 * Whether a setting holds a secret, whose value is never logged.
	 *
	 * By its name, by the plugin's list, and by its value: anything stored
	 * sealed is one. Through the plugin's `secret_setting` filter.
	 *
	 * @param string $key   The setting.
	 * @param mixed  $value A value it has had.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function secret( string $key, mixed $value = null ): bool {
		$sealed = $this->config['sealed'] ?? null;
		$secret = (bool) preg_match( (string) ( $this->config['secret_pattern'] ?? self::SECRET ), $key )
			|| in_array( $key, (array) ( $this->config['secrets'] ?? [] ), true )
			|| ( null !== $value && is_callable( $sealed ) && $sealed( $value ) );

		return (bool) $this->log->filter( 'secret_setting', $secret, $key );
	}

	/**
	 * What a setting is called.
	 *
	 * @param string $key The setting.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function label( string $key ): string {
		$labels = $this->config['labels'] ?? [];

		if ( is_callable( $labels ) ) {
			return (string) $labels( $key );
		}

		return (string) ( ( (array) $labels )[ $key ] ?? $this->log->label( $key ) );
	}

	/**
	 * One setting's change, in words.
	 *
	 * @param string $key The setting.
	 * @param mixed  $old What it was.
	 * @param mixed  $current What it is.
	 *
	 * @return array<int, string> Its lines; none to write nothing.
	 * @since 1.0.0
	 */
	private function describe( string $key, mixed $old, mixed $current ): array {
		$label = $this->label( $key );

		if ( $this->secret( $key, $old ) || $this->secret( $key, $current ) ) {
			return [ sprintf( $this->log->word( 'setting_named' ), $label ) ];
		}

		$sayable = self::sayable( $old ) && self::sayable( $current );

		// A choice is said by its name, even one stored as 0 or 1.
		$named  = $sayable && ( null !== $this->value_name( $key, $old ) || null !== $this->value_name( $key, $current ) );
		$on_off = $sayable && ! $named && self::is_switch( $old ) && self::is_switch( $current );
		$was    = $sayable ? $this->say( $old, $on_off, $key ) : '';
		$now    = $sayable ? $this->say( $current, $on_off, $key ) : '';
		$own    = $this->config['sentences'] ?? null;

		// The plugin's own line, or lines -- a list of rows says what
		// changed in each -- first, so a value too big for a line can
		// still be said in parts.
		if ( is_callable( $own ) ) {
			$sentences = $own( $key, $old, $current, $was, $now );

			if ( null !== $sentences ) {
				return array_values( array_filter( array_map( 'strval', (array) $sentences ), static fn( string $line ): bool => '' !== trim( $line ) ) );
			}
		}

		if ( ! $sayable ) {
			return [ sprintf( $this->log->word( 'setting_named' ), $label ) ];
		}

		return [ sprintf( $this->log->word( 'setting_changed' ), $label, $was, $now ) ];
	}


	/**
	 * What a setting's value is called, when the plugin names it: a
	 * choice's label.
	 *
	 * @param string $key   The setting.
	 * @param mixed  $value The value.
	 *
	 * @return string|null Null to say the value as it is.
	 * @since 1.0.0
	 */
	public function value_name( string $key, mixed $value ): ?string {
		if ( null === $value || ! is_scalar( $value ) || '' === (string) $value ) {
			return null;
		}

		$values = $this->config['values'] ?? [];
		$value  = self::norm( $value );
		$name   = is_callable( $values )
			? $values( $key, $value )
			: ( ( (array) ( ( (array) $values )[ $key ] ?? [] ) )[ $value ] ?? null );

		return null === $name || '' === trim( (string) $name ) ? null : trim( (string) $name );
	}

	/**
	 * Log the rows of a list added, changed and removed.
	 *
	 * @param array<string, mixed> $spec How the list is said.
	 * @param array<int, mixed>    $old  The rows as they were.
	 * @param array<int, mixed>    $current  The rows as saved.
	 *
	 * @return int How many entries were written.
	 * @since 1.0.0
	 */
	private function rows( array $spec, array $old, array $current ): int {
		$id     = (string) ( $spec['id'] ?? 'id' );
		$types  = (array) ( $spec['types'] ?? [] );
		$words  = (array) ( $spec['words'] ?? [] );
		$object = (string) ( $spec['object_type'] ?? $this->config['object_type'] ?? 'settings' );
		$named  = is_callable( $spec['name'] ?? null ) ? $spec['name'] : static fn( array $row ): string => (string) ( $row[ $id ] ?? '' );
		$word   = fn( string $key ): string => (string) ( $words[ $key ] ?? $this->log->word( 'item_' . $key ) );
		$type   = static fn( string $key ): string => (string) ( $types[ $key ] ?? 'settings_changed' );

		$by_id = static function ( array $rows ) use ( $id ): array {
			$out = [];

			foreach ( $rows as $row ) {
				if ( is_array( $row ) && '' !== (string) ( $row[ $id ] ?? '' ) ) {
					$out[ (string) $row[ $id ] ] = $row;
				}
			}

			return $out;
		};

		$old     = $by_id( $old );
		$current     = $by_id( $current );
		$written = 0;

		foreach ( $current as $key => $row ) {
			if ( ! isset( $old[ $key ] ) ) {
				$written += (int) ( $this->log->record( $type( 'added' ), $object, 0, sprintf( $word( 'added' ), $named( $row ) ) ) > 0 );
				continue;
			}

			$now = $this->row_changes( (array) ( $spec['fields'] ?? [] ), $old[ $key ], $row );

			if ( [] !== $now ) {
				$written += (int) ( $this->log->record( $type( 'changed' ), $object, 0, sprintf( $word( 'changed' ), $named( $row ), implode( ', ', $now ) ) ) > 0 );
			}
		}

		foreach ( array_diff_key( $old, $current ) as $row ) {
			$written += (int) ( $this->log->record( $type( 'removed' ), $object, 0, sprintf( $word( 'removed' ), $named( $row ) ) ) > 0 );
		}

		return $written;
	}

	/**
	 * What changed about one row, in the fields the plugin named.
	 *
	 * @param array<string, array<string, mixed>> $fields By field: `label`, `say` and `show`.
	 * @param array<string, mixed>                 $was    The row as it was.
	 * @param array<string, mixed>                 $row    The row as saved.
	 *
	 * @return array<int, string>
	 * @since 1.0.0
	 */
	private function row_changes( array $fields, array $was, array $row ): array {
		$now = [];

		foreach ( $fields as $field => $how ) {
			$how   = (array) $how;
			$label = (string) ( $how['label'] ?? $this->log->label( (string) $field ) );
			$old   = $was[ $field ] ?? null;
			$current   = $row[ $field ] ?? null;

			if ( 'switch' === ( $how['say'] ?? '' ) ) {
				if ( empty( $old ) !== empty( $current ) ) {
					$now[] = ! empty( $current ) ? $this->log->word( 'switched_on' ) : $this->log->word( 'switched_off' );
				}

				continue;
			}

			if ( self::norm( $old ) === self::norm( $current ) ) {
				continue;
			}

			$show  = is_callable( $how['show'] ?? null ) ? $how['show'] : 'strval';
			$now[] = 'from' === ( $how['say'] ?? '' ) && self::sayable( $old )
				? sprintf( $this->log->word( 'field_from' ), $label, (string) $show( (string) $old ) )
				: $label;
		}

		return $now;
	}

	/**
	 * Whether a value can be said in a line.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function sayable( mixed $value ): bool {
		return null === $value || ( is_scalar( $value ) && mb_strlen( (string) $value ) <= 100 );
	}

	/**
	 * Whether a value is a switch: on or off.
	 *
	 * @param mixed $value The value.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function is_switch( mixed $value ): bool {
		return null === $value || is_bool( $value ) || ( is_scalar( $value ) && in_array( (string) $value, [ '', '0', '1' ], true ) );
	}

	/**
	 * A value in one form, to compare.
	 *
	 * @param mixed $value The value.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function norm( mixed $value ): string {
		if ( is_bool( $value ) ) {
			return $value ? '1' : '0';
		}

		return is_scalar( $value ) || null === $value ? (string) $value : (string) wp_json_encode( $value );
	}

	/**
	 * A value, as a sentence says it.
	 *
	 * @param mixed  $value  The value.
	 * @param bool   $on_off Whether it is on or off.
	 * @param string $key    The setting, whose value names are used.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function say( mixed $value, bool $on_off, string $key = '' ): string {
		if ( $on_off ) {
			return ! empty( $value ) ? $this->log->word( 'on' ) : $this->log->word( 'off' );
		}

		$value = trim( (string) ( ( '' !== $key ? $this->value_name( $key, $value ) : null ) ?? self::norm( $value ) ) );

		return '' === $value ? $this->log->word( 'none' ) : '“' . $value . '”';
	}
}
