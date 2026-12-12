<?php
/**
 * How somebody signed in.
 *
 * @package SugarCommerce\Activity
 */

declare( strict_types=1 );

namespace SugarCommerce\Activity\Tests;

use SugarCommerce\Activity\Method;

/**
 * A password seen on its way through; anything else said by whoever did it.
 */
final class MethodTest extends TestCase {

	public function test_a_password_is_seen_and_nothing_else_is_guessed(): void {
		$method = $this->log->method();

		$this->assertSame( '', $method->current() );

		$method->saw( null, 'someone', 'hunter2' );
		$this->assertSame( 'password', $method->current() );

		$method->saw( null, '', '' );
		$this->assertSame( '', $method->current(), 'A sign-in with no password is not called one.' );
	}

	public function test_a_plugin_says_its_own_and_its_label_is_kept(): void {
		$method = $this->log->method();
		$on     = true;

		add_filter( $this->log->hook( 'method' ), static function ( string $seen ) use ( &$on ): string {
			return $on ? 'passkey' : $seen;
		} );
		$method->saw( null, 'someone', 'hunter2' );

		$this->assertSame( 'passkey', $method->current() );
		$on = false;

		$this->assertSame( 'Recovery code', $method->label( 'recovery_code' ) );
		$this->assertSame( '', $method->label( '' ) );
		$this->assertArrayHasKey( 'password', Method::defaults() );
	}
}
