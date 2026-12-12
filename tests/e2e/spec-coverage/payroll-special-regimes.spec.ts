// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>

/**
 * The live check of payroll-special-regimes (task 5.2): one run with an RVU
 * benefit and an alderman, and both payslips read.
 *
 * Every scenario of the change keeps its reason-bearing `@e2e exclude`, naming
 * the unit test that asserts it. This is the run on a real instance the task
 * asks for: a 2026-07 run that pays an RVU benefit of 2000.00 a month to a
 * former employee (no contract, `wageKind` former-employment, as the seeded
 * `benefit-degroot-rvu`) and an alderman on a political-office contract (as
 * the seeded `employee-wethouder` on `contract-wethouder-ambt`). The
 * screenshots of both payslips are attached to the report.
 *
 * FIXTURES. The check makes its own two people, copies of the seeded de Groot
 * and Hoekstra, with a BSN and a verified identity as the anoniementarief
 * precondition asks: the seeded employees carry no BSN, and a BSN change on
 * an existing employee needs an approved change request. They sit in a
 * run-scoped administration, so the run cannot collide with the seed's ADM-001
 * runs. The engine pays every eligible employee of the register into a run, so
 * the teardown removes every payslip and payslip line of the run.
 *
 * The political-office leaves and the RVU leaves of a former employment are
 * verified against the Handboek Loonheffingen 2026, so both payslips are
 * calculated. Should a leaf a person needs be unverified again, the run skips
 * that person as regime-unverified, and so do these tests, naming that.
 *
 * WHAT THE UNIT TESTS CANNOT SHOW. PayrollRunServiceTest writes the benefit
 * payslip and the alderman's insurance-free payslip over a gateway double;
 * whether OpenRegister keeps the benefit payslip apart by
 * `benefitEntitlementId`, and whether the pages show it, only a run shows.
 *
 * Base URL and admin credentials from the environment (base-url.ts).
 */

import type { APIRequestContext } from '@playwright/test'
import type { Created, Row } from '../payroll-live.ts'

import { expect, request, test } from '@playwright/test'
import { randomUUID } from 'node:crypto'
import { ADMIN_CREDENTIALS } from '../base-url.ts'
import { APP_API, HEADERS, idOf, list, NC_URL, OR_BASE, removeCreated, screenshotOf } from '../payroll-live.ts'

/* Namespaces every fixture this run creates in a shared register. */
const RUN_TAG = randomUUID().slice(0, 8)
const ADMINISTRATION = `E2E-PSR-${RUN_TAG}`

test.describe.configure({ mode: 'serial' })

