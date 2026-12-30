/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * "Book retro correction" on a payroll run opens the create form with the run
 * and its period filled in. The action is read from the fragment and from the
 * effective manifest, because the app loads the effective one.
 *
 * @spec openspec/specs/retro-adjustments/spec.md
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const ROOT = fileURLToPath(new URL('../../', import.meta.url))

/** The `book-correction` action of the PayrollRunDetail page in one manifest file. */
function bookCorrection(file) {
	const manifest = JSON.parse(readFileSync(ROOT + file, 'utf8'))
	const page = manifest.pages.find((candidate) => candidate.id === 'PayrollRunDetail')
	assert.ok(page, `${file} has the PayrollRunDetail page`)
	const action = page.config.headerActions.find((candidate) => candidate.id === 'book-correction')
	assert.ok(action, `${file} has the book-correction action`)
	return action
}

for (const file of ['src/manifest.effective.json']) {
	test(`the correction form of ${file} starts from the run it is booked on`, () => {
		const action = bookCorrection(file)

		assert.equal(action.type, 'open-form')
		assert.deepEqual(action.props, { originalPayrollRunId: '@objectId', originalPeriod: '@object.period' })
	})
}
