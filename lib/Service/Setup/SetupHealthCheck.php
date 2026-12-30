<?php

/**
 * The setup wizard's health check, shown on the Klaar step.
 *
 * Names the three things an administrator needs to know before they start:
 * how many schemas the register import left behind, whether Nextcloud's
 * background jobs run, and which year of payroll tables is loaded. Any one
 * that is missing makes the whole check read as failed, and the line says
 * which one, so a failed import is never reported as a passed check.
 *
 * @category Service
 * @package  OCA\Humaniq\Service\Setup
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/specs/first-time-setup/spec.md#requirement-the-klaar-step-shall-recap-every-answer-with-a-way-back-to-change-it-req-fts-011
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service\Setup;

use OCA\Humaniq\Payroll\TaxTables;
use OCA\Humaniq\Service\SettingsService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IL10N;
use Psr\Container\ContainerInterface;
use Throwable;

/**
 * Reports the register import, the background jobs and the payroll tables as one pass/fail line.
 *
 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/specs/first-time-setup/spec.md#scenario-a-failed-health-check-is-shown-as-failed
 */
class SetupHealthCheck {

	/**
	 * OpenRegister's register mapper, reached by name so an instance without OpenRegister still answers.
	 *
	 * @var string
	 */
	private const REGISTER_MAPPER = 'OCA\OpenRegister\Db\RegisterMapper';

	/**
	 * How long ago the last background job may have run for the jobs to count as running, in seconds.
	 *
	 * The same hour Nextcloud's own admin overview uses before it warns.
	 *
	 * @var integer
	 */
	public const CRON_MAX_AGE = 3600;

	/**
	 * Constructor.
	 *
	 * @param ContainerInterface $container Serves OpenRegister's register mapper.
	 * @param SettingsService    $settings  Names humaniq's register and says whether OpenRegister is on.
	 * @param IAppConfig         $appConfig Holds Nextcloud's last background job run.
	 * @param ITimeFactory       $time      The current time.
	 *
	 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/specs/first-time-setup/spec.md#scenario-a-failed-health-check-is-shown-as-failed
	 */
	public function __construct(
		private readonly ContainerInterface $container,
		private readonly SettingsService $settings,
		private readonly IAppConfig $appConfig,
		private readonly ITimeFactory $time,
	) {
	}//end __construct()

	/**
	 * Run the check.
	 *
	 * @param IL10N $l10n Translates the check labels the Klaar step shows.
	 *
	 * @return array{passed:bool,ok:bool,schemas:int,backgroundJobs:bool,payrollTablesYear:int|null,failures:array<int,string>,checks:array<int,array{id:string,ok:bool,label:string}>,message:string}
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) TaxTables::availableIds() reads the one process-wide tax table registry (TaxTables::useSource), which has no instance to inject; the other payroll services read it the same way.
	 *
	 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/specs/first-time-setup/spec.md#scenario-a-failed-health-check-is-shown-as-failed
	 */
	public function check(IL10N $l10n): array {
		$schemas = $this->schemaCount();
		$jobs    = $this->backgroundJobsRun();
		$year    = self::latestYear(ids: TaxTables::availableIds());

		return self::report(
			schemas: $schemas,
			backgroundJobs: $jobs,
			payrollTablesYear: $year,
			translate: static fn (string $text, array $params): string => $l10n->t($text, $params),
		);
	}//end check()

	/**
	 * Turn the three findings into the report the Klaar step shows.
	 *
	 * @param integer      $schemas           Schemas in humaniq's register; 0 when the import left none.
	 * @param boolean      $backgroundJobs    Whether the background jobs ran within the last hour.
	 * @param integer|null $payrollTablesYear The newest loaded payroll tables year, or null.
	 * @param callable|null $translate        Translates a label template with its parameters; English when null.
	 *
	 * @return array{passed:bool,ok:bool,schemas:int,backgroundJobs:bool,payrollTablesYear:int|null,failures:array<int,string>,checks:array<int,array{id:string,ok:bool,label:string}>,message:string}
	 *
	 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/specs/first-time-setup/spec.md#scenario-a-failed-health-check-is-shown-as-failed
	 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/tasks.md#task-5.2
	 */
	public static function report(int $schemas, bool $backgroundJobs, ?int $payrollTablesYear, ?callable $translate=null): array {
		$failures = self::failuresOf(schemas: $schemas, backgroundJobs: $backgroundJobs, payrollTablesYear: $payrollTablesYear);

		return [
			'passed'            => ($failures === []),
			// `ok` and `checks` are the shape nextcloud-vue's CnSetupWizard draws
			// as the Klaar step's health line (setup-summary-health-line).
			'ok'                => ($failures === []),
			'schemas'           => $schemas,
			'backgroundJobs'    => $backgroundJobs,
			'payrollTablesYear' => $payrollTablesYear,
			'failures'          => $failures,
			'checks'            => self::checks($schemas, $backgroundJobs, $payrollTablesYear, self::translatorOf(translate: $translate)),
			'message'           => self::messageOf(schemas: $schemas, payrollTablesYear: $payrollTablesYear, failures: $failures),
		];
	}//end report()

