/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The emergency-response (BHV) certifications page, read in the browser.
 *
 * The page lists who is certified, filterable by organisational unit and role.
 * It states facts only: no coverage ratio, no red/green adequacy verdict
 * (Working Conditions Act art. 15 sets no fixed number). Fixtures are two
 * run-scoped organisational units, two employees and three certifications,
 * created through OpenRegister and removed afterwards.
 *
 * @e2e bhv-organisatie::certifications-can-be-viewed-grouped-by-orgunit
 * @e2e bhv-organisatie::the-bhv-pages-present-certified-personnel-not-a-computed-adequacy-verdict
 */

import type { APIRequestContext, Locator, Page } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "./base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects/humaniq`;
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };
const RUN_ID = randomUUID().slice(0, 6);
const PAGE = "/index.php/apps/humaniq/bhv-certificeringen";

/** Read an object's id out of either payload shape OpenRegister returns. */
function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;

	return String(self.id || row?.id || "");
}

test.describe.serial("the emergency-response certifications page", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let administrationId = "";
	const ids = { north: "", south: "", anna: "", bram: "", annaFirstAid: "", annaBasic: "", bramFirstAid: "" };
	const names = { north: `Noord ${RUN_ID}`, south: `Zuid ${RUN_ID}` };

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/${schema}`, { data: { administrationId, ...data } });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const id = idOf(await response.json());
		expect(id).not.toBe("");
		cleanup.push({ schema, id });

		return id;
	}

	/** The table rows that belong to this run's certifications, by their org unit id prefix. */
	function runRows(page: Page): Locator {
		return page.locator("tbody tr").filter({ hasText: /./ });
	}

	test.beforeAll(async () => {
		api = await request.newContext({
			extraHTTPHeaders: HEADERS,
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
		});
		const context = await api.get(`${NC_URL}/index.php/apps/humaniq/api/administration/context`);
		expect(context.ok()).toBeTruthy();
		administrationId = String(((await context.json()) as Record<string, unknown>).activeAdministrationId ?? "");
		expect(administrationId, "the admin has an active administration").not.toBe("");

		ids.north = await create("OrgUnit", { name: names.north, type: "team", active: true });
		ids.south = await create("OrgUnit", { name: names.south, type: "team", active: true });
		ids.anna = await create("Employee", { firstName: "Anna", lastName: `Bhv ${RUN_ID}`, email: `anna.${RUN_ID}@example.invalid`, startDate: "2022-01-01" });
		ids.bram = await create("Employee", { firstName: "Bram", lastName: `Bhv ${RUN_ID}`, email: `bram.${RUN_ID}@example.invalid`, startDate: "2022-01-01" });
		ids.annaFirstAid = await create("BhvCertificering", {
			employeeId: ids.anna,
			rol: "ehbo",
			certificaatBehaaldOp: "2025-03-01",
			certificaatGeldigTot: "2027-03-01",
			orgUnitId: ids.north,
		});
		ids.annaBasic = await create("BhvCertificering", {
			employeeId: ids.anna,
			rol: "bhv_basis",
			certificaatBehaaldOp: "2025-03-01",
			certificaatGeldigTot: "2027-04-01",
			orgUnitId: ids.north,
		});
		ids.bramFirstAid = await create("BhvCertificering", {
			employeeId: ids.bram,
			rol: "ehbo",
			certificaatBehaaldOp: "2025-05-01",
			certificaatGeldigTot: "2027-05-01",
			orgUnitId: ids.south,
		});
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${row.schema}/${row.id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	test("the certifications page is a menu entry under Leave & absence and opens the list", async ({ page }) => {
		await page.goto("/index.php/apps/humaniq/");
		const nav = page.locator("#app-navigation-vue");
		const group = nav.getByText("Leave & absence", { exact: true }).first();
		await expect(group).toBeVisible();
		const entry = nav.getByText("Emergency response certifications", { exact: true });
		if (!(await entry.isVisible())) {
			await group.click();
		}
		await expect(entry).toBeVisible();

		await entry.click();
		await expect(page).toHaveURL(/\/bhv-certificeringen$/);
		await expect(page.getByRole("button", { name: "Add BHV certification" })).toBeVisible();
		// The entry sits inside the group, which stays one of the top-level menus.
		await expect(nav.getByText("Emergency response certifications", { exact: true })).toHaveCount(1);
	});

	// @e2e bhv-organisatie::the-bhv-pages-present-certified-personnel-not-a-computed-adequacy-verdict
	test("the list shows role and validity per certification and no adequacy verdict", async ({ page }) => {
		await page.goto(PAGE);
		await expect(page.getByRole("columnheader", { name: /Role/ })).toBeVisible();
		await expect(page.getByRole("columnheader", { name: /Certificate valid until/ })).toBeVisible();
		await expect(runRows(page).filter({ hasText: "First aid" }).first()).toBeVisible({ timeout: 30_000 });
		await expect(runRows(page).filter({ hasText: "Emergency responder (basic)" }).first()).toBeVisible();

		const table = (await page.locator("table").first().innerText()).toLowerCase();
		for (const verdict of ["coverage", "adequate", "sufficient", "insufficient", "shortage", "ratio", "%"]) {
			expect(table, `no "${verdict}" verdict in the table`).not.toContain(verdict);
		}
		await expect(page.locator("tbody .cn-status-badge--error, tbody .cn-status-badge--success")).toHaveCount(0);
	});

	test("filtering by role shows only certifications of that role", async ({ page }) => {
		await page.goto(PAGE);
		// Count once the list has loaded: right after goto the table is still empty.
		await expect.poll(async () => runRows(page).count(), { timeout: 30_000 }).toBeGreaterThanOrEqual(3);
		const before = await runRows(page).count();

		await page.locator("th", { hasText: "Role" }).locator("button").last().click();
		await page.getByRole("checkbox", { name: "Emergency responder (basic)" }).check();
		await page.getByRole("button", { name: "Apply" }).click();

		await expect(page.getByText(/^Showing \d+ of \d+/)).toBeVisible();
		const rows = runRows(page);
		await expect.poll(async () => rows.filter({ hasText: "First aid" }).count(), { timeout: 20_000 }).toBe(0);
		await expect(rows.filter({ hasText: "Emergency responder (basic)" }).first()).toBeVisible();
		expect(await rows.count()).toBeLessThan(before);
	});

	// @e2e bhv-organisatie::certifications-can-be-viewed-grouped-by-orgunit
	test("filtering by organisational unit shows only that unit's certifications", async ({ page }) => {
		await page.goto(PAGE);
		await expect(runRows(page).first()).toBeVisible({ timeout: 30_000 });
		await page.locator("th", { hasText: "Organis" }).locator("button").last().click();
		const popover = page.locator(".v-popper__popper--shown, [role=dialog]").last();
		await expect(popover).toContainText("Filter");
		await popover.getByText(names.north, { exact: false }).first().click();
		await popover.getByRole("button", { name: "Apply" }).click();

		// Anna holds two certifications in the north unit; Bram's is in the south unit.
		await expect.poll(async () => runRows(page).count(), { timeout: 20_000 }).toBe(2);
		await expect(page.getByText(/^Showing 2 of 2/)).toBeVisible();
	});
});
