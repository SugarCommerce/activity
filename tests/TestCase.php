<?php
/**
 * What every test of the trail starts from.
 *
 * @package SugarCommerce\Activity
 */

declare( strict_types=1 );

namespace SugarCommerce\Activity\Tests;

use PHPUnit\Framework\TestCase as Base;
use SugarCommerce\Activity\Log;
use SugarCommerce\Activity\Stores\Memory;

/**
 * Nobody signed in, no hooks, an empty Memory store, and a trail over it
 * under the context `test`, with a shop's ways in and a few types.
 */
abstract class TestCase extends Base {

	/**
	 * The store the trail was made over.
	 *
	 * @var Memory
	 */
	protected Memory $store;

	/**
	 * The trail.
	 *
	 * @var Log
	 */
	protected Log $log;

	protected function setUp(): void {
		parent::setUp();

		activity_reset();

		$this->trail();
	}

	protected function tearDown(): void {
		activity_reset();

		parent::tearDown();
	}

	/**
	 * A fresh trail over a fresh store, with settings over the usual ones.
	 *
	 * @param array<string, mixed> $config The settings.
	 *
	 * @return Log
	 */
	protected function trail( array $config = [] ): Log {
		$this->store = new Memory();
		$this->log   = new Log(
			'test',
			$this->store,
			array_merge(
				[
					'vias'     => [
						'admin'  => 'Admin',
						'bulk'   => 'List',
						'rest'   => 'API',
						'system' => 'Automatic',
						'cli'    => 'Command Line',
					],
					'fallback' => 'admin',
					'detect'   => [
						'rest'    => [
							'/test/v1' => 'rest',
							'*'        => 'admin',
						],
						'job'     => 'system',
						'cron'    => 'system',
						'cli'     => 'cli',
						'list'    => 'bulk',
						'admin'   => 'admin',
						'default' => 'system',
					],
					'types'    => [
						'blocked' => [
							'label'      => 'Blocked',
							'unattended' => true,
						],
						'added'   => [ 'label' => 'Created' ],
						'edited'  => [ 'label' => 'Edited' ],
						'deleted' => [ 'label' => 'Deleted' ],
						'consent' => [
							'label'      => 'Consent changed',
							'unattended' => true,
							'keep'       => true,
						],
					],
					'defaults' => [
						'icon'       => 'info',
						'unattended' => false,
						'keep'       => false,
					],
				],
				$config
			)
		);

		return $this->log;
	}

	/**
	 * Sign somebody in.
	 *
	 * @param int $id The account; 0 for nobody.
	 *
	 * @return void
	 */
	protected function sign_in( int $id ): void {
		$GLOBALS['activity_user'] = $id;
	}

	/**
	 * Add an entry dated so many days ago.
	 *
	 * @param int    $days How long ago.
	 * @param string $type Its type.
	 *
	 * @return int Its id.
	 */
	protected function aged( int $days, string $type = 'blocked' ): int {
		return $this->store->add(
			[
				'type'         => $type,
				'date_created' => gmdate( 'Y-m-d H:i:s', time() - $days * DAY_IN_SECONDS ),
			]
		);
	}
}
