/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Leave approval queue and the leave request page's workflow, read in the
 * browser. Fixtures are written through OpenRegister under a run-scoped name and
 * removed afterwards; every THEN is read off the page.
 *
 * @e2e leave-management::detail-page-walks-the-existing-workflow
 * @e2e leave-management::approval-queue-shows-only-submitted-requests
 */

import type { APIRequestContext, Page } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "./base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects`;
const REGISTER = "humaniq";
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };
const RUN_ID = randomUUID().slice(0, 6);

function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;

	return String(self.id || row?.id || "");
}

test.describe.serial("leave approval queue and the request page workflow", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	const people: Array<{ id: string; lastName: string }> = [];
	let administrationId = "";

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/${REGISTER}/${schema}`, { data });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const id = idOf(await response.json());
		expect(id, `${schema} fixture must have an id`).not.toBe("");
		cleanup.push({ schema, id });

		return id;
	}

	async function statusOf(id: string): Promise<string> {
		const read = await api.get(`${OR_BASE}/${REGISTER}/LeaveRequest/${id}`);
		expect(read.ok()).toBeTruthy();

		return String(((await read.json()) as Record<string, unknown>).status);
	}

	async function transition(id: string, action: string): Promise<void> {
		const response = await api.post(`${NC_URL}/index.php/apps/openregister/api/objects/${id}/transition`, {
			data: { action },
		});
		expect(response.ok(), `${action} on the fixture must land: ${await response.text()}`).toBeTruthy();
	}

	async function leaveRequest(personIndex: number, day: string): Promise<string> {
		return create("LeaveRequest", {
			employeeId: people[personIndex].id,
			administrationId,
			leaveType: "vakantie",
			startDate: `2026-09-${day}`,
			endDate: `2026-09-${day}`,
			hours: 8,
			reason: "Zomervakantie",
			status: "draft",
		});
	}

	async function actionsMenu(page: Page) {
		await expect(page.getByRole("heading", { name: "Leave request" }).first()).toBeVisible();
		await page.getByRole("button", { name: "Actions" }).first().click();

		return page;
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

		for (let i = 1; i <= 4; i++) {
			const lastName = `Wachtrij${i} ${RUN_ID}`;
			const id = await create("Employee", {
				firstName: "Verlof",
				lastName,
				email: `wachtrij.${i}.${RUN_ID}@example.invalid`,
				startDate: "2026-01-01",
				administrationId,
			});
			people.push({ id, lastName });
		}
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${REGISTER}/${row.schema}/${row.id}`).catch(() => undefined);
		}

		await api.dispose();
	});

	// @e2e leave-management::approval-queue-shows-only-submitted-requests
	test("the Leave approval queue lists only submitted requests, the oldest submission first", async ({ page }) => {
		const draftId = await leaveRequest(0, "01");
		const approvedId = await leaveRequest(1, "02");
		const firstSubmitted = await leaveRequest(2, "03");
		const secondSubmitted = await leaveRequest(3, "04");

		await transition(approvedId, "submit");
		await transition(approvedId, "approve");
		await transition(firstSubmitted, "submit");
		await transition(secondSubmitted, "submit");

		expect(await statusOf(draftId)).toBe("draft");
		expect(await statusOf(approvedId)).toBe("approved");

		// The "Leave approval" menu entry is the LeaveRequests page with this query
		// (src/manifest.d/05-menu.json); the entry itself shows only in the
		// standard administration mode, so the page is opened by that address.
		const order = encodeURIComponent('[{"key":"submittedAt","order":"asc"}]');
		await page.goto(`/index.php/apps/humaniq/leave-requests?status=submitted&_order=${order}`);

		const rowOf = (id: string) => page.locator("tbody tr").filter({ hasText: id.slice(0, 8) });
		await expect(rowOf(people[2].id), "the first submitted request is queued").toHaveCount(1, { timeout: 15000 });
		await expect(rowOf(people[3].id), "the second submitted request is queued").toHaveCount(1);
		const first = await rowOf(people[2].id).boundingBox();
		const second = await rowOf(people[3].id).boundingBox();
		expect(first!.y, "the earlier submission leads").toBeLessThan(second!.y);
		for (const absent of [people[0], people[1]]) {
			await expect(
				page.locator("tbody tr").filter({ hasText: absent.id.slice(0, 8) }),
				`${absent.lastName} (draft or approved) is not in the queue`,
			).toHaveCount(0);
		}
	});

	// @e2e leave-management::detail-page-walks-the-existing-workflow
	test("a draft on its page is submitted, then offers Approve and Reject", async ({ page }) => {
		const id = await leaveRequest(0, "07");

		await page.goto(`/index.php/apps/humaniq/leave-requests/${id}`);
		await actionsMenu(page);
		await expect(page.getByRole("menuitem", { name: "Approve", exact: true }), "a draft cannot be approved yet").toHaveCount(0);
		await page.getByRole("menuitem", { name: "Submit", exact: true }).click();

		await expect.poll(() => statusOf(id)).toBe("submitted");
		await page.reload();
		await actionsMenu(page);
		await expect(page.getByRole("menuitem", { name: "Approve", exact: true })).toBeVisible();
		await expect(page.getByRole("menuitem", { name: "Reject", exact: true })).toBeVisible();
		await expect(page.getByRole("menuitem", { name: "Submit", exact: true }), "Submit is spent").toHaveCount(0);
	});
});
