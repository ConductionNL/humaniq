// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

/**
 * A published vacancy is readable without signing in (REQ-RCV-005).
 *
 * openspec/specs/recruiting-vacancies/spec.md
 *   Scenario: An anonymous feed lists only published vacancies
 *
 * WHAT THE UNIT TEST CANNOT SHOW. SchemaAccessDeclarationTest proves the
 * Vacancy read rule declares `{group: public, match: {status: gepubliceerd}}`.
 * Whether OpenRegister evaluates that rule for a caller with no session at
 * all, and leaves a concept vacancy out, only a live instance shows.
 *
 * THE ANONYMOUS CALLER. The list request runs from a fresh request context
 * with no credentials and no storage state, so the admin's session cannot ride
 * along. The published vacancy is the seeded `vacancy-vue-developer` (or any
 * other published one the admin can see); the concept vacancy is created here.
 *
 * THE ADMIN SENDS ITS CREDENTIALS AT ONCE. Playwright sends `httpCredentials`
 * only after a 401 challenge, and OpenRegister answers an anonymous create with
 * 403, so without `send: 'always'` the seed ran as Anonymous and was refused.
 *
 * Base URL and admin credentials from the environment (base-url.ts). Run live
 * 28 Nov 2026 (NC 34.0.6 + MariaDB, OpenRegister main, humaniq development):
 * 1 passed; with the public rule removed from the Vacancy schema it fails on
 * "the published vacancy is listed".
 */

import type { APIRequestContext } from '@playwright/test'

import { expect, request, test } from '@playwright/test'
import { randomUUID } from 'node:crypto'
import { ADMIN_CREDENTIALS, resolveBaseURL } from '../base-url.ts'

const NC_URL = resolveBaseURL()
const VACANCIES = `${NC_URL}/index.php/apps/openregister/api/objects/humaniq/Vacancy`
const RUN_ID = `e2e-vpr-${Date.now()}-${randomUUID().slice(0, 8)}`
const HEADERS = { 'OCS-APIRequest': 'true', 'Content-Type': 'application/json' }

/**
 * Read an object's id out of either payload shape OpenRegister returns.
 *
 * @param row The object as returned.
 * @return The id, or an empty string.
 */
function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.['@self'] || {}) as Record<string, unknown>
	return String(self.id || row?.id || '')
}

/**
 * The rows of an OpenRegister list answer.
 *
 * @param body The parsed answer.
 * @return The rows.
 */
function rowsOf(body: unknown): Array<Record<string, unknown>> {
	const answer = body as { results?: unknown[] } | unknown[]
	return (Array.isArray(answer) ? answer : (answer.results || [])) as Array<Record<string, unknown>>
}

test.describe('a published vacancy without signing in', () => {
	let admin: APIRequestContext
	let conceptId = ''

	test.beforeAll(async () => {
		admin = await request.newContext({ httpCredentials: { ...ADMIN_CREDENTIALS, send: 'always' }, storageState: { cookies: [], origins: [] } })
		const made = await admin.post(VACANCIES, { headers: HEADERS, data: { title: `Concept ${RUN_ID}`, status: 'concept' } })
		expect(made.ok(), `seed the concept vacancy: ${made.status()} ${await made.text()}`).toBeTruthy()
		conceptId = idOf(await made.json())
	})

	test.afterAll(async () => {
		if (conceptId !== '') {
			await admin.delete(`${VACANCIES}/${conceptId}`, { headers: HEADERS })
		}
		await admin.dispose()
	})

	test('an anonymous feed lists only published vacancies', async () => {
		// @e2e recruiting-vacancies::an-anonymous-feed-lists-only-published-vacancies
		const seen = await admin.get(`${VACANCIES}?status=gepubliceerd&_limit=200`, { headers: HEADERS })
		expect(seen.ok(), `admin lists vacancies: ${seen.status()}`).toBeTruthy()
		const published = rowsOf(await seen.json()).map(idOf).filter((id) => id !== '')
		test.skip(published.length === 0, 'no published vacancy on this instance: load the humaniq seed (vacancy-vue-developer) first')

		const anonymous = await request.newContext({ storageState: { cookies: [], origins: [] } })
		try {
			const answer = await anonymous.get(`${VACANCIES}?_limit=200`, { headers: HEADERS })
			expect(answer.status(), 'an anonymous caller may list vacancies').toBe(200)
			const rows = rowsOf(await answer.json())
			const ids = rows.map(idOf)

			expect(ids, 'the published vacancy is listed').toContain(published[0])
			expect(ids, 'the concept vacancy is not listed').not.toContain(conceptId)
			for (const row of rows) {
				expect(row.status, `${idOf(row)} is published`).toBe('gepubliceerd')
			}
		} finally {
			await anonymous.dispose()
		}
	})
})
