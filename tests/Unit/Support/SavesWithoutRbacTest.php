<?php

/**
 * Unit test for SavesWithoutRbac.
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Support
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Support;

use OCA\Humaniq\Support\SavesWithoutRbac;
use PHPUnit\Framework\TestCase;
use RuntimeException;

/**
 * The system write that bypasses RBAC and multitenancy and answers the failure instead of throwing.
 */
class SavesWithoutRbacTest extends TestCase {

	/**
	 * A class using the trait over a recording object service.
	 *
	 * @param RuntimeException|null $failure What the object service throws, or null to succeed.
	 *
	 * @return object
	 */
	private function saver(?RuntimeException $failure=null): object {
		$service = new class ($failure) {
			/** @var array<int, array<string, mixed>> */
			public array $calls = [];

			public function __construct(private readonly ?RuntimeException $failure)
			{
			}

			public function saveObject(array $object, object $options, bool $_rbac=true, bool $_multitenancy=true): array
			{
				$this->calls[] = ['object' => $object, 'options' => $options, 'rbac' => $_rbac, 'multitenancy' => $_multitenancy];
				if ($this->failure !== null) {
					throw $this->failure;
				}

				return $object;
			}
		};

		return new class ($service) {
			use SavesWithoutRbac;

			public function __construct(public readonly object $service)
			{
			}

			public function objectService(): object
			{
				return $this->service;
			}

			public function register(): string
			{
				return 'hrmq';
			}

			public function run(array $object, array $where): ?string
			{
				return $this->save($object, $where);
			}
		};
	}//end saver()

	/**
	 * A good save answers null and was made with RBAC and multitenancy off, against the right target.
	 *
	 * @return void
	 */
	public function testASuccessfulSaveAnswersNullAndBypassesRbacAndMultitenancy(): void {
		$saver = $this->saver();

		$this->assertNull($saver->run(['name' => 'Anna'], ['schema' => 'Employee', 'uuid' => 'emp-1']));

		$this->assertCount(1, $saver->service->calls);
		$call = $saver->service->calls[0];
		$this->assertSame(['name' => 'Anna'], $call['object']);
		$this->assertFalse($call['rbac'], 'a system write is not limited by the caller\'s rights');
		$this->assertFalse($call['multitenancy']);
		$this->assertSame('hrmq', $call['options']->target->register);
		$this->assertSame('Employee', $call['options']->target->schema);
		$this->assertSame('emp-1', $call['options']->uuid);
	}//end testASuccessfulSaveAnswersNullAndBypassesRbacAndMultitenancy()

	/**
	 * A failing save is answered with its message, never thrown.
	 *
	 * @return void
	 */
	public function testAFailedSaveAnswersTheErrorMessage(): void {
		$saver = $this->saver(new RuntimeException('schema is locked'));

		$this->assertSame('schema is locked', $saver->run(['name' => 'Anna'], ['schema' => 'Employee', 'uuid' => 'emp-1']));
	}//end testAFailedSaveAnswersTheErrorMessage()
}//end class
