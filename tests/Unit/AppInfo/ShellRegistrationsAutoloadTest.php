<?php

/**
 * ShellRegistrationsAutoloadTest
 *
 * The shell registers an autoloader for OpenRegister's classes from the path
 * the app manager reports, so humaniq can reach the store controller without
 * a composer dependency. The loader maps only OpenRegister names onto lib/.
 *
 * @category Tests
 * @package  OCA\Humaniq\Tests\Unit\AppInfo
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
 * @spec exclude composition root; the test pins how the OpenRegister class loader maps names to files
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\AppInfo;

use OCA\Humaniq\AppInfo\ShellRegistrations;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * The OpenRegister class loader resolves OpenRegister names from the reported path and nothing else.
 */
#[CoversClass(ShellRegistrations::class)]
class ShellRegistrationsAutoloadTest extends TestCase {

	/**
	 * The fake OpenRegister checkout the loader is pointed at.
	 *
	 * @var string
	 */
	private string $root = '';

	/**
	 * Build a fake OpenRegister checkout holding one class.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->root = sys_get_temp_dir().'/humaniq-or-'.bin2hex(random_bytes(6));
		mkdir($this->root.'/lib/Probe', 0777, true);
		file_put_contents(
			$this->root.'/lib/Probe/ShellAutoloadProbe.php',
			"<?php\nnamespace OCA\\OpenRegister\\Probe;\nfinal class ShellAutoloadProbe {\n\tpublic const ANSWER = 42;\n}\n"
		);
	}//end setUp()

	/**
	 * Remove the fake checkout.
	 *
	 * @return void
	 */
	protected function tearDown(): void {
		unlink($this->root.'/lib/Probe/ShellAutoloadProbe.php');
		rmdir($this->root.'/lib/Probe');
		rmdir($this->root.'/lib');
		rmdir($this->root);
	}//end tearDown()

	/**
	 * An OpenRegister class is loaded from lib/ under the reported path.
	 *
	 * @return void
	 */
	public function testAnOpenRegisterClassIsLoadedFromTheReportedPath(): void {
		$load = new \ReflectionMethod(ShellRegistrations::class, 'autoloadOpenRegister');
		$load->invoke(null, $this->root);

		self::assertTrue(class_exists('OCA\\OpenRegister\\Probe\\ShellAutoloadProbe'));
		self::assertSame(42, \OCA\OpenRegister\Probe\ShellAutoloadProbe::ANSWER);
	}//end testAnOpenRegisterClassIsLoadedFromTheReportedPath()

	/**
	 * A class outside OpenRegister's namespace, and an OpenRegister class with no file, stay unresolved.
	 *
	 * @return void
	 */
	public function testNamesOutsideTheCheckoutStayUnresolved(): void {
		$load = new \ReflectionMethod(ShellRegistrations::class, 'autoloadOpenRegister');
		$load->invoke(null, $this->root);

		self::assertFalse(class_exists('OCA\\Other\\Probe\\ShellAutoloadProbe'));
		self::assertFalse(class_exists('OCA\\OpenRegister\\Probe\\NoSuchProbe'));
	}//end testNamesOutsideTheCheckoutStayUnresolved()

}//end class
