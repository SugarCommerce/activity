<?php
/**
 * One plugin's audit trail.
 *
 * @package SugarCommerce\Activity
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\Activity;

use SugarCommerce\Activity\Stores\Callbacks;
use SugarCommerce\Text\Text;

/**
 * Who changed what, through what -- over a table the plugin keeps.
 *
 * A plugin makes one, with a context (the prefix of its hooks), a store
 * and its settings, and asks it four things: where a change made now is
 * coming from (via()), which kinds of entry there are (types()), how long
 * they are kept (retention()), and to write one (record()). The watchers
 * in Watchers\ write entries for a settings option and for a table's
 * writes, through record().
 *
 * Settings, each optional:
 *
 * - `types`: the kinds of entry, by key -- an array, or a callable that
 *   answers one (asked each time, so its words are translated);
 * - `defaults`: what a type has when it does not say, by key -- a bool or
 *   a string default makes that key one;
 * - `max_type`: the longest key a type may have; 0 for any;
 * - `vias`, `detect`, `signals`, `fallback`, `pages`: see Via;
 * - `methods`: see Method;
 * - `days`, `paused`, `batch`, `limit`, `budget`, `job`, `clock`: see
 *   Retention;
 * - `label`: `( string $key ): string`, a label from a key; Text::humanize();
 * - `words`: sentences by key, over Words::defaults();
 * - `hooks`: a name of the plugin's own for any hook, by key -- `types`,
 *   `vias`, `via`, `methods`, `method`, `retention_days`, `secret_setting`
 *   -- or '' for none.
 *   Each is `{context}_activity_{key}` unless it says.
 *
 * @since 1.0.0
 */
final class Log {

	/**
	 * Where entries are kept.
	 *
	 * @var Store
	 */
	private Store $store;

	/**
	 * Where a change comes from.
	 *
	 * @var Via|null
	 */
	private ?Via $via = null;

	/**
	 * How somebody signed in.
	 * @var Method|null
	 */
	private ?Method $method = null;

	/**
	 * The kinds of entry.
	 *
	 * @var Types|null
	 */
	private ?Types $types = null;

	/**
	 * How long they are kept.
	 *
	 * @var Retention|null
	 */
	private ?Retention $retention = null;

	/**
	 * Make a plugin's trail.
	 *
	 * @param string                       $context The prefix of its hooks: `myplugin`.
	 * @param Store|array<string, callable> $store   A Store, or `add` and `sweep` callables.
	 * @param array<string, mixed>          $config  The settings.
	 *
	 * @since 1.0.0
	 */
	public function __construct( private string $context, Store|array $store, private array $config = [] ) {
		$this->store = $store instanceof Store ? $store : new Callbacks( $store['add'] ?? null, $store['sweep'] ?? null );
	}

	/**
	 * The prefix of the plugin's hooks.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function context(): string {
		return $this->context;
	}

	/**
	 * Where entries are kept.
	 *
	 * @return Store
	 * @since 1.0.0
	 */
	public function store(): Store {
		return $this->store;
	}

	/**
	 * One of the settings.
	 *
	 * @param string $key     The setting.
	 * @param mixed  $otherwise What it is when the plugin did not say.
	 *
	 * @return mixed
	 * @since 1.0.0
	 */
	public function setting( string $key, mixed $otherwise = null ): mixed {
		return array_key_exists( $key, $this->config ) ? $this->config[ $key ] : $otherwise;
	}

	/**
	 * The name a hook goes by: the plugin's own, or
	 * `{context}_activity_{key}`.
	 *
	 * @param string $key `types`, `vias`, `via`, `retention_days`, `secret_setting`.
	 *
	 * @return string '' when the plugin switched it off.
	 * @since 1.0.0
	 */
	public function hook( string $key ): string {
		$hooks = (array) $this->setting( 'hooks', [] );

		return array_key_exists( $key, $hooks ) ? (string) $hooks[ $key ] : "{$this->context}_activity_{$key}";
	}

	/**
	 * Run a value through one of the plugin's filters, unless it has none.
	 *
	 * @param string $key   The hook's key.
	 * @param mixed  $value The value.
	 * @param mixed  ...$args What else the filter is handed.
	 *
	 * @return mixed
	 * @since 1.0.0
	 */
	public function filter( string $key, mixed $value, mixed ...$args ): mixed {
		$hook = $this->hook( $key );

		return '' !== $hook ? apply_filters( $hook, $value, ...$args ) : $value;
	}

