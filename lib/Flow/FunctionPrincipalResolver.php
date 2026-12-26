<?php
/**
 * Humaniq Function Principal Resolver
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The `function` principal type of OpenRegister's flow engine
 * (openregister flow-typed-principals 8.1): a flow step that names
 * `{type: 'function', id: 'Senior Beleidsmedewerker'}` is answerable by
 * whoever holds that job function today. Job functions are humaniq's
 * `Normfunctie` catalogue; a person holds one through an employment contract
 * that points at it and runs today.
 *
 * The id is the function's object id, its `functiecode` or its `naam`; code
 * and name match without regard to case. Nothing is cached: a contract that
 * starts or ends moves its holder in or out at the next question.
 *
 * This class implements an OpenRegister interface, so it is only loaded when
 * OpenRegister dispatches its registration event.
 *
 * @category Flow
 * @package  OCA\Humaniq\Flow
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @version GIT: <git-id>
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/functiehuis-hr21/spec.md#requirement-a-flow-step-can-name-a-job-function-req-jfm-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Flow;

use DateTimeImmutable;
use OCA\Humaniq\Service\RecordStoreInterface;
use OCA\OpenRegister\Service\Flow\Principal\IPrincipalResolver;
use OCP\AppFramework\Utility\ITimeFactory;
use Override;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Resolves a job function to the user ids of the people holding it today.
 *
 * @spec openspec/specs/functiehuis-hr21/spec.md#requirement-a-flow-step-can-name-a-job-function-req-jfm-003
 */
class FunctionPrincipalResolver implements IPrincipalResolver {

	/**
	 * The principal type this resolver answers for.
	 */
	public const TYPE = 'function';

	/**
	 * Constructor.
	 *
	 * @param RecordStoreInterface $store       Reads functions, contracts and employees.
	 * @param ITimeFactory         $timeFactory The clock that decides "today".
	 * @param LoggerInterface      $logger      Says why a question got no answer.
	 *
	 * @spec openspec/specs/functiehuis-hr21/spec.md#requirement-a-flow-step-can-name-a-job-function-req-jfm-003
	 */
	public function __construct(
		private readonly RecordStoreInterface $store,
		private readonly ITimeFactory $timeFactory,
		private readonly LoggerInterface $logger,
	) {
	}//end __construct()

	/**
	 * The type this resolver answers for.
	 *
	 * @return string Always `function`.
	 *
	 * @spec openspec/specs/functiehuis-hr21/spec.md#requirement-a-flow-step-can-name-a-job-function-req-jfm-003
	 */
	#[Override]
	public function type(): string {
		return self::TYPE;
	}//end type()

	/**
	 * The users holding the named function today.
	 *
	 * Read without the caller's scope: a task is also created from a
	 * background job, which has no session. Only user ids leave this method.
	 *
	 * @param string $id The function's object id, code or name.
	 *
	 * @return array<int, string> The user ids, sorted, without repeats.
	 *
	 * @spec openspec/specs/functiehuis-hr21/spec.md#requirement-a-flow-step-can-name-a-job-function-req-jfm-003
	 */
	#[Override]
	public function resolve(string $id): array {
		$name = trim($id);
		if ($name === '') {
			return [];
		}

		$uids = array_map('strval', array_keys($this->holdersOrNone(name: $name)));
		sort($uids);

		return $uids;
	}//end resolve()

	/**
	 * The holders of a function as user-id keys, or none (logged) when they cannot be read.
	 *
	 * @param string $name The function's object id, code or name.
	 *
	 * @return array<int|string, bool> The user ids as keys.
	 *
	 * @spec openspec/specs/functiehuis-hr21/spec.md#requirement-a-flow-step-can-name-a-job-function-req-jfm-003
	 */
	private function holdersOrNone(string $name): array {
		try {
			return $this->holdersOf(name: $name);
		} catch (Throwable $e) {
			$this->logger->warning('humaniq: function principal ' . $name . ' not resolved: ' . $e->getMessage());
			return [];
		}
	}//end holdersOrNone()

