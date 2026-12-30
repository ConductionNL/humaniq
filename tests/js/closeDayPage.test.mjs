/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The close-day page is manifest config: a dashboard page under Mijn with one
 * decision-list widget that reads the caller's rows and posts book or discard
 * to the caller-scoped answer endpoint, with the row's day and object.
 *
 * @spec openspec/changes/close-day-page/specs/day-timeline/spec.md#requirement-the-close-day-page-shall-show-the-days-proposal-per-object-req-dtl-cd-001
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const ROOT = fileURLToPath(new URL('../../', import.meta.url))
const read = (path) => JSON.parse(readFileSync(ROOT + path, 'utf8'))
const page = read('src/manifest.d/close-day.json').pages.find((p) => p.id === 'MijnDagAfsluiten')
const widget = page.config.widgets[0]

test('the page is a dashboard page on /mijn/dag-afsluiten, not a custom page', () => {
	assert.equal(page.route, '/mijn/dag-afsluiten')
	assert.equal(page.type, 'dashboard')
	assert.equal(page.component, undefined)
	assert.deepEqual(page.config.layout.map((l) => l.widgetId), [widget.id])
})

test('the rows come from the caller-scoped close-day endpoint, one per object', () => {
	assert.equal(widget.type, 'decision-list')
	assert.equal(widget.content.source.url, '/apps/humaniq/api/my-day/close')
	assert.equal(widget.content.source.responsePath, 'rows')
	assert.equal(widget.content.idField, 'object')
	assert.equal(/user/i.test(JSON.stringify(widget.content.source)), false)
})

test('a row answers book or discard, and only book asks for minutes and an activity', () => {
	assert.deepEqual(widget.content.answers.map((a) => a.value), ['book', 'discard'])
	assert.deepEqual(widget.content.answers[0].fields.map((f) => f.field), ['minutes', 'activityCode'])
	assert.equal(widget.content.answers[1].fields, undefined)
	assert.equal(widget.content.reason, false)
})

test('the answer goes to the answer endpoint with the row day and object, never a user', () => {
	const { request } = widget.content.submit
	assert.equal(request.method, 'POST')
	assert.equal(request.url, '/apps/humaniq/api/my-day/close/answer')
	assert.deepEqual(request.body, { date: '{date}', object: '{object}' })
})

test('the page is in the Mijn menu, after My timesheets', () => {
	const group = read('src/manifest.d/05-menu.json').menu.find((m) => m.id === 'MijnHrGroup')
	const ids = group.children.map((c) => c.id)
	assert.equal(ids.indexOf('MijnDagAfsluiten'), ids.indexOf('MijnUrenstaten') + 1)
	assert.equal(group.children.find((c) => c.id === 'MijnDagAfsluiten').route, page.id)
})