	/**
	 * A sentence: the plugin's, or the default.
	 *
	 * @param string $key The sentence.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function word( string $key ): string {
		$words = (array) $this->setting( 'words', [] );

		return (string) ( $words[ $key ] ?? Words::defaults()[ $key ] ?? '' );
	}

	/**
	 * A label from a key: `live_secret_key` is "Live secret key".
	 *
	 * @param string $key The key.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function label( string $key ): string {
		$label = $this->setting( 'label' );

		return is_callable( $label ) ? (string) $label( $key ) : Text::humanize( $key );
	}

	/**
	 * Where a change made now comes from.
	 *
	 * @return Via
	 * @since 1.0.0
	 */
	public function via(): Via {
		return $this->via ??= new Via( $this );
	}

	/**
	 * How somebody signed in.
	 *
	 * @return Method
	 * @since 1.0.0
	 */
	public function method(): Method {
		return $this->method ??= new Method( $this );
	}

	/**
	 * The kinds of entry.
	 *
	 * @return Types
	 * @since 1.0.0
	 */
	public function types(): Types {
		return $this->types ??= new Types( $this );
	}

	/**
	 * How long entries are kept, and clearing out the rest.
	 *
	 * @return Retention
	 * @since 1.0.0
	 */
	public function retention(): Retention {
		return $this->retention ??= new Retention( $this );
	}

	/**
	 * Write an entry.
	 *
	 * As whoever is signed in, through whatever via() says, unless `$args`
	 * names `user_id` or `via`. A type that is not `unattended` is not
	 * written when there is nobody (wanted()). Anything else in `$args` is
	 * handed to the store as a column of the plugin's own.
	 *
	 * @param string               $type        A key of types(), or one nobody registered.
	 * @param string               $object_type What it is about: `order`, `customer`…
	 * @param int                  $object_id   Which one; 0 for none.
	 * @param string               $content     What happened, as one sentence.
	 * @param array<string, mixed> $args        `user_id`, `via`, and columns of the plugin's own.
	 *
	 * @return int The entry's id; 0 when nothing was written.
	 * @since 1.0.0
	 */
	public function record( string $type, string $object_type = '', int $object_id = 0, string $content = '', array $args = [] ): int {
		$user = array_key_exists( 'user_id', $args ) ? (int) $args['user_id'] : get_current_user_id();
		$via  = '' !== (string) ( $args['via'] ?? '' ) ? $this->via()->clean( (string) $args['via'] ) : $this->via()->current();

		if ( ! $this->wanted( $type, $user ) ) {
			return 0;
		}

		unset( $args['user_id'], $args['via'] );

		return $this->store->add(
			array_merge(
				$args,
				[
					'type'        => $this->types()->key( $type ),
					'object_type' => $this->types()->key( $object_type ),
					'object_id'   => max( 0, $object_id ),
					'content'     => $content,
					'user_id'     => max( 0, $user ),
					'via'         => $via,
				]
			)
		);
	}

	/**
	 * Whether an entry of this type, by this person, is written.
	 *
	 * Anybody's is. Nobody's -- a scheduled job, an import, a webhook -- is
	 * only of a type registered `unattended`, or of one nobody registered:
	 * that is what keeps a thousand-row import out of the trail.
	 *
	 * @param string $type    The type.
	 * @param int    $user_id Who; 0 for nobody, -1 for whoever is signed in.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	public function wanted( string $type, int $user_id = -1 ): bool {
		$user_id = $user_id < 0 ? get_current_user_id() : $user_id;

		if ( $user_id > 0 ) {
			return true;
		}

		$known = $this->types()->get( $type );

		return null === $known || ! empty( $known['unattended'] );
	}

	/**
	 * Give an entry being written the via it came through, when its writer
	 * did not say: for a plugin whose rows are also written without
	 * record(), hooked to its table's data filter.
	 *
	 * @param mixed $data The entry's columns.
	 *
	 * @return mixed
	 * @since 1.0.0
	 */
	public function stamp( mixed $data ): mixed {
		if ( is_array( $data ) && [] !== $data && '' === (string) ( $data['via'] ?? '' ) ) {
			$data['via'] = $this->via()->current();
		}

		return $data;
	}
}