test.describe('a run with an RVU benefit and an alderman', () => {
	let api: APIRequestContext
	const created: Created = []
	const skippedBy: Map<string, string> = new Map()
	let runId = ''
	let rvuEmployee = ''
	let alderman = ''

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

	/**
	 * Skip while the run refuses the person because the regime's table leaves
	 * are unverified (payroll-special-regimes D2): a `specialRegimes` leaf of
	 * nl-2026 that is `verified: false` makes the run pay nothing rather than
	 * a guess.
	 *
	 * @param employeeId The employee.
	 * @return Nothing.
	 */
	function skipWhileUnverified(employeeId: string): void {
		const reason = skippedBy.get(employeeId) || ''
		test.skip(reason.includes('unverified'), `the run skipped this person: ${reason} (an nl-2026 specialRegimes leaf is not verified)`)
	}

	test.beforeAll(async () => {
		api = await request.newContext({ httpCredentials: { ...ADMIN_CREDENTIALS, send: 'always' }, storageState: { cookies: [], origins: [] } })

		rvuEmployee = await create('Employee', {
			employeeNumber: `${RUN_TAG}-rvu`,
			gender: 'woman',
			firstName: 'Wilma',
			lastName: `RVU-${RUN_TAG}`,
			dateOfBirth: '1974-01-23',
			startDate: '2024-09-02',
			grossMonthlySalary: 3100,
			taxTableColor: 'wit',
			bsn: '111222333',
			identityDocumentVerified: true,
			loonheffingenVerklaringOnFile: true,
			administrationId: ADMINISTRATION,
		})
		const entitlement = await create('BenefitEntitlement', {
			employeeId: rvuEmployee,
			kind: 'rvu',
			wageKind: 'former-employment',
			decisionReference: `RVU-${RUN_TAG}`,
			startDate: '2026-07-01',
			paymentMode: 'periodic',
			monthlyAmount: 2000,
			status: 'draft',
			administrationId: ADMINISTRATION,
		})
		// A new entitlement starts in draft; the run pays only an active one.
		const activated = await api.post(`${NC_URL}/index.php/apps/openregister/api/objects/${entitlement}/transition`, { headers: HEADERS, data: { action: 'activate' } })
		expect(activated.ok(), `activate the entitlement (${activated.status()}): ${await activated.text()}`).toBeTruthy()

		alderman = await create('Employee', {
			employeeNumber: `${RUN_TAG}-ambt`,
			gender: 'man',
			firstName: 'Pieter',
			lastName: `Wethouder-${RUN_TAG}`,
			dateOfBirth: '1971-08-19',
			startDate: '2026-04-15',
			grossMonthlySalary: 8250,
			taxTableColor: 'wit',
			bsn: '123456782',
			identityDocumentVerified: true,
			loonheffingenVerklaringOnFile: true,
			administrationId: ADMINISTRATION,
		})
		await create('EmploymentContract', {
			employeeId: alderman,
			type: 'political-office',
			officeRole: 'wethouder',
			termStart: '2026-04-15',
			termEnd: '2030-03-31',
			writtenContract: true,
			startDate: '2026-04-15',
			endDate: '2030-03-31',
			hoursPerWeek: 36,
			awfTariff: 'low',
			administrationId: ADMINISTRATION,
		})

		runId = await create('PayrollRun', { period: '2026-07', administrationId: ADMINISTRATION, status: 'draft' })
		const calc = await api.post(`${APP_API}/payroll/calculate`, { headers: HEADERS, data: { runId } })
		const outcome = (await calc.json()) as Row
		expect(calc.ok(), `calculate 2026-07 of ${ADMINISTRATION} (${calc.status()}): ${JSON.stringify(outcome)}`).toBeTruthy()
		for (const skip of (outcome.skipped as Row[]) ?? []) {
			// The RVU person has no contract, so the salary pass skips her as
			// no-contract; only the benefit pass's reason matters here.
			if (String(skip.reason || '').startsWith('no-contract')) {
				continue
			}
			skippedBy.set(String(skip.employeeId || ''), String(skip.reason || ''))
		}
	})

	test.afterAll(async () => {
		if (runId !== '') {
			for (const slip of await list(api, 'Payslip', { payrollRunId: runId })) {
				for (const line of await list(api, 'PayslipLine', { payslipId: idOf(slip) })) {
					await api.delete(`${OR_BASE}/PayslipLine/${idOf(line)}`, { headers: HEADERS })
				}
				await api.delete(`${OR_BASE}/Payslip/${idOf(slip)}`, { headers: HEADERS })
			}
		}
		await removeCreated(api, created)
		await api.dispose()
	})

	test('the RVU is a benefit payslip of 2000.00 of its own @spec REQ-PSR-001', async ({ page }, testInfo) => {
		skipWhileUnverified(rvuEmployee)
		expect(skippedBy.get(rvuEmployee), 'the benefit is paid, not skipped').toBeUndefined()
		const slips = await list(api, 'Payslip', { payrollRunId: runId, employeeId: rvuEmployee })
		const benefit = slips.filter((slip) => String(slip.benefitEntitlementId || '') !== '')
		expect(benefit.length, 'one benefit payslip in 2026-07').toBe(1)
		expect(slips.length, 'no salary payslip next to it: she has no contract').toBe(1)
		expect(Number(benefit[0].grossPay)).toBe(2000)
		testInfo.annotations.push({ type: 'rvu payslip', description: `grossPay ${Number(benefit[0].grossPay)}, loonheffing ${Number(benefit[0].loonheffing || 0)}, werknemersverzekeringen ${Number(benefit[0].werknemersverzekeringen || 0)}, nettoPay ${Number(benefit[0].nettoPay || 0)}` })

		await screenshotOf(page, testInfo, `/payslips/${idOf(benefit[0])}`, 'payslip-rvu-2026-07')
	})

	test("the alderman's payslip carries no employee insurance @spec REQ-PSR-004", async ({ page }, testInfo) => {
		skipWhileUnverified(alderman)
		expect(skippedBy.get(alderman), 'the alderman is paid, not skipped').toBeUndefined()
		const slips = await list(api, 'Payslip', { payrollRunId: runId, employeeId: alderman })
		const salary = slips.filter((slip) => String(slip.benefitEntitlementId || '') === '')
		expect(salary.length, 'one payslip for the alderman in 2026-07').toBe(1)
		expect(Number(salary[0].grossPay)).toBeGreaterThan(0)
		expect(Number(salary[0].werknemersverzekeringen || 0), 'no WW, WIA or ZW').toBe(0)
		testInfo.annotations.push({ type: 'alderman payslip', description: `grossPay ${Number(salary[0].grossPay)}, loonheffing ${Number(salary[0].loonheffing || 0)}, werknemersverzekeringen ${Number(salary[0].werknemersverzekeringen || 0)}, nettoPay ${Number(salary[0].nettoPay || 0)}` })

		await screenshotOf(page, testInfo, `/payslips/${idOf(salary[0])}`, 'payslip-wethouder-2026-07')
	})
})
