// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

/**
 * A pension filing walked from concept to sent on its own page.
 *
 *   @e2e pension-filing-upa-mvp::sent-filing-reopened-only-via-corrigeren
 *
 * The filing references the seeded, approved 2026-05 run of ADM-001 (load the
 * example data first) and is decided through Check, Confirm and Send in the
 * page's Actions menu. Every step is read back from the register, so a toast
 * that claims a move the server refused cannot pass.
 */

import type { APIRequestContext, Page } from '@playwright/test'
import type { Created, Row } from '../payroll-live.ts'

import { expect, request, test } from '@playwright/test'
import { ADMIN_CREDENTIALS } from '../base-url.ts'
import { HEADERS, idOf, list, OR_BASE, removeCreated } from '../payroll-live.ts'

test.describe.configure({ mode: 'serial' })

test.describe('a pension filing on its page', () => {
	let api: APIRequestContext
	let runId = ''
	const created: Created = []

	async function status(id: string): Promise<string> {
		const res = await api.get(`${OR_BASE}/PensionFiling/${id}`, { headers: HEADERS })
		expect(res.ok()).toBeTruthy()
		return String(((await res.json()) as Row).status ?? '')
	}

	async function act(page: Page, label: string): Promise<void> {
		// Let the page's own reads settle first: a transition racing them is refused by a busy database.
		// Wait for the actions button to be usable, not for networkidle: Nextcloud keeps polling, so it
		// never settles (ADR-074 rule 4).
		const actions = page.getByRole('button', { name: 'Actions' }).first()
		await expect(actions).toBeEnabled({ timeout: 30_000 })
		await actions.click()
		await page.getByRole('menuitem', { name: label, exact: true }).click()
		const confirm = page.getByRole('dialog').getByRole('button', { name: new RegExp(`^(${label}|Confirm|OK|Yes)$`) })
		if (await confirm.first().isVisible({ timeout: 1500 }).catch(() => false)) {
			await confirm.first().click()
		}
	}

	test.beforeAll(async () => {
		api = await request.newContext({ httpCredentials: { ...ADMIN_CREDENTIALS, send: 'always' }, storageState: { cookies: [], origins: [] } })
		const runs = await list(api, 'PayrollRun', { administrationId: 'ADM-001', period: '2026-05' })
		expect(runs.length, 'the seeded approved 2026-05 run of ADM-001 (load the example data first)').toBeGreaterThan(0)
		runId = idOf(runs[0])
	})

	test.afterAll(async () => {
		await removeCreated(api, created)
		await api.dispose()
	})

	test('Check, Confirm and Send move a concept filing to sent', async ({ page }) => {
		const res = await api.post(`${OR_BASE}/PensionFiling`, {
			headers: HEADERS,
			data: { payrollRunId: runId, period: '2026-05', fund: 'pwri', deadline: '2026-06-30', administrationId: 'ADM-001' },
		})
		expect(res.ok(), `create PensionFiling: ${await res.text()}`).toBeTruthy()
		const id = idOf((await res.json()) as Row)
		created.push({ schema: 'PensionFiling', id })
		expect(await status(id)).toBe('concept')

		await page.goto(`/index.php/apps/humaniq/pension-filings/${id}`)
		for (const [label, to] of [['Check', 'gecontroleerd'], ['Confirm', 'bevestigd'], ['Send', 'verzonden']]) {
			await act(page, label)
			await expect.poll(() => status(id), { message: `${label} moves the filing to ${to}`, timeout: 20_000 }).toBe(to)
			await page.reload()
		}

		// Sent is final on the forward path: only Correct is offered from here.
		await page.getByRole('button', { name: 'Actions' }).first().click()
		const items = page.getByRole('menuitem')
		await expect(items.filter({ hasText: /^\s*Correct\s*$/ })).toHaveCount(1)
		await expect(items.filter({ hasText: /^\s*(Check|Confirm|Send)\s*$/ })).toHaveCount(0)
		await page.keyboard.press('Escape')
	})

	// @e2e pension-filing-upa-mvp::sent-filing-reopened-only-via-corrigeren
	test('a sent filing goes back to concept through Correct, never through Reopen', async ({ page }) => {
		const res = await api.post(`${OR_BASE}/PensionFiling`, {
			headers: HEADERS,
			data: { payrollRunId: runId, period: '2026-05', fund: 'pfab', deadline: '2026-06-30', administrationId: 'ADM-001' },
		})
		expect(res.ok(), `create PensionFiling: ${await res.text()}`).toBeTruthy()
		const id = idOf((await res.json()) as Row)
		created.push({ schema: 'PensionFiling', id })
		for (const action of ['controleren', 'bevestigen', 'verzenden']) {
			const moved = await api.post(`${OR_BASE.replace(/\/humaniq$/, '')}/${id}/transition`, { headers: HEADERS, data: { action } })
			expect(moved.ok(), `${action}: ${await moved.text()}`).toBeTruthy()
		}
		expect(await status(id)).toBe('verzonden')

		await page.goto(`/index.php/apps/humaniq/pension-filings/${id}`)
		await page.getByRole('button', { name: 'Actions' }).first().click()
		await expect(page.getByRole('menuitem').filter({ hasText: /^\s*Reopen\s*$/ }), 'Reopen is no edge out of sent').toHaveCount(0)
		await page.keyboard.press('Escape')
		await act(page, 'Correct')
		await expect.poll(() => status(id), { message: 'Correct returns the filing to concept', timeout: 20_000 }).toBe('concept')
	})
})
