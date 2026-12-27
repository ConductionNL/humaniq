/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The WKR register and reporting surface as shipped: a WkrDeclaration may be
 * recorded without an employee, and the assessment detail page leads with the
 * four headline figures and a Beoordelen action backed by a real route.
 *
 * @spec openspec/specs/wkr-administration/spec.md#requirement-a-wkrdeclaration-object-shall-record-each-vergoedingverstrekking-with-a-wkr-category-req-wkr-001
 * @spec openspec/specs/wkr-administration/spec.md#requirement-the-wkr-reporting-surface-shall-live-under-loonadministratie-with-no-new-top-level-menu-req-wkr-006
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const require = createRequire(import.meta.url)
const ROOT = fileURLToPath(new URL('../../', import.meta.url))
const { buildEffectiveManifest } = require('../verify-manifest-parity.js')

test('a WkrDeclaration needs no employee and records its category and amount', () => {
	const register = JSON.parse(readFileSync(ROOT + 'lib/Settings/register.d/hr-objects.json', 'utf8'))
	const schema = register.components.schemas.WkrDeclaration

	assert.ok(!schema.required.includes('employeeId'), 'a collective allowance has no employee')
	assert.equal(schema.properties.employeeId.nullable, true)
	for (const field of ['administrationId', 'year', 'amount', 'wkrCategory']) {
		assert.ok(schema.required.includes(field), `${field} is required`)
	}
	assert.ok(schema.properties.wkrCategory.enum.includes('vrije-ruimte'))
})

test('the assessment detail shows the four headline figures and a Beoordelen action', () => {
	const page = buildEffectiveManifest().pages.find((candidate) => candidate.id === 'WkrAssessmentDetail')
	assert.ok(page, 'WkrAssessmentDetail is a page')
	assert.equal(page.type, 'detail')
	assert.equal(page.config.schema, 'WkrAssessment')

	const stats = page.config.widgets.filter((widget) => widget.type === 'stat')
	assert.deepEqual(
		stats.map((widget) => widget.content.source.field),
		['fiscaleLoonsom', 'vrijeRuimte', 'vrijeRuimteUsed', 'eindheffingDue'],
	)
	for (const widget of stats) {
		assert.deepEqual(widget.content.source.filter, { id: '@objectId' }, `${widget.id} reads this assessment`)
	}

	const assess = (page.config.headerActions ?? []).find((action) => action.id === 'wkr-assess')
	assert.ok(assess, 'the page offers the assess action')
	assert.equal(assess.type, 'api-call')
	assert.equal(assess.method, 'POST')
	assert.deepEqual(assess.params, { assessmentId: '@objectId' })

	const nl = JSON.parse(readFileSync(ROOT + 'l10n/source/nl.json', 'utf8')).translations
	assert.equal(nl[assess.label], 'Beoordelen', 'the action reads Beoordelen in Dutch')

	const routes = readFileSync(ROOT + 'appinfo/routes.php', 'utf8')
	const path = assess.url.replace('/apps/humaniq', '')
	assert.ok(routes.includes(`'url' => '${path}', 'verb' => 'POST'`), `${path} is a POST route`)
})
