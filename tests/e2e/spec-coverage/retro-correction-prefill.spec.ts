/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * "Book retro correction" on a sealed payroll run opens the create form with the
 * run and its period already filled in, and saving it stores a draft correction
 * against that run. Fixtures are written through OpenRegister under a run-scoped
 * period and removed afterwards; the form is read off the page.
 *
 * @e2e retro-adjustments::the-payrollrundetail-action-books-a-correction-against-the-sealed-run
 */

import type { APIRequestContext } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "../base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects/humaniq`;
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };
const PERIOD = "2026-05";

function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;

	return String(self.id || row?.id || "");
}

test.describe.serial("book a retro correction from the sealed run", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let runId = "";
	const REF = `retro-${Date.now().toString(36)}`;

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/${schema}`, { data });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const id = idOf(await response.json());
		expect(id).not.toBe("");
		cleanup.push({ schema, id });

		return id;
	}

	test.beforeAll(async () => {
		api = await request.newContext({
			extraHTTPHeaders: HEADERS,
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
		});
		const context = await api.get(`${NC_URL}/index.php/apps/humaniq/api/administration/context`);
		expect(context.ok()).toBeTruthy();
		const administrationId = String(((await context.json()) as Record<string, unknown>).activeAdministrationId ?? "");
		expect(administrationId).not.toBe("");

		runId = await create("PayrollRun", { period: PERIOD, administrationId, status: "approved" });
		await create("Employee", {
			firstName: "Correctie",
			lastName: `Retro ${REF}`,
			email: `${REF}@example.invalid`,
			startDate: "2022-01-01",
			administrationId,
		});
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${row.schema}/${row.id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	test("the form opens with the run and its period filled in, and saving books a draft against the run", async ({ page }) => {
		await page.goto(`/index.php/apps/humaniq/payroll-runs/${runId}`);
		await page.getByRole("button", { name: "Actions" }).first().click();
		await page.getByRole("menuitem").filter({ hasText: /^\s*Book retro correction\s*$/ }).click();

		const dialog = page.getByRole("dialog");
		await expect(dialog).toBeVisible({ timeout: 30_000 });
		await expect(dialog.getByRole("textbox", { name: "Original period" })).toHaveValue(PERIOD);
		await expect(dialog).not.toContainText(/Original payroll run ID, Original period/);

		const employee = dialog.getByRole("combobox", { name: "Employee ID" });
		await employee.click();
		await employee.fill(`Retro ${REF}`);
		await page.getByRole("option").filter({ hasText: `Retro ${REF}` }).first().click();
		await dialog.getByRole("textbox", { name: "Correction ref" }).fill(REF);
		await dialog.getByRole("button", { name: "Create" }).click();

		await expect(page).toHaveURL(/payroll-adjustments\//, { timeout: 30_000 });
		const found = await api.get(`${OR_BASE}/PayrollAdjustment?correctionRef=${REF}`);
		expect(found.ok()).toBeTruthy();
		const rows = (((await found.json()) as Record<string, unknown>).results ?? []) as Array<Record<string, unknown>>;
		expect(rows).toHaveLength(1);
		cleanup.push({ schema: "PayrollAdjustment", id: idOf(rows[0]) });
		expect(rows[0].originalPayrollRunId).toBe(runId);
		expect(rows[0].status).toBe("draft");
	});
});
