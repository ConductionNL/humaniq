<?php

/**
 * Flow Step Splicer
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Splices a pass-through step out of a flow graph, so a graph can be
 * compared with the form it had before that step was inserted.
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
 * @spec openspec/changes/archive/2026-11-27-payroll-run-pay-date-and-schedule/tasks.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Removes one pass-through step from a flow graph and rewires its edges.
 *
 * @spec openspec/changes/archive/2026-11-27-payroll-run-pay-date-and-schedule/tasks.md
 */
class FlowStepSplicer {

	/**
	 * A graph with one pass-through step spliced out: the node is dropped,
	 * the edge into it is pointed at where the node's own outgoing edge went,
	 * and that outgoing edge is dropped. Reconstructs a graph as it was
	 * before the step was inserted (the Loonrun's v1 had no pay-day wait
	 * between approve and glpost).
	 *
	 * A node with no single outgoing edge, or not in the graph, leaves the
	 * graph unchanged.
	 *
	 * @param array<int, mixed> $nodes  The graph's nodes.
	 * @param array<int, mixed> $edges  The graph's edges.
	 * @param string            $nodeId The step to splice out.
	 *
	 * @return array{nodes: array<int, mixed>, edges: array<int, mixed>} The graph without the step.
	 *
	 * @spec openspec/changes/archive/2026-11-27-payroll-run-pay-date-and-schedule/tasks.md
	 */
	public function withoutStep(array $nodes, array $edges, string $nodeId): array {
		$kept = array_values(
			array_filter($nodes, static fn ($node): bool => is_array($node) === false || ($node['id'] ?? null) !== $nodeId)
		);
		if (count(self::edgesFrom(edges: $edges, nodeId: $nodeId)) !== 1 || count($kept) === count($nodes)) {
			return ['nodes' => $nodes, 'edges' => $edges];
		}

		return ['nodes' => $kept, 'edges' => self::spliceEdges(edges: $edges, nodeId: $nodeId)];

	}//end withoutStep()

	/**
	 * The edges leaving a node.
	 *
	 * @param array<int, mixed> $edges  The flow's edges.
	 * @param string            $nodeId The node.
	 *
	 * @return list<array<string, mixed>>
	 */
	private static function edgesFrom(array $edges, string $nodeId): array {
		return array_values(array_filter($edges, static fn ($edge): bool => self::endpointIs(edge: $edge, end: ['from', $nodeId])));

	}//end edgesFrom()

	/**
	 * The edges with the node's one outgoing edge dropped and every incoming
	 * edge pointed at its successor.
	 *
	 * @param array<int, mixed> $edges  The flow's edges.
	 * @param string            $nodeId The node removed.
	 *
	 * @return array<int, mixed>
	 */
	private static function spliceEdges(array $edges, string $nodeId): array {
		$next = (self::edgesFrom(edges: $edges, nodeId: $nodeId)[0]['to'] ?? null);
		$spliced = [];
		foreach ($edges as $edge) {
			if (self::endpointIs(edge: $edge, end: ['from', $nodeId]) === true) {
				continue;
			}

			if (self::endpointIs(edge: $edge, end: ['to', $nodeId]) === true) {
				$edge['to'] = $next;
			}

			$spliced[] = $edge;
		}

		return $spliced;

	}//end spliceEdges()

	/**
	 * Whether an edge's `from` or `to` end is the node.
	 *
	 * @param mixed                     $edge The edge.
	 * @param array{0: string, 1: string} $end  The end (`from` or `to`) and the node id.
	 *
	 * @return bool
	 */
	private static function endpointIs(mixed $edge, array $end): bool {
		return is_array($edge) === true && ($edge[$end[0]] ?? null) === $end[1];

	}//end endpointIs()
}//end class
