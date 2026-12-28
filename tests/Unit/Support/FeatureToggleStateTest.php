<?php

/**
 * FeatureToggleState reads the declared toggles and asks OpenRegister to merge them.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Support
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
 * @spec openspec/changes/feature-toggle-surface/specs/feature-toggle-surface/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Support;

use OCA\Humaniq\Service\RegisterConfigReader;
use OCA\Humaniq\Support\FeatureToggleState;
use PHPUnit\Framework\TestCase;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * A stand-in for OpenRegister's FeatureTogglesInterface.
 */
interface FeatureTogglesStandIn {

	/**
	 * The effective toggles.
	 *
	 * @param string            $app          The app.
	 * @param array<int, mixed> $declarations The declared toggles.
	 *
	 * @return array<string, bool>
	 */
	public function merged(string $app, array $declarations): array;
}//end interface

/**
 * Tests for FeatureToggleState.
 */
class FeatureToggleStateTest extends TestCase {

	/**
	 * The declared toggles every case uses.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	private const DECLARED = [['key' => 'wbso', 'label' => 'WBSO administration', 'default' => false]];

	/**
	 * A reader that returns a register configuration with the given features block.
	 *
	 * @param mixed $features The features block, or null for none.
	 *
	 * @return RegisterConfigReader
	 */
	private function reader(mixed $features): RegisterConfigReader {
		$data = ['openapi' => '3.0.0'];
		if ($features !== null) {
			$data['features'] = $features;
		}

		$reader = $this->createMock(RegisterConfigReader::class);
		$reader->method('read')->willReturn(['data' => $data, 'version' => '1.0.0']);

		return $reader;
	}//end reader()

	/**
	 * The state under test, against the stand-in contract.
	 *
	 * @param RegisterConfigReader $reader    The reader.
	 * @param ContainerInterface   $container The container.
	 * @param LoggerInterface|null $logger    The logger.
	 *
	 * @return FeatureToggleState
	 */
	private function state(RegisterConfigReader $reader, ContainerInterface $container, ?LoggerInterface $logger = null): FeatureToggleState {
		return new FeatureToggleState($reader, $container, ($logger ?? $this->createMock(LoggerInterface::class)), FeatureTogglesStandIn::class);
	}//end state()

	/**
	 * An administrator's choice reaches the page through OpenRegister's merge.
	 *
	 * @return void
	 */
	public function testTheMergedMapComesFromOpenRegister(): void {
		$toggles = $this->createMock(FeatureTogglesStandIn::class);
		$toggles->expects($this->once())->method('merged')->with('humaniq', self::DECLARED)->willReturn(['wbso' => true]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->with(FeatureTogglesStandIn::class)->willReturn($toggles);

		$this->assertSame(['wbso' => true], $this->state($this->reader(self::DECLARED), $container)->current());
	}//end testTheMergedMapComesFromOpenRegister()

	/**
	 * Without a stored choice OpenRegister answers the declared default.
	 *
	 * @return void
	 */
	public function testTheDefaultHoldsWithoutAStoredChoice(): void {
		$toggles = $this->createMock(FeatureTogglesStandIn::class);
		$toggles->method('merged')->willReturn(['wbso' => false]);
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willReturn($toggles);

		$this->assertSame(['wbso' => false], $this->state($this->reader(self::DECLARED), $container)->current());
	}//end testTheDefaultHoldsWithoutAStoredChoice()

	/**
	 * An OpenRegister without the contract gives no map.
	 *
	 * @return void
	 */
	public function testNoMapWhenTheContractIsMissing(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');
		$state = new FeatureToggleState($this->reader(self::DECLARED), $container, $this->createMock(LoggerInterface::class), 'OCA\\Nowhere\\NoSuchContract');

		$this->assertNull($state->current());
	}//end testNoMapWhenTheContractIsMissing()

	/**
	 * No declared toggles: nothing to ask.
	 *
	 * @return void
	 */
	public function testNoMapWhenNothingIsDeclared(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->expects($this->never())->method('get');

		$this->assertNull($this->state($this->reader(null), $container)->current());
		$this->assertSame([], $this->state($this->reader('not a list'), $container)->declarations());
	}//end testNoMapWhenNothingIsDeclared()

	/**
	 * A failing OpenRegister is logged and gives no map.
	 *
	 * @return void
	 */
	public function testAFailureGivesNoMap(): void {
		$container = $this->createMock(ContainerInterface::class);
		$container->method('get')->willThrowException(new \RuntimeException('broken'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('debug');

		$this->assertNull($this->state($this->reader(self::DECLARED), $container, $logger)->current());
	}//end testAFailureGivesNoMap()

	/**
	 * The declarations are the register configuration's features block, as a list.
	 *
	 * @return void
	 */
	public function testTheDeclarationsAreTheFeaturesBlock(): void {
		$keyed = ['a' => self::DECLARED[0]];

		$this->assertSame(self::DECLARED, $this->state($this->reader($keyed), $this->createMock(ContainerInterface::class))->declarations());
	}//end testTheDeclarationsAreTheFeaturesBlock()
}//end class
