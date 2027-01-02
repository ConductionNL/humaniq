/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The caller-scoped "Mijn HR" dashboard as its manifest fragment declares it.
 *
 * @spec openspec/specs/hrmq-personal-dashboard/spec.md
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { describe, it } from 'node:test'

const fragment = JSON.parse(readFileSync(new URL('../../src/manifest.d/personal-dashboard.json', import.meta.url), 'utf8'))
const page = fragment.pages.find((candidate) => candidate.id === 'MijnHr')
const widgets = page.config.widgets
const byId = (id) => widgets.find((widget) => widget.id === id)

/** The widgets that read a register, each with the filter that scopes it. */
const bound = widgets.filter((widget) => (widget.content?.source ?? widget.content)?.register !== undefined)
const filterOf = (widget) => (widget.content.source ?? widget.content).filter

describe('hrmq-personal-dashboard manifest', () => {
	/** @spec openspec/specs/hrmq-personal-dashboard/spec.md#scenario-the-page-exists-with-the-dashboard-type-and-six-caller-scoped-widgets */
	it('is a dashboard page at /mijn with the six personal widgets', () => {
		assert.equal(page.type, 'dashboard')
		assert.equal(page.route, '/mijn')
		for (const id of ['uren-maand', 'urenstaten', 'verlofsaldo', 'declaraties', 'loonstroken', 'te-beoordelen']) {
			assert.ok(byId(id), `widget ${id} is missing`)
		}
	})

	/** @spec openspec/specs/hrmq-personal-dashboard/spec.md#scenario-the-page-exists-with-the-dashboard-type-and-six-caller-scoped-widgets */
	it('binds every register widget to the caller and none without a caller scope', () => {
		assert.equal(bound.length, 6)
		for (const widget of bound) {
			const filter = filterOf(widget)
			assert.ok(filter.userId === '@me' || filter.managerUserId === '@me', `${widget.id} has no caller-scope filter`)
		}
		assert.equal(filterOf(byId('te-beoordelen')).managerUserId, '@me')
	})

	/** @spec openspec/specs/hrmq-personal-dashboard/spec.md#scenario-the-page-exists-with-the-dashboard-type-and-six-caller-scoped-widgets */
	it('drops the administration token when it is unresolved, never the caller scope', () => {
		for (const widget of bound) {
			assert.equal(filterOf(widget).administrationId, '@workspace.activeAdministrationId?', widget.id)
		}
	})

	/** @spec openspec/specs/hrmq-personal-dashboard/spec.md#scenario-the-pending-approvals-tile-renders-for-every-caller-and-routes-to-the-queue */
	it('always renders the approvals tile and routes it to the team queue by location object', () => {
		const tile = byId('te-beoordelen')
		assert.equal(tile.type, 'stat')
		assert.equal(tile.content.source.schema, 'Timesheet')
		assert.equal(tile.content.source.filter.status, 'submitted')
		assert.equal(tile.content.source.metric, 'count')
		assert.equal(typeof tile.content.route, 'object')
		assert.equal(tile.content.route.name, 'TeamUrengoedkeuring')
	})

	/** @spec openspec/specs/hrmq-personal-dashboard/spec.md#scenario-widgets-show-only-the-callers-rows */
	it('reads the leave balance of the caller across years, not only the current one', () => {
		const filter = filterOf(byId('verlofsaldo'))
		assert.equal(filter.userId, '@me')
		assert.equal(filter.year, undefined)
	})

	/** @spec openspec/specs/hrmq-personal-dashboard/spec.md#scenario-widgets-show-only-the-callers-rows */
	it('shows remaining hours, days and the lapse date, newest year first, with calculations evaluated', () => {
		const { content } = byId('verlofsaldo')
		assert.deepEqual(content.columns, ['year', 'leaveType', 'remainingHours', 'remainingDays', 'expiryDate'])
		assert.deepEqual(content.extend, ['calculations'])
		assert.deepEqual(content.sort, { field: 'year', dir: 'desc' })
	})

	/** @spec openspec/specs/hrmq-personal-dashboard/spec.md#requirement-the-six-widgets-shall-bind-the-callers-own-data-exactly-as-specified-req-pdb-002 */
	it('uses the flat table contract and refuses creation on all three tables', () => {
		for (const id of ['urenstaten', 'verlofsaldo', 'loonstroken']) {
			const widget = byId(id)
			assert.equal(widget.type, 'object-table', id)
			assert.equal(widget.content.source, undefined, `${id} must not use the nested source shape`)
			assert.equal(typeof widget.content.register, 'string', id)
			assert.equal(typeof widget.content.schema, 'string', id)
			assert.equal(typeof widget.content.sort.dir, 'string', id)
			assert.equal(widget.content.allowCreate, false, id)
		}
		assert.equal(byId('urenstaten').content.rowRoute, 'TimesheetDetail')
		assert.equal(byId('loonstroken').content.viewAllRoute, 'MijnLoonstroken')
	})

	/** @spec openspec/specs/hrmq-personal-dashboard/spec.md#requirement-the-six-widgets-shall-bind-the-callers-own-data-exactly-as-specified-req-pdb-002 */
	it('routes every stat tile by location object, never by a bare name', () => {
		const stats = widgets.filter((widget) => widget.type === 'stat')
		assert.equal(stats.length, 3)
		for (const tile of stats) {
			assert.equal(typeof tile.content.route, 'object', tile.id)
			assert.equal(typeof tile.content.route.name, 'string', tile.id)
		}
	})

	/** @spec openspec/specs/hrmq-personal-dashboard/spec.md#requirement-the-app-shall-carry-a-caller-scoped-personal-dashboard-page-mijnhr-at-mijn-req-pdb-001 */
	it('makes the Mijn HR menu group land on the dashboard', () => {
		assert.equal(fragment.menu.find((item) => item.id === 'MijnHrGroup').route, 'MijnHr')
	})
})
