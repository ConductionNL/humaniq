<?php

/**
 * The Normfunctie reference schema.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Settings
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
 * @spec openspec/specs/functiehuis-hr21/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * A normfunctie with an unverified schaal mapping validates and keeps its
 * functiegroep, schaal and provenance.
 *
 * @spec openspec/specs/functiehuis-hr21/spec.md
 */
class NormfunctieDeclarationTest extends TestCase {

	/**
	 * HR21-001 on schaal 8, not yet verified, validates; the schaal and the
	 * functiegroep are required, and verified defaults to false.
	 *
	 * @spec openspec/specs/functiehuis-hr21/spec.md#REQ-HR21-001
	 *
	 * @return void
	 */
	public function testANormfunctieKeepsItsSchaalAndUnverifiedProvenance(): void {
		$schema = RegisterSchemaValidator::schema('Normfunctie');
		$row = ['functiecode' => 'HR21-001', 'naam' => 'Beleidsmedewerker', 'functiegroep' => 'Beleid', 'caoSchaal' => '8', 'caoSchaalVerified' => false];

		$this->assertSame([], RegisterSchemaValidator::errors('Normfunctie', $row));
		$this->assertFalse($schema['properties']['caoSchaalVerified']['default']);
		$this->assertSame('boolean', $schema['properties']['caoSchaalVerified']['type']);
		foreach (['functiegroep', 'caoSchaal'] as $name) {
			$this->assertContains($name, $schema['required']);
			$withoutIt = $row;
			unset($withoutIt[$name]);
			$this->assertNotSame([], RegisterSchemaValidator::errors('Normfunctie', $withoutIt), $name);
		}

	}//end testANormfunctieKeepsItsSchaalAndUnverifiedProvenance()
}//end class
