<?php

/**
 * FlowStepSplicer unit tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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
 * @spec openspec/changes/archive/2026-11-27-payroll-run-pay-date-and-schedule/tasks.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\FlowStepSplicer;
use PHPUnit\Framework\TestCase;

/**
 * A pass-through step is spliced out of a flow graph and its edges rewired.
 */
class FlowStepSplicerTest extends TestCase {

	/**
	 * The subject.
	 *
	 * @var FlowStepSplicer
	 */
	private FlowStepSplicer $splicer;

	/**
	 * Build the subject.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->splicer = new FlowStepSplicer();

	}//end setUp()

	/**
	 * The Loonrun graph with a pay-day wait between approve and glpost.
	 *
	 * @return array{nodes: list<array<string, string>>, edges: list<array<string, string>>}
	 */
	private static function payrollGraph(): array {
		return [
			'nodes' => [
				['id' => 'approve'],
				['id' => 'wait'],
				['id' => 'glpost'],
			],
			'edges' => [
				['from' => 'approve', 'to' => 'wait', 'label' => 'approved'],
				['from' => 'wait', 'to' => 'glpost'],
			],
		];

	}//end payrollGraph()

	/**
	 * The step is dropped, the edge into it points at its successor and its own edge goes.
	 *
	 * @return void
	 */
	public function testSplicesAPassThroughStep(): void {
		$graph  = self::payrollGraph();
		$result = $this->splicer->withoutStep($graph['nodes'], $graph['edges'], 'wait');

		self::assertSame([['id' => 'approve'], ['id' => 'glpost']], $result['nodes']);
		self::assertSame([['from' => 'approve', 'to' => 'glpost', 'label' => 'approved']], $result['edges']);

	}//end testSplicesAPassThroughStep()

	/**
	 * Every edge into the step is rewired, and unrelated edges stay as they were.
	 *
	 * @return void
	 */
	public function testRewiresEveryIncomingEdgeAndKeepsOthers(): void {
		$nodes = [['id' => 'a'], ['id' => 'b'], ['id' => 'mid'], ['id' => 'end'], ['id' => 'side']];
		$edges = [
			['from' => 'a', 'to' => 'mid'],
			['from' => 'b', 'to' => 'mid'],
			['from' => 'mid', 'to' => 'end'],
			['from' => 'end', 'to' => 'side'],
		];

		$result = $this->splicer->withoutStep($nodes, $edges, 'mid');

		self::assertSame(
			[
				['from' => 'a', 'to' => 'end'],
				['from' => 'b', 'to' => 'end'],
				['from' => 'end', 'to' => 'side'],
			],
			$result['edges']
		);
		self::assertSame([['id' => 'a'], ['id' => 'b'], ['id' => 'end'], ['id' => 'side']], $result['nodes']);

	}//end testRewiresEveryIncomingEdgeAndKeepsOthers()

	/**
	 * A node that is not in the graph leaves the graph unchanged.
	 *
	 * @return void
	 */
	public function testUnknownNodeLeavesGraphUnchanged(): void {
		$graph  = self::payrollGraph();
		$result = $this->splicer->withoutStep($graph['nodes'], $graph['edges'], 'missing');

		self::assertSame($graph, $result);

	}//end testUnknownNodeLeavesGraphUnchanged()

	/**
	 * An edge leaving a node absent from the node list does not make it spliceable.
	 *
	 * @return void
	 */
	public function testEdgeWithoutNodeLeavesGraphUnchanged(): void {
		$nodes  = [['id' => 'approve'], ['id' => 'glpost']];
		$edges  = [['from' => 'approve', 'to' => 'ghost'], ['from' => 'ghost', 'to' => 'glpost']];
		$result = $this->splicer->withoutStep($nodes, $edges, 'ghost');

		self::assertSame(['nodes' => $nodes, 'edges' => $edges], $result);

	}//end testEdgeWithoutNodeLeavesGraphUnchanged()

	/**
	 * A node with two outgoing edges is a branch, not a pass-through, and stays.
	 *
	 * @return void
	 */
	public function testBranchingNodeLeavesGraphUnchanged(): void {
		$nodes  = [['id' => 'start'], ['id' => 'fork'], ['id' => 'yes'], ['id' => 'no']];
		$edges  = [
			['from' => 'start', 'to' => 'fork'],
			['from' => 'fork', 'to' => 'yes'],
			['from' => 'fork', 'to' => 'no'],
		];
		$result = $this->splicer->withoutStep($nodes, $edges, 'fork');

		self::assertSame(['nodes' => $nodes, 'edges' => $edges], $result);

	}//end testBranchingNodeLeavesGraphUnchanged()

	/**
	 * A terminal node with no outgoing edge stays.
	 *
	 * @return void
	 */
	public function testTerminalNodeLeavesGraphUnchanged(): void {
		$graph  = self::payrollGraph();
		$result = $this->splicer->withoutStep($graph['nodes'], $graph['edges'], 'glpost');

		self::assertSame($graph, $result);

	}//end testTerminalNodeLeavesGraphUnchanged()

	/**
	 * Entries that are not arrays are kept in the nodes and ignored as edges.
	 *
	 * @return void
	 */
	public function testNonArrayEntriesAreTolerated(): void {
		$nodes  = ['note', ['id' => 'approve'], ['id' => 'wait'], ['id' => 'glpost']];
		$edges  = ['junk', ['from' => 'approve', 'to' => 'wait'], ['from' => 'wait', 'to' => 'glpost']];
		$result = $this->splicer->withoutStep($nodes, $edges, 'wait');

		self::assertSame(['note', ['id' => 'approve'], ['id' => 'glpost']], $result['nodes']);
		self::assertSame(['junk', ['from' => 'approve', 'to' => 'glpost']], $result['edges']);

	}//end testNonArrayEntriesAreTolerated()
}//end class
