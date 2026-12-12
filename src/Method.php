<?php
/**
 * How somebody signed in.
 *
 * @package SugarCommerce\Activity
 * @since   1.0.0
 * @author  ArrayPress
 * @license GPL-2.0-or-later
 */

declare( strict_types=1 );

namespace SugarCommerce\Activity;

use WP_User;

/**
 * What proved it was them -- a password, a passkey, a recovery code --
 * beside Via, which says where they came in.
 *
 * WordPress does not say. A password is seen on its way through
 * `authenticate`, once listen() is hooked; anything else is said by the
 * plugin that did it, through the plugin's `method` filter, which is asked
 * with the account as a sign-in is recorded:
 *
 *     add_filter( 'myplugin_activity_method', fn( $method, $user ) => $signing_in_with_passkey ? 'passkey' : $method, 10, 2 );
 *
 * The plugin names the methods and their labels (`methods`); a plugin
 * that adds one adds its label through the `methods` filter. The defaults
 * are below.
 *
 * @since 1.0.0
 */
final class Method {

	/**
	 * A password seen on its way through `authenticate` this request.
	 *
	 * @var string
	 */
	private string $seen = '';

	/**
	 * Keep the trail it belongs to.
	 *
	 * @param Log $log The trail.
	 *
	 * @since 1.0.0
	 */
	public function __construct( private Log $log ) {}

	/**
	 * Watch `authenticate` for a password, last of all, once the answer is in.
	 *
	 * @return void
	 * @since 1.0.0
	 */
	public function listen(): void {
		add_filter( 'authenticate', [ $this, 'saw' ], PHP_INT_MAX, 3 );
	}

	/**
	 * Every method, and what each is called.
	 *
	 * @return array<string, string> Labels, by key.
	 * @since 1.0.0
	 */
	public function all(): array {
		$methods = $this->log->setting( 'methods', self::defaults() );
		$methods = is_callable( $methods ) ? $methods() : $methods;

		return array_map( 'strval', (array) $this->log->filter( 'methods', (array) $methods ) );
	}

	/**
	 * The methods every site has.
	 *
	 * @return array<string, string> Labels, by key.
	 * @since 1.0.0
	 */
	public static function defaults(): array {
		return [
			'password'      => __( 'Password', 'sugarcommerce' ),
			'passkey'       => __( 'Passkey', 'sugarcommerce' ),
			'recovery_code' => __( 'Recovery code', 'sugarcommerce' ),
		];
	}

	/**
	 * How the sign-in being recorded now was made.
	 *
	 * @param WP_User|null $user The account signing in.
	 *
	 * @return string A key of all(), or '' when nothing says.
	 * @since 1.0.0
	 */
	public function current( ?WP_User $user = null ): string {
		return sanitize_key( (string) $this->log->filter( 'method', $this->seen, $user ) );
	}

	/**
	 * Note a password that came through `authenticate`, whatever the answer:
	 * a refused one was still an attempt with a password.
	 *
	 * @param mixed $user     What the checks before decided.
	 * @param mixed $username As typed.
	 * @param mixed $password As typed.
	 *
	 * @return mixed What the checks decided, untouched.
	 * @since 1.0.0
	 */
	public function saw( mixed $user, mixed $username = '', mixed $password = '' ): mixed {
		$this->seen = is_string( $password ) && '' !== $password ? 'password' : '';

		return $user;
	}

	/**
	 * A method's label.
	 *
	 * @param string $method A key of all().
	 *
	 * @return string '' for none.
	 * @since 1.0.0
	 */
	public function label( string $method ): string {
		return '' === $method ? '' : ( $this->all()[ $method ] ?? $this->log->label( $method ) );
	}
}
