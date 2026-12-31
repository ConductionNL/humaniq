/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The expense approval queue (humaniq-expenses spec).
 *
 * SCENARIO COVERED
 * ----------------
 *   humaniq-expenses: The approval queue lists pending claims
 *
 * The "Expense approval" menu entry opens the generic Expenses index with
 * `status = submitted` in its query, so the queue is the Expense schema's own
 * list and no bespoke component. The test makes two claims and walks them
 * through the lifecycle (a new claim must start as draft): one stays
 * submitted, one is approved. Only the submitted one may be in the queue. Both
 * are deleted afterwards.
 */

import type { APIRequestContext } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "../base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects/humaniq`;
const RUN_ID = randomUUID().slice(0, 8);

test.describe.serial("the expense approval queue", () => {
	let api: APIRequestContext;
	const created: string[] = [];

	/**
	 * Make a claim and move it through the lifecycle to each given status.
	 *
	 * @param employeeId The claimant.
	 * @param title The claim's title.
	 * @param steps The statuses to move it through, in order.
	 */
	async function claim(
		employeeId: string,
		title: string,
		steps: string[],
	): Promise<void> {
		const response = await api.post(`${OR_BASE}/Expense`, {
			data: { employeeId, title, status: "draft", amount: 12.5 },
		});
		expect(
			response.ok(),
			`the claim "${title}" must be created`,
		).toBeTruthy();
		const id = String((await response.json())["@self"]?.id || "");
		expect(id).not.toBe("");
		created.push(id);
		for (const status of steps) {
			const step = await api.patch(`${OR_BASE}/Expense/${id}`, {
				data: { status },
			});
			expect(
				step.ok(),
				`the claim "${title}" must move to ${status}`,
			).toBeTruthy();
		}
	}

	test.beforeAll(async () => {
		api = await request.newContext({
			extraHTTPHeaders: { "OCS-APIRequest": "true" },
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
		});
		const list = await api.get(`${OR_BASE}/Employee?_limit=1`);
		expect(list.ok(), "an employee must be readable").toBeTruthy();
		const row = ((await list.json()).results || [])[0] || {};
		const employeeId = String(row["@self"]?.id || row.id || "");
		expect(employeeId, "the seed must hold an employee").not.toBe("");

		await claim(employeeId, `Queue pending ${RUN_ID}`, ["submitted"]);
		await claim(employeeId, `Queue approved ${RUN_ID}`, [
			"submitted",
			"approved",
		]);
	});

	test.afterAll(async () => {
		for (const id of created) {
			await api.delete(`${OR_BASE}/Expense/${id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	test("the menu entry opens the Expenses list filtered on submitted claims", async ({
		page,
	}) => {
		// @e2e humaniq-expenses::the-approval-queue-lists-pending-claims
		await page.goto("/index.php/apps/humaniq/timesheets");
		const entry = page
			.getByTestId("cn-nav-entry-ExpenseApproval")
			.locator("a.app-navigation-entry-link")
			.first();
		if (!(await entry.isVisible().catch(() => false))) {
			const group = page.getByTestId("cn-nav-entry-ExpensesGroup");
			await expect(group).toBeVisible({ timeout: 60_000 });
			await group.locator(".icon-collapse").first().click();
		}
		await entry.click();

		await expect(page, "the queue is the generic Expenses index").toHaveURL(
			/\/apps\/humaniq\/expenses\?.*status=submitted/,
		);
		await expect(
			page.getByText(`Queue pending ${RUN_ID}`),
			"a submitted claim is in the queue",
		).toBeVisible({ timeout: 30_000 });
		await expect(
			page.getByText(`Queue approved ${RUN_ID}`),
			"an approved claim is not",
		).toHaveCount(0);
	});
});
