<?php
/**
 * A settings option's trail.
 *
 * @package SugarCommerce\Activity
 */

declare( strict_types=1 );

namespace SugarCommerce\Activity\Tests;

use SugarCommerce\Activity\Watchers\Settings;

/**
 * One entry a setting; a secret by name only; a list a row at a time.
 */
final class SettingsTest extends TestCase {

	/**
	 * The watcher, over the option `test_settings`.
	 *
	 * @param array<string, mixed> $config Settings over the usual ones.
	 *
	 * @return Settings
	 */
	private function watcher( array $config = [] ): Settings {
		return new Settings(
			$this->log,
			array_merge(
				[
					'option' => 'test_settings',
					'sealed' => static fn( $value ): bool => is_string( $value ) && str_starts_with( $value, 'enc:' ),
					'lists'  => [
						'endpoints' => [
							'name'        => static fn( array $row ): string => (string) ( $row['url'] ?? '' ),
							'object_type' => 'webhook',
							'types'       => [
								'added'   => 'endpoint_added',
								'changed' => 'endpoint_changed',
								'removed' => 'endpoint_removed',
							],
							'words'       => [
								'added'   => 'Added an endpoint for %s',
								'changed' => 'Changed the endpoint for %1$s: %2$s',
								'removed' => 'Removed the endpoint for %s',
							],
							'fields'      => [
								'url'    => [
									'label' => 'address',
									'say'   => 'from',
								],
								'events' => [ 'label' => 'events' ],
								'active' => [ 'say' => 'switch' ],
							],
						],
					],
				],
				$config
			)
		);
	}

	/**
	 * Everything written, as one string.
	 *
	 * @return string
	 */
	private function said(): string {
		return implode( "\n", array_column( $this->store->all(), 'content' ) );
	}

	public function test_a_setting_is_said_old_and_new_and_a_switch_as_on_and_off(): void {
		$this->sign_in( 1 );

		$this->watcher()->changed(
			[
				'store_name' => 'Old',
				'test_mode'  => '1',
				'unchanged'  => 'same',
				'off'        => '',
			],
			[
				'store_name' => 'New',
				'test_mode'  => false,
				'unchanged'  => 'same',
				'off'        => false,
				'added'      => 'x',
			]
		);

		$this->assertSame(
			"Changed Store name from “Old” to “New”\nChanged Test mode from on to off\nChanged Added from (none) to “x”",
			$this->said()
		);

		$entry = $this->store->last();
		$this->assertSame( 'settings_changed', $entry['type'] );
		$this->assertSame( 'settings', $entry['object_type'] );
		$this->assertSame( 1, $entry['user_id'] );
	}

	public function test_a_secret_is_named_and_its_value_never_written(): void {
		$this->sign_in( 1 );

		$this->watcher( [ 'secrets' => [ 'pin' ] ] )->changed(
			[
				'live_secret_key' => 'sk_live_OLDOLDOLD',
				'pin'             => '1234',
				'sealed_thing'    => 'enc:SEALEDVALUE',
				'webhook_token'   => '',
			],
			[
				'live_secret_key' => 'sk_live_NEWNEWNEW',
				'pin'             => '9876',
				'sealed_thing'    => 'enc:OTHERSEALED',
				'webhook_token'   => 'TOKENVALUE',
			]
		);

		$said = $this->said();

		$this->assertStringContainsString( 'Changed Live secret key', $said );
		$this->assertStringContainsString( 'Changed Pin', $said );
		$this->assertStringContainsString( 'Changed Sealed thing', $said );
		$this->assertStringContainsString( 'Changed Webhook token', $said );

		foreach ( [ 'OLDOLD', 'NEWNEW', '1234', '9876', 'SEALED', 'enc:', 'TOKENVALUE' ] as $value ) {
			$this->assertStringNotContainsString( $value, $said, $value . ' was written.' );
		}
	}

