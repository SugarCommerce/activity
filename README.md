# Activity

An audit trail for a WordPress plugin -- where a change came from, which
kinds are written, how long they are kept, and what a settings save or a
table write changed -- with the table left to your plugin.

## What it does

A plugin that keeps a record of what people did ends up answering the same
four questions. Where did this change come from -- a screen, a list, the
API, an AI agent, a scheduled job, the command line? Which kinds of entry
are there, and which are worth writing when nobody is signed in? How long
is the record kept, and how is a year of it cleared out without one query
holding a lock on a big table? And what, in words, did that save of the
settings or that edit of a row actually change -- without ever writing a
secret into the log?

This is those answers. A plugin names its ways in and its kinds of entry, in
its own words, and gives it a store over its own table; the library works
out the way in from the request, writes entries through the store, clears
out the old ones a batch at a time, and turns a settings save or a table
write into sentences. What the plugin's screen shows, and how, stays the
plugin's.

## Features

* The way in, worked out from the request in the order the plugin asks: REST routes by how they begin, Action Scheduler jobs, WP-Cron, WP-CLI, XML-RPC, wp-login.php, an action posted to one of the plugin's lists, the admin
* `run( $via, $work )`, for a caller that knows better than the request, however deep the work goes
* One registry of kinds, filterable, with the plugin's defaults for what a kind leaves out -- an icon, a tone, a group, whatever it shows
* Kinds marked `unattended` are written when nobody is signed in; the rest are not, so an import of a thousand rows writes nothing
* Retention in days, filterable, swept a batch at a time within a limit and a time budget; kinds marked `keep` are never removed
* A daily WP-Cron job the plugin can schedule, which runs again in a minute while there is a backlog
* A settings save, one entry a setting changed: old and new, a switch as on and off, a secret by name only, a list a row at a time
* A table's writes from its hooks: created, edited (which columns, from what to what) and deleted, with the columns nobody edits left out
* Words in the `sugarcommerce` text domain, every one replaceable; hook names your own

## Installation

```bash
composer require sugarcommerce/activity
```

## Quick start

```php
use SugarCommerce\Activity\Log;

$log = new Log( 'myplugin', new MyStore(), [
	'vias'     => [
		'admin'  => __( 'Admin', 'myplugin' ),
		'bulk'   => __( 'List', 'myplugin' ),
		'rest'   => __( 'API', 'myplugin' ),
		'system' => __( 'Automatic', 'myplugin' ),
		'cli'    => __( 'Command Line', 'myplugin' ),
	],
	'fallback' => 'admin',
	'detect'   => [
		'rest'    => [ '/myplugin/v1' => 'rest', '*' => 'admin' ],
		'job'     => 'system',
		'cron'    => 'system',
		'cli'     => 'cli',
		'list'    => 'bulk',
		'admin'   => 'admin',
		'default' => 'system',
	],
	'types'    => fn(): array => [
		'refunded' => [ 'label' => __( 'Refunded', 'myplugin' ), 'unattended' => true ],
		'edited'   => [ 'label' => __( 'Edited', 'myplugin' ) ],
		'consent'  => [ 'label' => __( 'Consent changed', 'myplugin' ), 'unattended' => true, 'keep' => true ],
	],
	'defaults' => [ 'icon' => 'info', 'unattended' => false, 'keep' => false ],
	'days'     => 365,
] );

$log->via()->listen();

$log->record( 'refunded', 'order', 51, 'Refunded £12.00' );   // as whoever is signed in, through whatever the request is
$log->via()->run( 'bulk', fn() => my_plugin_block( $id ) );   // everything written inside says `bulk`
$log->retention()->prune();                                     // from your daily job
```

## The store

The library never touches storage. A store implements `Store`:

| Method | |
|---|---|
| `add( $entry )` | keep `type`, `object_type`, `object_id`, `content`, `user_id`, `via` and any column of yours handed to `record()`; the id, or 0 |
| `sweep( $before, $keep, $limit )` | remove at most `$limit` entries dated before `$before` (UTC) whose type is not in `$keep`; how many went |

A table on sugarcommerce/custom-tables has `sweep()` already: `$query->sweep( 'date_created', $before, [], [ 'type' => $keep ], $limit )`.
`Log` takes `[ 'add' => callable, 'sweep' => callable ]` in place of a store,
and either may be left out -- a plugin that writes its own rows and wants
only the way in and retention gives `sweep` alone. `Stores\Memory` keeps
entries in an array, for tests.

## The way in

`detect` is the order the request is asked in: signal => what it means.
The first that holds answers.

