<?php
/**
 * Tests for the `function` principal resolver.
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/functiehuis-hr21/spec.md#requirement-a-flow-step-can-name-a-job-function-req-jfm-003
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Flow;

use OCA\Humaniq\Flow\FunctionPrincipalResolver;
use OCA\Humaniq\Listener\RegisterPrincipalResolverListener;
use OCA\Humaniq\Service\RecordStoreInterface;
use OCA\OpenRegister\Service\Flow\Principal\IPrincipalResolver;
use OCA\OpenRegister\Service\Flow\Principal\RegisterPrincipalResolversEvent;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\EventDispatcher\Event;
use PHPUnit\Framework\TestCase;
use Psr\Log\LoggerInterface;

/**
 * A job function resolves to the people whose contract on it runs today.
 */
class FunctionPrincipalResolverTest extends TestCase {

	private const FN_POLICY = '11111111-0000-4000-8000-000000000001';

	private const FN_OTHER = '11111111-0000-4000-8000-000000000002';

	/**
	 * The fixture rows: two functions, contracts running, ended and future.
	 *
	 * @return array<string, array<int, array<string, mixed>>>
	 */
	private function rows(): array {
		return [
			'Normfunctie'        => [
				['id' => self::FN_POLICY, 'functiecode' => 'HR21-014', 'naam' => 'Senior Beleidsmedewerker'],
				['id' => self::FN_OTHER, 'functiecode' => 'HR21-020', 'naam' => 'Teamleider'],
			],
			'EmploymentContract' => [
				['normfunctieId' => self::FN_POLICY, 'userId' => 'sanne', 'startDate' => '2025-01-01'],
				['normfunctieId' => self::FN_POLICY, 'userId' => 'pieter', 'startDate' => '2024-01-01', 'endDate' => '2026-12-04'],
				['normfunctieId' => self::FN_POLICY, 'userId' => 'fatima', 'startDate' => '2027-01-01'],
				['normfunctieId' => self::FN_POLICY, 'employeeId' => 'emp-1', 'startDate' => '2026-06-01', 'endDate' => '2026-12-05'],
				['normfunctieId' => self::FN_POLICY, 'userId' => 'sanne', 'startDate' => '2026-01-01'],
				['normfunctieId' => self::FN_OTHER, 'userId' => 'lars', 'startDate' => '2020-01-01'],
			],
		];
	}//end rows()

	/**
	 * A resolver over the rows, with today fixed at 5 December 2026.
	 *
	 * @param array<string, array<int, array<string, mixed>>> $rows The rows.
	 *
	 * @return FunctionPrincipalResolver
	 */
	private function resolver(array $rows): FunctionPrincipalResolver {
		$store = $this->createMock(originalClassName: RecordStoreInterface::class);
		$store->method('loadAll')->willReturnCallback(
			static fn (string $schema): array => ($rows[$schema] ?? [])
		);
		$store->method('findFiltered')->willReturnCallback(
			static function (string $schema, array $filters) use ($rows): array {
				return array_values(
					array_filter(
						array: ($rows[$schema] ?? []),
						callback: static function (array $row) use ($filters): bool {
							foreach ($filters as $key => $value) {
								if (($row[$key] ?? null) !== $value) {
									return false;
								}
							}

							return true;
						}
					)
				);
			}
		);
		$store->method('findObjectData')->willReturnCallback(
			static fn (string $uuid, string $schema): ?array => ($uuid === 'emp-1' && $schema === 'Employee') ? ['nextcloudUserId' => 'noor'] : null
		);

		$clock = $this->createMock(originalClassName: ITimeFactory::class);
		$clock->method('getTime')->willReturn((new \DateTimeImmutable('2026-12-05 10:00:00'))->getTimestamp());

		return new FunctionPrincipalResolver(
			store: $store,
			timeFactory: $clock,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);
	}//end resolver()

	/**
	 * The type is `function`.
	 *
	 * @return void
	 */
	public function testTheTypeIsFunction(): void {
		$this->assertSame('function', $this->resolver(rows: [])->type());
	}//end testTheTypeIsFunction()

