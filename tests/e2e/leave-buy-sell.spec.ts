/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Buying and selling leave hours, decided on the transaction's own page.
 *
 * A LeaveTransaction is decided through Approve / Reject / Submit in the
 * transaction page's Actions menu; LeaveBuySellApprovalGuard refuses a sell
 * the balance's bovenwettelijk hours cannot carry and, through
 * NoSelfApprovalGuard, an approval of one's own request (not covered here:
 * nothing stamps `userId` on a LeaveTransaction, which that guard compares, so
 * the refusal never fires on this instance). Each THEN is read
 * off the page and confirmed in the register, so a toast that said "moved"
 * while the write was refused cannot pass.
 *
 * Fixtures are run-scoped employees, a balance with 20 bovenwettelijk hours
 * and their transactions, created through OpenRegister and removed afterwards.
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

test.describe.serial("buying and selling leave on the transaction page", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let administrationId = "";
	let worker = "";
	let balance = "";

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/${schema}`, { data });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const id = idOf(await response.json());
		expect(id).not.toBe("");
		cleanup.push({ schema, id });

		return id;
	}

	async function read(schema: string, id: string): Promise<Record<string, unknown>> {
		const response = await api.get(`${OR_BASE}/${schema}/${id}`);
		expect(response.ok()).toBeTruthy();

		return (await response.json()) as Record<string, unknown>;
	}

	async function transition(id: string, action: string): Promise<void> {
		const moved = await api.post(`${OR_API}/${id}/transition`, { data: { action } });
		expect(moved.ok(), `${action} must land: ${await moved.text()}`).toBeTruthy();
	}

	/** A transaction for an employee, already submitted. */
	async function submitted(employeeId: string, transactionType: "buy" | "sell", hours: number): Promise<string> {
		const id = await create("LeaveTransaction", {
			employeeId,
			administrationId,
			transactionType,
			year: 2026,
			leaveType: "holiday",
			hours,
			hourlyRate: 25,
			status: "draft",
		});
		await transition(id, "submit");
		expect((await read("LeaveTransaction", id)).status).toBe("submitted");

		return id;
	}

	/** The header Actions menu of the transaction page, then one of its items. */
	async function decide(page: Page, id: string, item: string): Promise<void> {
		await page.goto(`/index.php/apps/humaniq/leave-transactions/${id}`);
		await expect(status(page)).toContainText(/Submitted|Rejected|Draft/);
		await page.getByRole("button", { name: "Actions" }).first().click();
		await page.getByRole("menuitem", { name: item, exact: true }).click();
	}

	/** The Status value in the Transaction card. */
	function status(page: Page): Locator {
		return page
			.locator(".cn-object-data-widget__cell")
			.filter({ has: page.locator(".cn-object-data-widget__label", { hasText: /^\s*Status\s*$/ }) })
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

		const person = (firstName: string, extra: Record<string, unknown> = {}) =>
			create("Employee", {
				firstName,
				lastName: `Ruil ${RUN_ID}`,
				email: `${firstName.toLowerCase()}.${RUN_ID}@example.invalid`,
				startDate: "2026-01-01",
				administrationId,
				...extra,
			});
		worker = await person("Werker");

		balance = await create("LeaveBalance", {
			employeeId: worker,
			administrationId,
			year: 2026,
			leaveType: "holiday",
			entitledHours: 160,
			bovenwettelijkHours: 20,
			usedHours: 0,
		});
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${row.schema}/${row.id}`).catch(() => undefined);
		}

		await api.dispose();
	});

	// @e2e leave-buy-sell::a-sell-exceeding-available-bovenwettelijk-hours-is-refused-at-approval
	test("selling 30 hours against 20 bovenwettelijk hours is refused and stays submitted", async ({ page }) => {
		const id = await submitted(worker, "sell", 30);
		await decide(page, id, "Approve");

		await expect(page.getByText(/bovenwettelijk/i).first()).toBeVisible();
		await expect.poll(async () => (await read("LeaveTransaction", id)).status).toBe("submitted");
		await page.reload();
		await expect(status(page)).toContainText("Submitted");
	});

	// @e2e leave-buy-sell::a-sell-within-the-available-bovenwettelijk-hours-is-approvable
	test("selling 8 of the 20 bovenwettelijk hours is approved and the entitlement is untouched", async ({ page }) => {
		const id = await submitted(worker, "sell", 8);
		await decide(page, id, "Approve");

		await expect.poll(async () => (await read("LeaveTransaction", id)).status).toBe("approved");
		await page.reload();
		await expect(status(page)).toContainText("Approved");
		expect(Number((await read("LeaveBalance", balance)).entitledHours)).toBe(160);
	});

	// @e2e leave-buy-sell::buying-leave-is-not-gated-by-the-sufficiency-check
	test("buying 40 hours, more than the 20 bovenwettelijk hours, is approved", async ({ page }) => {
		const id = await submitted(worker, "buy", 40);
		await decide(page, id, "Approve");

		await expect.poll(async () => (await read("LeaveTransaction", id)).status).toBe("approved");
		await page.reload();
		await expect(status(page)).toContainText("Approved");
	});

	// @e2e leave-buy-sell::a-rejected-request-can-be-corrected-and-re-submitted
	test("a rejected sell is corrected to 6 hours and submitted again", async ({ page }) => {
		const id = await submitted(worker, "sell", 12);
		await transition(id, "reject");
		expect((await read("LeaveTransaction", id)).status).toBe("rejected");

		await page.goto(`/index.php/apps/humaniq/leave-transactions/${id}`);
		await expect(status(page)).toContainText("Rejected");
		await page.getByRole("button", { name: "Edit", exact: true }).first().click();
		const dialog = page.getByRole("dialog").last();
		await expect(dialog).toBeVisible();
		await dialog.getByRole("spinbutton", { name: /^Hours\b/ }).fill("6");
		await dialog.getByRole("button", { name: /^(Save|Update)/ }).click();
		await expect(dialog).toBeHidden();
		await expect.poll(async () => Number((await read("LeaveTransaction", id)).hours)).toBe(6);

		await page.getByRole("button", { name: "Actions" }).first().click();
		await page.getByRole("menuitem", { name: "Submit", exact: true }).click();
		await expect.poll(async () => (await read("LeaveTransaction", id)).status).toBe("submitted");
		await page.reload();
		await expect(status(page)).toContainText("Submitted");
	});

	// @e2e leave-buy-sell::the-dossier-row-reaches-the-detail-page
	test("the employee page lists both transactions and a row opens the transaction", async ({ page }) => {
		const person = await create("Employee", {
			firstName: "Dossier",
			lastName: `Ruil ${RUN_ID}`,
			email: `dossier.${RUN_ID}@example.invalid`,
			startDate: "2026-01-01",
			administrationId,
		});
		const first = await submitted(person, "buy", 7);
		const second = await submitted(person, "sell", 3);

		await page.goto(`/index.php/apps/humaniq/employees/${person}`);
		// The card stands far down the dossier and mounts as it nears the view.
		const title = page.getByText("Buy/sell leave", { exact: true }).first();
		await expect(page.getByText("Person", { exact: true }).first()).toBeVisible();
		for (let step = 0; step < 40 && !(await title.isVisible()); step++) {
			await page.mouse.move(700, 400);
			await page.mouse.wheel(0, 600);
			await page.waitForTimeout(250);
		}
		await title.scrollIntoViewIfNeeded();
		const buy = page.locator(`[data-testid-row-id="${first}"]`);
		const sell = page.locator(`[data-testid-row-id="${second}"]`);
		await expect(buy, "the buy of 7 hours is listed").toHaveText(/Buy\s*7\s*Submitted/, { timeout: 30_000 });
		await expect(sell, "the sell of 3 hours is listed").toHaveText(/Sell\s*3\s*Submitted/);

		await sell.click();
		await expect(page).toHaveURL(new RegExp(`/leave-transactions/${second}$`));
		await expect(status(page)).toContainText("Submitted");
	});
	// @e2e leave-buy-sell::no-invented-settle-button
	test("an approved transaction is settled only through the Settle action, never as a lifecycle step", async ({ page }) => {
		const submittedId = await submitted(worker, "buy", 5);
		await page.goto(`/index.php/apps/humaniq/leave-transactions/${submittedId}`);
		await expect(status(page)).toContainText("Submitted");
		await page.getByRole("button", { name: "Actions" }).first().click();
		const offered = page.getByRole("menuitem");
		await expect(offered.filter({ hasText: /^\s*Approve\s*$/ })).toHaveCount(1);
		await expect(offered.filter({ hasText: /^\s*Reject\s*$/ })).toHaveCount(1);
		// Settle is offered once, as the api-call action; a settle lifecycle step would add a second item.
		await expect(offered.filter({ hasText: /settle|verreken/i }), "settle is offered once, as the api-call action").toHaveCount(1);
		await page.keyboard.press("Escape");

		const approvedId = await submitted(worker, "buy", 4);
		await transition(approvedId, "approve");
		expect((await read("LeaveTransaction", approvedId)).status).toBe("approved");
		await page.goto(`/index.php/apps/humaniq/leave-transactions/${approvedId}`);
		await expect(status(page)).toContainText("Approved");
		// The one way to settle is the guarded api-call action, which carries the balance write.
		const actions = page.getByRole("button", { name: "Actions" }).first();
		await actions.click();
		const items = page.getByRole("menuitem");
		await expect(items.filter({ hasText: /settle|verreken/i })).toHaveCount(1);
		await expect(items.filter({ hasText: /^\s*(Submit|Approve|Reject)\s*$/ })).toHaveCount(0);
	});

	// @e2e leave-buy-sell::self-service-page-is-scoped-to-the-current-user-and-adds-no-top-level-menu
	test("My buy/sell leave lists only the signed-in user's transactions and sits under My HR", async ({ page }) => {
		const colleague = await create("Employee", {
			firstName: "Collega",
			lastName: `Ruil ${RUN_ID}`,
			email: `collega.${RUN_ID}@example.invalid`,
			startDate: "2026-01-01",
			administrationId,
		});
		const own = await create("LeaveTransaction", {
			employeeId: worker, 
administrationId, 
userId: ADMIN_CREDENTIALS.username,
			transactionType: "buy", 
year: 2026, 
leaveType: "holiday", 
hours: 11, 
hourlyRate: 25, 
status: "draft",
		});
		const theirs = await create("LeaveTransaction", {
			employeeId: colleague, 
administrationId, 
userId: `collega-${RUN_ID}`,
			transactionType: "sell", 
year: 2026, 
leaveType: "holiday", 
hours: 13, 
hourlyRate: 25, 
status: "draft",
		});

		await page.goto("/index.php/apps/humaniq/mijn/verlof-kopen-verkopen");
		await expect(page.locator(`[data-testid-row-id="${own}"]`), "the own transaction is listed").toBeVisible({ timeout: 30_000 });
		await expect(page.locator(`[data-testid-row-id="${theirs}"]`), "a colleague's transaction is not").toHaveCount(0);

		// The page is a child of the My HR group, not an entry of its own in the top level.
		const nav = page.locator("#app-navigation-vue, .app-navigation").first();
		const entry = nav.getByRole("link", { name: "Buy/sell leave", exact: true });
		await expect(entry).toHaveCount(1);
		const parents = await entry.evaluate((el) => {
			let depth = 0;
			for (let node: Element | null = el.parentElement; node; node = node.parentElement) {
				if (node.tagName === "UL") depth++;
			}
			return depth;
		});
		expect(parents, "the entry is nested inside a group").toBeGreaterThan(1);
	});
});