| Signal | Holds when |
|---|---|
| `rest` | a REST request -- its answer may be routes by how they begin, in any case as WordPress finds them, first match wins, `*` for any other |
| `job` | an Action Scheduler job is running (after `listen()`) |
| `cron` | `wp_doing_cron()` |
| `cli` | WP-CLI |
| `xmlrpc` | XML-RPC |
| `login` | wp-login.php |
| `list` | an action posted back to a page beginning with `pages` (your context), other than the "Bulk actions" placeholder |
| `admin` | `is_admin()` |
| `default` | nothing else did |

An answer is a key of `vias`, or a closure that answers one or '' to ask the
next. A key that is no signal is a closure asked in its turn:

```php
'detect' => [
	'cli'         => 'cli',
	'woocommerce' => fn(): string => isset( $_POST['woocommerce-login-nonce'] ) ? 'woocommerce' : '',
	'login'       => 'wp-login',
	'default'     => 'site',
],
```

`signals` replaces how any signal is read, or adds one: `'login' => fn(): bool => my_plugin_is_login_page()`.

| Method | |
|---|---|
| `via()->current()` | the way in now: what `run()` said, or what the request is through `{context}_activity_via` |
| `via()->run( $via, $work )` | do the work as coming through `$via`; nested, and undone when the work throws |
| `via()->clean( $via )` | a key of `vias`, or `fallback` |
| `method()->listen()` | watch `authenticate` for a password, to say how a sign-in was made |
| `method()->current( $user )` | how the sign-in being recorded was made: `password` when one came through, else what `{context}_activity_method` says (a passkey plugin says `passkey`) |
| `method()->label( $method )` | its words, from `methods` (Password, Passkey, Recovery code by default) |
| `via()->all()` | the ways in and their labels, through `{context}_activity_vias` |
| `via()->listen()` | hook the REST route being answered and Action Scheduler's jobs |
| `via()->reset()` | forget the request's state, between tests |

## Kinds of entry

`types` is the kinds by key -- an array, or a callable that answers one, asked
each time so its words are translated. A kind says at least `label` (from
the key when it does not). Two keys mean something here:

| Key | |
|---|---|
| `unattended` | written when nobody is signed in: the checkout gate's block is, an import's edit is not |
| `keep` | never removed by retention: consent is a record kept for the law |

Everything else is yours, with `defaults` filling in what a kind leaves out.
A key whose default is a bool or a string is made one, so an add-on's
`'unattended' => 1` reads as true. An add-on adds one through
`{context}_activity_types`. A kind nobody registered is written as it is.

`types()->all()`, `get( $key )`, `fallback( $key )` (a kind nobody
registered, as the defaults have it), `kept()`, `key( $key )` (as stored:
`sanitize_key()`, cut to `max_type`). `wanted( $type, $user_id )` says
whether an entry would be written.

## Retention

| Setting | Default | |
|---|---|---|
| `days` | 365 | an int or `( ): int`, through `{context}_activity_retention_days`; 0 keeps everything |
| `paused` | none | `( ): bool` -- a legal hold, a table not installed |
| `batch` | 1,000 | rows one sweep of the store removes |
| `limit` | 0 | rows one run removes; 0 for as many as the budget allows |
| `budget` | 20 | seconds; no batch is started once they are spent |
| `job` | `{context}_activity_prune` | the daily WP-Cron hook |

`retention()->prune()` removes what is due. `listen()` hooks the job to it
and keeps it scheduled from `admin_init`; `schedule()` and `unschedule()`
are for activation and deactivation. A hooked run that stops with a full
batch behind it runs again in a minute.

