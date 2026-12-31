/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The run page generates a mutation report (payroll-mutation-reports): on
 * PayrollRunDetail of a run with a prior period, the "Mutation report" action,
 * once confirmed, generates and stores the report and opens
 * PayrollMutationReportDetail with the run-level deltas and the per-employee
 * mutations. The two runs are fresh drafts for two consecutive 2026 months
 * that ADM-001 has no run for yet; they, their payslips and the report are
 * removed afterwards.
 */

import type { APIRequestContext, Page } from "@playwright/test";
import type { Created, Row } from "../payroll-live.ts";

import { expect, request, test } from "@playwright/test";
import { ADMIN_CREDENTIALS } from "../base-url.ts";
import {
	APP_API,
	APP_URL,
	HEADERS,
	idOf,
	list,
	OR_BASE,
	removeCreated,
} from "../payroll-live.ts";

test.describe.configure({ mode: "serial" });

/**
 * Open a page of the app and close the setup wizard if it opened over it.
 *
 * @param page The page.
 * @param path The route below the app.
 */
async function open(page: Page, path: string): Promise<void> {
	await page.goto(`${APP_URL}${path}`, { waitUntil: "domcontentloaded" });
	await page.locator("main.app-content").first().waitFor({ timeout: 30_000 });
	const wizard = page.locator('[data-testid-modal="cn-wizard-dialog"]');
	if (await wizard.isVisible({ timeout: 3_000 }).catch(() => false)) {
		await wizard
			.getByRole("button", { name: /^(Cancel|Annuleren)$/ })
			.click();
		await expect(wizard).toBeHidden({ timeout: 10_000 });
	}
}

