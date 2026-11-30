// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

/**
 * The live check of payroll-reservation-payouts (task 5.2): a May run that
 * pays the yearly holiday allowance, and its special-rate line read.
 *
 * Every scenario of the change keeps its reason-bearing `@e2e exclude`, naming
 * the unit test that asserts it. This is the run on a real instance the task
 * asks for: an administration without an `hrAdministration` record pays the
 * holiday allowance once a year in May (ReservationPayoutRunService's default
 * schedule), so a 2026-05 run pays the reserve as a special payment taxed at
 * the special rate. The screenshot of that payslip is attached to the report.
 *
 * FIXTURES. The check makes its own employee (wit table, BSN and verified
 * identity, as the anoniementarief precondition asks; the seeded employees
 * carry no BSN) with a permanent contract, in a run-scoped administration, so
 * it cannot collide with the seed's approved ADM-001 2026-05 run. The engine
 * pays every eligible employee of the register into a run, so the teardown
 * removes every payslip and payslip line of the run, not only the fixture's.
 *
 * While nl-2026's `bijzondereBeloningen` table is unverified the run holds the
 * payout as special-rate-unverified, and this test skips, naming it.
 *
 * WHAT THE UNIT TESTS CANNOT SHOW. The pack's golden vectors and
 * PayrollRunServiceTest compute the special payment over doubles; whether the
 * running engine stores `specialPayment`, `specialTaxRate` and
 * `specialLoonheffing` on the payslip, and whether the payslip page shows the
 * line, only a run shows.
 *
 * Base URL and admin credentials from the environment (base-url.ts).
 */

import type { APIRequestContext } from '@playwright/test'
import type { Created, Row } from '../payroll-live.ts'

import { expect, request, test } from '@playwright/test'
import { randomUUID } from 'node:crypto'
import { ADMIN_CREDENTIALS } from '../base-url.ts'
import { APP_API, HEADERS, idOf, list, OR_BASE, removeCreated, screenshotOf } from '../payroll-live.ts'

/* Namespaces every fixture this run creates in a shared register. */
const RUN_TAG = randomUUID().slice(0, 8)
const ADMINISTRATION = `E2E-RSP-${RUN_TAG}`

test.describe.configure({ mode: 'serial' })

test.describe('the May holiday allowance payout', () => {
	let api: APIRequestContext
	const created: Created = []
	let runId = ''

	/**
	 * Create one object and queue it for the teardown.
	 *
	 * @param schema The schema.
	 * @param data The object.
	 * @return The id.
	 */
	async function create(schema: string, data: Row): Promise<string> {
		const res = await api.post(`${OR_BASE}/${schema}`, { headers: HEADERS, data })
		expect(res.ok(), `${schema} fixture (${res.status()}): ${await res.text()}`).toBeTruthy()
		const id = idOf((await res.json()) as Row)
		expect(id, `${schema} fixture must return an id`).toBeTruthy()
		created.push({ schema, id })
		return id
	}

	test.beforeAll(async () => {
		api = await request.newContext({ httpCredentials: { ...ADMIN_CREDENTIALS, send: 'always' }, storageState: { cookies: [], origins: [] } })
	})

	test.afterAll(async () => {
		if (runId !== '') {
			for (const slip of await list(api, 'Payslip', { payrollRunId: runId })) {
				for (const line of await list(api, 'PayslipLine', { payslipId: idOf(slip) })) {
					await api.delete(`${OR_BASE}/PayslipLine/${idOf(line)}`, { headers: HEADERS })
				}
				await api.delete(`${OR_BASE}/Payslip/${idOf(slip)}`, { headers: HEADERS })
			}
			for (const payout of await list(api, 'ReservationPayout', { payrollRunId: runId })) {
				await api.delete(`${OR_BASE}/ReservationPayout/${idOf(payout)}`, { headers: HEADERS })
			}
		}
		await removeCreated(api, created)
		await api.dispose()
	})

	test('the May run pays the holiday allowance as a special payment at the special rate @spec REQ-RSP-001', async ({ page }, testInfo) => {
		const employeeId = await create('Employee', {
			employeeNumber: `${RUN_TAG}-rsp`,
			firstName: 'Mei',
			lastName: `Vakantiegeld-${RUN_TAG}`,
			startDate: '2026-01-01',
			grossMonthlySalary: 3800,
			taxTableColor: 'wit',
			bsn: '111222333',
			identityDocumentVerified: true,
			administrationId: ADMINISTRATION,
		})
		await create('EmploymentContract', {
			employeeId,
			type: 'permanent',
			writtenContract: true,
			startDate: '2026-01-01',
			hoursPerWeek: 40,
			administrationId: ADMINISTRATION,
		})
		runId = await create('PayrollRun', { period: '2026-05', administrationId: ADMINISTRATION, status: 'draft' })

		const calc = await api.post(`${APP_API}/payroll/calculate`, { headers: HEADERS, data: { runId } })
		const outcome = (await calc.json()) as Row
		expect(calc.ok(), `calculate 2026-05 of ${ADMINISTRATION} (${calc.status()}): ${JSON.stringify(outcome)}`).toBeTruthy()
		const skipped = ((outcome.skipped as Row[]) ?? []).find((row) => row.employeeId === employeeId)
		expect(skipped, `the fixture employee is paid, not skipped: ${String(skipped?.reason ?? '')}`).toBeUndefined()

		// Nothing is taxed with a guessed percentage: while nl-2026's
		// bijzondereBeloningen table is unverified the run holds the payout
		// (special-rate-unverified, design D3) and so this check waits.
		const held = ((outcome.heldPayouts as Row[]) ?? []).find((row) => row.employeeId === employeeId)
		test.skip(String(held?.reason ?? '').includes('unverified'), `the run held the payout: ${String(held?.reason ?? '')} (the 2026 special-rate table is not verified yet)`)

		const slips = await list(api, 'Payslip', { payrollRunId: runId, employeeId })
		expect(slips.length, 'one payslip for the fixture employee').toBe(1)
		const slip = slips[0]
		const payment = Number(slip.specialPayment || 0)
		const rate = Number(slip.specialTaxRate || 0)
		expect(payment, 'the May payslip pays the holiday allowance as a special payment').toBeGreaterThan(0)
		expect(rate, 'taxed at the special rate').toBeGreaterThan(0)
		expect(Number(slip.specialLoonheffing), 'the special-rate wage tax is the payment times the rate').toBeCloseTo((payment * rate) / 100, 2)
		expect(Number(slip.grossPay), 'gross holds the wage and the payout').toBeCloseTo(3800 + payment, 2)
		testInfo.annotations.push({ type: 'special-rate line', description: `specialPayment ${payment}, specialTaxRate ${rate}, specialLoonheffing ${Number(slip.specialLoonheffing)}, annualWageReference ${Number(slip.annualWageReference)}` })

		await screenshotOf(page, testInfo, `/payslips/${idOf(slip)}`, 'payslip-may-holiday-allowance')

		// The special-rate line sits in the payslip breakdown behind its
		// 'Show all' toggle, below the fold: read it there.
		await page.getByText(/Show all \d+ fields/).first().click()
		const rateLabel = page.getByText('Special rate', { exact: true }).first()
		await rateLabel.scrollIntoViewIfNeeded()
		await expect(page.getByText('Wage tax on the special payment', { exact: true }).first()).toBeVisible()
		await testInfo.attach('payslip-may-special-rate-line', { body: await page.screenshot(), contentType: 'image/png' })
	})
})
