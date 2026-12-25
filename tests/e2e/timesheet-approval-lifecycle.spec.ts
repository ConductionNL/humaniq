/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A timesheet walked through its approval on its own detail page (humaniq-timesheet-approval).
 *
 * Every transition is pressed in the page header's Actions menu, which posts
 * to OpenRegister's lifecycle endpoint; the stored timesheet is read back from
 * OpenRegister after each press, so the screen and the record are both held.
 * The employee has no Nextcloud account, so the admin who approves is never
 * the employee and NoSelfApprovalGuard lets the decision through.
 *
 * @e2e humaniq-timesheet-approval::employee-submits-a-draft-timesheet
 * @e2e humaniq-timesheet-approval::an-invalid-transition-is-refused
 * @e2e humaniq-timesheet-approval::a-manager-approves-another-employees-timesheet
 * @e2e humaniq-timesheet-approval::a-rejected-timesheet-can-be-corrected-and-re-submitted
 * @e2e humaniq-timesheet-approval::rejecting-prompts-for-and-records-the-reason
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

/** The labels the page gives each lifecycle edge (src/manifest.d/hr-timesheet.json). */
const SUBMIT = "Submit";
const APPROVE = "Approve";
const REJECT = "Reject";
const REASON = `Uren komen niet overeen met aanwezigheid ${RUN_ID}`;

/** Read an object's id out of either payload shape OpenRegister returns. */
function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;

	return String(self.id || row?.id || "");
}

