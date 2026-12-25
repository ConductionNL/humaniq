/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Dashboard's "Open obligations" list shows the expiry signals (hr-signals,
 * bhv-organisatie): an expiring emergency-response certification is one row in
 * the same list, not a widget of its own,
 *
 * Fixtures are two run-scoped employees: one with a certification that expires
 * in 5 days (soon enough to sort inside the list's ten visible rows) and one
 * with a certification that expires in a year, created through OpenRegister and
 * removed afterwards.
 *
 * Not covered: "activating the row opens the record". A click on an obligation
 * row (contract or certification) leaves the Dashboard where it is on this
 * instance; the rows carry the employee id as their subject and no record id.
 *
 * @e2e bhv-organisatie::the-dashboard-widget-mirrors-the-existing-contracten-expiry-widget-shape
 */

import type { APIRequestContext, Locator, Page } from "@playwright/test";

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

/** An ISO date `days` from today. */
function inDays(days: number): string {
	const date = new Date();
	date.setUTCDate(date.getUTCDate() + days);

	return date.toISOString().slice(0, 10);
}

test.describe.serial("the Dashboard's open obligations", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let administrationId = "";
	const ids = { employee: "", other: "", soon: "", later: "" };

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/${schema}`, { data: { administrationId, ...data } });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const id = idOf(await response.json());
		expect(id).not.toBe("");
		cleanup.push({ schema, id });

		return id;
	}

	/** The rows of the Open obligations list (the only object table on the Dashboard). */
	function rows(page: Page): Locator {
		return page.getByTestId("cn-object-row");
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

		ids.employee = await create("Employee", { firstName: "Els", lastName: `Signaal ${RUN_ID}`, email: `els.${RUN_ID}@example.invalid`, startDate: "2022-01-01" });
		ids.soon = await create("BhvCertificering", {
			employeeId: ids.employee,
			rol: "ehbo",
			certificaatBehaaldOp: "2024-01-01",
			certificaatGeldigTot: inDays(5),
		});
		ids.other = await create("Employee", { firstName: "Fred", lastName: `Later ${RUN_ID}`, email: `fred.${RUN_ID}@example.invalid`, startDate: "2022-01-01" });
		ids.later = await create("BhvCertificering", {
			employeeId: ids.other,
			rol: "bhv_basis",
			certificaatBehaaldOp: "2025-01-01",
			certificaatGeldigTot: inDays(365),
		});
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${row.schema}/${row.id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	test("a certification expiring in 5 days is a row in the obligations list, one expiring in a year is not", async ({ page }) => {
		await page.goto("/index.php/apps/humaniq/dashboard");
		await expect(page.getByText("Open obligations", { exact: true })).toBeVisible({ timeout: 30_000 });
		// The list names the record type, its employee and its due date.
		const row = rows(page).filter({ hasText: "BhvCertificering" }).filter({ hasText: ids.employee });
		await expect(row).toHaveCount(1, { timeout: 30_000 });
		await expect(row).toContainText("BhvCertificering");
		await expect(row).toContainText(inDays(5));
		await expect(rows(page).filter({ hasText: ids.other })).toHaveCount(0);
	});

	test("the page has no widget of its own for expiring certifications", async ({ page }) => {
		await page.goto("/index.php/apps/humaniq/dashboard");
		await expect(page.getByText("Open obligations", { exact: true })).toBeVisible({ timeout: 30_000 });
		await expect(page.getByText(/expiring (BHV|emergency)/i)).toHaveCount(0);
		await expect(page.getByText(/Aflopende BHV/i)).toHaveCount(0);
	});
});
