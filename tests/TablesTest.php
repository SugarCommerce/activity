<?php
/**
 * A table's writes, on the trail.
 *
 * @package SugarCommerce\Activity
 */

declare( strict_types=1 );

namespace SugarCommerce\Activity\Tests;

use SugarCommerce\Activity\Watchers\Tables;

/**
 * Created, edited and deleted from the write hooks, named by a column, the
 * columns nobody edits left out.
 */
final class TablesTest extends TestCase {

	/**
	 * The rows the getter reads, by id.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private array $rows = [];

	/**
	 * The watcher, over a `product` table.
	 *
	 * @param array<string, mixed> $config Settings over the usual ones.
	 *
	 * @return Tables
	 */
	private function watcher( array $config = [] ): Tables {
		$watcher = new Tables(
			$this->log,
			array_merge(
				[
					'tables' => [
						'product' => [
							'object' => 'product',
							'name'   => 'title',
							'ignore' => [ 'sale_count' ],
							'get'    => fn( int $id ): object|false => isset( $this->rows[ $id ] ) ? (object) $this->rows[ $id ] : false,
							'follow' => static fn( array $row, string $what ): bool => 'hidden' !== ( $row['status'] ?? '' ),
						],
					],
					'long'   => [ 'description' ],
					'say'    => static fn( string $column, $value, array $row ): ?string => 'amount' === $column ? '£' . number_format( (int) $value / 100, 2 ) : null,
				],
				$config
			)
		);

		$watcher->listen();

		return $watcher;
	}

	/**
	 * Write a row as the plugin's functions would, firing their hooks.
	 *
	 * @param int                  $id   The row.
	 * @param array<string, mixed> $data What is written.
	 *
	 * @return void
	 */
	private function update( int $id, array $data ): void {
		do_action( 'test_before_update_product', $id );
		$this->rows[ $id ] = array_merge( $this->rows[ $id ], $data );
		do_action( 'test_update_product', $id, $data );
	}

	public function test_a_row_made_edited_and_deleted_is_logged_by_name(): void {
		$this->sign_in( 2 );
		$this->watcher();

		$this->rows[5] = [
			'id'          => 5,
			'title'       => 'Lo-Fi Chords',
			'amount'      => 4900,
			'description' => 'Short',
			'sale_count'  => 0,
			'status'      => 'active',
		];

		do_action( 'test_add_product', 5, $this->rows[5] );
		$this->assertSame( 'Created “Lo-Fi Chords”', $this->store->last()['content'] );
		$this->assertSame( 'added', $this->store->last()['type'] );
		$this->assertSame( 'product', $this->store->last()['object_type'] );
		$this->assertSame( 5, $this->store->last()['object_id'] );

		$this->update(
			5,
			[
				'title'       => 'Lo-Fi Keys',
				'amount'      => 5900,
				'description' => 'Much longer now',
				'sale_count'  => 9,
			]
		);

		$this->assertSame( 'Changed “Lo-Fi Keys”: title from “Lo-Fi Chords” to “Lo-Fi Keys”; amount from £49.00 to £59.00; description', $this->store->last()['content'] );
		$this->assertSame( 'edited', $this->store->last()['type'] );

		do_action( 'test_before_delete_product', 5 );
		unset( $this->rows[5] );
		do_action( 'test_delete_product', 5 );

		$this->assertSame( 'Deleted “Lo-Fi Keys”', $this->store->last()['content'] );
		$this->assertSame( 'deleted', $this->store->last()['type'] );
	}

	public function test_an_edit_only_of_ignored_columns_or_to_the_same_value_writes_nothing(): void {
		$this->sign_in( 2 );
		$this->watcher();

		$this->rows[5] = [
			'id'           => 5,
			'title'        => 'A',
			'sale_count'   => 0,
			'date_expires' => null,
			'featured'     => false,
		];

		$this->update(
			5,
			[
				'sale_count'    => 3,
				'date_modified' => '2026-01-01 00:00:00',
				'date_expires'  => '0000-00-00 00:00:00',
				'featured'      => '0',
				'title'         => 'A',
				'not_a_column'  => 'x',
			]
		);

		$this->assertSame( [], $this->store->all() );
	}

	public function test_nobody_signed_in_is_neither_remembered_nor_logged(): void {
		$read          = 0;
		$this->rows[5] = [
			'id'    => 5,
			'title' => 'A',
		];

		$this->watcher(
			[
				'tables' => [
					'product' => [
						'name' => 'title',
						'get'  => function ( int $id ) use ( &$read ): object {
							++$read;

							return (object) $this->rows[ $id ];
						},
					],
				],
			]
		);

		do_action( 'test_add_product', 5 );
		$this->update( 5, [ 'title' => 'B' ] );

		$this->assertSame( [], $this->store->all() );
		$this->assertSame( 0, $read, 'An import pays nothing for the trail.' );
	}

	public function test_a_row_the_plugin_does_not_follow_is_left_out(): void {
		$this->sign_in( 2 );
		$this->watcher();

		$this->rows[6] = [
			'id'     => 6,
			'title'  => 'Hidden',
			'status' => 'hidden',
		];

		do_action( 'test_add_product', 6 );
		$this->update( 6, [ 'title' => 'Still hidden' ] );

		$this->assertSame( [], $this->store->all() );
	}

	public function test_a_name_of_the_plugins_own_and_a_row_with_none(): void {
		$this->sign_in( 2 );

		$this->rows[7] = [
			'id'    => 7,
			'title' => '',
		];

		$this->watcher();
		do_action( 'test_add_product', 7 );
		$this->assertSame( 'Created #7', $this->store->last()['content'] );

		$this->rows[8] = [
			'id'    => 8,
			'title' => str_repeat( 'x', 70 ),
		];

		do_action( 'test_add_product', 8 );
		$this->assertSame( 'Created “' . str_repeat( 'x', 59 ) . '…”', $this->store->last()['content'], 'Cut at sixty.' );
	}

	public function test_remember_and_forget_serve_the_plugins_own_listeners(): void {
		$this->sign_in( 2 );

		$this->rows[9] = [
			'id'    => 9,
			'email' => 'a@example.com',
		];

		$watcher = $this->watcher(
			[
				'tables' => [
					'customer' => [ 'get' => fn( int $id ): object => (object) $this->rows[ $id ] ],
				],
			]
		);

		$watcher->remember( 'customer', 9, 'customer_edited' );

		$this->assertSame( 'a@example.com', $watcher->forget( 'customer', 9 )['email'] );
		$this->assertNull( $watcher->forget( 'customer', 9 ), 'Forgotten once handed over.' );
	}

	public function test_the_default_getter_is_the_plugins_function(): void {
		$this->sign_in( 2 );
		$watcher = new Tables( $this->log, [
			'prefix' => 'activitytest',
			'tables' => [ 'thing' => [] ],
		] );

		$watcher->remember( 'thing', 3, 'edited' );
		$this->assertSame( 'Thing three', $watcher->forget( 'thing', 3 )['name'] );
	}

	public function test_same_reads_values_as_a_table_stores_them(): void {
		$this->assertTrue( Tables::same( true, '1' ) );
		$this->assertTrue( Tables::same( null, '0000-00-00 00:00:00' ) );
		$this->assertTrue( Tables::same( 5, '5' ) );
		$this->assertTrue( Tables::same( [ 1 ], [ 1 ] ) );
		$this->assertFalse( Tables::same( 0, '' ) );
	}
}
