<?php
/**
 * Writing an entry, and the kinds there are.
 *
 * @package SugarCommerce\Activity
 */

declare( strict_types=1 );

namespace SugarCommerce\Activity\Tests;

use SugarCommerce\Activity\Log;

/**
 * Who, through what, and which kinds are written when nobody is there.
 */
final class RecordTest extends TestCase {

	public function test_an_entry_says_who_and_through_what(): void {
		$this->sign_in( 7 );

		$id    = $this->log->record( 'edited', 'Product', 12, 'Changed “A”' );
		$entry = $this->store->last();

		$this->assertSame( $id, $entry['id'] );
		$this->assertSame( 'edited', $entry['type'] );
		$this->assertSame( 'product', $entry['object_type'] );
		$this->assertSame( 12, $entry['object_id'] );
		$this->assertSame( 'Changed “A”', $entry['content'] );
		$this->assertSame( 7, $entry['user_id'] );
		$this->assertSame( 'system', $entry['via'] );
	}

	public function test_a_caller_may_say_who_and_through_what_and_add_columns(): void {
		$this->sign_in( 7 );

		$this->log->record(
			'blocked',
			'order',
			-5,
			'',
			[
				'user_id' => 0,
				'via'     => 'bulk',
				'extra'   => 'kept',
			]
		);

		$entry = $this->store->last();

		$this->assertSame( 0, $entry['user_id'], 'Nobody, said, is nobody, whoever is signed in.' );
		$this->assertSame( 'bulk', $entry['via'] );
		$this->assertSame( 0, $entry['object_id'] );
		$this->assertSame( 'kept', $entry['extra'] );

		$this->assertSame( 0, $this->log->record( 'edited', 'order', 1, '', [ 'user_id' => 0 ] ), 'Said to be nobody, an attended type is not written.' );

		$this->log->record( 'edited', 'order', 1, '', [ 'via' => 'nonsense' ] );
		$this->assertSame( 'admin', $this->store->last()['via'] );
	}

	public function test_nobody_signed_in_writes_only_unattended_types(): void {
		$this->assertSame( 0, $this->log->record( 'edited', 'product', 1, 'An import' ), 'Attended, and nobody is there.' );
		$this->assertGreaterThan( 0, $this->log->record( 'blocked', 'customer', 1, 'The gate' ) );
		$this->assertGreaterThan( 0, $this->log->record( 'payout_sent', 'order', 1, 'An add-on’s' ), 'One nobody registered is written as it is.' );
		$this->assertCount( 2, $this->store->all() );

		$this->sign_in( 3 );
		$this->assertGreaterThan( 0, $this->log->record( 'edited', 'product', 1, 'By hand' ) );

		$this->assertFalse( $this->log->wanted( 'edited', 0 ) );
		$this->assertTrue( $this->log->wanted( 'edited', 4 ) );
		$this->assertTrue( $this->log->wanted( 'edited' ), 'Whoever is signed in.' );
	}

	public function test_stamp_gives_an_entry_written_elsewhere_its_via(): void {
		$this->assertSame( [
			'type' => 'x',
			'via' => 'system',
		], $this->log->stamp( [ 'type' => 'x' ] ) );
		$this->assertSame( [ 'via' => 'cli' ], $this->log->stamp( [ 'via' => 'cli' ] ) );
		$this->assertSame( [], $this->log->stamp( [] ) );
	}

	public function test_the_registry_fills_in_defaults_and_makes_each_key_its_kind(): void {
		$types = $this->log->types()->all();

		$this->assertSame(
			[
				'label'      => 'Blocked',
				'icon'       => 'info',
				'unattended' => true,
				'keep'       => false,
			],
			$types['blocked']
		);

		add_filter(
			'test_activity_types',
			static fn( array $types ): array => $types + [
				'Payout_Sent!' => [
					'unattended' => 1,
					'icon'       => [ 'not', 'a', 'string' ],
					'group'      => 'money',
				],
				'broken'       => 'not an array',
			]
		);

		$payout = $this->log->types()->get( 'payout_sent' );

		$this->assertSame( 'Payout sent', $payout['label'], 'A label from the key.' );
		$this->assertTrue( $payout['unattended'] );
		$this->assertSame( 'info', $payout['icon'], 'A default that is a string keeps the key one.' );
		$this->assertSame( 'money', $payout['group'], 'A key of the plugin’s own is kept.' );
		$this->assertNull( $this->log->types()->get( 'broken' ) );
		$this->assertSame( [ 'consent' ], $this->log->types()->kept() );
	}

	public function test_a_type_is_cut_to_the_column_and_unknown_ones_fall_back(): void {
		$log = $this->trail(
			[
				'max_type' => 5,
				'types'    => static fn(): array => [ 'abcdefgh' => [ 'label' => 'Long' ] ],
				'label'    => static fn( string $key ): string => strtoupper( $key ),
			]
		);

		$this->assertSame( [ 'abcde' ], array_keys( $log->types()->all() ) );
		$this->assertSame( 'MYSTERY', $log->types()->fallback( 'mystery' )['label'] );
		$this->assertSame( 'info', $log->types()->fallback( 'mystery' )['icon'] );
	}

	public function test_a_store_may_be_two_callables(): void {
		$written = [];
		$log     = new Log(
			'test',
			[
				'add' => static function ( array $entry ) use ( &$written ): int {
					$written[] = $entry;

					return 41;
				},
			],
			[ 'vias' => [ 'admin' => 'Admin' ] ]
		);

		$this->assertSame( 41, $log->record( 'anything', 'thing', 1, 'Said' ) );
		$this->assertSame( 'Said', $written[0]['content'] );
		$this->assertSame( 0, $log->store()->sweep( '2000-01-01 00:00:00', [], 10 ), 'No sweep given: nothing removed.' );
	}
}
