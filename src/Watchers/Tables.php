<?php
/**
 * The trail of a plugin's table writes.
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
 * Rows created, edited and deleted, logged where the row is written and
 * not where somebody clicked.
 *
 * A row is edited from its panel, from a list, from the API, by an AI
 * agent; every one of those ends in the plugin's write function and the
 * actions it fires -- `{prefix}_add_{table}`, `{prefix}_before_update_{table}`
 * and `{prefix}_update_{table}`, `{prefix}_before_delete_{table}` and
 * `{prefix}_delete_{table}`, as the tables sugarcommerce/schema generates
 * fire them -- so this listens there, and a new way in is logged without
 * anybody remembering to.
 *
 * What a person did and not what the plugin worked out: the columns a
 * recount, a sync or a reorder writes are `ignore`d, and an edit that
 * touches only those writes nothing.
 *
 * Settings:
 *
 * - `prefix`: the hooks' prefix; the trail's context;
 * - `tables`: by table (singular), `object` (the record type logged),
 *   `name` (the column naming a row), `ignore` (columns nobody edits by
 *   hand), and optionally `get` (`( int $id ): object|false`;
 *   `{prefix}_get_{table}()`), `named` (`( array $row ): string`, what a row
 *   is called, quoted) and `follow` (`( array $row, string $what ): bool`,
 *   whether this row's `added`, `edited` or `deleted` is logged);
 * - `long`: columns whose value is named, never quoted;
 * - `say`: `( string $column, mixed $value, array $row ): ?string`, a value
 *   of the plugin's own kind in words -- money -- or null to quote it;
 * - `types`: `added`, `edited`, `deleted` => the entry's type; those three.
 *
 * remember() and forget() are public, for the plugin's own listeners on
 * tables it says more about than this does.
 *
 * @since 1.0.0
 */
final class Tables {

	/**
	 * Columns every table has and nobody edits.
	 *
	 * @since 1.0.0
	 */
	private const ALWAYS_IGNORED = [ 'id', 'uuid', 'date_created', 'date_modified' ];

	/**
	 * Rows as they were before a write, by table and id.
	 *
	 * @var array<string, array<int, array<string, mixed>>>
	 */
	private array $before = [];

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
	 * Hook each table's writes.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function listen(): void {
		$prefix = $this->prefix();

