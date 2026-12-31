<?php

/**
 * Unit tests for TrainingCompetenceWriter.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\RecordStoreInterface;
use OCA\Humaniq\Service\TrainingCompetenceWriter;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * Stamps on a training record and the competence it grants.
 */
#[CoversClass(\OCA\Humaniq\Service\TrainingCompetenceWriter::class)]
final class TrainingCompetenceWriterTest extends TestCase {

	/**
	 * A record that names its administration, or no employee, gets no administration stamp.
	 *
	 * @return void
	 */
	public function testNoAdministrationStampWhenSetOrWithoutEmployee(): void {
		$gateway = $this->createMock(RecordStoreInterface::class);
		$gateway->expects(self::never())->method('findObjectData');
		$writer = new TrainingCompetenceWriter($gateway, $this->createMock(ITimeFactory::class));

		self::assertSame([], $writer->stamps(['employeeId' => 'emp-1', 'administrationId' => 'ADM-002', 'status' => 'gepland']));
		self::assertSame([], $writer->stamps(['employeeId' => ' ', 'status' => 'gepland']));
	}//end testNoAdministrationStampWhenSetOrWithoutEmployee()

	/**
	 * Of several held rows the longest-running one is extended.
	 *
	 * @return void
	 */
	public function testTheLongestRunningHeldRowIsExtended(): void {
		$gateway = $this->createMock(RecordStoreInterface::class);
		$gateway->method('findFiltered')->willReturn(
			[
				['id' => 'c-short', 'employeeId' => 'emp-1', 'competenceCode' => 'BHV', 'validUntil' => '2026-01-31'],
				['id' => 'c-long', 'employeeId' => 'emp-1', 'competenceCode' => 'BHV', 'validUntil' => '2026-12-31'],
			]
		);
		$gateway->expects(self::once())->method('save')
			->with(['employeeId' => 'emp-1', 'competenceCode' => 'BHV', 'validUntil' => '2028-06-30'], 'EmployeeCompetence', 'c-long')
			->willReturn(new \stdClass());
		$writer = new TrainingCompetenceWriter($gateway, $this->createMock(ITimeFactory::class));

		self::assertSame('c-long', $writer->apply(['status' => 'gevolgd', 'employeeId' => 'emp-1', 'competenceCode' => 'BHV', 'validUntil' => '2028-06-30']));
	}//end testTheLongestRunningHeldRowIsExtended()
}//end class
