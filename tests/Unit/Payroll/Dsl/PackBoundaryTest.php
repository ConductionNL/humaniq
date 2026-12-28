<?php

/**
 * What the pack interpreter may not reach, and what may not reach the pack.
 *
 * Reads the PHP tokens of the interpreter (lib/Payroll/Dsl) and of the sick-pay
 * calculator. The interpreter calls no clock, file, stream, network or process
 * function and names no clock or HTTP class, so its only inputs are the
 * injected tables and the supplied inputs. The sick-pay calculator names no
 * pack, interpreter or step-op class, so no pack takes part in a sick-pay
 * calculation.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Payroll\Dsl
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
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-007
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-008
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Payroll\Dsl;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Tests for the pack interpreter's boundary.
 */
class PackBoundaryTest extends TestCase {

	/**
	 * Functions that read the clock, touch files, streams or the network, or start a process.
	 *
	 * @var array<int, string>
	 */
	private const FORBIDDEN_FUNCTIONS = [
		'time', 'microtime', 'hrtime', 'date', 'gmdate', 'mktime', 'strtotime', 'date_create', 'date_create_immutable',
		'file_get_contents', 'file_put_contents', 'fopen', 'fsockopen', 'stream_socket_client', 'readfile', 'file',
		'curl_init', 'curl_exec', 'exec', 'shell_exec', 'system', 'passthru', 'proc_open', 'popen', 'sleep', 'usleep',
		'getenv', 'gethostbyname', 'dns_get_record',
	];

	/**
	 * Class names that stand for a clock service or an HTTP client. DateTimeImmutable is not listed: the
	 * predicates parse the dates they are given with it, and only an empty or relative string would make
	 * that a clock read.
	 *
	 * @var array<int, string>
	 */
	private const FORBIDDEN_CLASSES = ['ITimeFactory', 'IClientService', 'IClient', 'ClockInterface'];

	/**
	 * Imports the interpreter may have: its own namespace, the injected pack data, core value types and the `Override` attribute.
	 *
	 * @var string[]
	 */
	private const ALLOWED_IMPORT_PREFIXES = [
		'OCA\\Humaniq\\Payroll\\Dsl\\',
		'OCA\\Humaniq\\Payroll\\TaxTables',
		'OCA\\Humaniq\\Payroll\\PayPeriod',
		'OCA\\Humaniq\\Payroll\\JurisdictionPack',
		'OCA\\Humaniq\\Payroll\\StepHandlerRegistry',
		'DateTimeImmutable',
		'InvalidArgumentException',
		'Override',
		'RuntimeException',
		'Throwable',
	];

	/**
	 * The PHP files under a directory of lib/, or matching a prefix there.
	 *
	 * @param string $relative Path under lib/.
	 * @param string $prefix   File-name prefix, empty for every file.
	 *
	 * @return array<int, string>
	 */
	private function phpFiles(string $relative, string $prefix=''): array {
		$root  = dirname(__DIR__, 4) . '/lib/' . $relative;
		$files = [];
		foreach (new RecursiveIteratorIterator(new RecursiveDirectoryIterator($root)) as $file) {
			if ($file->getExtension() === 'php' && str_starts_with($file->getFilename(), $prefix) === true) {
				$files[] = $file->getPathname();
			}
		}
		sort($files);
		return $files;
	}//end phpFiles()

	/**
	 * The plain function calls and the class-like names in a PHP file.
	 *
	 * @param string $path The file.
	 *
	 * @return array{calls: array<int, string>, names: array<int, string>}
	 */
	private function scan(string $path): array {
		$tokens = array_values(
			array_filter(
				token_get_all((string) file_get_contents($path)),
				static fn ($token): bool => (is_array($token) === false || in_array($token[0], [T_WHITESPACE, T_COMMENT, T_DOC_COMMENT], true) === false)
			)
		);
		$calls = [];
		$names = [];
		foreach ($tokens as $i => $token) {
			if (is_array($token) === false) {
				continue;
			}
			if (in_array($token[0], [T_STRING, T_NAME_QUALIFIED, T_NAME_FULLY_QUALIFIED], true) === true) {
				$names[] = ltrim(substr($token[1], (int) strrpos('\\' . $token[1], '\\')), '\\');
				$next = ($tokens[$i + 1] ?? null);
				$prev = ($tokens[$i - 1] ?? null);
				$prevKind = is_array($prev) ? $prev[0] : $prev;
				if ($next === '(' && in_array($prevKind, [T_OBJECT_OPERATOR, T_NULLSAFE_OBJECT_OPERATOR, T_DOUBLE_COLON, T_FUNCTION, T_NEW], true) === false) {
					$calls[] = strtolower(ltrim($token[1], '\\'));
				}
			}
		}
		return ['calls' => $calls, 'names' => $names];
	}//end scan()