	public function test_a_filter_can_make_any_setting_a_secret(): void {
		$this->sign_in( 1 );
		add_filter( 'test_activity_secret_setting', static fn( bool $secret, string $key ): bool => $secret || 'license' === $key, 10, 2 );

		$this->watcher()->changed( [ 'license' => 'AAAA-BBBB' ], [ 'license' => 'CCCC-DDDD' ] );

		$this->assertSame( 'Changed License', $this->said() );
	}

	public function test_a_value_too_long_or_not_a_value_is_named(): void {
		$this->sign_in( 1 );

		$this->watcher( [ 'labels' => [ 'terms' => 'Terms and conditions' ] ] )->changed(
			[
				'terms' => str_repeat( 'a', 101 ),
				'list'  => [ 1 ],
			],
			[
				'terms' => str_repeat( 'b', 101 ),
				'list'  => [ 2 ],
			]
		);

		$this->assertSame( "Changed Terms and conditions\nChanged List", $this->said() );
	}

	public function test_a_list_is_said_a_row_at_a_time_and_its_secret_never(): void {
		$this->sign_in( 1 );

		$row = [
			'id'     => 'we_1',
			'url'    => 'https://a.example.com/in',
			'events' => [ 'order.completed' ],
			'active' => true,
			'secret' => 'signing-secret-value',
		];

		$watcher = $this->watcher();

		$watcher->changed( [], [ 'endpoints' => [ $row ] ] );
		$this->assertSame( 'Added an endpoint for https://a.example.com/in', $this->said() );
		$this->assertSame( 'endpoint_added', $this->store->last()['type'] );
		$this->assertSame( 'webhook', $this->store->last()['object_type'] );

		$changed = array_merge(
			$row,
			[
				'url'    => 'https://b.example.com/in',
				'events' => [ 'order.refunded' ],
				'active' => false,
				'secret' => 'another-secret',
			]
		);

		$watcher->changed( [ 'endpoints' => [ $row ] ], [ 'endpoints' => [ $changed ] ] );
		$this->assertSame( 'Changed the endpoint for https://b.example.com/in: address from https://a.example.com/in, events, switched off', $this->store->last()['content'] );

		$count = count( $this->store->all() );
		$watcher->changed( [ 'endpoints' => [ $changed ] ], [ 'endpoints' => [ array_merge( $changed, [ 'secret' => 'a-third' ] ) ] ] );
		$this->assertCount( $count, $this->store->all(), 'Only its secret changed: nothing said.' );

		$watcher->changed( [ 'endpoints' => [ $changed ] ], [ 'endpoints' => [] ] );
		$this->assertSame( 'Removed the endpoint for https://b.example.com/in', $this->store->last()['content'] );
		$this->assertStringNotContainsString( 'secret', $this->said() );
	}

	public function test_nobody_signed_in_or_the_plugin_resealing_writes_nothing(): void {
		$this->assertSame( 0, $this->watcher()->changed( [ 'a' => '1' ], [ 'a' => '2' ] ) );

		$this->sign_in( 1 );
		$this->assertSame( 0, $this->watcher( [ 'skip' => static fn(): bool => true ] )->changed( [ 'a' => '1' ], [ 'a' => '2' ] ) );
		$this->assertSame( [], $this->store->all() );
	}

	public function test_it_listens_to_the_option_updated_and_added(): void {
		$this->sign_in( 1 );
		$this->watcher()->listen();

		do_action( 'add_option_test_settings', 'test_settings', [ 'a' => 'x' ] );
		do_action( 'update_option_test_settings', [ 'a' => 'x' ], [ 'a' => 'y' ] );

		$this->assertSame( "Changed A from (none) to “x”\nChanged A from “x” to “y”", $this->said() );
	}

	public function test_the_plugins_words_replace_the_defaults(): void {
		$this->sign_in( 1 );
		$this->trail( [ 'words' => [ 'setting_named' => 'Réglage %s modifié' ] ] );

		$this->watcher()->changed( [ 'api_key' => 'a' ], [ 'api_key' => 'b' ] );

		$this->assertSame( 'Réglage Api key modifié', $this->said() );
	}