test.describe.serial("a timesheet on its detail page", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let employeeId = "";
	let month = 0;

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/${schema}`, { data });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const id = idOf(await response.json());
		expect(id).not.toBe("");
		cleanup.push({ schema, id });

		return id;
	}

	async function stored(id: string): Promise<Record<string, unknown>> {
		const response = await api.get(`${OR_BASE}/Timesheet/${id}`);
		expect(response.ok()).toBeTruthy();

		return (await response.json()) as Record<string, unknown>;
	}

	async function storedStatus(id: string): Promise<string> {
		return String((await stored(id)).status ?? "");
	}

	/** A draft timesheet with one booking: booking an entry opens the month's timesheet. */
	async function draft(): Promise<string> {
		month += 1;
		const entry = await api.post(`${OR_BASE}/TimeEntry`, {
			data: {
				date: `2027-${String(month).padStart(2, "0")}-05`,
				hours: 8,
				billable: false,
				description: `Uren ${RUN_ID}`,
				employeeId,
				administrationId: "ADM-001",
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

	/** The Status value in the Case card. */
	function status(page: Page): Locator {
		return page
			.locator(".cn-object-data-widget__cell")
			.filter({ has: page.locator(".cn-object-data-widget__label", { hasText: /^\s*Status\s*$/ }) })
			.first();
	}

	/** Lower cards draw when they come near the view: scroll until the Status cell is there. */
	async function reveal(page: Page): Promise<Locator> {
		const cell = status(page);
		for (let i = 0; i < 20 && !(await cell.isVisible()); i++) {
			await page.mouse.move(700, 500);
			await page.mouse.wheel(0, 700);
			await page.waitForTimeout(400);
		}
		await expect(cell).toBeVisible({ timeout: 30_000 });

		return cell;
	}

	/** Open the header Actions menu and return its items. */
	async function actionsMenu(page: Page): Promise<Locator> {
		await page.evaluate(() => document.querySelectorAll("*").forEach((el) => { el.scrollTop = 0; }));
		await page.getByRole("button", { name: "Actions" }).first().click();
		const items = page.getByRole("menuitem");
		await expect(items.first()).toBeVisible();

		return items;
	}

	/** Press one lifecycle item and wait until OpenRegister stores the new status. */
	async function press(page: Page, id: string, item: string, to: string, shown: RegExp): Promise<void> {
		const items = await actionsMenu(page);
		await items.filter({ hasText: new RegExp(`^\\s*${item}\\s*$`) }).click();
		await expect.poll(() => storedStatus(id), { timeout: 20_000 }).toBe(to);
		await expect(await reveal(page)).toContainText(shown, { timeout: 20_000 });
	}

	test.beforeAll(async () => {
		api = await request.newContext({
			extraHTTPHeaders: HEADERS,
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
		});

		employeeId = await create("Employee", {
			employeeNumber: `TS-${RUN_ID}`,
			firstName: "Uren",
			lastName: `Fixture ${RUN_ID}`,
			startDate: "2026-01-01",
			nextcloudUserId: `ts-${RUN_ID}-uid`,
			administrationId: "ADM-001",
		});
	});

	test.afterAll(async () => {
		// A submitted or approved timesheet locks its entries: send it back to draft first.
		for (const row of cleanup.filter((r) => r.schema === "Timesheet")) {
			await api.post(`${OR_API}/${row.id}/transition`, { data: { action: "reopen" } }).catch(() => undefined);
		}
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${row.schema}/${row.id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	// @e2e humaniq-timesheet-approval::employee-submits-a-draft-timesheet
	test("Submit moves a draft timesheet with a booking to submitted and stamps when", async ({ page }) => {
		const id = await draft();
		await page.goto(`/index.php/apps/humaniq/timesheets/${id}`);
		await expect(await reveal(page)).toContainText(/draft|Draft/i, { timeout: 30_000 });
		expect(String((await stored(id)).submittedAt ?? "")).toBe("");

		await press(page, id, SUBMIT, "submitted", /submitted|Submitted/i);
		expect(String((await stored(id)).submittedAt ?? "")).not.toBe("");
	});

	// @e2e humaniq-timesheet-approval::an-invalid-transition-is-refused
	test("a draft timesheet offers no Approve and the engine refuses it", async ({ page }) => {
		const id = await draft();
		await page.goto(`/index.php/apps/humaniq/timesheets/${id}`);
		await expect(await reveal(page)).toContainText(/draft|Draft/i, { timeout: 30_000 });
		const items = await actionsMenu(page);
		await expect(items.filter({ hasText: new RegExp(`^\\s*${SUBMIT}\\s*$`) })).toHaveCount(1);
		await expect(items.filter({ hasText: new RegExp(`^\\s*${APPROVE}\\s*$`) })).toHaveCount(0);
		await page.keyboard.press("Escape");

		const refused = await api.post(`${OR_API}/${id}/transition`, { data: { action: "approve" } });
		expect(refused.ok(), "approve is no edge from draft").toBe(false);
		expect(await storedStatus(id)).toBe("draft");
	});

	// @e2e humaniq-timesheet-approval::a-manager-approves-another-employees-timesheet
	test("Approve moves another employee's submitted timesheet to approved and stamps who and when", async ({ page }) => {
		const id = await draft();
		const sent = await api.post(`${OR_API}/${id}/transition`, { data: { action: "submit" } });
		expect(sent.ok(), `submit must land: ${await sent.text()}`).toBeTruthy();

		await page.goto(`/index.php/apps/humaniq/timesheets/${id}`);
		await expect(await reveal(page)).toContainText(/submitted|Submitted/i, { timeout: 30_000 });
		await press(page, id, APPROVE, "approved", /approved|Approved/i);
		const row = await stored(id);
		expect(String(row.approvedBy ?? "")).not.toBe("");
		expect(String(row.approvedAt ?? "")).not.toBe("");
	});

	// @e2e humaniq-timesheet-approval::rejecting-prompts-for-and-records-the-reason
	// @e2e humaniq-timesheet-approval::a-rejected-timesheet-can-be-corrected-and-re-submitted
	test("Reject asks for a reason and stores it, and Submit again clears the rejection", async ({ page }) => {
		const id = await draft();
		const sent = await api.post(`${OR_API}/${id}/transition`, { data: { action: "submit" } });
		expect(sent.ok(), `submit must land: ${await sent.text()}`).toBeTruthy();

		await page.goto(`/index.php/apps/humaniq/timesheets/${id}`);
		await expect(await reveal(page)).toContainText(/submitted|Submitted/i, { timeout: 30_000 });

		// Reject opens a dialog that asks for the reason; nothing moves until it is given.
		const items = await actionsMenu(page);
		await items.filter({ hasText: new RegExp(`^\\s*${REJECT}\\s*$`) }).click();
		const dialog = page.getByRole("dialog").filter({ hasText: "Rejection reason" });
		await expect(dialog).toBeVisible();
		expect(await storedStatus(id)).toBe("submitted");
		await dialog.getByRole("textbox").fill(REASON);
		await dialog.getByRole("button", { name: REJECT }).click();
		await expect.poll(() => storedStatus(id), { timeout: 20_000 }).toBe("rejected");
		expect(String((await stored(id)).rejectionReason ?? "")).toBe(REASON);
		await expect(await reveal(page)).toContainText(/rejected|Rejected/i, { timeout: 20_000 });

		// The employee corrects the bookings and submits again: the page offers Submit and the engine moves it.
		await press(page, id, SUBMIT, "submitted", /submitted|Submitted/i);
		const row = await stored(id);
		expect(String(row.approvedBy ?? "")).toBe("");
		expect(String(row.approvedAt ?? "")).toBe("");
		expect(String(row.rejectionReason ?? "")).toBe("");
	});
});
