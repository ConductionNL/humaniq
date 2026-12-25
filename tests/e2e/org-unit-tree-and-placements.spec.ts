/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The organisation tree read on its pages (org-chart-basic): a unit's page
 * lists its child units, each row opening that unit, and an employee's page
 * lists where they are placed with the role and the start date.
 *
 * The scenarios name the demo hierarchy (Directie with Consultancy and
 * Backoffice, Jansen placed in Consultancy); the run builds the same shape
 * under its own names, so the test does not depend on demo data. A unit that
 * is not a child of Directie is made as the control.
 *
 * @e2e org-chart-basic::unit-detail-shows-children-and-placements
 * @e2e org-chart-basic::employee-page-lists-placements
 */

import type { APIRequestContext, Locator, Page } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "./base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects/humaniq`;
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };
const RUN_ID = randomUUID().slice(0, 6);

/** Read an object's id out of either payload shape OpenRegister returns. */
function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;

	return String(self.id || row?.id || "");
}

/**
 * A widget of the detail page by its title. Lower widgets are drawn only when
 * they come near the view, so scroll until the card is there.
 */
async function widget(page: Page, title: string): Promise<Locator> {
	const card = page.locator(".cn-widget-wrapper").filter({
		has: page.locator(".cn-widget-wrapper__title", { hasText: new RegExp(`^\\s*${title}\\s*$`) }),
	}).first();
	for (let i = 0; i < 20 && !(await card.isVisible()); i++) {
		await page.mouse.move(700, 500);
		await page.mouse.wheel(0, 800);
		await page.waitForTimeout(400);
	}
	await card.scrollIntoViewIfNeeded();
	await expect(card).toBeVisible({ timeout: 30_000 });

	return card;
}

/** The rows of an object-list card. */
function rows(card: Locator): Locator {
	return card.locator("tbody tr, [data-testid='cn-object-row']");
}

test.describe.serial("the organisation tree on its pages", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let administrationId = "";
	const ids = { directie: "", consultancy: "", backoffice: "", elsewhere: "", jansen: "" };
	const names = {
		directie: `Directie ${RUN_ID}`,
		consultancy: `Consultancy ${RUN_ID}`,
		backoffice: `Backoffice ${RUN_ID}`,
		elsewhere: `Elders ${RUN_ID}`,
	};

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/${schema}`, { data: { administrationId, ...data } });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const id = idOf(await response.json());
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

		ids.directie = await create("OrgUnit", { name: names.directie, type: "afdeling", active: true });
		ids.consultancy = await create("OrgUnit", { name: names.consultancy, type: "team", parentUnitId: ids.directie, active: true });
		ids.backoffice = await create("OrgUnit", { name: names.backoffice, type: "team", parentUnitId: ids.directie, active: true });
		ids.elsewhere = await create("OrgUnit", { name: names.elsewhere, type: "team", active: true });
		ids.jansen = await create("Employee", {
			firstName: "Piet",
			lastName: `Jansen ${RUN_ID}`,
			email: `jansen.${RUN_ID}@example.invalid`,
			startDate: "2021-03-01",
		});
		await create("OrgAssignment", { employeeId: ids.jansen, orgUnitId: ids.consultancy, role: `Senior consultant ${RUN_ID}`, startDate: "2024-02-01" });
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${row.schema}/${row.id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	// @e2e org-chart-basic::unit-detail-shows-children-and-placements
	test("Directie's page lists Consultancy and Backoffice as child units, and a row opens that unit", async ({ page }) => {
		await page.goto(`/index.php/apps/humaniq/org-units/${ids.directie}`);
		const card = await widget(page, "Child units");

		await expect(rows(card)).toHaveCount(2, { timeout: 30_000 });
		await expect(rows(card).nth(0)).toContainText(names.backoffice);
		await expect(rows(card).nth(1)).toContainText(names.consultancy);
		await expect(card).not.toContainText(names.elsewhere);

		await rows(card).filter({ hasText: names.consultancy }).click();
		await expect(page).toHaveURL(new RegExp(`/org-units/${ids.consultancy}$`), { timeout: 20_000 });

		// Consultancy's own page shows Jansen placed there.
		const placed = await widget(page, "Assignments");
		const jansen = rows(placed).filter({ hasText: `Senior consultant ${RUN_ID}` });
		await expect(jansen).toHaveCount(1, { timeout: 30_000 });
		await expect(jansen).toContainText(`Piet Jansen ${RUN_ID}`, { timeout: 20_000 });
	});

	// @e2e org-chart-basic::employee-page-lists-placements
	test("Jansen's page lists the Consultancy placement with its role and start date", async ({ page }) => {
		await page.goto(`/index.php/apps/humaniq/employees/${ids.jansen}`);
		const card = await widget(page, "Assignments");
		const row = rows(card).filter({ hasText: `Senior consultant ${RUN_ID}` });

		await expect(row).toHaveCount(1, { timeout: 30_000 });
		await expect(row).toContainText(names.consultancy, { timeout: 20_000 });
		await expect(row).toContainText("February 2024");
	});
});
