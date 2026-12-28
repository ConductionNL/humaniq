<?php

/**
 * Unit tests for InterviewRepository's indexes, summary and failure paths.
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
 *
 * @spec openspec/changes/interview-scheduling/specs/interview-scheduling/spec.md#REQ-INTV-005
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\InterviewRepository;
use OCA\Humaniq\Service\SettingsService;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * Tests for InterviewRepository.
 */
#[CoversClass(\OCA\Humaniq\Service\InterviewRepository::class)]
class InterviewRepositoryTest extends TestCase {

	/**
	 * Applications and vacancies without an id are left out of their indexes.
	 *
	 * @return void
	 */
	public function testIndexesSkipRowsWithoutAnId(): void {
		$repository = $this->repository(
			[
				'job-application' => [
					['id' => 'app-1', 'candidateName' => 'Anna', 'vacancyId' => 'vac-1', 'email' => 'anna@example.com'],
					['@self' => ['id' => 'app-2'], 'candidateName' => 'Bob'],
					['candidateName' => 'Nobody', 'vacancyId' => 'vac-1'],
				],
				'Vacancy' => [
					['id' => 'vac-1', 'title' => 'Developer'],
					['@self' => ['id' => 'vac-2']],
					['id' => '', 'title' => 'Ghost'],
				],
			],
			$this->createMock(LoggerInterface::class)
		);

		$this->assertSame(
			[
				'app-1' => ['candidateName' => 'Anna', 'vacancyId' => 'vac-1'],
				'app-2' => ['candidateName' => 'Bob', 'vacancyId' => ''],
			],
			$repository->loadApplicationIndex()
		);
		$this->assertSame(['vac-1' => 'Developer', 'vac-2' => ''], $repository->loadVacancyTitleIndex());

	}//end testIndexesSkipRowsWithoutAnId()

	/**
	 * The summary falls back to neutral words for an unknown application, a blank name or a blank vacancy.
	 *
	 * @return void
	 */
	public function testResolveSummaryFallbacks(): void {
		$repository = $this->repository([], $this->createMock(LoggerInterface::class));
		$applications = [
			'a1' => ['candidateName' => ' Anna ', 'vacancyId' => 'v1'],
			'a2' => ['candidateName' => '  ', 'vacancyId' => 'v2'],
		];
		$vacancies = ['v1' => 'Developer', 'v2' => ' '];

		$this->assertSame('Sollicitatiegesprek — Anna (Developer)', $repository->resolveSummary($applications, $vacancies, 'a1'));
		$this->assertSame('Sollicitatiegesprek — kandidaat (vacature)', $repository->resolveSummary($applications, $vacancies, 'a2'));
		$this->assertSame('Sollicitatiegesprek — kandidaat', $repository->resolveSummary($applications, $vacancies, 'missing'));

	}//end testResolveSummaryFallbacks()

	/**
	 * Without OpenRegister, every read degrades and every write failure is logged, never thrown.
	 *
	 * @return void
	 */
	public function testEveryCallDegradesWhenOpenRegisterIsMissing(): void {
		$message = 'humaniq requires the OpenRegister app, which is not installed on this instance.';
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())
			->method('info')
			->with('InterviewRepository: kon Interview i-1 niet laden: ' . $message);
		$warnings = [];
		$logger->expects($this->exactly(2))
			->method('warning')
			->willReturnCallback(
				static function (string $warning) use (&$warnings): void {
					$warnings[] = $warning;
				}
			);

		$settings = $this->createMock(SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(false);
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$repository = new InterviewRepository($container, $settings, $logger);

		$this->assertNull($repository->find('i-1'));
		$this->assertSame([], $repository->loadAllInterviews());
		$repository->persistCalendarEventUid(['id' => 'i-1'], 'i-1', 'uid-1');

		$this->assertSame(
			[
				'InterviewRepository: kon Interview niet laden: ' . $message,
				'InterviewRepository: kon calendarEventUid niet persisteren voor Interview i-1: ' . $message,
			],
			$warnings
		);

	}//end testEveryCallDegradesWhenOpenRegisterIsMissing()

	/**
	 * A repository over a fake ObjectService that serves rows by schema.
	 *
	 * @param array<string, list<array<string, mixed>>> $rows   Rows by schema.
	 * @param LoggerInterface                           $logger The logger.
	 *
	 * @return InterviewRepository
	 */
	private function repository(array $rows, LoggerInterface $logger): InterviewRepository {
		$objects = new class($rows) {
			/**
			 * @var string
			 */
			private string $schema = '';

			/**
			 * @param array<string, list<array<string, mixed>>> $rows Rows by schema.
			 */
			public function __construct(private readonly array $rows) {

			}//end __construct()

			/**
			 * @param string $register Register slug.
			 *
			 * @return static
			 */
			public function setRegister(string $register): static {
				return $this;
			}//end setRegister()

			/**
			 * @param string $schema Schema slug.
			 *
			 * @return static
			 */
			public function setSchema(string $schema): static {
				$this->schema = $schema;
				return $this;
			}//end setSchema()

			/**
			 * @param array<string, mixed> $config Query config.
			 *
			 * @return list<array<string, mixed>>
			 */
			public function findAll(array $config=[]): array {
				return ($this->rows[$this->schema] ?? []);
			}//end findAll()
		};

		$settings = $this->createMock(SettingsService::class);
		$settings->method('isOpenRegisterAvailable')->willReturn(true);
		$settings->method('getRegisterSlug')->willReturn('humaniq');
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($objects);

		return new InterviewRepository($container, $settings, $logger);

	}//end repository()
}//end class
