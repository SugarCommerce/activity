<?php
/**
 * Where a change came from.
 *
 * @package SugarCommerce\Activity
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\Activity;

use WP_REST_Request;

/**
 * Through what a change is being made -- a screen, a list, the API, a
 * scheduled job, the command line -- worked out from the request, so no
 * writer has to say.
 *
 * The plugin names its ways in and their labels (`vias`), and the order
 * the request is asked about them in (`detect`): signal => what it means.
 * The first signal that holds answers. The signals:
 *
 * - `rest`: a REST request. Its answer may be a list of routes, by how they
 *   begin, to what each is -- first match wins, `*` for any other route;
 * - `job`: an Action Scheduler job is running (once listen() is hooked);
 * - `cron`: WP-Cron;
 * - `cli`: WP-CLI;
 * - `xmlrpc`: XML-RPC;
 * - `login`: wp-login.php;
 * - `list`: an action posted back to one of the plugin's lists -- a page
 *   beginning with `pages` (the context by default) and an `action` or
 *   `action2` other than the "Bulk actions" placeholder;
 * - `admin`: any other admin request;
 * - `default`: what is said when nothing else holds.
 *
 * An answer is a way in's key, or a callable that answers one or '' to
 * ask the next signal. A key that is no signal at all is a callable asked
 * in its turn: `'woocommerce' => fn() => isset( $_POST['woocommerce-login-nonce'] ) ? 'woocommerce' : ''`.
 * `signals` replaces how any signal is read, or adds one: `( ): bool`.
 *
 * A caller that knows better than the request wraps its work in run().
 *
 * @since 1.0.0
 */
final class Via {

	/**
	 * What callers said, innermost last.
	 *
	 * @var array<int, string>
	 */
	private array $stack = [];

	/**
	 * The REST routes being answered, innermost last.
	 *
	 * @var array<int, string>
	 */
	private array $routes = [];

	/**
	 * How many background jobs are running.
	 *
	 * @var int
	 */
	private int $jobs = 0;

	/**
	 * Keep the trail it belongs to.
	 *
	 * @param Log $log The trail.
	 *
	 * @since 1.0.0
	 */
	public function __construct( private Log $log ) {}

	/**
	 * Hook what working it out needs: the REST route being answered, and
	 * the background jobs running.
	 *
	 * Without it a REST request is still known by REST_REQUEST, and a job
	 * is not known at all.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function listen(): void {
		add_filter( 'rest_request_before_callbacks', [ $this, 'rest_started' ], 0, 3 );
		add_filter( 'rest_request_after_callbacks', [ $this, 'rest_finished' ], PHP_INT_MAX, 3 );

		add_action( 'action_scheduler_before_execute', [ $this, 'job_started' ], 0 );
		add_action( 'action_scheduler_after_execute', [ $this, 'job_finished' ], PHP_INT_MAX );
		add_action( 'action_scheduler_failed_execution', [ $this, 'job_finished' ], PHP_INT_MAX );
	}

	/**
	 * Every way a change can arrive, and what each is called.
	 *
	 * @return array<string, string> Labels, by key.
	 * @since 1.0.0
	 */
	public function all(): array {
		$vias = $this->log->setting( 'vias', [] );
		$vias = is_callable( $vias ) ? $vias() : $vias;

		return array_map( 'strval', (array) $this->log->filter( 'vias', (array) $vias ) );
	}

	/**
	 * What a change made now is coming through.
	 *
	 * What a caller said with run(), if one did; otherwise what the request
	 * is, through the plugin's `via` filter.
	 *
	 * @return string A key of all().
	 * @since 1.0.0
	 */
	public function current(): string {
		if ( [] !== $this->stack ) {
			return (string) end( $this->stack );
		}

		return (string) $this->log->filter( 'via', $this->detect() );
	}

	/**
	 * Do something as coming through a way in of the caller's choosing.
	 *
	 * Every entry written while the work runs says it, however deep.
	 *
	 * @param string   $via  A key of all().
	 * @param callable $work What to do.
	 *
	 * @return mixed What the work answered.
	 * @since 1.0.0
	 */
	public function run( string $via, callable $work ): mixed {
		$this->stack[] = $this->clean( $via );

		try {
			return $work();
		} finally {
			array_pop( $this->stack );
		}
	}

	/**
	 * A way in, or the fallback for one nobody knows.
	 *
	 * @param string $via What was given.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	public function clean( string $via ): string {
		$via  = sanitize_key( $via );
		$vias = $this->all();

		if ( isset( $vias[ $via ] ) ) {
			return $via;
		}

		$fallback = (string) $this->log->setting( 'fallback', '' );

		return '' !== $fallback ? $fallback : (string) array_key_first( $vias );
	}

	/**
	 * Note the route a REST request is answering, as it starts.
	 *
	 * @param mixed $response What the callbacks will be handed.
	 * @param mixed $handler  The route's handler.
	 * @param mixed $request  The request.
	 *
	 * @return mixed The response, untouched.
	 * @since 1.0.0
	 */
	public function rest_started( mixed $response, mixed $handler = null, mixed $request = null ): mixed {
		$this->routes[] = $request instanceof WP_REST_Request ? (string) $request->get_route() : '';

		return $response;
	}

