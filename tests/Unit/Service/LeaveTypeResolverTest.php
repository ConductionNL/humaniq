<?php

/**
 * Unit tests for the leave-type resolver.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
 * @author   Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license  EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 * @link     https://conduction.nl
 *
 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-T01
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\LeaveTypeResolver;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\TestCase;

/**
 * A request resolves to its administered type by uuid first, then by code.
 *
 * @spec openspec/specs/leave-management/spec.md#REQ-LVM-T01
 */
#[CoversClass(LeaveTypeResolver::class)]
class LeaveTypeResolverTest extends TestCase {

	private LeaveTypeResolver $resolver;

	/**
	 * @var array<array<string, mixed>>
	 */
	private array $types;

	protected function setUp(): void {
		$this->resolver = new LeaveTypeResolver();
		$this->types    = [
			['id' => 'uuid-1', 'code' => 'holiday', 'active' => true],
			['id' => 'uuid-2', 'code' => 'unpaid', 'active' => false, 'drawsFromBalance' => false],
		];
	}

	public function testResolvesByUuidBeforeCode(): void {
		$types   = [
			['id' => 'other', 'code' => 'uuid-9'],
			['id' => 'uuid-9', 'code' => 'x'],
		];
		$resolved = $this->resolver->resolve(['leaveType' => 'uuid-9'], $types);

		self::assertSame('uuid-9', $resolved['id']);
	}

	public function testResolvesByCodeWhenNoUuidMatches(): void {
		$resolved = $this->resolver->resolve(['leaveType' => ' holiday '], $this->types);

		self::assertSame('uuid-1', $resolved['id']);
	}

	public function testRetiredTypeStillResolves(): void {
		$resolved = $this->resolver->resolve(['leaveType' => 'unpaid'], $this->types);

		self::assertSame('uuid-2', $resolved['id']);
	}

	public function testBlankMissingOrUnknownValueResolvesToNull(): void {
		self::assertNull($this->resolver->resolve(['leaveType' => '  '], $this->types));
		self::assertNull($this->resolver->resolve([], $this->types));
		self::assertNull($this->resolver->resolve(['leaveType' => 'sabbatical'], $this->types));
	}

	public function testOfferableDropsOnlyInactiveTypes(): void {
		$types   = $this->types;
		$types[] = ['id' => 'uuid-3', 'code' => 'study'];

		$offerable = $this->resolver->offerable($types);

		self::assertSame(['uuid-1', 'uuid-3'], array_column($offerable, 'id'));
	}

	public function testApprovalDrawsFromBalanceUnlessTypeSaysOtherwise(): void {
		self::assertTrue($this->resolver->drawsFromBalance(null));
		self::assertTrue($this->resolver->drawsFromBalance(['id' => 'a']));
		self::assertTrue($this->resolver->drawsFromBalance(['drawsFromBalance' => true]));
		self::assertFalse($this->resolver->drawsFromBalance(['drawsFromBalance' => false]));
	}
}
