<?php
/**
 * PHPUnit bootstrap.
 *
 * The trail calls a handful of WordPress functions: hooks, the words'
 * translation, the signed-in user, whether this is cron or the admin, and
 * WP-Cron's scheduling. They are stubbed here over globals a test can set
 * -- the hooks, the user, the admin flag, the events scheduled -- and the
 * entries live in the library's own Memory store, so nothing here needs a
 * database.
 *
 * @package SugarCommerce\Activity
 */

declare( strict_types=1 );

// phpcs:disable

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . '/' );
}

defined( 'MINUTE_IN_SECONDS' ) || define( 'MINUTE_IN_SECONDS', 60 );
defined( 'HOUR_IN_SECONDS' ) || define( 'HOUR_IN_SECONDS', 3600 );
defined( 'DAY_IN_SECONDS' ) || define( 'DAY_IN_SECONDS', 86400 );

require_once dirname( __DIR__ ) . '/vendor/autoload.php';

$GLOBALS['activity_hooks']  = [];
$GLOBALS['activity_user']   = 0;
$GLOBALS['activity_admin']  = false;
$GLOBALS['activity_events'] = [];

if ( ! function_exists( '__' ) ) {
	function __( $text, $domain = 'default' ) {
		return $text;
	}
}

if ( ! function_exists( 'add_filter' ) ) {
	function add_filter( $hook, $callback, $priority = 10, $args = 1 ) {
		$GLOBALS['activity_hooks'][ $hook ][] = [ $callback, $args ];

		return true;
	}
}

if ( ! function_exists( 'add_action' ) ) {
	function add_action( $hook, $callback, $priority = 10, $args = 1 ) {
		return add_filter( $hook, $callback, $priority, $args );
	}
}

if ( ! function_exists( 'apply_filters' ) ) {
	function apply_filters( $hook, $value, ...$args ) {
		foreach ( $GLOBALS['activity_hooks'][ $hook ] ?? [] as [ $callback, $accepted ] ) {
			$value = $callback( ...array_slice( array_merge( [ $value ], $args ), 0, max( 1, (int) $accepted ) ) );
		}

		return $value;
	}
}

if ( ! function_exists( 'do_action' ) ) {
	function do_action( $hook, ...$args ) {
		foreach ( $GLOBALS['activity_hooks'][ $hook ] ?? [] as [ $callback, $accepted ] ) {
			$callback( ...array_slice( $args, 0, max( 1, (int) $accepted ) ) );
		}
	}
}

if ( ! function_exists( '__return_true' ) ) {
	function __return_true() {
		return true;
	}
}

if ( ! function_exists( 'sanitize_key' ) ) {
	function sanitize_key( $key ) {
		return (string) preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $key ) );
	}
}

if ( ! function_exists( 'wp_unslash' ) ) {
	function wp_unslash( $value ) {
		return is_string( $value ) ? stripslashes( $value ) : $value;
	}
}

if ( ! function_exists( 'wp_strip_all_tags' ) ) {
	function wp_strip_all_tags( $value ) {
		$value = (string) preg_replace( '@<(script|style)[^>]*?>.*?</\\1>@si', '', (string) $value );

		return trim( (string) strip_tags( $value ) );
	}
}

if ( ! function_exists( 'wp_json_encode' ) ) {
	function wp_json_encode( $value ) {
		return json_encode( $value );
	}
}

if ( ! function_exists( 'get_current_user_id' ) ) {
	function get_current_user_id() {
		return (int) $GLOBALS['activity_user'];
	}
}

if ( ! function_exists( 'is_admin' ) ) {
	function is_admin() {
		return (bool) $GLOBALS['activity_admin'];
	}
}

if ( ! function_exists( 'wp_doing_cron' ) ) {
	function wp_doing_cron() {
		return (bool) apply_filters( 'wp_doing_cron', false );
	}
}

if ( ! function_exists( 'wp_next_scheduled' ) ) {
	function wp_next_scheduled( $hook, $args = [] ) {
		return $GLOBALS['activity_events'][ $hook . '|' . json_encode( $args ) ]['time'] ?? false;
	}
}

if ( ! function_exists( 'wp_schedule_event' ) ) {
	function wp_schedule_event( $time, $recurrence, $hook, $args = [] ) {
		$GLOBALS['activity_events'][ $hook . '|' . json_encode( $args ) ] = [
			'time'       => $time,
			'recurrence' => $recurrence,
		];

		return true;
	}
}

if ( ! function_exists( 'wp_schedule_single_event' ) ) {
	function wp_schedule_single_event( $time, $hook, $args = [] ) {
		return wp_schedule_event( $time, false, $hook, $args );
	}
}

if ( ! function_exists( 'wp_clear_scheduled_hook' ) ) {
	function wp_clear_scheduled_hook( $hook, $args = [] ) {
		unset( $GLOBALS['activity_events'][ $hook . '|' . json_encode( $args ) ] );

		return 1;
	}
}

if ( ! class_exists( 'WP_REST_Request' ) ) {
	class WP_REST_Request {

		public function __construct( private string $method = 'GET', private string $route = '' ) {}

		public function get_route() {
			return $this->route;
		}
	}
}

/**
 * The getter a plugin with the `activitytest` prefix would have, for the
 * Tables watcher's default.
 *
 * @param int $id The row.
 *
 * @return object
 */
function activitytest_get_thing( int $id ): object {
	return (object) [
		'id'   => $id,
		'name' => 'Thing three',
	];
}

/**
 * Forget the hooks, the user, the request and the schedule a test set up.
 *
 * @return void
 */
function activity_reset(): void {
	$GLOBALS['activity_hooks']  = [];
	$GLOBALS['activity_user']   = 0;
	$GLOBALS['activity_admin']  = false;
	$GLOBALS['activity_events'] = [];

	unset( $_REQUEST['page'], $_REQUEST['action'], $_REQUEST['action2'], $GLOBALS['pagenow'] );
}