	/**
	 * Forget the route once it has been answered.
	 *
	 * @param mixed $response The answer.
	 *
	 * @return mixed The answer, untouched.
	 * @since 1.0.0
	 */
	public function rest_finished( mixed $response ): mixed {
		array_pop( $this->routes );

		return $response;
	}

	/**
	 * Count a background job starting.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function job_started(): void {
		++$this->jobs;
	}

	/**
	 * Count a background job finishing, or failing.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function job_finished(): void {
		$this->jobs = max( 0, $this->jobs - 1 );
	}

	/**
	 * Forget the request's state, between one test and the next.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function reset(): void {
		$this->stack  = [];
		$this->routes = [];
		$this->jobs   = 0;
	}

	/**
	 * The route of the REST request being answered, if this is one.
	 *
	 * @return string '' when it is not.
	 * @since 1.0.0
	 */
	public function route(): string {
		if ( [] !== $this->routes ) {
			return (string) end( $this->routes );
		}

		if ( ! defined( 'REST_REQUEST' ) || ! REST_REQUEST ) {
			return '';
		}

		global $wp;

		return '/' . ltrim( (string) ( $wp->query_vars['rest_route'] ?? '' ), '/' );
	}

	/**
	 * Ask the request about each signal, in the plugin's order.
	 *
	 * @return string
	 * @since 1.0.0
	 */
	private function detect(): string {
		$detect  = (array) $this->log->setting( 'detect', [] );
		$signals = $this->signals();

		foreach ( $detect as $signal => $answer ) {
			$signal = (string) $signal;

			if ( 'default' === $signal ) {
				continue;
			}

			if ( isset( $signals[ $signal ] ) ) {
				if ( ! $signals[ $signal ]() ) {
					continue;
				}
			} elseif ( ! is_callable( $answer ) || is_string( $answer ) ) {
				// A key that is no signal is a closure, asked in its turn.
				continue;
			}

			$via = $this->answer( $signal, $answer );

			if ( '' !== $via ) {
				return $via;
			}
		}

		return isset( $detect['default'] ) ? (string) $detect['default'] : $this->clean( '' );
	}

	/**
	 * What a signal that holds means.
	 *
	 * @param string $signal The signal.
	 * @param mixed  $answer What the plugin said it means.
	 *
	 * @return string '' to ask the next.
	 * @since 1.0.0
	 */
	private function answer( string $signal, mixed $answer ): string {
		// A string is a way in's key, even one PHP has a function called:
		// `system`.
		if ( is_callable( $answer ) && ! is_string( $answer ) ) {
			return (string) $answer();
		}

		if ( is_array( $answer ) ) {
			$route = 'rest' === $signal ? $this->route() : '';

			foreach ( $answer as $start => $via ) {
				// WordPress finds a route whatever the case it is typed in.
				if ( '*' !== $start && '' !== $route && 0 === stripos( $route, (string) $start ) ) {
					return (string) $via;
				}
			}

			return (string) ( $answer['*'] ?? '' );
		}

		return (string) $answer;
	}

	/**
	 * How each signal is read: the built-in ones, under the plugin's.
	 *
	 * @return array<string, callable(): bool>
	 * @since 1.0.0
	 */
	private function signals(): array {
		$builtin = [
			'rest'   => fn(): bool => '' !== $this->route(),
			'job'    => fn(): bool => $this->jobs > 0,
			'cron'   => static fn(): bool => wp_doing_cron(),
			'cli'    => static fn(): bool => defined( 'WP_CLI' ) && WP_CLI,
			'xmlrpc' => static fn(): bool => defined( 'XMLRPC_REQUEST' ) && XMLRPC_REQUEST,
			'login'  => static fn(): bool => 'wp-login.php' === ( $GLOBALS['pagenow'] ?? '' ),
			'list'   => fn(): bool => is_admin() && $this->from_a_list(),
			'admin'  => static fn(): bool => is_admin(),
		];

		return array_merge( $builtin, array_filter( (array) $this->log->setting( 'signals', [] ), 'is_callable' ) );
	}

	/**
	 * Whether this admin request is an action on one of the plugin's lists.
	 *
	 * A row action or a tick-box action posts back to the list's own page
	 * with an `action`; a panel saves over REST and a screen's form posts
	 * elsewhere.
	 *
	 * @return bool
	 * @since 1.0.0
	 */
	private function from_a_list(): bool {
		$prefix = (string) $this->log->setting( 'pages', $this->log->context() );

		// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Which screen this is; nothing is changed here.
		$page = isset( $_REQUEST['page'] ) && is_scalar( $_REQUEST['page'] ) ? sanitize_key( wp_unslash( (string) $_REQUEST['page'] ) ) : '';

		if ( '' === $page || ! str_starts_with( $page, $prefix ) ) {
			return false;
		}

		foreach ( [ 'action', 'action2' ] as $key ) {
			$action = isset( $_REQUEST[ $key ] ) && is_scalar( $_REQUEST[ $key ] ) ? sanitize_key( wp_unslash( (string) $_REQUEST[ $key ] ) ) : '';

			// `-1` is the "Bulk actions" placeholder: nothing chosen.
			if ( '' !== $action && '-1' !== $action ) {
				return true;
			}
		}
		// phpcs:enable

		return false;
	}
}
