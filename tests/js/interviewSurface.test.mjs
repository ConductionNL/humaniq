/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Where the interview pages live and how one interview reaches the calendar:
 * the Interviews entry sits with the other onboarding and ATS pages, and the
 * interview detail page carries a sync action that posts to a real route.
 *
 * @spec openspec/specs/interview-scheduling/spec.md
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const require = createRequire(import.meta.url)
const ROOT = fileURLToPath(new URL('../../', import.meta.url))
const { buildEffectiveManifest } = require('../verify-manifest-parity.js')

const ATS = ['Onboardings', 'Vacancies', 'Applications', 'Interviews', 'Offboardings']

test('the Interviews entry sits in one group with the onboarding and ATS pages, and nowhere at the top level', () => {
	const { menu } = buildEffectiveManifest()

	const groups = menu.filter((item) => (item.children ?? []).some((child) => child.id === 'Interviews'))
	assert.equal(groups.length, 1, 'exactly one group lists Interviews')
	const ids = groups[0].children.map((child) => child.id)
	for (const id of ATS) {
		assert.ok(ids.includes(id), `${id} is in the same group as Interviews`)
	}
	assert.deepEqual(ids.filter((id) => ATS.includes(id)), ATS, 'in onboarding, vacancy, application, interview, offboarding order')

	for (const item of menu) {
		assert.notEqual(item.id, 'Interviews', 'no top-level Interviews entry')
		assert.notEqual(item.route, 'Interviews', 'no top-level entry routes to the interviews')
	}
})

test('the interview detail page syncs that one interview to the calendar through a real POST route', () => {
	const page = buildEffectiveManifest().pages.find((candidate) => candidate.id === 'InterviewDetail')
	assert.ok(page, 'InterviewDetail is a page')

	const sync = (page.config.headerActions ?? []).find((action) => action.id === 'sync-to-calendar')
	assert.ok(sync, 'the page offers the sync action')
	assert.equal(sync.type, 'api-call')
	assert.equal(sync.method, 'POST')
	assert.deepEqual(sync.params, { interviewId: '@objectId' }, 'it names this interview only')
	assert.ok(sync.successMessage, 'success is reported')

	const nl = JSON.parse(readFileSync(ROOT + 'l10n/source/nl.json', 'utf8')).translations
	assert.equal(nl[sync.label], 'Sync naar agenda', 'the action reads Sync naar agenda in Dutch')

	const routes = readFileSync(ROOT + 'appinfo/routes.php', 'utf8')
	const path = sync.url.replace('/apps/humaniq', '')
	assert.ok(routes.includes(`['name' => 'interview#sync', 'url' => '${path}', 'verb' => 'POST']`), `${path} is the interview sync route`)
})
