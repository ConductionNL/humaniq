<?php
/**
 * Humaniq RuleAuditConfiguration.
 *
 * What the rule audit reads from this instance's configuration: the slug of
 * the humaniq register it audits, and the employer premium settings the
 * payroll checks compare against.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/time-attendance/spec.md#REQ-TA-004
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\AppInfo\Application;
use OCA\Humaniq\Support\RegisterSlugLookup;
use OCP\IAppConfig;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * The register slug and the premium settings the rule audit reads.
 *
 * @spec openspec/specs/time-attendance/spec.md#REQ-TA-004
 */
final class RuleAuditConfiguration {

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Resolves OpenRegister's register lookup.
	 * @param IAppConfig         $appConfig The app configuration.
	 * @param LoggerInterface    $logger    Logs a missing register.
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly IAppConfig $appConfig,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * The register slug, or a refusal that stops the whole audit.
	 *
	 * On an instance without the humaniq register OpenRegister returns zero
	 * rows rather than an error, and zeros in a compliance report would read
	 * as an audit that found nothing. So the audit refuses instead
	 * (ConductionNL/openregister#3579).
	 *
	 * @return string
	 *
	 * @throws RuntimeException When this instance has no humaniq register.
	 *
	 * @spec openspec/specs/time-attendance/spec.md#REQ-TA-004
	 */
	public function requiredRegister(): string {
		$register = (new RegisterSlugLookup($this->container, $this->appConfig))->slugOrNull();
		if ($register === null) {
			$message = 'Het humaniq-register is niet gevonden op deze instance, dus er kan niets worden '
				. 'geauditeerd. Voer de humaniq-reparatiestap uit of stel het register in bij de '
				. 'humaniq-instellingen.';
			$this->logger->error('RuleAuditService: ' . $message);
			throw new RuntimeException($message);
		}

		return $register;
	}//end requiredRegister()

	/**
	 * The configured Aof tariff: `hoog` when set so, else `laag`.
	 *
	 * @return string
	 *
	 * @spec openspec/specs/time-attendance/spec.md#REQ-TA-004
	 */
	public function aofTariff(): string {
		$aofValue = strtolower(trim($this->appConfig->getValueString(Application::APP_ID, 'payroll_aof_tariff', 'laag')));
		return ($aofValue === 'hoog' ? 'hoog' : 'laag');
	}//end aofTariff()

	/**
	 * The configured whk percentage override, or null when it is unset, not a number or negative.
	 *
	 * @return float|null
	 *
	 * @spec openspec/specs/time-attendance/spec.md#REQ-TA-004
	 */
	public function whkPercentage(): ?float {
		$whkRaw = trim($this->appConfig->getValueString(Application::APP_ID, 'payroll_whk_percentage', ''));
		return ($whkRaw !== '' && is_numeric($whkRaw) === true && ((float)$whkRaw) >= 0.0) ? (float)$whkRaw : null;
	}//end whkPercentage()
}//end class