The clear-out is [sugarcommerce/custom-tables](https://github.com/sugarcommerce/custom-tables)'s
`Retention`, with the trail as one table of it whose sweep is the store's:
a plugin that keeps other tables for so many days registers them there, and
they are cleared out the same way.

## A settings option

```php
use SugarCommerce\Activity\Watchers\Settings;

( new Settings( $log, [
	'option' => 'myplugin_settings',
	'labels' => 'myplugin_setting_label',          // or an array by key
	'values' => [ 'layout' => [ 'grid' => __( 'Grid', 'myplugin' ) ] ], // or fn( $key, $value ): ?string
	'sentences' => 'myplugin_setting_sentence',    // fn( $key, $old, $new, $was, $now ): ?string
	'sealed' => fn( $value ): bool => is_string( $value ) && str_starts_with( $value, 'enc:' ),
	'skip'   => [ MyKeys::class, 'resealing' ],
	'lists'  => [
		'webhook_endpoints' => [
			'name'        => fn( array $row ): string => esc_url_raw( $row['url'] ?? '' ),
			'object_type' => 'webhook',
			'types'       => [ 'added' => 'endpoint_added', 'changed' => 'endpoint_changed', 'removed' => 'endpoint_removed' ],
			'words'       => [ 'added' => __( 'Added an endpoint for %s', 'myplugin' ) /* , changed, removed */ ],
			'fields'      => [
				'url'    => [ 'label' => __( 'address', 'myplugin' ), 'say' => 'from', 'show' => 'esc_url_raw' ],
				'events' => [ 'label' => __( 'events', 'myplugin' ) ],
				'active' => [ 'say' => 'switch' ],
			],
		],
	],
] ) )->listen();
```

One entry a setting changed, as `settings_changed` about `settings`, and only
a person's: nobody signed in writing the option writes nothing. A secret --
its name matches `secret_pattern` (`secret`, `password`, `token`, `_key`,
`api_key`), it is in `secrets`, or a value of it is `sealed` -- is said by
name only, through `{context}_activity_secret_setting`. A list's row is said
by the fields named; one not named, its secret, is never compared or said.

A choice is said by its name when `values` gives one ("from “Grid” to
“List”", not `grid`), even one stored as 0 or 1. `sentences` writes a
setting's own line ("Turned off the Sale badge"), or several, an entry each
-- a list of rows saying what changed in each -- handed the two values and
the two as they would be said ('' for one too big for a line); null keeps
the usual "Changed … from … to …", and '' or none writes nothing. A secret
never reaches it.

## A table's writes

```php
use SugarCommerce\Activity\Watchers\Tables;

( new Tables( $log, [
	'tables' => [
		'product' => [ 'object' => 'product', 'name' => 'title', 'ignore' => [ 'sale_count', 'sort_order' ] ],
		'term'    => [ 'object' => 'collection', 'name' => 'name', 'follow' => fn( array $row, string $what ): bool => 'collection' === $row['taxonomy'] ],
	],
	'long'   => [ 'description' ],
	'say'    => fn( string $column, $value, array $row ): ?string => 'amount' === $column ? my_money( $value, $row['currency'] ) : null,
] ) )->listen();
```

It listens to `{prefix}_add_{table}`, `_before_update_`, `_update_`,
`_before_delete_` and `_delete_` -- the actions a table generated by
sugarcommerce/schema fires -- and writes `added`, `edited` and `deleted`.
A row is read with `get` or `{prefix}_get_{table}()`, named by `name` or
`named`, and not read at all when the entry would not be written.
`remember( $table, $id, $type )` and `forget( $table, $id )` are public, for
listeners of your own on the same writes.

## Words and hooks

| Setting | |
|---|---|
| `words` | sentences by key over `Words::defaults()`: `setting_named`, `setting_changed`, `on`, `off`, `none`, `switched_on`, `switched_off`, `item_added`, `item_changed`, `item_removed`, `field_from`, `row_created`, `row_edited`, `row_deleted`, `column_changed` |
| `label` | `( string $key ): string`, a label from a key; `Text::humanize()` |
| `hooks` | a name of your own for any hook, by key, or '' for none |

| Hook | |
|---|---|
| `{context}_activity_types` | filter the kinds |
| `{context}_activity_vias` | filter the ways in and their labels |
| `{context}_activity_via` | filter the way in worked out from the request |
| `{context}_activity_retention_days` | filter the days kept |
| `{context}_activity_secret_setting` | filter whether a setting is a secret, with its key |

## Layout

* `src/Log.php`: one plugin's trail -- its settings, hooks and words, `record()` and `wanted()`.
* `src/Via.php`, `src/Types.php`, `src/Retention.php`: the way in, the kinds, the clear-out.
* `src/Watchers/Settings.php`, `src/Watchers/Tables.php`: a settings option and a table's writes, as entries.
* `src/Store.php`, `src/Stores/Memory.php`, `src/Stores/Callbacks.php` and `src/Words.php`.

## Security

* A secret's value, old or new, sealed or not, is never handed to the store -- by its name, by the plugin's list, or by its value looking sealed
* A list's fields are said only when named, so a row's signing secret is never compared or quoted
* Nothing is written for a settings save nobody made, and no attended kind for a request nobody signed in to
* Retention never removes a kind marked `keep`, and removes nothing while `paused` says so
* A sweep is bounded by a batch, a limit and a time budget: a first run on a big table never holds a lock for long

## Requirements

* PHP 8.3 or later
* WordPress 7.2 or later
* [sugarcommerce/custom-tables](https://github.com/sugarcommerce/custom-tables), for `Retention`

## License

GPL-2.0-or-later