test.describe("payroll mutation reports: the run page generates a report", () => {
	let api: APIRequestContext;
	const runs: string[] = [];
	const created: Created = [];

	/**
	 * Make and calculate a draft run of ADM-001 for one period.
	 *
	 * @param period The period.
	 * @return The run id.
	 */
	async function calculatedDraft(period: string): Promise<string> {
		const made = await api.post(`${OR_BASE}/PayrollRun`, {
			headers: HEADERS,
			data: { period, administrationId: "ADM-001", status: "draft" },
		});
		expect(
			made.ok(),
			`create the ${period} draft run (${made.status()}): ${await made.text()}`,
		).toBeTruthy();
		const id = idOf((await made.json()) as Row);
		created.push({ schema: "PayrollRun", id });
		runs.push(id);
		const calc = await api.post(`${APP_API}/payroll/calculate`, {
			headers: HEADERS,
			data: { runId: id },
		});
		expect(
			calc.ok(),
			`calculate ${period} (${calc.status()}): ${await calc.text()}`,
		).toBeTruthy();
		return id;
	}

	test.beforeAll(async () => {
		api = await request.newContext({
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
			storageState: { cookies: [], origins: [] },
		});
		const taken = new Set(
			(
				await list(api, "PayrollRun", { administrationId: "ADM-001" })
			).map((run) => String(run.period)),
		);
		const months = Array.from(
			{ length: 12 },
			(_, i) => `2026-${String(i + 1).padStart(2, "0")}`,
		);
		const at = months.findIndex(
			(m, i) => i > 0 && !taken.has(m) && !taken.has(months[i - 1]),
		);
		test.skip(
			at < 0,
			"ADM-001 has no two consecutive 2026 months without a run, so no fresh pair can be made",
		);
		await calculatedDraft(months[at - 1]);
		await calculatedDraft(months[at]);
	});

	test.afterAll(async () => {
		for (const runId of runs) {
			for (const report of await list(api, "PayrollMutationReport", {
				toRunId: runId,
			}).catch(() => [])) {
				created.push({
					schema: "PayrollMutationReport",
					id: idOf(report),
				});
			}
			for (const slip of await list(api, "Payslip", {
				payrollRunId: runId,
			}).catch(() => [])) {
				created.push({ schema: "Payslip", id: idOf(slip) });
			}
		}
		await removeCreated(api, created);
		await api?.dispose();
	});

	// @e2e payroll-mutation-reports::the-run-page-generates-a-mutation-report
	test("the Mutation report action stores the report and opens it", async ({
		page,
	}) => {
		const [fromRunId, toRunId] = runs;
		expect(
			await list(api, "PayrollMutationReport", { toRunId }),
			"no report exists for the new run yet",
		).toEqual([]);

		await open(page, `/payroll-runs/${toRunId}`);
		const action = page
			.getByRole("button", { name: "Mutation report" })
			.first();
		if (await action.isVisible({ timeout: 5_000 }).catch(() => false)) {
			await action.click();
		} else {
			// The header actions overflow into the Actions menu on a narrow page.
			await page
				.getByRole("button", { name: /^Actions$/ })
				.first()
				.click();
			await page
				.getByRole("menuitem", { name: "Mutation report" })
				.click();
		}
		const generated = page.waitForResponse(
			(res) =>
				res.url().includes("/api/payroll/mutations") &&
				res.request().method() === "POST",
		);
		await page
			.getByRole("dialog")
			.getByRole("button", {
				name: /^(Confirm|OK|Yes|Bevestigen|Ja|Mutation report)$/,
			})
			.last()
			.click();
		expect(
			(await generated).ok(),
			"the mutations endpoint generated the report",
		).toBeTruthy();

		const reports = await list(api, "PayrollMutationReport", { toRunId });
		expect(reports.length, "exactly one report is stored for the run").toBe(
			1,
		);
		const report = reports[0];
		expect(
			report.fromRunId,
			"the report compares with the prior period",
		).toBe(fromRunId);
		expect(
			Array.isArray(report.lines),
			"the report carries per-employee lines",
		).toBe(true);

		await expect(page, "the action routes to the report page").toHaveURL(
			/\/payroll-mutations\/[0-9a-f-]{36}/,
			{ timeout: 30_000 },
		);
	});

	// ConductionNL/humaniq#2091: the action opens the report the endpoint
	// stored (the answer's url names the reportId), not the run's own page.
	test("the action opens the stored report", async ({ page }) => {
		const toRunId = runs[1];
		await open(page, `/payroll-runs/${toRunId}`);
		const action = page
			.getByRole("button", { name: "Mutation report" })
			.first();
		if (await action.isVisible({ timeout: 5_000 }).catch(() => false)) {
			await action.click();
		} else {
			// The header actions overflow into the Actions menu on a narrow page.
			await page
				.getByRole("button", { name: /^Actions$/ })
				.first()
				.click();
			await page
				.getByRole("menuitem", { name: "Mutation report" })
				.click();
		}
		const generated = page.waitForResponse(
			(res) =>
				res.url().includes("/api/payroll/mutations") &&
				res.request().method() === "POST",
		);
		await page
			.getByRole("dialog")
			.getByRole("button", {
				name: /^(Confirm|OK|Yes|Bevestigen|Ja|Mutation report)$/,
			})
			.last()
			.click();
		expect(
			(await generated).ok(),
			"the mutations endpoint generated the report",
		).toBeTruthy();
		// The action navigates away on success, so the answer's body is gone by
		// now; the stored reports for the run say which id the page must show.
		await expect(page, "the action routes to a report page").toHaveURL(
			/\/payroll-mutations\/[0-9a-f-]{36}/,
			{ timeout: 30_000 },
		);
		const shownId = new URL(page.url()).pathname.split("/").pop();
		const reportIds = (
			await list(api, "PayrollMutationReport", { toRunId })
		).map(idOf);
		expect(shownId, "the page is not the run's own id").not.toBe(toRunId);
		expect(
			reportIds,
			"the page shows a report stored for the run",
		).toContain(shownId);
		await expect(
			page.locator("main.app-content").first(),
			"the report page shows the run-level deltas",
		).toContainText("Total wage-cost delta", { timeout: 30_000 });
	});
});
