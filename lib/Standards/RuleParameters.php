<?php

/**
 * Rule Parameters
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Reads the `parameters` of one corpus rule from the rule catalogue, so a
 * check that needs a statutory figure takes it from the corpus through an
 * instance instead of reaching into the static catalogue.
 *
 * @category Standards
 * @package  OCA\Humaniq\Standards
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/time-attendance/spec.md#REQ-TA-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Standards;

/**
 * Looks up a corpus rule's parameters by rule id.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) RuleCatalogue is the corpus's static, read-only reader; this class is the one instance seam over it.
 *
 * @spec openspec/specs/time-attendance/spec.md#REQ-TA-004
 */
class RuleParameters {

	/**
	 * The `parameters` of the rule with this id.
	 *
	 * @param string $ruleId The corpus rule id, e.g. `nl-atw-pauze`.
	 *
	 * @return array<string, mixed>|null Null when the rule is unknown or carries no parameter map.
	 *
	 * @spec openspec/specs/time-attendance/spec.md#REQ-TA-004
	 */
	public function forRule(string $ruleId): array|null {
		foreach (RuleCatalogue::all() as $rule) {
			if ((string)($rule['id'] ?? '') !== $ruleId) {
				continue;
			}

			$parameters = ($rule['parameters'] ?? null);
			return is_array($parameters) === true ? $parameters : null;
		}

		return null;
	}//end forRule()

}//end class
