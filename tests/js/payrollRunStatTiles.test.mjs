/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The totals tiles of a payroll run's page read the run's own stored totals.
 * An aggregation over the PayrollRun schema cannot be narrowed to one run by
 * `id` (OpenRegister's aggregation endpoint only filters on declared schema
 * properties), so each tile reads its field off the open record.
 *
 * @spec openspec/specs/payroll-core-engine/spec.md
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const fragment = JSON.parse(readFileSync(new URL('../../src/manifest.d/hr-objects.json', import.meta.url), 'utf8'))

/** Every widget of the PayrollRunDetail page. */
function runWidgets() {
	const page = fragment.pages.find((candidate) => candidate.id === 'PayrollRunDetail')
	assert.ok(page, 'PayrollRunDetail is declared')
	return page.config.widgets
}

for (const [id, field] of [['stat', 'totalGross'], ['stat-2', 'totalNet'], ['stat-3', 'withholdingLiabilityBalance']]) {
	test(`the ${field} tile shows the run's own stored value`, () => {
		const tile = runWidgets().find((widget) => widget.id === id)
		assert.ok(tile, `${id} is declared`)
		assert.equal(tile.content.objectField, field)
		assert.equal(tile.content.source, undefined, 'no aggregation over every run')
	})
}
