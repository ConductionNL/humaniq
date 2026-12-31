/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Approving a leave request from its page moves the balance a person sees on
 * the Leave balances page.
 *
 * tests/e2e/spec-coverage/leave-balance-projection.spec.ts pins the projection
 * at the API. This file drives it the way an approver does: Approve from the
 * leave request page's Actions menu, then the Leave balances row. The balance
 * and the request are arranged through OpenRegister under a run-scoped
 * employee and removed afterwards; the THEN is read off the balances table.
 *
 * @e2e leave-management::approving-a-request-moves-the-balance
 */

import type { APIRequestContext, Locator, Page } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "./base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects`;
const REGISTER = "humaniq";
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };
const RUN_ID = randomUUID().slice(0, 6);

/** Read an object's id out of either payload shape OpenRegister returns. */
function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;

	return String(self.id || row?.id || "");
}

test.describe.serial("approving a leave request moves the balance on screen", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let employeeId = "";
	let requestId = "";

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/${REGISTER}/${schema}`, { data });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const id = idOf(await response.json());
		expect(id).not.toBe("");
		cleanup.push({ schema, id });

		return id;
	}

	/** The run's balance row; its employee reference is the first column. */
	async function balanceRow(page: Page): Promise<Locator> {
		await page.goto("/index.php/apps/humaniq/leave-balances");
		await expect(page.locator("tbody tr").first()).toBeVisible();
		const row = page.locator("tbody tr").filter({ hasText: employeeId.slice(0, 8) });
		await expect(row).toHaveCount(1);

		return row;
	}

	/** The cell under a column header, by the header's label. */
	async function cell(page: Page, row: Locator, header: RegExp): Promise<Locator> {
		const headers = await page.locator("thead th").allInnerTexts();
		const index = headers.findIndex((text) => header.test(text.trim()));
		expect(index, `the balances table has a ${header} column among ${headers.join(" | ")}`).toBeGreaterThan(-1);

		return row.locator("td").nth(index);
	}

	test.beforeAll(async () => {
		api = await request.newContext({
			extraHTTPHeaders: HEADERS,
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
		});

		const context = await api.get(`${NC_URL}/index.php/apps/humaniq/api/administration/context`);
		expect(context.ok()).toBeTruthy();
		const administrationId = String(((await context.json()) as Record<string, unknown>).activeAdministrationId ?? "");
		expect(administrationId).not.toBe("");

		employeeId = await create("Employee", {
			firstName: "Saldo",
			lastName: `Fixture ${RUN_ID}`,
			email: `saldo.${RUN_ID}@example.invalid`,
			startDate: "2026-01-01",
			administrationId,
		});
		await create("LeaveBalance", {
			employeeId,
			administrationId,
			year: 2026,
			leaveType: "holiday",
			entitledHours: 160,
			bovenwettelijkHours: 0,
			usedHours: 0,
		});
		requestId = await create("LeaveRequest", {
			employeeId,
			administrationId,
			leaveType: "holiday",
			startDate: "2026-03-02",
			endDate: "2026-03-06",
			hours: 40,
			status: "draft",
		});
		const submitted = await api.post(`${NC_URL}/index.php/apps/openregister/api/objects/${requestId}/transition`, {
			data: { action: "submit" },
		});
		expect(submitted.ok(), `submit must land: ${await submitted.text()}`).toBeTruthy();
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${REGISTER}/${row.schema}/${row.id}`).catch(() => undefined);
		}

		await api.dispose();
	});

	test("a submitted request leaves the balance alone", async ({ page }) => {
		const row = await balanceRow(page);
		await expect(await cell(page, row, /^Used hours$/)).toHaveText(/^\s*0\s*$/);
		await expect(await cell(page, row, /^remaining ?hours$/i)).toContainText("160");
	});

	test("Approve on the request page uses 40 hours and leaves 120", async ({ page }) => {
		await page.goto(`/index.php/apps/humaniq/leave-requests/${requestId}`);
		await expect(page.getByRole("heading", { name: "Leave request" }).first()).toBeVisible();
		await page.getByRole("button", { name: "Actions" }).first().click();
		await page.getByRole("menuitem", { name: "Approve", exact: true }).click();

		await expect
			.poll(async () => {
				const read = await api.get(`${OR_BASE}/${REGISTER}/LeaveRequest/${requestId}`);

				return ((await read.json()) as Record<string, unknown>).status;
			})
			.toBe("approved");

		const row = await balanceRow(page);
		await expect(await cell(page, row, /^Used hours$/)).toContainText("40");
		await expect(await cell(page, row, /^remaining ?hours$/i)).toContainText("120");
	});
});