	/**
	 * The given translator, or one that only fills the parameters into the English template.
	 *
	 * @param callable|null $translate The translator, or null.
	 *
	 * @return callable
	 */
	private static function translatorOf(?callable $translate): callable {
		return ($translate ?? static fn (string $text, array $params): string => vsprintf($text, $params));
	}//end translatorOf()

	/**
	 * The failed findings, in the words of the summary message.
	 *
	 * @param integer      $schemas           Schemas in humaniq's register.
	 * @param boolean      $backgroundJobs    Whether background jobs run.
	 * @param integer|null $payrollTablesYear The loaded payroll tables year, or null.
	 *
	 * @return list<string>
	 */
	private static function failuresOf(int $schemas, bool $backgroundJobs, ?int $payrollTablesYear): array {
		return array_keys(
			array_filter(
				[
					'the register was not imported' => ($schemas === 0),
					'background jobs are not running' => ($backgroundJobs === false),
					'no payroll tables are loaded' => ($payrollTablesYear === null),
				]
			)
		);
	}//end failuresOf()

	/**
	 * The one-line summary: what passed, or which findings failed.
	 *
	 * @param integer      $schemas           Schemas in humaniq's register.
	 * @param integer|null $payrollTablesYear The loaded payroll tables year, or null.
	 * @param list<string> $failures          The failed findings.
	 *
	 * @return string
	 */
	private static function messageOf(int $schemas, ?int $payrollTablesYear, array $failures): string {
		if ($failures !== []) {
			return 'Check failed: ' . implode(', ', $failures) . '.';
		}

		return 'Check passed: register imported with ' . $schemas . ' schemas, background jobs running, payroll tables ' . $payrollTablesYear . ' loaded.';
	}//end messageOf()

	/**
	 * One row per finding, labelled for what it found: the passing wording when it holds,
	 * the failing wording when it does not. The wizard names all rows when every one
	 * passes, and only the failing rows otherwise.
	 *
	 * @param integer      $schemas           Schemas in humaniq's register.
	 * @param boolean      $backgroundJobs    Whether the background jobs ran within the last hour.
	 * @param integer|null $payrollTablesYear The newest loaded payroll tables year, or null.
	 * @param callable     $translate         Translates a label template with its parameters.
	 *
	 * @return array<int,array{id:string,ok:bool,label:string}>
	 *
	 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/tasks.md#task-5.2
	 */
	private static function checks(int $schemas, bool $backgroundJobs, ?int $payrollTablesYear, callable $translate): array {
		$register = ($schemas > 0) ? $translate('register imported with %1$s schemas', [$schemas]) : $translate('the register was not imported', []);
		$jobs     = ($backgroundJobs === true) ? $translate('background jobs running', []) : $translate('background jobs are not running', []);
		$tables   = ($payrollTablesYear !== null) ? $translate('payroll tables %1$s loaded', [$payrollTablesYear]) : $translate('no payroll tables are loaded', []);

		return [
			['id' => 'register', 'ok' => ($schemas > 0), 'label' => (string) $register],
			['id' => 'background-jobs', 'ok' => $backgroundJobs, 'label' => (string) $jobs],
			['id' => 'payroll-tables', 'ok' => ($payrollTablesYear !== null), 'label' => (string) $tables],
		];
	}//end checks()

	/**
	 * The newest year among payroll table ids such as `nl-2026`, or null when none names a year.
	 *
	 * @param array<int,string> $ids The table ids.
	 *
	 * @return integer|null
	 *
	 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/specs/first-time-setup/spec.md#scenario-a-failed-health-check-is-shown-as-failed
	 */
	public static function latestYear(array $ids): int|null {
		$years = [];
		foreach ($ids as $id) {
			if (preg_match('/(?:^|\D)((?:19|20)\d{2})(?:\D|$)/', (string)$id, $match) === 1) {
				$years[] = (int)$match[1];
			}
		}

		return ($years === [] ? null : max($years));
	}//end latestYear()

	/**
	 * Schemas in humaniq's register; 0 when OpenRegister is off, the register is missing or cannot be read.
	 *
	 * @return integer
	 *
	 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/specs/first-time-setup/spec.md#scenario-a-failed-health-check-is-shown-as-failed
	 */
	private function schemaCount(): int {
		if ($this->settings->isOpenRegisterAvailable() === false || class_exists(self::REGISTER_MAPPER) === false) {
			return 0;
		}

		try {
			$schemas = $this->container->get(self::REGISTER_MAPPER)->find($this->settings->getRegisterSlug(), _rbac: false, _multitenancy: false)->getSchemas();
		} catch (Throwable) {
			return 0;
		}

		return (is_array($schemas) === true ? count($schemas) : 0);
	}//end schemaCount()

	/**
	 * Whether Nextcloud's background jobs ran within the last hour.
	 *
	 * @return boolean
	 *
	 * @spec openspec/changes/archive/2026-11-28-setup-wizard-six-steps/specs/first-time-setup/spec.md#scenario-a-failed-health-check-is-shown-as-failed
	 */
	private function backgroundJobsRun(): bool {
		$last = $this->appConfig->getValueInt('core', 'lastcron', 0);
		if ($last <= 0) {
			return false;
		}

		return ($this->time->getTime() - $last) <= self::CRON_MAX_AGE;
	}//end backgroundJobsRun()
}//end class
