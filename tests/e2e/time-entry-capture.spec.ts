/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Booking hours and handing in the timesheet, the way HR does it in the browser.
 *
 * The Time entries page's Create dialog books a clocked entry (Start, End,
 * Break) for an employee; the server derives the hours, stamps the day and
 * files the entry on that month's timesheet. The timesheet page shows the
 * running total and carries Submit and Approve in its Actions menu. Every
 * refusal here is the server's (TimeEntryStampListener, the timesheet's
 * lifecycle guards, NoSelfApprovalGuard): the assertion is that the page shows
 * it and that nothing was written.
 *
 * Fixtures are run-scoped employees created through OpenRegister and removed
 * afterwards, so the totals read on screen belong to this run alone. The
 * self-approval employee is linked to the signed-in account (`admin`), which
 * is what makes the timesheet the approver's own.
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

test.use({ timezoneId: "UTC" });

/** Read an object's id out of either payload shape OpenRegister returns. */
function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;

	return String(self.id || row?.id || "");
}

test.describe.serial("booking hours and handing in the timesheet", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let administrationId = "";
	let worker = "";
	let workerName = "";
	let timesheetId = "";
	let firstEntryId = "";

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/${schema}`, { data });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const id = idOf(await response.json());
		expect(id).not.toBe("");
		cleanup.push({ schema, id });

		return id;
	}

	async function employee(firstName: string, extra: Record<string, unknown> = {}): Promise<string> {
		return create("Employee", {
			firstName,
			lastName: `Uren ${RUN_ID}`,
			email: `${firstName.toLowerCase()}.${RUN_ID}@example.invalid`,
			startDate: "2026-01-01",
			administrationId,
			...extra,
		});
	}

	async function entriesOf(employeeId: string): Promise<Array<Record<string, unknown>>> {
		const read = await api.get(`${OR_BASE}/TimeEntry?employeeId=${employeeId}&_limit=50`);
		expect(read.ok()).toBeTruthy();
		const rows = ((await read.json()) as { results?: Array<Record<string, unknown>> }).results ?? [];

		return rows.filter((row) => row.employeeId === employeeId);
	}

	async function timesheet(id: string): Promise<Record<string, unknown>> {
		const read = await api.get(`${OR_BASE}/Timesheet/${id}`);
		expect(read.ok()).toBeTruthy();

		return (await read.json()) as Record<string, unknown>;
	}

	async function transition(id: string, action: string): Promise<void> {
		const moved = await api.post(`${OR_API}/${id}/transition`, { data: { action } });
		expect(moved.ok(), `${action} must land: ${await moved.text()}`).toBeTruthy();
	}

	/** Open the Create dialog on Time entries and fill a clocked booking. */
	async function bookInDialog(page: Page, employeeName: string, start: string, end: string, breakMinutes?: number): Promise<Locator> {
		await page.goto("/index.php/apps/humaniq/time-entries");
		await page.getByRole("button", { name: /^Add/ }).first().click();
		const dialog = page.getByRole("dialog").filter({ hasText: "Create Time entry" });
		await expect(dialog).toBeVisible();
		await dialog.getByLabel("Start", { exact: true }).fill(start);
		await dialog.getByLabel("End", { exact: true }).fill(end);
		if (breakMinutes !== undefined) {
			await dialog.getByRole("spinbutton").first().fill(String(breakMinutes));
		}
		const picker = dialog.locator("#cn-form-employeeId");
		await picker.click();
		await picker.fill(`Uren ${RUN_ID}`);
		await page.getByRole("option").filter({ hasText: employeeName }).first().click();

		return dialog;
	}

	/** The header Actions menu of a detail page, then one of its items. */
	async function headerAction(page: Page, item: string): Promise<void> {
		await page.getByRole("button", { name: "Actions" }).first().click();
		await page.getByRole("menuitem", { name: item, exact: true }).click();
	}

	/** The value under a label in a detail page's data widget. */
	function field(page: Page, label: string): Locator {
		return page
			.locator(".cn-object-data-widget__cell")
			.filter({ has: page.locator(".cn-object-data-widget__label", { hasText: new RegExp(`^\\s*${label}\\s*$`) }) })
			.first();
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

		workerName = `Werker Uren ${RUN_ID}`;
		worker = await employee("Werker");
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			if (row.schema === "Employee") {
				for (const entry of await entriesOf(row.id).catch(() => [])) {
					await api.delete(`${OR_BASE}/TimeEntry/${idOf(entry)}`).catch(() => undefined);
					if (entry.timesheetId) {
						await api.delete(`${OR_BASE}/Timesheet/${entry.timesheetId}`).catch(() => undefined);
					}
				}
			}
			await api.delete(`${OR_BASE}/${row.schema}/${row.id}`).catch(() => undefined);
		}

		await api.dispose();
	});

	// @e2e time-entry-capture::an-impossible-time-span-is-refused
	test("an end before the start is refused in the dialog and nothing is booked", async ({ page }) => {
		const dialog = await bookInDialog(page, workerName, "2026-05-04T17:00", "2026-05-04T09:00");
		await dialog.getByRole("button", { name: "Create" }).click();

		await expect(page.getByText("De eindtijd van een urenboeking moet na de starttijd liggen.").first()).toBeVisible();
		expect(await entriesOf(worker), "a refused booking persists nothing").toHaveLength(0);
	});

	// @e2e time-entry-capture::a-worker-logs-and-submits-hours-for-approval
	test("a booking from 09:00 to 17:30 with a 30-minute break is 8 hours on 4 May", async ({ page }) => {
		const dialog = await bookInDialog(page, workerName, "2026-05-04T09:00", "2026-05-04T17:30", 30);
		await dialog.getByRole("button", { name: "Create" }).click();
		await expect(dialog).toBeHidden();

		await expect.poll(async () => (await entriesOf(worker)).length).toBe(1);
		const [entry] = await entriesOf(worker);
		expect(Number(entry.hours)).toBe(8);
		expect(entry.date).toBe("2026-05-04");
		firstEntryId = idOf(entry);
		timesheetId = String(entry.timesheetId ?? "");
		expect(timesheetId, "the booking is filed on a timesheet").not.toBe("");

		await page.goto(`/index.php/apps/humaniq/time-entries/${firstEntryId}`);
		await expect(field(page, "Hours")).toContainText("8");
	});

	// @e2e time-entry-capture::booking-updates-the-running-total-before-submission
	test("a second 4-hour booking makes the draft timesheet 12 hours over 2 bookings", async ({ page }) => {
		const dialog = await bookInDialog(page, workerName, "2026-05-05T09:00", "2026-05-05T13:00");
		await dialog.getByRole("button", { name: "Create" }).click();
		await expect(dialog).toBeHidden();

		await page.goto(`/index.php/apps/humaniq/timesheets/${timesheetId}`);
		await expect(page.getByText("12.00").first()).toBeVisible();
		// Bookings stands below the fold of the Timesheet card.
		await page.getByRole("button", { name: /^Show all \d+ fields$/ }).first().click();
		await expect(field(page, "Hours")).toContainText("12");
		await expect(field(page, "Bookings")).toContainText("2");
		await expect(field(page, "Period")).toContainText("2026-05");
		await expect(field(page, "Status")).toContainText("Draft");
	});

	// @e2e time-entry-capture::a-booking-cannot-be-edited-after-submission
	test("after Submit, changing a booking's break is refused and the booking keeps its hours", async ({ page }) => {
		await page.goto(`/index.php/apps/humaniq/timesheets/${timesheetId}`);
		await expect(page.getByText("12.00").first()).toBeVisible();
		await headerAction(page, "Submit");
		await expect.poll(async () => (await timesheet(timesheetId)).status).toBe("submitted");

		await page.goto(`/index.php/apps/humaniq/time-entries/${firstEntryId}`);
		await page.getByRole("button", { name: "Edit Break (minutes)" }).click();
		const input = page.getByRole("spinbutton", { name: "Break (minutes)" });
		await input.fill("60");
		await input.press("Enter");

		await expect(page.getByText(/urenstaat van deze boeking heeft de status "submitted"/).first()).toBeVisible();
		const read = await api.get(`${OR_BASE}/TimeEntry/${firstEntryId}`);
		const stored = (await read.json()) as Record<string, unknown>;
		expect(Number(stored.breakMinutes)).toBe(30);
		expect(Number(stored.hours)).toBe(8);
	});

	// @e2e time-entry-capture::a-manager-may-not-approve-their-own-hours
	test("Approve on your own submitted timesheet is refused and it stays submitted", async ({ page }) => {
		const self = await employee("Zelf", { nextcloudUserId: ADMIN_CREDENTIALS.username });
		const entry = await create("TimeEntry", {
			employeeId: self,
			startedAt: "2026-06-01T09:00:00Z",
			endedAt: "2026-06-01T12:00:00Z",
			description: `self ${RUN_ID}`,
		});
		const read = await api.get(`${OR_BASE}/TimeEntry/${entry}`);
		const own = String(((await read.json()) as Record<string, unknown>).timesheetId ?? "");
		expect(own).not.toBe("");
		await transition(own, "submit");

		await page.goto(`/index.php/apps/humaniq/timesheets/${own}`);
		await expect(field(page, "Status")).toContainText("Submitted");
		await headerAction(page, "Approve");

		await expect(page.locator("[class*='_toast_'], .toastify").filter({ hasNotText: /Moved .* to Approved/ }).first()).toBeVisible();
		await expect.poll(async () => (await timesheet(own)).status).toBe("submitted");
		await page.reload();
		await expect(field(page, "Status")).toContainText("Submitted");
	});

	// @e2e time-entry-capture::an-empty-timesheet-cannot-be-submitted
	test("Submit on a timesheet whose bookings were all removed is refused and it stays a draft", async ({ page }) => {
		const empty = await employee("Leeg");
		const entry = await create("TimeEntry", {
			employeeId: empty,
			startedAt: "2026-07-01T09:00:00Z",
			endedAt: "2026-07-01T10:00:00Z",
			description: `empty ${RUN_ID}`,
		});
		const read = await api.get(`${OR_BASE}/TimeEntry/${entry}`);
		const sheet = String(((await read.json()) as Record<string, unknown>).timesheetId ?? "");
		expect(sheet).not.toBe("");
		const removed = await api.delete(`${OR_BASE}/TimeEntry/${entry}`);
		expect(removed.ok()).toBeTruthy();
		await expect.poll(async () => Number((await timesheet(sheet)).entryCount ?? -1)).toBe(0);

		await page.goto(`/index.php/apps/humaniq/timesheets/${sheet}`);
		await expect(field(page, "Status")).toContainText("Draft");
		await headerAction(page, "Submit");

		await expect(page.locator("[class*='_toast_'], .toastify").filter({ hasNotText: /Moved .* to Submitted/ }).first()).toBeVisible();
		await expect.poll(async () => (await timesheet(sheet)).status).toBe("draft");
	});
});
