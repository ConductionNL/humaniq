<?php

/**
 * The HoursStatement schema declares the WBSO administration: its lifecycle
 * and the flow that sends the mededeling to RvO.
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
 * @spec openspec/changes/wbso-administration/specs/wbso-administration/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Settings;

use OCA\Humaniq\Tests\Unit\Support\RegisterSchemaValidator;
use PHPUnit\Framework\TestCase;

/**
 * Reads lib/Settings/register.d/hr-wbso.json.
 */
class HoursStatementDeclarationTest extends TestCase {

	/**
	 * The node types the send flow may use.
	 *
	 * @var string[]
	 */
	private const NODE_TYPES = [
		'openregister.trigger-object',
		'openregister.filter',
		'openregister.object-write',
		'openregister.route',
		'openregister.set-fields',
		'openregister.end',
		'openconnector.apply-mapping',
		'openconnector.source-call',
	];

	/**
	 * The HoursStatement schema.
	 *
	 * @return array<string, mixed>
	 */
	private function schema(): array {
		$path = dirname(__DIR__, 3) . '/lib/Settings/register.d/hr-wbso.json';
		$data = json_decode((string) file_get_contents($path), true, 512, JSON_THROW_ON_ERROR);

		return $data['components']['schemas']['HoursStatement'];
	}//end schema()

	/**
	 * The send flow.
	 *
	 * @return array<string, mixed>
	 */
	private function flow(): array {
		$flows = ($this->schema()['configuration']['x-openregister-flows'] ?? []);
		self::assertCount(1, $flows);

		return $flows[0];
	}//end flow()

	/**
	 * Find the from-states that reach a target state.
	 *
	 * @param string $target The target state.
	 *
	 * @return string[]
	 */
	private function fromStatesInto(string $target): array {
		$from = [];
		foreach ($this->schema()['configuration']['x-openregister-lifecycle']['transitions'] as $transition) {
			if ($transition['to'] === $target) {
				$from = array_merge($from, $transition['from']);
			}
		}

		return $from;
	}//end fromStatesInto()

	/**
	 * A draft statement cannot be closed before approval.
	 *
	 * @return void
	 */
	public function testADraftStatementCannotBeClosedBeforeApproval(): void {
		$lifecycle = $this->schema()['configuration']['x-openregister-lifecycle'];

		self::assertSame('status', $lifecycle['field']);
		self::assertSame('draft', $lifecycle['initial']);
		self::assertSame(['closed'], $lifecycle['terminal']);
		self::assertSame(['approved'], $this->fromStatesInto('closed'), 'only an approved statement closes');
		self::assertNotContains('draft', $this->fromStatesInto('closed'));
		self::assertSame(['draft'], $this->fromStatesInto('approved'));
		foreach ($lifecycle['transitions'] as $name => $transition) {
			self::assertNotContains('closed', $transition['from'], $name . ' leaves a closed statement');
		}
	}//end testADraftStatementCannotBeClosedBeforeApproval()

	/**
	 * The status list matches the lifecycle.
	 *
	 * @return void
	 */
	public function testTheStatusListMatchesTheLifecycle(): void {
		$schema = $this->schema();
		self::assertSame(['draft', 'approved', 'closed'], $schema['properties']['status']['enum']);
		self::assertSame('draft', $schema['properties']['status']['default']);

		$statement = ['projectId' => 'rd-project-001', 'quarter' => '2026-Q1', 'status' => 'draft'];
		self::assertSame([], RegisterSchemaValidator::errors('HoursStatement', $statement));

		$statement['status'] = 'goedgekeurd';
		self::assertNotSame([], RegisterSchemaValidator::errors('HoursStatement', $statement), 'state names are English');

		$statement['status'] = 'draft';
		$statement['quarter'] = '2026-5';
		self::assertNotSame([], RegisterSchemaValidator::errors('HoursStatement', $statement), 'a quarter is YYYY-Qn');
	}//end testTheStatusListMatchesTheLifecycle()

	/**
	 * Both amounts are kept side by side.
	 *
	 * @return void
	 */
	public function testBothAmountsAreKeptSideBySide(): void {
		$properties = $this->schema()['properties'];

		self::assertSame('number', $properties['projectedAmount']['type']);
		self::assertSame('number', $properties['rvoAmount']['type']);

		$register = json_decode((string) file_get_contents(dirname(__DIR__, 3) . '/lib/Settings/humaniq_register.json'), true);
		self::assertStringContainsString('"HoursStatement"', json_encode($register), 'the register lists HoursStatement');
	}//end testBothAmountsAreKeptSideBySide()

	/**
	 * The mededeling goes through an openconnector source.
	 *
	 * @return void
	 */
	public function testTheMededelingGoesThroughAnOpenconnectorSource(): void {
		$flow = $this->flow();
		self::assertSame('humaniq', $flow['app']);
		self::assertSame('object.updated', $flow['trigger']);
		self::assertArrayNotHasKey('enabled', $flow, 'a declared flow arrives disabled');

		$nodes = [];
		foreach ($flow['nodes'] as $node) {
			self::assertContains($node['type'], self::NODE_TYPES, $node['id']);
			$nodes[$node['id']] = $node;
		}

		self::assertSame(['event' => 'object.updated', 'register' => 'humaniq', 'schema' => 'HoursStatement'], $nodes['start']['config']);
		self::assertSame('rvo', $nodes['send-rvo']['config']['source']);
		self::assertSame('continue', $nodes['send-rvo']['config']['onError'], 'a failed send is recorded, not lost');

		// Only an approved statement that the operator asked to send goes out.
		$condition = json_encode($nodes['only-requested']['config']['condition']);
		self::assertStringContainsString('"approved"', $condition);
		self::assertStringContainsString('notificationRequested', $condition);

		// The RvO response is recorded on the statement, sent or failed.
		self::assertSame('sent', $nodes['write-sent']['config']['fields']['notificationStatus']);
		self::assertSame('{{ rvoResponse.amount }}', $nodes['write-sent']['config']['fields']['rvoAmount']);
		self::assertSame('{{ rvoResponse.reference }}', $nodes['write-sent']['config']['fields']['rvoReference']);
		self::assertSame('failed', $nodes['write-failed']['config']['fields']['notificationStatus']);
		foreach (['write-sent', 'write-failed'] as $id) {
			self::assertFalse($nodes[$id]['config']['fields']['notificationRequested'], $id . ' clears the request');
		}

		foreach ($flow['edges'] as $edge) {
			self::assertArrayHasKey($edge['from'], $nodes, $edge['id']);
			self::assertArrayHasKey($edge['to'], $nodes, $edge['id']);
		}

		$router = $nodes['outcome'];
		$outputs = array_column($router['config']['rules'], 'output');
		$outputs[] = $router['config']['default'];
		self::assertSame($outputs, array_column($router['exits'], 'id'));
		$wired = array_column(array_filter($flow['edges'], static fn (array $e): bool => $e['from'] === 'outcome'), 'fromExit');
		self::assertEqualsCanonicalizing($outputs, $wired, 'every outcome has an edge');
	}//end testTheMededelingGoesThroughAnOpenconnectorSource()
}//end class
