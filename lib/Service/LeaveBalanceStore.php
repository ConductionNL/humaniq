<?php

/**
 * Humaniq LeaveBalanceStore.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The reads and writes behind the leave balance projection: every row of one
 * schema out of OpenRegister, and the recomputed figures written back onto the
 * balances they changed.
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
 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

use OCA\Humaniq\Support\ConvertsRowsToArrays;
use OCA\Humaniq\Support\NormalisesRows;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectFindTarget;
use OCA\OpenRegister\Kernel\Contracts\Value\ObjectSaveOptions;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Reads rows and writes recomputed figures onto leave balances.
 *
 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-001
 */
final class LeaveBalanceStore {

	use ConvertsRowsToArrays;
	use NormalisesRows;

	/**
	 * Max objects loaded per type when scanning for the requests behind a balance.
	 *
	 * Mirrors LeaveBuySellSettlementService::LIMIT: the manifest filter grammar
	 * cannot express the employee/year/leaveType triple, so the match happens here.
	 *
	 * @var int
	 */
	private const LIMIT = 10000;

	/**
	 * @param SettingsService $settingsService Register slug source.
	 * @param ContainerInterface $container DI container for lazy ObjectService resolution.
	 * @param LoggerInterface $logger Logger.
	 */
	public function __construct(
		private readonly SettingsService $settingsService,
		private readonly ContainerInterface $container,
		private readonly LoggerInterface $logger,
	) {

	}//end __construct()

	/**
	 * Load every row of one schema.
	 *
	 * @param string $schema The schema slug.
	 *
	 * @return array<int, array<string, mixed>> The rows, empty when unreadable.
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-001
	 */
	public function loadAll(string $schema): array {
		$rows = [];
		try {
			$service = $this->objectService()->setRegister($this->register())->setSchema($schema);
			$rows = $service->findAll(['limit' => self::LIMIT]);
		} catch (\Throwable $e) {
			$this->logger->warning('humaniq: could not load ' . $schema . ': ' . $e->getMessage());
		}

		return $this->normaliseRows($rows);

	}//end loadAll()

	/**
	 * Write each balance's recomputed figures, and count the writes.
	 *
	 * @param array<int, array<string, mixed>> $balances The employee's balances of this type.
	 * @param array<string, array<string, mixed>> $allocation The figures per balance id.
	 *
	 * @return int The number of balances written.
	 *
	 * @spec openspec/specs/leave-management/spec.md#REQ-LEAVE-POST-001
	 */
	public function writeAllocations(array $balances, array $allocation): int {
		$written = 0;
		foreach ($balances as $balance) {
			$id = trim((string)($balance['id'] ?? ($balance['@self']['id'] ?? '')));
			if (isset($allocation[$id]) === true && $this->writeAllocation(balance: $balance, figures: $allocation[$id]) === true) {
				$written++;
			}
		}

		return $written;
	}//end writeAllocations()

	/**
	 * Write the recomputed allocation and lapse onto a balance, skipping an unchanged one.
	 *
	 * @param array<string, mixed> $balance The resolved LeaveBalance row.
	 * @param array<string, mixed> $figures usedStatutoryHours, usedBovenwettelijkHours, usedHours, expiredHours, bovenwettelijkExpiryDate.
	 *
	 * @return bool Whether a write was issued.
	 */
	private function writeAllocation(array $balance, array $figures): bool {
		if ($this->figuresChanged(balance: $balance, figures: $figures) === false) {
			// Idempotent: an unchanged projection issues no write, so a replayed
			// event cannot churn the object store or its audit trail.
			return false;
		}

		$payload = array_merge($balance, $figures);
		unset($payload['@self']);

		return $this->saveBalance(payload: $payload, uuid: trim((string)($balance['id'] ?? ($balance['@self']['id'] ?? ''))));
	}//end writeAllocation()

	/**
	 * Whether any recomputed figure differs from the stored one.
	 *
	 * @param array<string, mixed> $balance The resolved LeaveBalance row.
	 * @param array<string, mixed> $figures The recomputed figures.
	 *
	 * @return bool True when at least one figure changed.
	 */
	private function figuresChanged(array $balance, array $figures): bool {
		$changed = false;
		foreach ($figures as $field => $value) {
			$current = $balance[$field] ?? null;
			if (is_float($value) === true) {
				$current = round((float)($current ?? 0), 2);
			}

			if ($current !== $value) {
				$changed = true;
			}
		}

		return $changed;
	}//end figuresChanged()

	/**
	 * Save a LeaveBalance payload, logging and swallowing a failed write.
	 *
	 * @param array<string, mixed> $payload The balance with its new figures.
	 * @param string $uuid The balance id, empty for none.
	 *
	 * @return bool Whether the write succeeded.
	 */
	private function saveBalance(array $payload, string $uuid): bool {
		try {
			$this->objectService()->saveObject(
				object: $payload,
				options: new ObjectSaveOptions(
					target: new ObjectFindTarget(register: $this->register(), schema: 'LeaveBalance'),
					uuid: $uuid === '' ? null : $uuid
				),
				_rbac: false,
				_multitenancy: false
			);
		} catch (\Throwable $e) {
			$this->logger->warning(
				'humaniq: could not write the allocation onto LeaveBalance ' . $uuid . ': ' . $e->getMessage()
			);
			return false;
		}

		return true;
	}//end saveBalance()

	/**
	 * The configured register slug.
	 *
	 * @return string The register slug.
	 */
	private function register(): string {
		return $this->settingsService->getRegisterSlug();

	}//end register()

	/**
	 * Resolve OpenRegister's ObjectService, explaining itself when absent.
	 *
	 * @return mixed The ObjectService.
	 *
	 * @throws RuntimeException When OpenRegister is not installed.
	 */
	private function objectService(): mixed {
		// ADR-083: establish availability before reaching, so an instance
		// without OpenRegister is told which app to install rather than handed
		// a container exception naming a class the admin has never heard of.
		if ($this->settingsService->isOpenRegisterAvailable() === false) {
			throw new RuntimeException(
				'humaniq requires the OpenRegister app, which is not installed on this instance.'
			);
		}

		return $this->container->get('OCA\OpenRegister\Service\ObjectService');

	}//end objectService()
}//end class
