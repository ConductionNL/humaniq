/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A list's server-side header actions (type 'api-call') sit in
 * config.headerActions, where CnIndexPage draws them in the Actions menu.
 * Page-level `actions` take only handler, open-modal, open-page and navigate,
 * so an api-call there was never drawn: Clock in / Clock out on Attendance and
 * "Generate last year's statements" on Annual statements were unreachable.
 *
 * @spec openspec/specs/time-attendance/spec.md#requirement-an-employee-shall-clock-in-and-clock-out-from-my-attendance-req-ta-008
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const read = (path) => JSON.parse(readFileSync(new URL(path, import.meta.url), 'utf8'))
const { pages } = read('../../src/manifest.effective.json')
const headerIds = (id) => (pages.find((page) => page.id === id)?.config.headerActions ?? []).map((action) => action.id)

test('the index template passes headerActions into the page config', () => {
	const { pageTemplates } = read('../../src/manifest.d/00-templates.json')
	const scaffold = pageTemplates.find((template) => template.id === 'indexScaffold')
	assert.ok(scaffold.params.some((param) => param.name === 'headerActions'))
	assert.equal(scaffold.page.config.headerActions, '{{headerActions}}')
})

test('Attendance offers Clock in and Clock out as header actions', () => {
	assert.deepEqual(headerIds('AttendanceRecords'), ['clock-in', 'clock-out'])
})

test('Annual statements offers the generate action as a header action', () => {
	assert.deepEqual(headerIds('Jaaropgaven'), ['generate-last-year-statements'])
})

test('no page carries an api-call among its page-level actions', () => {
	const misplaced = pages.flatMap((page) => (page.actions ?? [])
		.filter((action) => action && action.type === 'api-call')
		.map((action) => `${page.id}:${action.id}`))
	assert.deepEqual(misplaced, [])
})
