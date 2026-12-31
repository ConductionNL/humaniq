/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Leave types, the submit conditions and the department leave schedule, read
 * in the browser.
 *
 * tests/e2e/spec-coverage/leave-department-schedule.spec.ts pins the same
 * behaviour at the API (the guard is resolved, the schedule endpoint routes).
 * This file drives the screens a person uses: the Leave types index, the leave
 * request page's Submit button and the Department leave schedule. Fixtures are
 * written through OpenRegister under a run-scoped name and removed afterwards;
 * every THEN is read off the page.
 *
 * @e2e leave-management::a-new-leave-kind-is-added-without-a-release
 * @e2e leave-management::a-calamiteitenverlof-without-a-reason-does-not-submit
 * @e2e leave-management::a-draft-is-not-judged-yet
 * @e2e leave-management::august-is-read-in-one-view
 * @e2e leave-management::a-withdrawn-request-leaves-the-schedule-at-once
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
const TYPE_CODE = `zorgverlof-${RUN_ID}`;
const TYPE_LABEL = `Zorgverlof ${RUN_ID}`;

/** Read an object's id out of either payload shape OpenRegister returns. */
function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;

	return String(self.id || row?.id || "");
}

test.describe.serial("leave types, submit conditions and the department schedule", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	const employees: Array<{ id: string; lastName: string }> = [];
	const requests: Array<{ id: string; status: string; start: string; end: string; employeeId: string }> = [];
	let draftId = "";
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

	/** The page's lifecycle actions live in the header Actions menu. */
	async function submitItem(page: Page) {
		await expect(page.getByRole("heading", { name: "Leave request" }).first()).toBeVisible();
		await page.getByRole("button", { name: "Actions" }).first().click();

		return page.getByRole("menuitem", { name: "Submit" });
	}

	/** The schedule's rows for this run's people, read off the rendered table. */
	async function scheduleRows(page: Page) {
		await page.goto("/index.php/apps/humaniq/verlofrooster");
		await expect(page.getByRole("heading", { name: "Department leave schedule" }).first()).toBeVisible();

		await expect(page.locator("tbody tr").first()).toBeVisible();

		return page.locator("tbody tr");
	}

	/** A request's row: its employee reference is the first column. */
	function rowOf(rows: Locator, employeeId: string): Locator {
		return rows.filter({ hasText: employeeId.slice(0, 8) });
	}

	test.beforeAll(async () => {
		api = await request.newContext({
			extraHTTPHeaders: HEADERS,
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
		});

		// The schedule page filters on the caller's active administration, so the
		// fixtures stand in it rather than in none.
		const context = await api.get(`${NC_URL}/index.php/apps/humaniq/api/administration/context`);
		expect(context.ok()).toBeTruthy();
		administrationId = String(((await context.json()) as Record<string, unknown>).activeAdministrationId ?? "");
		expect(administrationId, "the admin has an active administration").not.toBe("");

		for (let i = 1; i <= 6; i++) {
			const lastName = `Rooster${i} ${RUN_ID}`;
			const id = await create("Employee", {
				firstName: "Verlof",
				lastName,
				email: `verlof.${i}.${RUN_ID}@example.invalid`,
				startDate: "2026-01-01",
				administrationId,
			});
			employees.push({ id, lastName });
		}
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${REGISTER}/${row.schema}/${row.id}`).catch(() => undefined);
		}

		await api.dispose();
	});

	test("a new kind of leave is a row on the Leave types page, written without a release", async ({ page }) => {
		await create("LeaveType", {
			code: TYPE_CODE,
			label: TYPE_LABEL,
			drawsFromBalance: false,
			requiresReason: true,
			active: true,
		});

		await page.goto("/index.php/apps/humaniq/verlofsoorten");
		const row = page.locator("tbody tr").filter({ hasText: TYPE_LABEL });
		await expect(row, "the type an administrator wrote is offered on the types page").toHaveCount(1);
		await expect(row).toContainText(TYPE_CODE);
	});

	test("a draft without the reason its type asks for is stored and shown without a refusal", async ({ page }) => {
		draftId = await create("LeaveRequest", {
			employeeId: employees[0].id,
			administrationId,
			leaveType: TYPE_CODE,
			startDate: "2026-08-03",
			endDate: "2026-08-03",
			hours: 8,
			status: "draft",
		});

		await page.goto(`/index.php/apps/humaniq/leave-requests/${draftId}`);
		await expect(await submitItem(page), "a draft offers Submit").toBeVisible();
		await page.keyboard.press("Escape");
		await expect(page.getByText("is een reden verplicht")).toHaveCount(0);
		expect(await statusOf(draftId)).toBe("draft");
	});

	test("Submit on a request without the reason its type needs is refused, naming the reason", async ({ page }) => {
		await page.goto(`/index.php/apps/humaniq/leave-requests/${draftId}`);
		await (await submitItem(page)).click();

		await expect(page.getByText(`Voor ${TYPE_LABEL} is een reden verplicht`).first()).toBeVisible();
		expect(await statusOf(draftId), "the refused submit must not land").toBe("draft");

		// Control: with the reason given, the same button submits.
		const patched = await api.patch(`${OR_BASE}/${REGISTER}/LeaveRequest/${draftId}`, {
			data: { reason: "Zorg voor een ouder" },
		});
		expect(patched.ok()).toBeTruthy();
		await page.reload();
		await (await submitItem(page)).click();
		await expect.poll(() => statusOf(draftId)).toBe("submitted");
		await expect(page.getByText("is een reden verplicht")).toHaveCount(0);
	});

	test("August is read in one view: six people, their periods and statuses", async ({ page }) => {
		const plan = [
			["approved", "2026-08-03", "2026-08-07"],
			["approved", "2026-08-10", "2026-08-14"],
			["approved", "2026-08-17", "2026-08-21"],
			["approved", "2026-08-24", "2026-08-28"],
			["submitted", "2026-08-04", "2026-08-05"],
			["submitted", "2026-08-26", "2026-08-27"],
		];

		for (const [i, [status, start, end]] of plan.entries()) {
			const id = await create("LeaveRequest", {
				employeeId: employees[i].id,
				administrationId,
				leaveType: TYPE_CODE,
				reason: "Mantelzorg",
				startDate: start,
				endDate: end,
				hours: 8,
				status: "draft",
			});
			await transition(id, "submit");
			if (status === "approved") {
				await transition(id, "approve");
			}
			expect(await statusOf(id), `fixture ${i} reaches ${status} through its own lifecycle`).toBe(status);
			requests.push({ id, status, start, end, employeeId: employees[i].id });
		}

		const rows = await scheduleRows(page);

		for (const r of requests) {
			// employees[0] also holds the submitted request of the previous test.
			const row = rowOf(rows, r.employeeId).filter({ hasText: r.status === "approved" ? /Approved/ : /Submitted/ });
			await expect(row, `${r.employeeId} stands on the schedule as ${r.status}`).toHaveCount(1);
			const day = Number(r.start.slice(8));
			await expect(row, "the period starts where the request does").toContainText(`August ${day}`);
		}
	});

	test("a withdrawn request is gone from the next read of the schedule", async ({ page }) => {
		const withdrawn = requests[5];
		const kept = requests[4];

		let rows = await scheduleRows(page);
		await expect(rowOf(rows, withdrawn.employeeId)).toHaveCount(1);

		const removed = await api.delete(`${OR_BASE}/${REGISTER}/LeaveRequest/${withdrawn.id}`);
		expect(removed.ok(), "the submitted request must be removable").toBeTruthy();

		rows = await scheduleRows(page);
		await expect(rowOf(rows, kept.employeeId), "the other submitted request stays").toHaveCount(1);
		await expect(rowOf(rows, withdrawn.employeeId)).toHaveCount(0);
	});
});
