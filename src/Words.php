<?php
/**
 * What an entry is said in, unless the plugin says otherwise.
 *
 * @package SugarCommerce\Activity
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\Activity;

/**
 * The sentences the watchers write, keyed by what they are about.
 *
 * Plain and about no plugin in particular. A plugin hands its own in as
 * `words`, any key it likes, and those are used first; a key it leaves out
 * is said in these.
 *
 * @since 1.0.0
 */
final class Words {

	/**
	 * Every default sentence.
	 *
	 * @return array<string, string>
	 * @since 1.0.0
	 */
	public static function defaults(): array {
		return [
			/* translators: %s: a setting, such as "Live secret key". */
			'setting_named'   => __( 'Changed %s', 'sugarcommerce' ),
			/* translators: 1: a setting, 2: what it was, 3: what it is. */
			'setting_changed' => __( 'Changed %1$s from %2$s to %3$s', 'sugarcommerce' ),
			'on'              => __( 'on', 'sugarcommerce' ),
			'off'             => __( 'off', 'sugarcommerce' ),
			'none'            => __( '(none)', 'sugarcommerce' ),
			'switched_on'     => __( 'switched on', 'sugarcommerce' ),
			'switched_off'    => __( 'switched off', 'sugarcommerce' ),
			/* translators: %s: what was added, such as an address. */
			'item_added'      => __( 'Added %s', 'sugarcommerce' ),
			/* translators: 1: what was changed, such as an address, 2: what changed about it. */
			'item_changed'    => __( 'Changed %1$s: %2$s', 'sugarcommerce' ),
			/* translators: %s: what was removed, such as an address. */
			'item_removed'    => __( 'Removed %s', 'sugarcommerce' ),
			/* translators: 1: a part of it, such as "address", 2: what it was. */
			'field_from'      => __( '%1$s from %2$s', 'sugarcommerce' ),
			/* translators: %s: what was made, in quotes, such as “Lo-Fi Chords”. */
			'row_created'     => __( 'Created %s', 'sugarcommerce' ),
			/* translators: 1: what was changed, in quotes, 2: the changes, such as "title from “A” to “B”". */
			'row_edited'      => __( 'Changed %1$s: %2$s', 'sugarcommerce' ),
			/* translators: %s: what was deleted, in quotes. */
			'row_deleted'     => __( 'Deleted %s', 'sugarcommerce' ),
			/* translators: 1: a column, such as "title", 2: what it was, 3: what it is. */
			'column_changed'  => __( '%1$s from %2$s to %3$s', 'sugarcommerce' ),
		];
	}
}
