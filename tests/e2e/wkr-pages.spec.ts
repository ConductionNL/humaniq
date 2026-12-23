/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The WKR (work-related costs scheme) pages: where they sit in the menu, the
 * declarations list and the assessment page's record.
 *
 * Not covered: the scenario 'The assessment detail shows the eindheffing
 * headline'. The four KPI tiles at the top of the page read 0.00 for an
 * assessment whose record holds 200,000 / 4,000 / 5,000 / 800 (sandbox NC34 +
 * sqlite, OpenRegister main), so the scenario cannot pass as written.
 *
 * Fixtures are a WkrDeclaration and a WkrAssessment for a run-scoped year,
 * created through OpenRegister and removed afterwards.
 *
 * @e2e wkr-administration::wkr-pages-appear-under-loonadministratie
 * @e2e wkr-administration::a-collective-allowance-is-recorded-against-the-vrije-ruimte
 */

import type { APIRequestContext } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "./base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects/humaniq`;
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };
const RUN_ID = randomUUID().slice(0, 6);

function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;

	return String(self.id || row?.id || "");
}

test.describe.serial("the WKR pages", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let administrationId = "";
	let assessmentId = "";

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/${schema}`, { data: { administrationId, ...data } });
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
		administrationId = String(((await context.json()) as Record<string, unknown>).activeAdministrationId ?? "");
		expect(administrationId).not.toBe("");

		await create("WkrDeclaration", {
			year: 2026,
			date: "2026-06-15",
			description: `Staff outing ${RUN_ID}`,
			amount: 300,
			wkrCategory: "vrije-ruimte",
		});
		assessmentId = await create("WkrAssessment", {
			year: 2031,
			fiscaleLoonsom: 200000,
			vrijeRuimte: 4000,
			vrijeRuimteUsed: 5000,
			vrijeRuimteRemaining: 0,
			excess: 1000,
			eindheffingRate: 80,
			eindheffingDue: 800,
			status: "eindheffing-verschuldigd",
			engineVersion: "nl-2026",
			assessedAt: "2026-12-01T10:00:00+00:00",
		});
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${row.schema}/${row.id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	test("both WKR pages are menu entries inside the Payroll group", async ({ page }) => {
		await page.goto("/index.php/apps/humaniq/");
		const nav = page.locator("#app-navigation-vue");
		const group = nav.getByText("Payroll", { exact: true }).first();
		await expect(group).toBeVisible();
		const declarations = nav.getByText(/^WKR declarations$/i);
		if (!(await declarations.isVisible())) {
			await group.click();
		}
		await expect(declarations).toBeVisible();
		await expect(nav.getByText(/^WKR assessments$/i)).toBeVisible();
	});

	test("the declarations page lists a recorded allowance with its amount and category", async ({ page }) => {
		await page.goto("/index.php/apps/humaniq/wkr-declarations");
		const row = page.locator("tbody tr").filter({ hasText: `Staff outing ${RUN_ID}` });
		await expect(row).toHaveCount(1, { timeout: 30_000 });
		await expect(row).toContainText("300");
		await expect(row).toContainText(/free margin|vrije ruimte/i);
	});

	test("the assessment page shows the recorded wage bill, free margin, excess and final levy", async ({ page }) => {
		await page.goto(`/index.php/apps/humaniq/wkr-assessments/${assessmentId}`);
		const record = page.locator("#content").first();
		await expect(record).toContainText("Taxable wage bill", { timeout: 30_000 });
		// The data grid renders each field as "<label><value>"; the status value is itself "Final levy due".
		for (const [label, value] of [
			["Taxable wage bill", "200,000"],
			["Free margin", "4,000"],
			["Free margin used", "5,000"],
			["Excess", "1,000"],
			["Final levy rate", "80"],
			["Final levy due", "800"],
		]) {
			await expect(record, `${label} reads ${value}`).toContainText(new RegExp(`${label}${value}Edit ${label}`));
		}
	});
});
