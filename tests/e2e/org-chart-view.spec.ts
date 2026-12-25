/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The organisation chart page (org-chart-view): an employee opens
 * `Organogram`, sees the units with their manager and headcount, expands down
 * to a team and switches to the drawn chart; an HR adviser reads the chart on
 * a past date and sees a mover in the team they were in then.
 *
 * The run builds its own hierarchy under its own names, so nothing depends on
 * demo data. A mover is made as the control for the date scenario: placed in
 * the old team until a month ago and in the new team since.
 *
 * @e2e org-chart-view::an-employee-finds-where-a-team-sits
 * @e2e org-chart-view::the-chart-on-a-past-date
 */

import type { APIRequestContext, Locator, Page } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "./base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects/humaniq`;
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };
const RUN_ID = randomUUID().slice(0, 6);

/** A calendar date `months` months from today, as YYYY-MM-DD. */
function monthsFromToday(months: number): string {
	const date = new Date();
	date.setUTCMonth(date.getUTCMonth() + months);

	return date.toISOString().slice(0, 10);
}

/** Read an object's id out of either payload shape OpenRegister returns. */
function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;

	return String(self.id || row?.id || "");
}

/** The label of a unit in the tree, by the name it is drawn with. */
function unitLabel(page: Page, name: string): Locator {
	return page.locator('[data-testid="cn-tree-view"]').getByText(name, { exact: true }).first();
}

/** Open every collapsed branch of the tree, so each unit is shown. */
async function expandAll(page: Page): Promise<void> {
	const toggles = page.locator('[data-testid="cn-tree-view"] button.cn-tree-node__toggle[aria-label="Expand"]');
	for (let i = 0; i < 30 && (await toggles.count()) > 0; i++) {
		await toggles.first().click();
	}
}

test.describe.serial("the organisation chart", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let administrationId = "";
	const names = {
		directie: `Directie ${RUN_ID}`,
		oldTeam: `Oud team ${RUN_ID}`,
		newTeam: `Nieuw team ${RUN_ID}`,
		manager: `Manager ${RUN_ID}`,
		mover: `Verhuizer ${RUN_ID}`,
	};
	const ids = { directie: "", oldTeam: "", newTeam: "", manager: "", mover: "" };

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

		ids.manager = await create("Employee", {
			firstName: "Mia",
			lastName: names.manager,
			email: `manager.${RUN_ID}@example.invalid`,
			startDate: "2019-01-01",
		});
		ids.mover = await create("Employee", {
			firstName: "Piet",
			lastName: names.mover,
			email: `mover.${RUN_ID}@example.invalid`,
			startDate: "2021-03-01",
		});
		ids.directie = await create("OrgUnit", { name: names.directie, type: "afdeling", active: true, managerId: ids.manager });
		ids.oldTeam = await create("OrgUnit", { name: names.oldTeam, type: "team", parentUnitId: ids.directie, active: true });
		ids.newTeam = await create("OrgUnit", { name: names.newTeam, type: "team", parentUnitId: ids.directie, active: true });
		await create("OrgAssignment", {
			employeeId: ids.mover,
			orgUnitId: ids.oldTeam,
			role: `Adviseur ${RUN_ID}`,
			startDate: "2024-01-01",
			endDate: monthsFromToday(-1),
		});
		await create("OrgAssignment", {
			employeeId: ids.mover,
			orgUnitId: ids.newTeam,
			role: `Adviseur ${RUN_ID}`,
			startDate: monthsFromToday(-1),
		});
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${row.schema}/${row.id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	// @e2e org-chart-view::an-employee-finds-where-a-team-sits
	test("the directorate shows its manager and headcount, expands to a team, and the drawn chart shows the same tree", async ({ page }) => {
		await page.goto("/index.php/apps/humaniq/org/chart");

		await expect(unitLabel(page, names.directie)).toBeVisible({ timeout: 30_000 });

		// Selecting the directorate names its manager and how many people sit in it.
		await unitLabel(page, names.directie).click();
		const unit = page.getByRole("region", { name: names.directie });
		await expect(unit).toContainText(`Mia ${names.manager}`, { timeout: 20_000 });
		await expect(unit).toContainText(/People placed:\s*\d+/);

		// Expanding it reveals both teams beneath it.
		await expandAll(page);
		await expect(unitLabel(page, names.oldTeam)).toBeVisible({ timeout: 20_000 });
		await expect(unitLabel(page, names.newTeam)).toBeVisible();

		// The drawn chart carries the same units.
		await page.getByText("Drawn chart", { exact: true }).click();
		const graph = page.getByLabel("Organisation chart").last();
		await expect(graph).toBeVisible({ timeout: 20_000 });
		await expect(graph).toContainText(names.directie);
		await expect(graph).toContainText(names.oldTeam);
		await expect(graph).toContainText(names.newTeam);
	});

	// @e2e org-chart-view::the-chart-on-a-past-date
	test("on a date two months ago the mover is shown in the old team, today in the new one", async ({ page }) => {
		await page.goto("/index.php/apps/humaniq/org/chart");
		await expect(unitLabel(page, names.directie)).toBeVisible({ timeout: 30_000 });

		await page.getByText("Show people", { exact: true }).click();
		await expandAll(page);

		// Today: the new team holds the mover, the old team does not.
		await unitLabel(page, names.newTeam).click();
		await expect(page.getByRole("region", { name: names.newTeam })).toContainText(names.mover, { timeout: 20_000 });
		await unitLabel(page, names.oldTeam).click();
		await expect(page.getByRole("region", { name: names.oldTeam })).not.toContainText(names.mover);

		// Two months ago: the other way round.
		await page.getByLabel("On date").fill(monthsFromToday(-2));
		await page.getByLabel("On date").press("Tab");
		await expect(unitLabel(page, names.directie)).toBeVisible({ timeout: 20_000 });
		await expandAll(page);
		await unitLabel(page, names.oldTeam).click();
		await expect(page.getByRole("region", { name: names.oldTeam })).toContainText(names.mover, { timeout: 20_000 });
		await unitLabel(page, names.newTeam).click();
		await expect(page.getByRole("region", { name: names.newTeam })).not.toContainText(names.mover);
	});
});
