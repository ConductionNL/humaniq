<?php

/**
 * Unit tests for SetupDataset, the setup wizard's example-data step.
 *
 * The app config is an in-memory map, so the tests read back the answer the
 * step leaves.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/changes/wizard-dataset-card-load/specs/first-time-setup/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service\Setup;

use OCA\Humaniq\Kernel\Contracts\DemoDataServiceInterface;
use OCA\Humaniq\Service\Setup\SetupDataset;
use OCP\IAppConfig;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The example-data step, server side.
 */
class SetupDatasetTest extends TestCase {

	/**
	 * The app config values, by key.
	 *
	 * @var array<string,string>
	 */
	private array $config = [];

	/**
	 * The demo data service.
	 *
	 * @var DemoDataServiceInterface&\PHPUnit\Framework\MockObject\MockObject
	 */
	private DemoDataServiceInterface $demoData;

	/**
	 * The step under test.
	 *
	 * @var SetupDataset
	 */
	private SetupDataset $step;

	/**
	 * {@inheritDoc}
	 *
	 * @return void
	 */
	protected function setUp(): void {
		parent::setUp();
		$appConfig = $this->createMock(IAppConfig::class);
		$appConfig->method('getValueString')->willReturnCallback(fn (string $app, string $key, string $default = ''): string => ($this->config[$key] ?? $default));
		$appConfig->method('setValueString')->willReturnCallback(function (string $app, string $key, string $value): bool {
			$this->config[$key] = $value;
			return true;
		});
		$this->demoData = $this->createMock(DemoDataServiceInterface::class);
		$this->demoData->method('listChoices')->willReturn([['id' => 'humaniq-demo'], ['id' => 'none']]);
		$this->step = new SetupDataset($appConfig, $this->demoData, $this->createMock(LoggerInterface::class));
	}//end setUp()

	/**
	 * A posted id no dataset answers to is refused and nothing is stored.
	 *
	 * @return void
	 */
	public function testAnUnknownPostedDatasetIsRefused(): void {
		$this->demoData->expects(self::never())->method('install');

		self::assertSame(['success' => false, 'message' => 'No dataset is called "nope".', 'status' => 400], $this->step->load(actionId: 'load-demo-data', posted: 'nope'));
		self::assertSame('No dataset is called "that".', $this->step->load(actionId: 'load-demo-data', posted: ['x'])['message']);
		self::assertSame([], $this->config);
	}//end testAnUnknownPostedDatasetIsRefused()

	/**
	 * Declining records the answer and imports nothing.
	 *
	 * @return void
	 */
	public function testDecliningRecordsTheAnswer(): void {
		$this->demoData->expects(self::never())->method('install');

		self::assertTrue($this->step->load(actionId: 'load-demo-data', posted: 'none')['success']);
		self::assertSame([SetupDataset::DATASET_KEY => 'none', SetupDataset::DECIDED_KEY => 'skipped'], $this->config);
	}//end testDecliningRecordsTheAnswer()

	/**
	 * Loading with nothing picked is refused; installing imports the default set.
	 *
	 * @return void
	 */
	public function testAnUnansweredPickIsRefusedOrDefaulted(): void {
		$this->demoData->method('install')->willReturn(['objects' => 7]);

		self::assertSame(400, $this->step->load(actionId: 'load-demo-data', posted: null)['status']);
		self::assertSame([], $this->config);

		self::assertSame(['success' => true, 'message' => 'Imported 7 demo object(s).', 'status' => 200], $this->step->load(actionId: 'install-demo-data', posted: null));
		self::assertSame([SetupDataset::DATASET_KEY => 'humaniq-demo', SetupDataset::DECIDED_KEY => 'installed'], $this->config);
	}//end testAnUnansweredPickIsRefusedOrDefaulted()

	/**
	 * A failed import is reported and leaves the step unanswered.
	 *
	 * @return void
	 */
	public function testAFailedImportStoresNothing(): void {
		$this->demoData->method('install')->willThrowException(new RuntimeException('OpenRegister is not installed.'));

		$outcome = $this->step->load(actionId: 'load-demo-data', posted: 'humaniq-demo');

		self::assertSame(500, $outcome['status']);
		self::assertSame('Could not import the demo data: OpenRegister is not installed.', $outcome['message']);
		self::assertSame([], $this->config);
	}//end testAFailedImportStoresNothing()
}//end class