		foreach ( array_keys( $this->tables() ) as $table ) {
			$table = (string) $table;

			add_action( "{$prefix}_add_{$table}", fn( $id ) => $this->created( $table, (int) $id ), 20, 1 );
			add_action( "{$prefix}_before_update_{$table}", fn( $id ) => $this->remember( $table, (int) $id, $this->type( 'edited' ) ), 5, 1 );
			add_action( "{$prefix}_update_{$table}", fn( $id, $data = [] ) => $this->edited( $table, (int) $id, (array) $data ), 20, 2 );
			add_action( "{$prefix}_before_delete_{$table}", fn( $id ) => $this->remember( $table, (int) $id, $this->type( 'deleted' ) ), 5, 1 );
			add_action( "{$prefix}_delete_{$table}", fn( $id ) => $this->deleted( $table, (int) $id ), 20, 1 );
		}
	}

	/**
	 * Keep a row as it is, before it is written over or deleted.
	 *
	 * Only when an entry of that type would be written: nobody signed in
	 * writes no attended entry, so a checkout or a webhook pays nothing.
	 *
	 * @param string $table The table's singular name.
	 * @param int    $id    The row.
	 * @param string $type  The entry it is remembered for.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function remember( string $table, int $id, string $type ): void {
		if ( $id < 1 || ! $this->log->wanted( $type ) ) {
			return;
		}

		$row = $this->row( $table, $id );

		if ( null !== $row ) {
			$this->before[ $table ][ $id ] = $row;
		}
	}

	/**
	 * A row as it was remembered, forgotten as it is handed over.
	 *
	 * @param string $table The table.
	 * @param int    $id    The row.
	 *
	 * @return array<string, mixed>|null Null when nothing was remembered.
	 * @since 1.0.0
	 */
	public function forget( string $table, int $id ): ?array {
		$row = $this->before[ $table ][ $id ] ?? null;

		unset( $this->before[ $table ][ $id ] );

		return $row;
	}

	/**
	 * A row made.
	 *
	 * @param string $table The table.
	 * @param int    $id    The new row.
	 *
	 * @return int The entry's id; 0 for none.
	 * @since 1.0.0
	 */
	public function created( string $table, int $id ): int {
		$type = $this->type( 'added' );

		if ( $id < 1 || ! isset( $this->tables()[ $table ] ) || ! $this->log->wanted( $type ) ) {
			return 0;
		}

		$row = $this->row( $table, $id );

		if ( null === $row || ! $this->follows( $table, $row, 'added' ) ) {
			return 0;
		}

		return $this->log->record( $type, $this->object( $table ), $id, sprintf( $this->log->word( 'row_created' ), $this->named( $table, $row ) ) );
	}

	/**
	 * A row changed: which columns, and from what to what.
	 *
	 * @param string               $table The table.
	 * @param int                  $id    The row.
	 * @param array<string, mixed> $data  What was written.
	 *
	 * @return int The entry's id; 0 for none.
	 * @since 1.0.0
	 */
	public function edited( string $table, int $id, array $data ): int {
		$old = $this->forget( $table, $id );

		if ( null === $old || ! isset( $this->tables()[ $table ] ) || ! $this->follows( $table, $old, 'edited' ) ) {
			return 0;
		}

		$ignore  = array_merge( (array) ( $this->tables()[ $table ]['ignore'] ?? [] ), self::ALWAYS_IGNORED );
		$changes = [];

		foreach ( $data as $column => $value ) {
			$column = (string) $column;

			if ( in_array( $column, $ignore, true ) || ! array_key_exists( $column, $old ) || self::same( $old[ $column ], $value ) ) {
				continue;
			}

			$changes[] = $this->change( $column, $old[ $column ], $value, $old );
		}

		if ( [] === $changes ) {
			return 0;
		}

		return $this->log->record(
			$this->type( 'edited' ),
			$this->object( $table ),
			$id,
			sprintf( $this->log->word( 'row_edited' ), $this->named( $table, array_merge( $old, $data ) ), implode( '; ', $changes ) )
		);
	}

	/**
	 * A row deleted.
	 *
	 * @param string $table The table.
	 * @param int    $id    The row it was.
	 *
	 * @return int The entry's id; 0 for none.
	 * @since 1.0.0
	 */
	public function deleted( string $table, int $id ): int {
		$old = $this->forget( $table, $id );

		if ( null === $old || ! isset( $this->tables()[ $table ] ) || ! $this->follows( $table, $old, 'deleted' ) ) {
			return 0;
		}

		return $this->log->record( $this->type( 'deleted' ), $this->object( $table ), $id, sprintf( $this->log->word( 'row_deleted' ), $this->named( $table, $old ) ) );
	}

	/**
	 * Forget what was remembered, between one test and the next.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function reset(): void {
		$this->before = [];
	}

	/**
	 * Text in curly quotes, cut at sixty characters, or a stand-in for none.
	 *
	 * @param string $text     The text.
	 * @param string $fallback What to say when there is none.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public static function quoted( string $text, string $fallback ): string {
		$text = trim( wp_strip_all_tags( $text ) );

		if ( '' === $text ) {
			return $fallback;
		}

		if ( mb_strlen( $text ) > 60 ) {
			$text = mb_substr( $text, 0, 59 ) . '…';
		}

		return '“' . $text . '”';
	}

	/**
	 * Whether two stored values are the same, as a table would store them.
	 *
	 * @param mixed $old What it was.
	 * @param mixed $current What was written.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public static function same( mixed $old, mixed $current ): bool {
		$norm = static function ( $value ): string {
			if ( is_bool( $value ) ) {
				return $value ? '1' : '0';
			}

			// No date, however it was written.
			if ( null === $value || '0000-00-00 00:00:00' === $value ) {
				return '';
			}

			return is_scalar( $value ) ? (string) $value : (string) wp_json_encode( $value );
		};

		return $norm( $old ) === $norm( $current );
	}

	/**
	 * The hooks' prefix.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function prefix(): string {
		return (string) ( $this->config['prefix'] ?? $this->log->context() );
	}

	/**
	 * The tables followed.
	 *
	 * @return array<string, array<string, mixed>>
	 * @since 1.0.0
	 */
	private function tables(): array {
		return (array) ( $this->config['tables'] ?? [] );
	}

	/**
	 * The entry's type for a kind of write.
	 *
	 * @param string $what `added`, `edited` or `deleted`.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function type( string $what ): string {
		return (string) ( ( (array) ( $this->config['types'] ?? [] ) )[ $what ] ?? $what );
	}

	/**
	 * The record type a table's rows are logged as.
	 *
	 * @param string $table The table.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function object( string $table ): string {
		return (string) ( $this->tables()[ $table ]['object'] ?? $table );
	}

	/**
	 * A row, read now.
	 *
	 * @param string $table The table.
	 * @param int    $id    The row.
	 *
	 * @return array<string, mixed>|null
	 * @since 1.0.0
	 */
	private function row( string $table, int $id ): ?array {
		$get = $this->tables()[ $table ]['get'] ?? $this->prefix() . '_get_' . $table;
		$row = is_callable( $get ) ? $get( $id ) : false;

		return is_object( $row ) ? get_object_vars( $row ) : ( is_array( $row ) ? $row : null );
	}

	/**
	 * Whether this write of this row is one the trail follows.
	 *
	 * @param string               $table The table.
	 * @param array<string, mixed> $row   The row.
	 * @param string               $what  `added`, `edited` or `deleted`.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function follows( string $table, array $row, string $what ): bool {
		$follow = $this->tables()[ $table ]['follow'] ?? null;

		return ! is_callable( $follow ) || (bool) $follow( $row, $what );
	}

	/**
	 * What a row is called, in quotes: “Lo-Fi Chords”, or #12.
	 *
	 * @param string               $table The table.
	 * @param array<string, mixed> $row   The row.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function named( string $table, array $row ): string {
		$config = $this->tables()[ $table ];

		if ( is_callable( $config['named'] ?? null ) ) {
			return (string) $config['named']( $row );
		}

		$name = (string) ( $row[ (string) ( $config['name'] ?? 'name' ) ] ?? '' );

		return self::quoted( $name, sprintf( '#%d', (int) ( $row['id'] ?? 0 ) ) );
	}

	/**
	 * One column's change, in words: "status from “draft” to “active”".
	 *
	 * @param string               $column The column.
	 * @param mixed                $old    What it was.
	 * @param mixed                $current    What it is.
	 * @param array<string, mixed> $row    The row as it was.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function change( string $column, mixed $old, mixed $current, array $row ): string {
		$label = strtolower( $this->log->label( $column ) );

		if ( in_array( $column, (array) ( $this->config['long'] ?? [] ), true ) || ! is_scalar( $current ) || ( null !== $old && ! is_scalar( $old ) ) ) {
			return $label;
		}

		$own = $this->config['say'] ?? null;
		$say = function ( $value ) use ( $column, $row, $own ): string {
			$said = is_callable( $own ) ? $own( $column, $value, $row ) : null;

			if ( null !== $said ) {
				return (string) $said;
			}

			return self::quoted( is_bool( $value ) ? ( $value ? '1' : '0' ) : (string) $value, $this->log->word( 'none' ) );
		};

		return sprintf( $this->log->word( 'column_changed' ), $label, $say( $old ), $say( $current ) );
	}
}
