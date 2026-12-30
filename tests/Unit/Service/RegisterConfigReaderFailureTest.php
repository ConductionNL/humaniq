<?php

/**
 * Register config reader failure test
 *
 * The decode and fragment-read failure branches of RegisterConfigReader: a
 * base config that is not JSON is answered with a failure and logged, a
 * malformed fragment is skipped with a warning, an unreadable fragment is
 * skipped silently, and a readable fragment carries its content.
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
 * @spec openspec/specs/hrm-rule-engine/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\RegisterConfigReader;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;
use ReflectionMethod;

/**
 * Failure branches of the register config reader.
 */
#[CoversClass(\OCA\Humaniq\Service\RegisterConfigReader::class)]
class RegisterConfigReaderFailureTest extends TestCase {

	/**
	 * Temporary files to remove after the test.
	 *
	 * @var list<string>
	 */
	private array $tmp = [];

	/**
	 * Remove the temporary files.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		foreach ($this->tmp as $path) {
			if (is_file($path) === true) {
				unlink($path);
			}
		}
	}//end tearDown()

	/**
	 * Call a private method of the reader.
	 *
	 * @param RegisterConfigReader $reader The reader.
	 * @param string $method The method name.
	 * @param mixed ...$args The arguments.
	 *
	 * @return mixed
	 */
	private function call(RegisterConfigReader $reader, string $method, mixed ...$args): mixed {
		return (new ReflectionMethod($reader, $method))->invoke($reader, ...$args);
	}//end call()

	/**
	 * A temporary file with the given content.
	 *
	 * @param string $content The content.
	 *
	 * @return string
	 */
	private function file(string $content): string {
		$base = tempnam(sys_get_temp_dir(), 'hq-frag-');
		$path = $base . '.json';
		file_put_contents($path, $content);
		$this->tmp[] = $base;
		$this->tmp[] = $path;
		return $path;
	}//end file()

	/**
	 * A base config that is not JSON is a logged failure naming the parse error.
	 *
	 * @return void
	 */
	public function testUnparsableBaseIsALoggedFailure(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error')->with('Humaniq: failed to parse humaniq_register.json: Syntax error');
		$result = $this->call(new RegisterConfigReader($logger), 'decodeBase', '{not json');
		$this->assertSame(['success' => false, 'message' => 'Failed to parse configuration file: Syntax error'], $result);
	}//end testUnparsableBaseIsALoggedFailure()

	/**
	 * A parsable base config is wrapped under data and not logged.
	 *
	 * @return void
	 */
	public function testParsableBaseIsWrapped(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('error');
		$this->assertSame(['data' => ['a' => 1]], $this->call(new RegisterConfigReader($logger), 'decodeBase', '{"a":1}'));
	}//end testParsableBaseIsWrapped()

	/**
	 * A malformed fragment is skipped with a warning naming the file.
	 *
	 * @return void
	 */
	public function testMalformedFragmentIsSkippedWithAWarning(): void {
		$path = $this->file('{"components":');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with('Humaniq: skipping malformed register fragment ' . basename($path) . ': Syntax error');
		$this->assertNull($this->call(new RegisterConfigReader($logger), 'readFragment', $path));
	}//end testMalformedFragmentIsSkippedWithAWarning()

	/**
	 * A readable fragment carries its decoded data and raw content.
	 *
	 * @return void
	 */
	public function testReadableFragmentCarriesItsContent(): void {
		$path = $this->file('{"x":[1]}');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$this->assertSame(['data' => ['x' => [1]], 'content' => '{"x":[1]}'], $this->call(new RegisterConfigReader($logger), 'readFragment', $path));
	}//end testReadableFragmentCarriesItsContent()

	/**
	 * A fragment that cannot be read is skipped without a warning.
	 *
	 * @return void
	 */
	public function testUnreadableFragmentIsSkippedSilently(): void {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->never())->method('warning');
		$reader = new RegisterConfigReader($logger);
		set_error_handler(static fn (): bool => true);
		try {
			$result = $this->call($reader, 'readFragment', sys_get_temp_dir() . '/hq-no-such-fragment-' . bin2hex(random_bytes(4)) . '.json');
		} finally {
			restore_error_handler();
		}

		$this->assertNull($result);
	}//end testUnreadableFragmentIsSkippedSilently()
}//end class
