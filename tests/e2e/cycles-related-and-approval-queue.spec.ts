/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A review cycle walked on its detail page, the Related widget on a timesheet
 * and an expense claim, and the timesheet approval queue's default filter,
 * read in the browser.
 *
 * Fixtures are written through OpenRegister under a run-scoped name and removed
 * afterwards; every THEN is read off the page, the lifecycle also off the
 * stored record.
 *
 * @e2e performance-review-cycles::cycle-walks-open-and-close
 * @e2e performance-review-cycles::detail-page-walks-the-cycle-workflow
 * @e2e humaniq-employee-relations::the-related-widget-lists-the-employee-on-a-timesheet-detail-page
 * @e2e humaniq-employee-relations::the-related-widget-lists-the-employee-on-an-expense-detail-page
 * @e2e humaniq-timesheet-approval::the-approval-queue-lists-pending-timesheets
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

/** Read an object's id out of either payload shape OpenRegister returns. */
function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;

	return String(self.id || row?.id || "");
}

/** A menu item whose whole text is exactly `label`. */
function item(items: Locator, label: string): Locator {
	return items.filter({ hasText: new RegExp(`^\\s*${label}\\s*$`) });
}

/** A widget of the detail page by its title, scrolled into view. */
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

test.describe.serial("review cycles, related employees and the approval queue", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let administrationId = "";
	let employeeId = "";
	const lastName = `Relatie ${RUN_ID}`;

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/${schema}`, { data });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const id = idOf(await response.json());
		expect(id).not.toBe("");
		cleanup.push({ schema, id });

		return id;
	}

	async function storedStatus(schema: string, id: string): Promise<string> {
		const response = await api.get(`${OR_BASE}/${schema}/${id}`);
		expect(response.ok()).toBeTruthy();

		return String(((await response.json()) as Record<string, unknown>).status ?? "");
	}

	async function transition(id: string, action: string): Promise<void> {
		const moved = await api.post(`${OR_API}/${id}/transition`, { data: { action } });
		expect(moved.ok(), `${action} must land: ${await moved.text()}`).toBeTruthy();
	}

	/** The Status value in the first data card that carries one. */
	function status(page: Page): Locator {
		return page
			.locator(".cn-object-data-widget__cell")
			.filter({ has: page.locator(".cn-object-data-widget__label", { hasText: /^\s*Status\s*$/ }) })
			.first();
	}

	async function actionsMenu(page: Page): Promise<Locator> {
		await page.getByRole("button", { name: "Actions" }).first().click();
		const items = page.getByRole("menuitem");
		await expect(items.first()).toBeVisible();

		return items;
	}

	/**
	 * Press one lifecycle item and wait until OpenRegister stores the new status.
	 * A press the server answers with "Transition failed" (a busy database on a
	 * small instance) is pressed again, the way a person would.
	 */
	async function press(page: Page, schema: string, id: string, label: string, to: string): Promise<void> {
		await expect(async () => {
			const items = await actionsMenu(page);
			await item(items, label).click();
			await expect.poll(() => storedStatus(schema, id), { timeout: 8_000 }).toBe(to);
		}).toPass({ timeout: 60_000, intervals: [500] });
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

		employeeId = await create("Employee", {
			firstName: "Verbonden",
			lastName,
			email: `verbonden.${RUN_ID}@example.invalid`,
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

	// @e2e performance-review-cycles::cycle-walks-open-and-close
	// @e2e performance-review-cycles::detail-page-walks-the-cycle-workflow
	test("Open then Close walk a cycle to gesloten, and the Reviews in this cycle list shows its review", async ({ page }) => {
		const cycleId = await create("ReviewCycle", {
			name: `Jaargesprekken ${RUN_ID}`,
			year: 2026,
			type: "jaargesprek",
			status: "concept",
			administrationId,
		});
		await create("PerformanceReview", {
			employeeId,
			cycleId,
			status: "concept",
			rating: "goed",
			afspraken: `Afspraak ${RUN_ID}`,
			administrationId,
		});

		await page.goto(`/index.php/apps/humaniq/review-cycles/${cycleId}`);
		await expect(status(page)).toContainText(/Concept|Draft/i, { timeout: 30_000 });

		// From concept only Open is offered.
		const items = await actionsMenu(page);
		await expect(item(items, "Open")).toHaveCount(1);
		await expect(item(items, "Close")).toHaveCount(0);
		await page.keyboard.press("Escape");

		await press(page, "ReviewCycle", cycleId, "Open", "open");
		await page.reload();
		await expect(status(page)).toContainText(/Open/i, { timeout: 30_000 });

		// The review that references this cycle is listed on the page.
		const reviews = await widget(page, "Reviews in this cycle");
		await expect(reviews.locator("tr, [data-testid='cn-object-row']").filter({ hasText: /Draft|Concept/i })).toHaveCount(1, {
			timeout: 30_000,
		});

		// Open: Close is offered, Open is not.
		await page.evaluate(() => window.scrollTo(0, 0));
		const open = await actionsMenu(page);
		await expect(item(open, "Open")).toHaveCount(0);
		await expect(item(open, "Close")).toHaveCount(1);
		await page.keyboard.press("Escape");

		await press(page, "ReviewCycle", cycleId, "Close", "gesloten");
		await page.reload();
		await expect(status(page)).toContainText(/Gesloten|Closed/i, { timeout: 30_000 });

		// Terminal: neither action is offered any more.
		const after = page.getByRole("button", { name: "Actions" });
		if ((await after.count()) > 0) {
			await after.first().click();
			await expect(item(page.getByRole("menuitem"), "Open")).toHaveCount(0);
			await expect(item(page.getByRole("menuitem"), "Close")).toHaveCount(0);
			await page.keyboard.press("Escape");
		}
		expect(await storedStatus("ReviewCycle", cycleId)).toBe("gesloten");
	});

	// @e2e humaniq-employee-relations::the-related-widget-lists-the-employee-on-a-timesheet-detail-page
	test("a timesheet's Related widget lists its employee, not an empty state", async ({ page }) => {
		const id = await create("Timesheet", { employeeId, period: "2027-03", administrationId });

		await page.goto(`/index.php/apps/humaniq/timesheets/${id}`);
		const card = await widget(page, "Related");
		await expect(card).toContainText(lastName, { timeout: 30_000 });
		await expect(card).not.toContainText(/no related objects/i);
	});

	// @e2e humaniq-employee-relations::the-related-widget-lists-the-employee-on-an-expense-detail-page
	test("an expense claim's Related widget lists its employee, not an empty state", async ({ page }) => {
		const id = await create("Expense", {
			employeeId,
			title: `Declaratie ${RUN_ID}`,
			amount: 25,
			status: "draft",
			administrationId,
		});

		await page.goto(`/index.php/apps/humaniq/expenses/${id}`);
		const card = await widget(page, "Related");
		await expect(card).toContainText(lastName, { timeout: 30_000 });
		await expect(card).not.toContainText(/no related objects/i);
	});

	/** A draft timesheet for `month` of 2027: booking an entry opens the month's timesheet. */
	async function bookedTimesheet(month: number): Promise<string> {
		const entry = await api.post(`${OR_BASE}/TimeEntry`, {
			data: {
				date: `2027-${String(month).padStart(2, "0")}-05`,
				hours: 8,
				billable: false,
				description: `Uren ${RUN_ID}`,
				employeeId,
				administrationId,
			},
		});
		expect(entry.ok(), `the booking must land: ${await entry.text()}`).toBeTruthy();
		const row = (await entry.json()) as Record<string, unknown>;
		cleanup.push({ schema: "TimeEntry", id: idOf(row) });
		const id = String(row.timesheetId ?? "");
		expect(id).not.toBe("");
		cleanup.push({ schema: "Timesheet", id });

		return id;
	}

	// @e2e humaniq-timesheet-approval::the-approval-queue-lists-pending-timesheets
	test("the Timesheet approval page defaults to submitted timesheets and leaves approved ones out", async ({ page }) => {
		const submitted = await bookedTimesheet(4);
		await transition(submitted, "submit");
		const approved = await bookedTimesheet(5);
		await transition(approved, "submit");
		await transition(approved, "approve");
		expect(await storedStatus("Timesheet", submitted)).toBe("submitted");
		expect(await storedStatus("Timesheet", approved)).toBe("approved");

		await page.goto("/index.php/apps/humaniq/timesheets/approval");
		const rows = page.locator("tbody tr").filter({ hasText: "2027-04" });
		await expect(rows.first(), "a submitted timesheet waits in the queue").toBeVisible({ timeout: 30_000 });
		await expect(rows.first()).toContainText(/Submitted/i);
		// The default filter is status == submitted: the approved period is not listed.
		await expect(page.locator("tbody tr").filter({ hasText: "2027-05" })).toHaveCount(0);
		// A read-only worklist: no Add button.
		await expect(page.getByRole("button", { name: /^\s*Add\b/i })).toHaveCount(0);
	});
});
