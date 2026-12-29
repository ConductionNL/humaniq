/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The "Timesheets to review" stat on My HR counts only the submitted
 * timesheets stamped with the signed-in manager: its source filters on
 * `managerUserId: @me` and `status: submitted`, so a manager never sees
 * another team's hours in the number.
 *
 * @spec openspec/specs/mss-team-scope/spec.md
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const FRAGMENT = fileURLToPath(new URL('../../src/manifest.d/personal-dashboard.json', import.meta.url))

/**
 * The stat widgets of the My HR page that count Timesheet records.
 *
 * @return {Array<object>} The widgets.
 */
function timesheetCountWidgets() {
	const manifest = JSON.parse(readFileSync(FRAGMENT, 'utf8'))
	const page = manifest.pages.find((candidate) => candidate.id === 'MijnHr')
	return page.config.widgets.filter(
		(widget) => widget.content?.source?.schema === 'Timesheet' && widget.content.source.metric === 'count',
	)
}

test('the My HR page has one timesheet count, and it is the manager\'s own queue', () => {
	const widgets = timesheetCountWidgets()

	assert.equal(widgets.length, 1)
	assert.equal(widgets[0].title, 'Timesheets to review')
	assert.equal(widgets[0].content.route.name, 'TeamUrengoedkeuring')
})

test('the team count filters on the signed-in manager and on submitted timesheets', () => {
	const { filter } = timesheetCountWidgets()[0].content.source

	assert.equal(filter.managerUserId, '@me')
	assert.equal(filter.status, 'submitted')
})

test('the team count is bounded to the active administration when there is one', () => {
	const { filter } = timesheetCountWidgets()[0].content.source

	assert.equal(filter.administrationId, '@workspace.activeAdministrationId?')
})
