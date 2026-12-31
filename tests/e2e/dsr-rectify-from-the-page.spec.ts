/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A data-subject rectification pressed from the request page.
 *
 * The endpoint is covered at unit level (AvgDsrControllerTest); this file drives
 * the page an administrator uses: open the DsrRequestDetail, press Rectify,
 * confirm, and read the outcome off the screen and off the employee. The refusal
 * of a field outside the list stays server side: the register schema already
 * refuses such a pair when the request is stored, so the page can never hold one.
 *
 * @e2e avg-dsr::hr-corrects-a-surname-from-the-page
 */

import type { APIRequestContext, Page } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "./base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects`;
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };
const RUN_ID = randomUUID().slice(0, 6);

test.describe.serial("a rectification pressed from the request page", () => {
	let api: APIRequestContext;
	let administrationId = "";
	const cleanup: Array<{ schema: string; id: string }> = [];

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/humaniq/${schema}`, { data });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const row = (await response.json()) as Record<string, any>;
		const id = String(row["@self"]?.id || row.id || "");
		expect(id, `${schema} fixture must have an id`).not.toBe("");
		cleanup.push({ schema, id });

		return id;
	}

	async function employeeName(id: string): Promise<string> {
		const read = await api.get(`${OR_BASE}/humaniq/Employee/${id}`);
		expect(read.ok()).toBeTruthy();

		return String(((await read.json()) as Record<string, unknown>).lastName);
	}

	async function pressRectify(page: Page, requestId: string): Promise<void> {
		await page.goto(`/index.php/apps/humaniq/dsr-requests/${requestId}`);
		await page.getByRole("button", { name: "Actions" }).first().click();
		await page.getByRole("menuitem", { name: "Rectify" }).click();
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
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/humaniq/${row.schema}/${row.id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	async function confirm(page: Page): Promise<void> {
		const dialog = page.getByRole("dialog");
		await expect(dialog).toContainText("Are you sure you want to continue?");
		await dialog.getByRole("button", { name: "Confirm" }).click();
	}

	test("HR corrects a surname from the page: Rectify, confirm, the employee carries the new name", async ({ page }) => {
		const oldName = `Jansen ${RUN_ID}`;
		const newName = `de Vries-Jansen ${RUN_ID}`;
		const employeeId = await create("Employee", {
			firstName: "Dsr",
			lastName: oldName,
			email: `dsr.${RUN_ID}@example.invalid`,
			startDate: "2026-01-01",
			administrationId,
		});
		const requestId = await create("DsrRequest", {
			employeeId,
			right: "rectificatie",
			receivedDate: "2026-07-16",
			deadlineDate: "2026-08-16",
			requestedChanges: [{ field: "lastName", value: newName }],
		});

		const answered = page.waitForResponse((r) => r.url().includes("/api/dsr/rectify"));
		await pressRectify(page, requestId);
		await confirm(page);
		const response = await answered;

		expect(response.status(), "the guarded endpoint answers without a 400").toBeLessThan(400);
		await expect(page.getByText("Rectification applied.").first()).toBeVisible();
		await expect.poll(() => employeeName(employeeId)).toBe(newName);
	});
});
