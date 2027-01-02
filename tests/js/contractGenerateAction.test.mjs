/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The employment contract's detail page offers "Generate employment contract" as a
 * confirmed header action that posts to the one generate endpoint with the page's
 * own contract id and the arbeidsovereenkomst document type.
 *
 * @spec openspec/specs/humaniq-docudesk-documents/spec.md#scenario-action-generates-from-the-detail-page
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const read = (path) => readFileSync(new URL(path, import.meta.url), 'utf8')
const { pages } = JSON.parse(read('../../src/manifest.effective.json'))
const action = pages
	.find((page) => page.id === 'EmploymentContractDetail')
	?.config.headerActions.find((candidate) => candidate.id === 'generate-arbeidsovereenkomst')

test('the contract detail page offers a confirmed generate action for its own contract', () => {
	assert.ok(action, 'EmploymentContractDetail carries generate-arbeidsovereenkomst')
	assert.equal(action.type, 'api-call')
	assert.equal(action.method, 'POST')
	assert.equal(action.confirm, true)
	assert.equal(action.url, '/apps/humaniq/api/documents/generate')
	assert.deepEqual(action.params, { contractId: '@objectId', documentType: 'arbeidsovereenkomst' })
})

test('the action names a success and a failure message for the toast', () => {
	assert.ok(action.successMessage.length > 0)
	assert.ok(action.errorMessage.length > 0)
})

test('the generate endpoint is the single POST route the action posts to', () => {
	const routes = read('../../appinfo/routes.php')
	const matches = routes.match(/'url' => '\/api\/documents\/generate', 'verb' => 'POST'/g) ?? []
	assert.equal(matches.length, 1)
	assert.match(routes, /'name' => 'document#generate'/)
})
