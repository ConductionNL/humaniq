/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Shifts, roster assignments and the roster's publish edge, driven in the
 * browser (rostering).
 *
 * A shift is made with the Shifts page's Add Shift form; assignments refer to
 * it and the assignment's own page shows the times the shift put on its date.
 * A later edit of the shift, made on the shift's page, leaves an assignment
 * that was already planned as it was. The roster's page offers Publish and the
 * Working hours check in its header Actions menu; the stored status and the
 * audit trail are read back after Publish.
 *
 * @e2e rostering::a-shift-is-defined-once-and-reused
 * @e2e rostering::a-night-shift-is-expressed-by-endtime-not-after-starttime
 * @e2e rostering::assignment-projects-the-shift-times-onto-its-date
 * @e2e rostering::a-published-plan-is-stable-against-later-shift-edits
 * @e2e rostering::publishing-moves-the-roster-to-gepubliceerd
 * @e2e rostering::an-invented-transition-is-never-offered
 * @e2e rostering::the-roster-detail-drives-publish-and-the-atw-check
 */

import type { APIRequestContext, Locator, Page } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "./base-url.ts";

const NC_URL = resolveBaseURL();
const OR_API = `${NC_URL}/index.php/apps/openregister/api/objects`;
const OR_BASE = `${OR_API}/humaniq`;
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };
const RUN_ID = randomUUID().slice(0, 6);

/** Every item the roster's header Actions menu may carry besides its own actions. */
const CHROME_ITEMS = ["Refresh", "Request a feature", "Report a bug", "Documentation"];

/** Read an object's id out of either payload shape OpenRegister returns. */
function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;

	return String(self.id || row?.id || "");
}

/** One value cell of the page's data card, by its label. */
function cell(page: Page, label: string): Locator {
	return page
		.locator(".cn-object-data-widget__cell")
		.filter({ has: page.locator(".cn-object-data-widget__label", { hasText: new RegExp(`^\\s*${label}\\s*$`) }) })
		.first();
}

/** Open the header Actions menu and return the text of its items. */
async function menuItems(page: Page): Promise<string[]> {
	await page.getByRole("button", { name: "Actions" }).first().click();
	const items = page.getByRole("menuitem");
	await expect(items.first()).toBeVisible();

	return (await items.allInnerTexts()).map((text) => text.trim());
}

