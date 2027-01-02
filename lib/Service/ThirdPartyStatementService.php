<?php

/**
 * Third-Party Statement Service
 *
 * The yearly statement a third-party payee gets of what was paid to them
 * and reported (filings-ib47, document type `ubd-jaaropgaaf`): the variable
 * contract, and its generation through filinq's template store in the
 * `hrmq` namespace (the HR documents' discovery rule: exactly one template
 * whose category is the document type, fail closed on none or several),
 * stored as a file on the payee.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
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
 * @spec openspec/specs/third-party-payments/spec.md#REQ-UBD-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\OpenRegister\Service\File\FileTarget;
use OCA\OpenRegister\Service\File\FileUpload;
use OCA\Humaniq\Support\FleetAppId;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;

/**
 * The ubd-jaaropgaaf statement for a third-party payee.
 *
 * @spec openspec/specs/third-party-payments/spec.md#REQ-UBD-003
 */
class ThirdPartyStatementService {

	/**
	 * The document type, also the filinq template category.
	 *
	 * @var string
	 */
	public const DOCUMENT_TYPE = 'ubd-jaaropgaaf';

	/**
	 * Constructor.
	 *
	 * @param RecordStoreInterface $gateway   The register plumbing.
	 * @param ContainerInterface   $container Resolves filinq and OpenRegister's FileService.
	 * @param SettingsService      $settings  The register slug, and whether OpenRegister is available.
	 * @param LoggerInterface      $logger    The logger.
	 */
	public function __construct(
		private readonly RecordStoreInterface $gateway,
		private readonly ContainerInterface $container,
		private readonly SettingsService $settings,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The statement's variables, or null when the payee does not resolve.
	 *
	 * @param string $payeeId The ThirdPartyPayee id.
	 * @param int    $year    The year.
	 *
	 * @return array<string, mixed>|null
	 *
	 * @spec openspec/specs/third-party-payments/spec.md#REQ-UBD-003
	 */
	public function variables(string $payeeId, int $year): ?array {
		$payee = $this->gateway->findObjectData(uuid: $payeeId, schema: 'ThirdPartyPayee');
		if ($payee === null) {
			return null;
		}

		$administrationId = (string)($payee['administrationId'] ?? '');
		$administration = ($this->gateway->findFiltered('hrAdministration', ['administrationId' => $administrationId])[0] ?? []);
		$paid = $this->paymentsIn(payeeId: $payeeId, year: $year);

		return [
			'documentType' => self::DOCUMENT_TYPE,
			'year' => $year,
			'payee' => self::payeeBlock($payee),
			'administration' => ['administrationId' => $administrationId] + self::administrationBlock($administration),
			'payments' => $paid['payments'],
			'totalPaid' => round($paid['cents'] / 100, 2),
			'totalReported' => intdiv($paid['cents'], 100),
		];
	}//end variables()

	/**
	 * The payee's payments in the year, in date order, and their total in cents.
	 *
	 * @param string $payeeId The ThirdPartyPayee id.
	 * @param int    $year    The calendar year.
	 *
	 * @return array{payments: array<int, array<string, mixed>>, cents: int}
	 */
	private function paymentsIn(string $payeeId, int $year): array {
		$payments = [];
		$cents = 0;
		foreach ($this->gateway->findFiltered('ThirdPartyPayment', ['payeeId' => $payeeId]) as $payment) {
			$paidOn = (string)($payment['paidOn'] ?? '');
			if (str_starts_with($paidOn, $year . '-') === false) {
				continue;
			}

			$line = self::paymentLine($payment);
			$cents += $line['cents'];
			$payments[] = $line['line'];
		}

		usort($payments, static fn (array $a, array $b): int => $a['paidOn'] <=> $b['paidOn']);

		return ['payments' => $payments, 'cents' => $cents];

	}//end paymentsIn()

	/**
	 * One payment's statement line and its total in cents.
	 *
	 * @param array<string, mixed> $payment The ThirdPartyPayment.
	 *
	 * @return array{line: array<string, mixed>, cents: int}
	 */
	private static function paymentLine(array $payment): array {
		$amount = (int)round((float)($payment['amount'] ?? 0) * 100);
		$expense = (int)round((float)($payment['expenseAllowance'] ?? 0) * 100);

		return [
			'line' => ['paidOn' => (string)($payment['paidOn'] ?? ''), 'description' => (string)($payment['description'] ?? ''), 'amount' => round($amount / 100, 2), 'expenseAllowance' => round($expense / 100, 2), 'total' => round(($amount + $expense) / 100, 2)],
			'cents' => ($amount + $expense),
		];

	}//end paymentLine()

	/**
	 * The payee as the statement names and addresses them.
	 *
	 * @param array<string, mixed> $payee The ThirdPartyPayee.
	 *
	 * @return array<string, mixed>
	 */
	private static function payeeBlock(array $payee): array {
		$field = static fn (string $key): string => self::textOf(row: $payee, key: $key);

		return [
			'name' => self::joinedParts(parts: [$field('initials'), $field('prefix'), $field('lastName')]),
			'addressLines' => [
				trim($field('street') . ' ' . $field('houseNumber') . $field('houseNumberAddition')),
				trim($field('postcode') . ' ' . $field('city')),
			],
			'lastName' => $field('lastName'),
			'bsn' => $field('bsn'),
			'dateOfBirth' => $field('dateOfBirth'),
			'activity' => $field('activity'),
		];

	}//end payeeBlock()

	/**
	 * One field of a row as text, '' when it is missing.
	 *
	 * @param array<string, mixed> $row The row.
	 * @param string               $key The field.
	 *
	 * @return string
	 */
	private static function textOf(array $row, string $key): string {
		return (string)($row[$key] ?? '');

	}//end textOf()

	/**
	 * The non-blank parts joined by single spaces.
	 *
	 * @param array<int, string> $parts The parts.
	 *
	 * @return string
	 */
	private static function joinedParts(array $parts): string {
		return trim(implode(' ', array_filter($parts, static fn (string $part): bool => trim($part) !== '')));

	}//end joinedParts()

	/**
	 * The administration as the statement names it.
	 *
	 * @param array<string, mixed> $administration The hrAdministration row, or none.
	 *
	 * @return array<string, string>
	 */
	private static function administrationBlock(array $administration): array {
		return [
			'name' => (string)($administration['name'] ?? ''),
			'loonheffingennummer' => (string)($administration['loonheffingennummer'] ?? ''),
			'postalAddress' => (string)($administration['postalAddress'] ?? ''),
		];

	}//end administrationBlock()

	/**
	 * Generate the statement through filinq and store it on the payee.
	 *
	 * @param string $payeeId The ThirdPartyPayee id.
	 * @param int    $year    The year.
	 * @param string $userId  The account generating it.
	 *
	 * @return array{status: string, message: string, fileName?: string}
	 *
	 * @spec openspec/specs/third-party-payments/spec.md#REQ-UBD-003
	 */
	public function generate(string $payeeId, int $year, string $userId): array {
		$variables = $this->variables(payeeId: $payeeId, year: $year);
		if ($this->hasNothingToState($variables) === true) {
			return ['status' => 'nothing-to-state', 'message' => 'Aan deze ontvanger is in ' . $year . ' niets betaald.'];
		}

		$templates = FleetAppId::getService($this->container, 'filinq', 'Service\TemplateService');
		$documents = FleetAppId::getService($this->container, 'filinq', 'Service\DocumentService');
		if ($templates === null || $documents === null) {
			return ['status' => 'skipped-no-filinq', 'message' => 'filinq is niet geïnstalleerd; de jaaropgaaf kan later worden gemaakt.'];
		}

		try {
			$stored = $this->storeStatement(
				services: ['templates' => $templates, 'documents' => $documents],
				request: ['payeeId' => $payeeId, 'year' => $year, 'userId' => $userId, 'variables' => $variables]
			);
		} catch (\Throwable $e) {
			$this->logger->warning('ThirdPartyStatementService: statement for ' . $payeeId . ' failed: ' . $e->getMessage());
			return ['status' => 'failed', 'message' => 'De jaaropgaaf kon niet worden gemaakt: ' . $e->getMessage()];
		}

		if (isset($stored['fileName']) === false) {
			return $stored;
		}

		$fileName = $stored['fileName'];

		return ['status' => 'generated', 'message' => 'Jaaropgaaf gegenereerd en bij de ontvanger opgeslagen.', 'fileName' => $fileName];
	}//end generate()

	/**
	 * Render the statement and store it on the payee.
	 *
	 * @param array<string, object>                         $services The filinq `templates` and `documents` services.
	 * @param array{payeeId: string, year: int, userId: string, variables: array<string, mixed>} $request  What to render.
	 *
	 * @return array{status: string, message: string, fileName?: string} A failed outcome (also when OpenRegister is not available), or `['fileName' => ...]`.
	 *
	 * @throws \Throwable When filinq or the file service fails.
	 */
	private function storeStatement(array $services, array $request): array {
		if ($this->settings->isOpenRegisterAvailable() === false) {
			return ['status' => 'failed', 'message' => 'OpenRegister is niet beschikbaar; de jaaropgaaf kan niet bij de ontvanger worden opgeslagen.'];
		}

		$matches = $this->statementTemplates($services['templates']);
		if (count($matches) !== 1) {
			return ['status' => 'failed', 'message' => count($matches) . ' filinq-sjablonen voor "' . self::DOCUMENT_TYPE . '" in namespace "hrmq"; er moet er precies een zijn.'];
		}

		$content = $this->renderStatement($services['documents'], ['templateId' => (string)($matches[0]['id'] ?? ''), 'payeeId' => $request['payeeId'], 'userId' => $request['userId'], 'variables' => $request['variables']]);
		if ($content === '') {
			return ['status' => 'failed', 'message' => 'filinq leverde geen documentinhoud terug.'];
		}

		return $this->storeOnPayee(request: $request, content: $content);
	}//end storeStatement()

	/**
	 * Store the rendered statement as a file on the payee.
	 *
	 * @param array{payeeId: string, year: int, userId: string, variables: array<string, mixed>} $request What was rendered.
	 * @param string                                                                              $content The rendered PDF.
	 *
	 * @return array{status: string, message: string, fileName: string}
	 *
	 * @throws \Throwable When the file service fails.
	 */
	private function storeOnPayee(array $request, string $content): array {
		$fileName = sprintf('%s-%d-%s.pdf', self::DOCUMENT_TYPE, $request['year'], trim(strtolower((string)preg_replace('/[^A-Za-z0-9]+/', '-', $request['variables']['payee']['lastName'])), '-'));
		$this->container->get('OCA\OpenRegister\Service\FileService')->addFile(
			target: new FileTarget(object: (string)$request['payeeId']),
			upload: new FileUpload(fileName: $fileName, content: $content, share: false)
		);

		return ['status' => 'generated', 'message' => '', 'fileName' => $fileName];
	}//end storeOnPayee()

	/**
	 * Whether the statement variables are absent or list no payments.
	 *
	 * @param array<string, mixed>|null $variables The statement variables.
	 *
	 * @return bool
	 */
	private function hasNothingToState(?array $variables): bool {
		return ($variables === null || $variables['payments'] === []);
	}//end hasNothingToState()

	/**
	 * The filinq templates of the statement's document type.
	 *
	 * @param object $templates The filinq TemplateService.
	 *
	 * @return array<int, array<string, mixed>>
	 */
	private function statementTemplates(object $templates): array {
		$all = (array)$templates->getTemplatesByNamespace('hrmq');
		return array_values(array_filter($all, static fn (mixed $t): bool => is_array($t) === true && ($t['category'] ?? '') === self::DOCUMENT_TYPE));
	}//end statementTemplates()

	/**
	 * Render the statement through filinq and return its PDF content.
	 *
	 * @param object               $documents The filinq DocumentService.
	 * @param array<string, mixed> $request   The `templateId`, the payee object id `payeeId`, the generating account `userId` and the statement `variables`.
	 *
	 * @return string The rendered content, empty when filinq returned none.
	 */
	private function renderStatement(object $documents, array $request): string {
		$rendered = $documents->generateDocument(
			$request['templateId'],
			[['register' => $this->settings->getRegisterSlug(), 'schema' => 'ThirdPartyPayee', 'id' => $request['payeeId']]],
			['format' => 'pdf', 'userId' => $request['userId'], 'adHocData' => ['statement' => $request['variables']]]
		);
		return (string)($rendered['content'] ?? '');
	}//end renderStatement()

	/**
	 * Generate the statement of every payee with payments in a report's
	 * administration and year.
	 *
	 * @param array<string, mixed> $report The ThirdPartyReport.
	 * @param string               $userId The account generating them.
	 *
	 * @return array{generated: int, results: list<array{payeeId: string, status: string, message: string}>}
	 *
	 * @spec openspec/specs/third-party-payments/spec.md#REQ-UBD-003
	 */
	public function generateForReport(array $report, string $userId): array {
		$year = (int)($report['year'] ?? 0);
		$payeeIds = [];
		foreach ($this->gateway->findFiltered('ThirdPartyPayment', ['administrationId' => (string)($report['administrationId'] ?? '')]) as $payment) {
			if (str_starts_with((string)($payment['paidOn'] ?? ''), $year . '-') === true && (string)($payment['payeeId'] ?? '') !== '') {
				$payeeIds[(string)$payment['payeeId']] = true;
			}
		}

		$payeeIds = array_keys($payeeIds);
		sort($payeeIds);
		$results = [];
		foreach ($payeeIds as $payeeId) {
			$outcome = $this->generate(payeeId: (string)$payeeId, year: $year, userId: $userId);
			$results[] = ['payeeId' => (string)$payeeId, 'status' => $outcome['status'], 'message' => $outcome['message']];
		}

		return ['generated' => count(array_filter($results, static fn (array $result): bool => $result['status'] === 'generated')), 'results' => $results];
	}//end generateForReport()

}//end class
