<?php
/**
 * Where a change came from.
 *
 * @package SugarCommerce\Activity
 */

declare( strict_types=1 );

namespace SugarCommerce\Activity\Tests;

use WP_REST_Request;

/**
 * The request asked in the plugin's order; a caller's run() over all of it.
 */
final class ViaTest extends TestCase {

	public function test_nothing_said_is_the_default(): void {
		$this->assertSame( 'system', $this->log->via()->current() );
	}

	public function test_a_rest_route_is_matched_by_how_it_begins_and_any_other_is_the_star(): void {
		$via = $this->log->via();

		$via->rest_started( null, null, new WP_REST_Request( 'POST', '/test/v1/orders' ) );
		$this->assertSame( 'rest', $via->current() );

		$via->rest_started( null, null, new WP_REST_Request( 'POST', '/tables/v1/save' ) );
		$this->assertSame( 'admin', $via->current(), 'The innermost route answers.' );

		$via->rest_finished( null );
		$this->assertSame( 'rest', $via->current() );

		$via->rest_finished( null );
		$this->assertSame( 'system', $via->current() );
	}

	public function test_a_rest_route_typed_in_capitals_is_the_same_route(): void {
		$this->log->via()->rest_started( null, null, new WP_REST_Request( 'POST', '/TEST/v1/Orders' ) );

		$this->assertSame( 'rest', $this->log->via()->current() );
	}

	public function test_the_first_signal_that_holds_answers_in_the_plugins_order(): void {
		$GLOBALS['activity_admin'] = true;
		add_filter( 'wp_doing_cron', '__return_true' );

		// REST before cron before the admin: a REST request in a cron run
		// is the REST request.
		$via = $this->log->via();
		$via->rest_started( null, null, new WP_REST_Request( 'POST', '/test/v1/x' ) );
		$this->assertSame( 'rest', $via->current() );
		$via->rest_finished( null );

		$this->assertSame( 'system', $via->current(), 'Cron before the admin.' );

		$GLOBALS['activity_hooks']['wp_doing_cron'] = [];
		$this->assertSame( 'admin', $via->current() );

		// The other order, as another plugin asks it.
		$log = $this->trail(
			[
				'detect' => [
					'admin'   => 'admin',
					'cron'    => 'system',
					'default' => 'system',
				],
			]
		);
		add_filter( 'wp_doing_cron', '__return_true' );
		$this->assertSame( 'admin', $log->via()->current() );
	}

	public function test_a_running_job_is_the_system(): void {
		$GLOBALS['activity_admin'] = true;
		$via                       = $this->log->via();

		$via->job_started();
		$this->assertSame( 'system', $via->current() );

		$via->job_finished();
		$via->job_finished();
		$this->assertSame( 'admin', $via->current(), 'Finishing more jobs than started counts from nought.' );
	}

	public function test_an_action_posted_to_one_of_the_plugins_lists_is_the_list(): void {
		$GLOBALS['activity_admin'] = true;
		$via                       = $this->log->via();

		$_REQUEST['page']   = 'test-customers';
		$_REQUEST['action'] = '-1';
		$this->assertSame( 'admin', $via->current(), 'The placeholder is not an action.' );

		$_REQUEST['action2'] = 'disable';
		$this->assertSame( 'bulk', $via->current() );

		$_REQUEST['page'] = 'someone-elses-list';
		$this->assertSame( 'admin', $via->current(), 'Another plugin’s list is not ours.' );
	}

	public function test_a_signal_the_plugin_reads_and_one_of_its_own(): void {
		$log = $this->trail(
			[
				'vias'    => [
					'site'        => 'Site',
					'woocommerce' => 'WooCommerce',
					'wp-login'    => 'Login page',
				],
				'detect'  => [
					'woocommerce' => static fn(): string => isset( $_POST['woocommerce-login-nonce'] ) ? 'woocommerce' : '',
					'login'       => 'wp-login',
					'default'     => 'site',
				],
				'signals' => [ 'login' => static fn(): bool => true ],
			]
		);

		$this->assertSame( 'wp-login', $log->via()->current() );

		$_POST['woocommerce-login-nonce'] = 'x';
		$this->assertSame( 'woocommerce', $log->via()->current() );
		unset( $_POST['woocommerce-login-nonce'] );
	}

	public function test_a_string_answer_is_a_key_even_when_php_has_a_function_of_that_name(): void {
		$log = $this->trail( [ 'detect' => [ 'admin' => 'system' ] ] );

		$GLOBALS['activity_admin'] = true;

		$this->assertSame( 'system', $log->via()->current() );
	}

	public function test_run_overrides_the_request_however_deep_and_ends_with_the_work(): void {
		$via = $this->log->via();

		$GLOBALS['activity_admin'] = true;

		$inner = $via->run(
			'bulk',
			static fn(): array => [ $via->current(), $via->run( 'cli', static fn(): string => $via->current() ), $via->current() ]
		);

		$this->assertSame( [ 'bulk', 'cli', 'bulk' ], $inner );
		$this->assertSame( 'admin', $via->current(), 'Gone once the work is done.' );

		try {
			$via->run(
				'rest',
				static function (): void {
					throw new \RuntimeException( 'failed' );
				}
			);
		} catch ( \RuntimeException ) {
			// As it should.
		}

		$this->assertSame( 'admin', $via->current(), 'Gone when the work throws, too.' );
	}

	public function test_an_unknown_way_in_is_the_fallback(): void {
		$this->assertSame( 'admin', $this->log->via()->clean( 'nonsense' ) );
		$this->assertSame( 'admin', $this->log->via()->run( 'nonsense', fn(): string => $this->log->via()->current() ) );
		$this->assertSame( 'cli', $this->log->via()->clean( 'CLI' ) );
	}

	public function test_the_ways_in_and_the_way_detected_go_through_the_plugins_filters(): void {
		add_filter(
			'test_activity_vias',
			static fn( array $vias ): array => $vias + [ 'import' => 'Import' ]
		);
		add_filter( 'test_activity_via', static fn( string $via ): string => 'system' === $via ? 'import' : $via );

		$this->assertSame( 'Import', $this->log->via()->all()['import'] );
		$this->assertSame( 'import', $this->log->via()->current() );
		$this->assertSame( 'bulk', $this->log->via()->run( 'bulk', fn(): string => $this->log->via()->current() ), 'A caller’s word is not filtered.' );

		$log = $this->trail( [ 'hooks' => [ 'vias' => 'mine_vias' ] ] );
		add_filter( 'mine_vias', static fn( array $vias ): array => [ 'only' => 'Only' ] );

		$this->assertSame( [ 'only' => 'Only' ], $log->via()->all() );
	}

	public function test_listen_hooks_the_rest_route_and_the_jobs(): void {
		$via = $this->log->via();
		$via->listen();

		apply_filters( 'rest_request_before_callbacks', null, null, new WP_REST_Request( 'GET', '/test/v1/x' ) );
		$this->assertSame( 'rest', $via->current() );
		apply_filters( 'rest_request_after_callbacks', null, null, null );

		do_action( 'action_scheduler_before_execute' );
		$this->assertSame( 'system', $via->current() );
		do_action( 'action_scheduler_after_execute' );
	}
}