	/**
	 * The user ids holding a running contract on a function, as keys.
	 *
	 * @param string $name The function's object id, code or name.
	 *
	 * @return array<int|string, bool> The user ids as keys.
	 */
	private function holdersOf(string $name): array {
		$today = (new DateTimeImmutable())->setTimestamp($this->timeFactory->getTime())->format('Y-m-d');
		$uids  = [];
		foreach ($this->functionIds(name: $name) as $functionId) {
			$contracts = $this->store->findFiltered(schema: 'EmploymentContract', filters: ['normfunctieId' => $functionId]);
			foreach ($this->runningHolders(contracts: $contracts, today: $today) as $uid) {
				$uids[$uid] = true;
			}
		}

		return $uids;
	}//end holdersOf()

	/**
	 * The holders of the contracts that run on a day.
	 *
	 * @param iterable<array<string, mixed>> $contracts The contracts.
	 * @param string                         $today     The day, `Y-m-d`.
	 *
	 * @return array<int, string> The non-empty holder user ids.
	 */
	private function runningHolders(iterable $contracts, string $today): array {
		$holders = [];
		foreach ($contracts as $contract) {
			if ($this->runsOn(contract: $contract, today: $today) === false) {
				continue;
			}

			$uid = $this->holderOf(contract: $contract);
			if ($uid !== '') {
				$holders[] = $uid;
			}
		}

		return $holders;
	}//end runningHolders()

	/**
	 * The ids of the functions a name, code or id points at.
	 *
	 * @param string $name The function's object id, code or name.
	 *
	 * @return array<int, string> The Normfunctie object ids.
	 */
	private function functionIds(string $name): array {
		$ids = [];
		foreach ($this->store->loadAll(schema: 'Normfunctie') as $function) {
			$functionId = trim((string) ($function['id'] ?? ''));
			if ($functionId !== '' && ($functionId === $name || $this->codeOrLabelIs(function: $function, name: $name) === true)) {
				$ids[$functionId] = true;
			}
		}

		return array_map('strval', array_keys($ids));
	}//end functionIds()

	/**
	 * Whether the function code or label equals the name, ignoring case.
	 *
	 * @param array<string, mixed> $function The Normfunctie row.
	 * @param string               $name     The name to match.
	 *
	 * @return bool
	 */
	private function codeOrLabelIs(array $function, string $name): bool {
		foreach (['functiecode', 'naam'] as $field) {
			$value = trim((string) ($function[$field] ?? ''));
			if ($value !== '' && strcasecmp($value, $name) === 0) {
				return true;
			}
		}

		return false;
	}//end codeOrLabelIs()

	/**
	 * Whether a contract runs on the given day: started, and not yet ended.
	 *
	 * @param array<string, mixed> $contract The EmploymentContract row.
	 * @param string               $today    The day as Y-m-d.
	 *
	 * @return bool
	 */
	private function runsOn(array $contract, string $today): bool {
		$start = substr(trim((string) ($contract['startDate'] ?? '')), 0, 10);
		$end   = substr(trim((string) ($contract['endDate'] ?? '')), 0, 10);
		if ($start !== '' && $start > $today) {
			return false;
		}

		return $end === '' || $end >= $today;
	}//end runsOn()

	/**
	 * The Nextcloud account holding a contract: its own `userId`, else its employee's.
	 *
	 * @param array<string, mixed> $contract The EmploymentContract row.
	 *
	 * @return string The user id, or '' when the holder has no account.
	 */
	private function holderOf(array $contract): string {
		$uid = trim((string) ($contract['userId'] ?? ''));
		if ($uid !== '') {
			return $uid;
		}

		$employeeId = trim((string) ($contract['employeeId'] ?? ''));
		if ($employeeId === '') {
			return '';
		}

		$employee = $this->store->findObjectData(uuid: $employeeId, schema: 'Employee');

		return trim((string) ($employee['nextcloudUserId'] ?? ''));
	}//end holderOf()
}//end class