	/**
	 * Today's holders only: an ended and a future contract do not answer, a
	 * contract ending today does, and a holder with two contracts counts once.
	 *
	 * @return void
	 */
	public function testOnlyTodaysHoldersAnswer(): void {
		$this->assertSame(['noor', 'sanne'], $this->resolver(rows: $this->rows())->resolve(id: self::FN_POLICY));
	}//end testOnlyTodaysHoldersAnswer()

	/**
	 * The code and the name match without regard to case.
	 *
	 * @return void
	 */
	public function testCodeAndNameMatchWithoutCase(): void {
		$resolver = $this->resolver(rows: $this->rows());
		$this->assertSame(['noor', 'sanne'], $resolver->resolve(id: 'hr21-014'));
		$this->assertSame(['noor', 'sanne'], $resolver->resolve(id: 'senior beleidsmedewerker'));
		$this->assertSame(['lars'], $resolver->resolve(id: 'Teamleider'));
	}//end testCodeAndNameMatchWithoutCase()

	/**
	 * An unknown or empty function resolves to nobody.
	 *
	 * @return void
	 */
	public function testAnUnknownFunctionResolvesToNobody(): void {
		$resolver = $this->resolver(rows: $this->rows());
		$this->assertSame([], $resolver->resolve(id: 'Burgemeester'));
		$this->assertSame([], $resolver->resolve(id: '  '));
	}//end testAnUnknownFunctionResolvesToNobody()

	/**
	 * The listener registers the resolver, and a second claim on the type
	 * leaves the first in place without throwing.
	 *
	 * @return void
	 */
	public function testTheListenerRegistersTheTypeOnce(): void {
		$event    = new RegisterPrincipalResolversEvent();
		$resolver = $this->resolver(rows: []);
		$listener = new RegisterPrincipalResolverListener(
			resolver: $resolver,
			logger: $this->createMock(originalClassName: LoggerInterface::class)
		);

		$listener->handle(event: new Event());
		$this->assertArrayNotHasKey('function', $event->resolvers);

		$listener->handle(event: $event);
		$listener->handle(event: $event);
		$this->assertInstanceOf(IPrincipalResolver::class, $event->resolvers['function']);
		$this->assertSame($resolver, $event->resolvers['function']);
	}//end testTheListenerRegistersTheTypeOnce()

	/**
	 * A function row without an id is never matched, and a running contract
	 * whose holder has neither a user id nor an employee answers nobody.
	 *
	 * @return void
	 */
	public function testAnIdlessFunctionAndAnAccountlessHolderAnswerNobody(): void {
		$rows = [
			'Normfunctie'        => [
				['functiecode' => 'HR21-099', 'naam' => 'Zonder id'],
				['id' => self::FN_OTHER, 'functiecode' => 'HR21-020', 'naam' => 'Teamleider'],
			],
			'EmploymentContract' => [
				['normfunctieId' => self::FN_OTHER, 'startDate' => '2020-01-01'],
			],
		];
		$resolver = $this->resolver(rows: $rows);

		$this->assertSame([], $resolver->resolve(id: 'HR21-099'));
		$this->assertSame([], $resolver->resolve(id: 'Teamleider'));
	}//end testAnIdlessFunctionAndAnAccountlessHolderAnswerNobody()

	/**
	 * A failing store read resolves to nobody and is logged, never thrown.
	 *
	 * @return void
	 */
	public function testAFailingReadResolvesToNobodyAndIsLogged(): void {
		$store = $this->createMock(originalClassName: RecordStoreInterface::class);
		$store->method('loadAll')->willThrowException(new \RuntimeException('register down'));
		$clock = $this->createMock(originalClassName: ITimeFactory::class);
		$clock->method('getTime')->willReturn(0);
		$logger = $this->createMock(originalClassName: LoggerInterface::class);
		$logger->expects($this->once())->method('warning')
			->with('humaniq: function principal Teamleider not resolved: register down');

		$resolver = new FunctionPrincipalResolver(store: $store, timeFactory: $clock, logger: $logger);

		$this->assertSame([], $resolver->resolve(id: ' Teamleider '));
	}//end testAFailingReadResolvesToNobodyAndIsLogged()
}//end class