	public function test_a_choice_is_said_by_its_name(): void {
		$this->sign_in( 1 );

		$this->watcher(
			[
				'values' => [
					'sale_show' => [
						'saving' => 'Sale −25%',
						'word'   => 'Sale',
					],
					'per'       => [
						'1' => 'One',
						'2' => 'Two',
					],
				],
			]
		)->changed(
			[
				'sale_show' => 'saving',
				'per'       => '1',
				'other'     => 'a',
			],
			[
				'sale_show' => 'word',
				'per'       => '0',
				'other'     => 'b',
			]
		);

		$said = $this->said();

		$this->assertStringContainsString( 'Changed Sale show from “Sale −25%” to “Sale”', $said );
		// A choice stored as 1 or 0 is still a choice, not a switch.
		$this->assertStringContainsString( 'Changed Per from “One” to “0”', $said );
		$this->assertStringContainsString( 'Changed Other from “a” to “b”', $said );
	}

	public function test_value_names_can_be_a_callable(): void {
		$this->sign_in( 1 );

		$this->watcher( [ 'values' => static fn( string $key, string $value ): ?string => 'size' === $key ? strtoupper( $value ) : null ] )
			->changed( [ 'size' => 's' ], [ 'size' => 'm' ] );

		$this->assertSame( 'Changed Size from “S” to “M”', $this->said() );
	}

	public function test_a_setting_can_have_a_sentence_of_its_own(): void {
		$this->sign_in( 1 );

		$watcher = $this->watcher(
			[
				'values'    => [ 'mode' => [ 'a' => 'Alpha' ] ],
				'sentences' => static function ( string $key, $old, $current, string $was, string $now ): ?string {
					if ( 'quiet' === $key ) {
						return '';
					}

					return 'mode' === $key ? "Mode went {$was} -> {$now} ({$old}, {$current})" : null;
				},
			]
		);

		$this->assertSame(
			2,
			$watcher->changed(
				[
					'mode'  => 'a',
					'quiet' => 'x',
					'name'  => 'A',
				],
				[
					'mode'  => 'b',
					'quiet' => 'y',
					'name'  => 'B',
				]
			)
		);
		$this->assertStringContainsString( 'Mode went “Alpha” -> “b” (a, b)', $this->said() );
		$this->assertStringContainsString( 'Changed Name from “A” to “B”', $this->said() );
		$this->assertStringNotContainsString( 'Quiet', $this->said() );
	}

	public function test_a_secret_is_never_handed_to_a_sentence(): void {
		$this->sign_in( 1 );

		$asked = [];

		$this->watcher(
			[
				'sentences' => static function ( string $key ) use ( &$asked ): ?string {
					$asked[] = $key;

					return null;
				},
			]
		)->changed( [ 'api_key' => 'old' ], [ 'api_key' => 'new' ] );

		$this->assertSame( [], $asked );
		$this->assertStringNotContainsString( 'new', $this->said() );
	}

	public function test_a_sentence_can_say_a_list_in_several_lines(): void {
		$this->sign_in( 1 );

		$written = $this->watcher(
			[
				'sentences' => static function ( string $key, $old, $current, string $was, string $now ): ?array {
					return 'rows' === $key ? [ 'First change', '', "Second change ({$was}{$now})" ] : null;
				},
			]
		)->changed(
			[ 'rows' => [ [ 'id' => 'a' ] ] ],
			[ 'rows' => [ [ 'id' => 'b' ] ] ]
		);

		$this->assertSame( 2, $written );
		$this->assertSame( "First change\nSecond change ()", $this->said() );
	}

	public function test_a_list_with_no_sentence_is_said_by_name(): void {
		$this->sign_in( 1 );

		$this->watcher()->changed( [ 'rows' => [ [ 'id' => 'a' ] ] ], [ 'rows' => [ [ 'id' => 'b' ] ] ] );

		$this->assertSame( 'Changed Rows', $this->said() );
	}
}