	/**
	 * Jurisdiction-packs "Evaluation cannot reach the network or the clock", the call half: no interpreter
	 * file calls a clock, file, stream, network or process function, or names a clock service or HTTP class.
	 *
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-008
	 *
	 * @return void
	 */
	public function testTheInterpreterReadsNoClockNetworkOrFile(): void {
		$files = $this->phpFiles('Payroll/Dsl');
		self::assertContains(dirname(__DIR__, 4) . '/lib/Payroll/Dsl/PackInterpreter.php', $files);

		foreach ($files as $file) {
			$found = $this->scan($file);
			self::assertSame([], array_values(array_intersect($found['calls'], self::FORBIDDEN_FUNCTIONS)), basename($file) . ' calls the outside world');
			self::assertSame([], array_values(array_intersect($found['names'], self::FORBIDDEN_CLASSES)), basename($file) . ' names a clock or HTTP class');
		}
	}//end testTheInterpreterReadsNoClockNetworkOrFile()

	/**
	 * Jurisdiction-packs "Sick pay is out of scope and provably undisturbed", second half: no sick-pay class
	 * names a pack, the interpreter or a step op. The figures half is
	 * PayrollSickPayCalculatorTest::testAnchorFixtureReproducesExpectedFiguresExactly.
	 *
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-007
	 *
	 * @return void
	 */
	public function testNoPackTakesPartInASickPayCalculation(): void {
		$files = $this->phpFiles('Payroll', 'SickPay');
		self::assertContains(dirname(__DIR__, 4) . '/lib/Payroll/SickPayCalculator.php', $files);

		$dsl = array_map(static fn (string $path): string => basename($path, '.php'), $this->phpFiles('Payroll/Dsl'));
		$packClasses = array_merge($dsl, ['JurisdictionPack', 'PackRepository', 'StepHandlerRegistry', 'Dsl']);
		foreach ($files as $file) {
			$source = (string) file_get_contents($file);
			self::assertStringNotContainsString('Payroll\\Dsl', $source, basename($file));
			self::assertSame([], array_values(array_intersect($this->scan($file)['names'], $packClasses)), basename($file) . ' names a pack class');
		}
	}//end testNoPackTakesPartInASickPayCalculation()

	/**
	 * Jurisdiction-packs "Evaluation cannot reach the network or the clock", the clock half of the
	 * constructors: no interpreter file builds a DateTime without a date, which would read the clock.
	 *
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-008
	 *
	 * @return void
	 */
	public function testNoDateTimeIsBuiltFromTheClock(): void {
		$found = [];
		foreach ($this->phpFiles('Payroll/Dsl') as $file) {
			if (preg_match('/new\s+\\\\?DateTime(?:Immutable)?\s*\(\s*\)/', (string) file_get_contents($file)) === 1) {
				$found[] = basename($file);
			}
		}

		self::assertSame([], $found);
	}//end testNoDateTimeIsBuiltFromTheClock()

	/**
	 * Jurisdiction-packs "Evaluation cannot reach the network or the clock", the AND clause: the only
	 * external data are the injected tax tables and the supplied inputs, so the interpreter imports
	 * nothing beyond its own classes, the pack data types and core value types.
	 *
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-008
	 *
	 * @return void
	 */
	public function testTheOnlyExternalDataAreTheInjectedTablesAndInputs(): void {
		$outside = [];
		foreach ($this->phpFiles('Payroll/Dsl') as $file) {
			$source = (string) file_get_contents($file);
			preg_match_all('/^use\s+([A-Za-z0-9_\\\\]+)\s*;/m', $source, $matches);
			foreach ($matches[1] as $import) {
				$allowed = false;
				foreach (self::ALLOWED_IMPORT_PREFIXES as $prefix) {
					if (str_starts_with($import, $prefix) === true) {
						$allowed = true;
						break;
					}
				}

				if ($allowed === false) {
					$outside[] = basename($file) . ' uses ' . $import;
				}
			}

			self::assertDoesNotMatchRegularExpression('/\\\\OCP?\\\\/', $source, basename($file) . ' names a Nextcloud class');
		}

		self::assertSame([], $outside);
	}//end testTheOnlyExternalDataAreTheInjectedTablesAndInputs()
}//end class