test.describe.serial("shifts, roster assignments and publishing a roster", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let administrationId = "";
	let employeeId = "";

	async function create(schema: string, data: Record<string, unknown>): Promise<Record<string, unknown>> {
		const response = await api.post(`${OR_BASE}/${schema}`, { data });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const row = (await response.json()) as Record<string, unknown>;
		cleanup.push({ schema, id: idOf(row) });

		return row;
	}

	async function stored(schema: string, id: string): Promise<Record<string, unknown>> {
		const response = await api.get(`${OR_BASE}/${schema}/${id}`);
		expect(response.ok()).toBeTruthy();

		return (await response.json()) as Record<string, unknown>;
	}

	async function roster(): Promise<string> {
		return idOf(await create("Roster", { period: "2026-W28", status: "concept", administrationId }));
	}

	async function assign(rosterId: string, shiftId: string, date: string): Promise<string> {
		return idOf(await create("RosterAssignment", { rosterId, employeeId, shiftId, date }));
	}

	/** Open an assignment's page and hold the planned times it shows. */
	async function expectPlanned(page: Page, id: string, start: string, end: string, breakMinutes: string): Promise<void> {
		await page.goto(`/index.php/apps/humaniq/roster-assignments/${id}`);
		await expect(cell(page, "Planned start")).toContainText(start, { timeout: 30_000 });
		await expect(cell(page, "Planned end")).toContainText(end);
		await expect(cell(page, "Planned break minutes")).toContainText(breakMinutes);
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

		employeeId = idOf(await create("Employee", {
			firstName: "Ingeroosterd",
			lastName: `Fixture ${RUN_ID}`,
			email: `rooster.${RUN_ID}@example.invalid`,
			startDate: "2022-01-01",
			administrationId,
		}));
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${row.schema}/${row.id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	// @e2e rostering::a-shift-is-defined-once-and-reused
	// @e2e rostering::assignment-projects-the-shift-times-onto-its-date
	test("a shift made with Add Shift supplies the times and break of every assignment that refers to it", async ({ page }) => {
		const name = `Vroege dienst ${RUN_ID}`;
		await page.goto("/index.php/apps/humaniq/shifts");
		await page.getByRole("button", { name: "Add Shift" }).click();
		const form = page.getByRole("dialog").filter({ has: page.locator('[data-cn-field="startTime"]') });
		await expect(form).toBeVisible({ timeout: 20_000 });
		await form.locator('[data-cn-field="name"] input').fill(name);
		await form.locator('[data-cn-field="startTime"] input').fill("07:00");
		await form.locator('[data-cn-field="endTime"] input').fill("15:30");
		await form.locator('[data-cn-field="breakMinutes"] input').fill("30");
		await form.getByRole("button", { name: /^\s*Create\s*$/ }).click();
		await expect(form).toBeHidden({ timeout: 20_000 });

		// One shift object holds the times.
		const found = await api.get(`${OR_BASE}/Shift?name=${encodeURIComponent(name)}`);
		const shifts = ((await found.json()) as { results?: Array<Record<string, unknown>> }).results ?? [];
		expect(shifts).toHaveLength(1);
		const shiftId = idOf(shifts[0]);
		cleanup.push({ schema: "Shift", id: shiftId });
		expect(shifts[0]).toMatchObject({ startTime: "07:00", endTime: "15:30", breakMinutes: 30 });

		const rosterId = await roster();
		const monday = await assign(rosterId, shiftId, "2026-07-13");
		const tuesday = await assign(rosterId, shiftId, "2026-07-14");

		// Each assignment shows that shift's times on its own date, and names the shift.
		await expectPlanned(page, monday, "07/13/2026, 07:00:00 AM", "07/13/2026, 03:30:00 PM", "30");
		await expect(page.locator(".cn-widget-wrapper", { hasText: "Related" }).getByText(name)).toBeVisible({ timeout: 20_000 });
		await expectPlanned(page, tuesday, "07/14/2026, 07:00:00 AM", "07/14/2026, 03:30:00 PM", "30");

		const row = await stored("RosterAssignment", monday);
		expect(row).toMatchObject({ shiftId, plannedStart: expect.stringMatching(/^2026-07-13T07:00:00/), plannedEnd: expect.stringMatching(/^2026-07-13T15:30:00/), plannedBreakMinutes: 30 });
		expect(row).not.toHaveProperty("startTime");
	});

	// @e2e rostering::a-night-shift-is-expressed-by-endtime-not-after-starttime
	test("a night shift from 22:00 to 06:00 ends on the next calendar day on the assignment's page", async ({ page }) => {
		const shiftId = idOf(await create("Shift", { name: `Nachtdienst ${RUN_ID}`, startTime: "22:00", endTime: "06:00", breakMinutes: 45, active: true }));
		const id = await assign(await roster(), shiftId, "2026-07-13");

		await expectPlanned(page, id, "07/13/2026, 10:00:00 PM", "07/14/2026, 06:00:00 AM", "45");
		await expect(cell(page, "Date")).toContainText("07/13/2026");
	});

	// @e2e rostering::a-published-plan-is-stable-against-later-shift-edits
	test("editing the shift on its page leaves a planned assignment's times as they were", async ({ page }) => {
		const name = `Late dienst ${RUN_ID}`;
		const shiftId = idOf(await create("Shift", { name, startTime: "14:00", endTime: "22:00", breakMinutes: 30, active: true }));
		const rosterId = await roster();
		const id = await assign(rosterId, shiftId, "2026-07-15");
		const published = await api.post(`${OR_API}/${rosterId}/transition`, { data: { action: "publiceren" } });
		expect(published.ok(), await published.text()).toBeTruthy();

		await page.goto(`/index.php/apps/humaniq/shifts/${shiftId}`);
		await expect(cell(page, "Start time")).toContainText("14:00", { timeout: 30_000 });
		await page.getByRole("button", { name: /^\s*Edit\s*$/ }).first().click();
		const form = page.getByRole("dialog").filter({ has: page.locator('[data-cn-field="startTime"]') });
		await expect(form).toBeVisible({ timeout: 20_000 });
		await form.locator('[data-cn-field="startTime"] input').fill("15:00");
		await form.locator('[data-cn-field="endTime"] input').fill("23:00");
		await form.getByRole("button", { name: /^\s*(Save|Update)\s*$/ }).click();
		await expect(form).toBeHidden({ timeout: 20_000 });
		await expect.poll(async () => (await stored("Shift", shiftId)).startTime, { timeout: 20_000 }).toBe("15:00");

		await expectPlanned(page, id, "07/15/2026, 02:00:00 PM", "07/15/2026, 10:00:00 PM", "30");
		expect(await stored("RosterAssignment", id)).toMatchObject({ plannedStart: expect.stringMatching(/^2026-07-15T14:00:00/), plannedEnd: expect.stringMatching(/^2026-07-15T22:00:00/) });
	});

	// @e2e rostering::publishing-moves-the-roster-to-gepubliceerd
	// @e2e rostering::an-invented-transition-is-never-offered
	test("Publish moves a draft roster to published and back only through Withdraw, and the audit trail records it", async ({ page }) => {
		const rosterId = await roster();
		await page.goto(`/index.php/apps/humaniq/rosters/${rosterId}`);
		await expect(cell(page, "Status")).toContainText("Draft", { timeout: 30_000 });

		// Draft: Publish and the working hours check, nothing else of the roster's own.
		let own = (await menuItems(page)).filter((text) => !CHROME_ITEMS.includes(text));
		expect(own.sort()).toEqual(["Publish", "Working hours check"]);
		await page.getByRole("menuitem", { name: "Publish" }).click();

		await expect.poll(async () => (await stored("Roster", rosterId)).status, { timeout: 20_000 }).toBe("gepubliceerd");
		await expect(cell(page, "Status")).toContainText("Published", { timeout: 20_000 });

		const trail = await api.get(`${OR_BASE}/Roster/${rosterId}/audit-trails`);
		expect(trail.ok()).toBeTruthy();
		const entries = ((await trail.json()) as { results?: Array<Record<string, unknown>> }).results ?? [];
		const update = entries.find((entry) => entry.action === "update" && JSON.stringify(entry.changed ?? {}).includes("gepubliceerd"));
		expect(update, `an audit entry records the move to gepubliceerd: ${JSON.stringify(entries.map((e) => e.action))}`).toBeTruthy();

		// Published: Withdraw is the only edge; no approval or other invented step.
		await page.reload();
		await expect(cell(page, "Status")).toContainText("Published", { timeout: 30_000 });
		own = (await menuItems(page)).filter((text) => !CHROME_ITEMS.includes(text));
		expect(own.sort()).toEqual(["Withdraw", "Working hours check"]);
		await page.getByRole("menuitem", { name: "Withdraw" }).click();
		await expect.poll(async () => (await stored("Roster", rosterId)).status, { timeout: 20_000 }).toBe("concept");
	});

	// @e2e rostering::the-roster-detail-drives-publish-and-the-atw-check
	test("a draft roster's page offers Publish, runs the working hours check and lists its own assignments", async ({ page }) => {
		const shiftId = idOf(await create("Shift", { name: `Dagdienst ${RUN_ID}`, startTime: "08:00", endTime: "16:30", breakMinutes: 30, active: true }));
		const rosterId = await roster();
		const other = await roster();
		await assign(rosterId, shiftId, "2026-07-20");
		await assign(rosterId, shiftId, "2026-07-21");
		await assign(other, shiftId, "2026-07-22");

		await page.goto(`/index.php/apps/humaniq/rosters/${rosterId}`);
		await expect(cell(page, "Status")).toContainText("Draft", { timeout: 30_000 });

		// The assignments card lists this roster's two assignments, not the other roster's.
		const card = page.locator(".cn-widget-wrapper").filter({
			has: page.locator(".cn-widget-wrapper__title", { hasText: /^\s*Roster assignments\s*$/ }),
		}).first();
		await expect(card.locator("tbody tr")).toHaveCount(2, { timeout: 30_000 });
		await expect(card).toContainText("July 20");
		await expect(card).toContainText("July 21");
		await expect(card).not.toContainText("July 22");
		// Each row names the employee and the shift, not their ids.
		await expect(card.locator("tbody tr").first()).toContainText(`Ingeroosterd Fixture ${RUN_ID}`, { timeout: 20_000 });
		await expect(card.locator("tbody tr").first()).toContainText(`Dagdienst ${RUN_ID}`);

		// The working hours check posts this roster's id and says it is done.
		const items = await menuItems(page);
		expect(items).toContain("Publish");
		const posted = page.waitForRequest((req) => req.url().includes("/apps/humaniq/api/roster/check") && req.method() === "POST");
		await page.getByRole("menuitem", { name: "Working hours check" }).click();
		const confirm = page.getByRole("dialog").filter({ hasText: /Working hours check/ }).last();
		const confirmButton = confirm.getByRole("button", { name: /^\s*(Confirm|Yes|Run|OK|Continue|Working hours check)\s*$/ });
		if (await confirmButton.count()) {
			await confirmButton.first().click();
		}
		const call = await posted;
		expect(JSON.stringify(call.postDataJSON() ?? {})).toContain(rosterId);
		expect((await call.response())?.status()).toBe(200);
		await expect(page.getByText("Working hours check completed. Review the outcome per roster assignment.", { exact: true })).toBeVisible({ timeout: 20_000 });
	});
});
