/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Clocking in and out from My attendance, and the manager's Attendance today
 * view, the way an employee and a manager use them in the browser.
 *
 * Clock in and Clock out sit in the Actions menu of the attendance list. The
 * server stamps the record with the caller's own employee and user id and
 * derives the worked hours; the assertions read both off the page and out of
 * the register, so a toast that says "clocked in" without a record does not
 * pass. The signed-in account (`admin`) is the employee here, so the run owns
 * admin's open day: any open record admin has before the run is closed by the
 * suite first, and every record it writes is removed afterwards.
 *
 * The today view is fed with a run-scoped unit of four people: one clocked in
 * before their roster, one clocked in after the start of their roster, one on
 * approved leave and one with nothing, so the four statuses on screen belong
 * to this run alone.
 */

import type { APIRequestContext, Locator, Page } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "./base-url.ts";

const NC_URL = resolveBaseURL();
const OR_API = `${NC_URL}/index.php/apps/openregister/api/objects`;
const OR_BASE = `${OR_API}/humaniq`;
const HEADERS = {
	"OCS-APIRequest": "true",
	"Content-Type": "application/json",
};
const RUN_ID = randomUUID().slice(0, 6);
const ME = ADMIN_CREDENTIALS.username;

test.use({ timezoneId: "UTC", locale: "en-US" });

type Row = Record<string, unknown>;

/** Read an object's id out of either payload shape OpenRegister returns. */
function idOf(row: Row | undefined): string {
	const self = (row?.["@self"] || {}) as Row;

	return String(self.id || row?.id || "");
}

/** A date as the list prints it ("December 12"). */
function listed(day: string): string {
	return new Date(`${day}T12:00:00Z`).toLocaleDateString("en-US", {
		month: "long",
		day: "numeric",
		timeZone: "UTC",
	});
}

test.describe.serial("clocking in and out, and who is in today", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let administrationId = "";
	let today = "";
	let openId = "";

	async function create(schema: string, data: Row): Promise<string> {
		const response = await api.post(`${OR_BASE}/${schema}`, { data });
		expect(
			response.ok(),
			`${schema} fixture must be created: ${await response.text()}`,
		).toBeTruthy();
		const id = idOf(await response.json());
		expect(id).not.toBe("");
		cleanup.push({ schema, id });

		return id;
	}

	async function read(schema: string, id: string): Promise<Row> {
		const response = await api.get(`${OR_BASE}/${schema}/${id}`);
		expect(response.ok()).toBeTruthy();

		return (await response.json()) as Row;
	}

	async function myRecords(status?: string): Promise<Row[]> {
		const query = status ? `&status=${status}` : "";
		const response = await api.get(
			`${OR_BASE}/AttendanceRecord?userId=${ME}${query}&_limit=200`,
		);
		expect(response.ok()).toBeTruthy();
		const rows =
			((await response.json()) as { results?: Row[] }).results ?? [];

		return rows.filter(
			(row) =>
				row.userId === ME &&
				(status === undefined || row.status === status),
		);
	}

	/** My attendance, reached the way an employee does: from My HR. */
	async function openMyAttendance(page: Page): Promise<void> {
		await page.goto("/index.php/apps/humaniq/attendance");
		await page.getByText("My HR", { exact: true }).click();
		await page.getByRole("link", { name: "My attendance" }).click();
		await expect(page).toHaveURL(/attendance\?userId=@me/);
	}

	/** An item of the list's Actions menu. */
	async function listAction(page: Page, item: string): Promise<void> {
		await page.getByRole("button", { name: "Actions" }).first().click();
		await page.getByRole("menuitem", { name: item, exact: true }).click();
	}

	/** The list prints a recent date relative ("16 hours ago"), an older one as "July 9". */
	function shown(day: string): RegExp {
		return day === today
			? new RegExp(`${listed(day)}|\\b(seconds?|minutes?|hours?) ago\\b`)
			: new RegExp(listed(day));
	}

	function rowsOn(page: Page, day: string): Locator {
		return page
			.locator("tbody tr")
			.filter({
				has: page.locator("td:nth-child(3)", { hasText: shown(day) }),
			});
	}

	test.beforeAll(async () => {
		api = await request.newContext({
			extraHTTPHeaders: HEADERS,
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
		});

		const context = await api.get(
			`${NC_URL}/index.php/apps/humaniq/api/administration/context`,
		);
		expect(context.ok()).toBeTruthy();
		administrationId = String(
			((await context.json()) as Row).activeAdministrationId ?? "",
		);
		expect(administrationId).not.toBe("");

		const now = await api.get(
			`${NC_URL}/index.php/apps/humaniq/api/attendance/today`,
		);
		expect(now.ok()).toBeTruthy();
		today = String(((await now.json()) as Row).date ?? "");
		expect(today).toMatch(/^\d{4}-\d{2}-\d{2}$/);

		// The run owns admin's working day: close a day left open before it.
		for (const open of await myRecords("open")) {
			const closed = await api.post(
				`${OR_API}/${idOf(open)}/transition`,
				{
					data: {
						action: "sluiten",
						data: {
							clockOut: new Date().toISOString(),
							workedHours: 0,
						},
					},
				},
			);
			expect(
				closed.ok(),
				`a day left open must be closed first: ${await closed.text()}`,
			).toBeTruthy();
		}

		// admin's linked employee; the clock-in stamps it.
		const linked = await api.get(
			`${OR_BASE}/Employee?nextcloudUserId=${ME}&_limit=50`,
		);
		const people = (
			((await linked.json()) as { results?: Row[] }).results ?? []
		).filter((row) => row.nextcloudUserId === ME);
		if (people.length === 0) {
			await create("Employee", {
				firstName: "Klok",
				lastName: `Zelf ${RUN_ID}`,
				email: `klok.${RUN_ID}@example.invalid`,
				startDate: "2026-01-01",
				nextcloudUserId: ME,
				administrationId,
			});
		}
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api
				.delete(`${OR_BASE}/${row.schema}/${row.id}`)
				.catch(() => undefined);
		}

		await api.dispose();
	});

	// @e2e time-attendance::an-employee-clocks-in-at-the-start-of-the-day
	test("Clock in on My attendance opens today's record, stamped with my employee and my account", async ({
		page,
	}) => {
		const before = (await myRecords()).length;
		await openMyAttendance(page);
		await listAction(page, "Clock in");
		await expect(
			page
				.getByText(
					"You are clocked in. Your day is open until you clock out.",
				)
				.first(),
		).toBeVisible();

		await expect.poll(async () => (await myRecords("open")).length).toBe(1);
		const [open] = await myRecords("open");
		openId = idOf(open);
		cleanup.push({ schema: "AttendanceRecord", id: openId });
		expect((await myRecords()).length).toBe(before + 1);
		expect(open.date).toBe(today);
		expect(open.userId).toBe(ME);
		const employee = await read("Employee", String(open.employeeId));
		expect(
			employee.nextcloudUserId,
			"the record names my own employee",
		).toBe(ME);
		const clockedAt = Date.parse(String(open.clockIn));
		expect(
			Math.abs(Date.now() - clockedAt),
			"clockIn is the moment of the click",
		).toBeLessThan(5 * 60_000);

		await page.reload();
		await expect(
			rowsOn(page, today).filter({ hasText: "Open" }),
		).toHaveCount(1);
	});

	// @e2e time-attendance::a-second-clock-in-on-an-open-day-is-refused
	test("a second Clock in while the day is open is refused and writes nothing", async ({
		page,
	}) => {
		const before = (await myRecords()).length;
		await openMyAttendance(page);
		await listAction(page, "Clock in");

		await expect(
			page.getByText(/already (be )?open/).first(),
		).toBeVisible();
		expect((await myRecords()).length, "no second record").toBe(before);
		expect(await myRecords("open")).toHaveLength(1);
		await expect(
			rowsOn(page, today).filter({ hasText: "Open" }),
		).toHaveCount(1);
	});

	// @e2e time-attendance::an-employee-clocks-out-at-the-end-of-the-day
	test("Clock out after 8.5 hours with a 30-minute break closes the day at 8 worked hours", async ({
		page,
	}) => {
		// GIVEN the day opened 8.5 hours ago with a 30 minute break.
		const start = new Date(Date.now() - 510 * 60_000).toISOString();
		const moved = await api.patch(`${OR_BASE}/AttendanceRecord/${openId}`, {
			data: { clockIn: start, breakMinutes: 30 },
		});
		expect(
			moved.ok(),
			`the open day must take the earlier start: ${await moved.text()}`,
		).toBeTruthy();

		await openMyAttendance(page);
		await listAction(page, "Clock out");
		const confirm = page.getByRole("dialog");
		if (await confirm.isVisible().catch(() => false)) {
			await confirm
				.getByRole("button", { name: /^(Confirm|Clock out|OK|Yes)$/ })
				.last()
				.click();
		}
		await expect(
			page
				.getByText(
					"You are clocked out. Your worked hours are recorded.",
				)
				.first(),
		).toBeVisible();

		await expect
			.poll(async () => (await read("AttendanceRecord", openId)).status)
			.toBe("gesloten");
		const closed = await read("AttendanceRecord", openId);
		expect(Date.parse(String(closed.clockOut))).toBeGreaterThan(
			Date.parse(start),
		);
		const worked = Number(closed.workedHours);
		expect(worked).toBeGreaterThanOrEqual(8);
		expect(worked).toBeLessThan(8.1);

		await page.reload();
		await expect(
			rowsOn(page, today).filter({ hasText: "Open" }),
		).toHaveCount(0);
		const row = rowsOn(page, today).filter({ hasText: "Closed" });
		await expect(row).toHaveCount(1);
		// The worked-hours column.
		await expect(row.locator("td:nth-child(6)")).toHaveText(
			/^\s*8(\.0\d?)?\s*$/,
		);
	});

	// @e2e time-attendance::self-service-page-shows-only-own-records
	test("My attendance lists my own days, newest first, and nobody else's", async ({
		page,
	}) => {
		const other = await create("Employee", {
			firstName: "Ander",
			lastName: `Klok ${RUN_ID}`,
			email: `ander.${RUN_ID}@example.invalid`,
			startDate: "2026-01-01",
			administrationId,
		});
		const own = String((await read("AttendanceRecord", openId)).employeeId);
		const day = (
			date: string,
			employeeId: string,
			userId?: string,
		): Row => ({
			employeeId,
			date,
			clockIn: `${date}T08:00:00Z`,
			clockOut: `${date}T16:00:00Z`,
			workedHours: 8,
			// A record starts open; the list shows it whatever its status.
			status: "open",
			administrationId,
			...(userId ? { userId } : {}),
		});
		await create("AttendanceRecord", day("2026-03-02", own, ME));
		await create("AttendanceRecord", day("2026-03-03", own, ME));
		await create("AttendanceRecord", day("2026-03-04", other));

		await openMyAttendance(page);
		await expect(rowsOn(page, "2026-03-03")).toHaveCount(1);
		await expect(rowsOn(page, "2026-03-02")).toHaveCount(1);
		await expect(
			rowsOn(page, "2026-03-04"),
			"a day without my user id is not mine",
		).toHaveCount(0);

		const dates = await page
			.locator("tbody tr")
			.evaluateAll((rows) =>
				rows.map((row) =>
					(row.querySelectorAll("td")[2]?.textContent || "").trim(),),);
		const index = (date: string) =>
			dates.findIndex((text) => shown(date).test(text));
		expect(index(today), "today, the newest day, comes first").toBeLessThan(
			index("2026-03-03"),
		);
		expect(index("2026-03-03")).toBeLessThan(index("2026-03-02"));
	});

	// @e2e time-attendance::a-team-at-0930
	test("the today view reads present, late, away and not clocked in for a team of four", async ({
		page,
	}) => {
		const unit = await create("OrgUnit", {
			name: `Klokteam ${RUN_ID}`,
			type: "team",
			active: true,
			administrationId,
		});
		const person = async (firstName: string): Promise<string> => {
			const id = await create("Employee", {
				firstName,
				lastName: `Team ${RUN_ID}`,
				email: `${firstName.toLowerCase()}.team.${RUN_ID}@example.invalid`,
				startDate: "2026-01-01",
				administrationId,
			});
			await create("OrgAssignment", {
				employeeId: id,
				orgUnitId: unit,
				startDate: "2026-01-01",
				administrationId,
			});

			return id;
		};
		const early = await person("Vroeg");
		const late = await person("Laat");
		const away = await person("Weg");
		await person("Nergens");

		await create("AttendanceRecord", {
			employeeId: early,
			date: today,
			clockIn: `${today}T08:00:00Z`,
			status: "open",
			administrationId,
		});
		await create("AttendanceRecord", {
			employeeId: late,
			date: today,
			clockIn: `${today}T09:15:00Z`,
			status: "open",
			administrationId,
		});
		await create("RosterAssignment", {
			rosterId: randomUUID(),
			shiftId: randomUUID(),
			employeeId: late,
			date: today,
			plannedStart: `${today}T09:00:00Z`,
			plannedEnd: `${today}T17:00:00Z`,
		});
		const leave = await create("LeaveRequest", {
			employeeId: away,
			leaveType: "holiday",
			startDate: today,
			endDate: today,
			hours: 8,
			status: "draft",
			administrationId,
		});
		for (const action of ["submit", "approve"]) {
			const moved = await api.post(`${OR_API}/${leave}/transition`, {
				data: { action },
			});
			expect(
				moved.ok(),
				`${action} must land: ${await moved.text()}`,
			).toBeTruthy();
		}

		await page.goto("/index.php/apps/humaniq/attendance/today");
		const row = (name: string) =>
			page.getByRole("row").filter({ hasText: `${name} Team ${RUN_ID}` });
		// The status column shows the translated label ("Present"), not the key.
		await expect(row("Vroeg")).toContainText(/present/i);
		await expect(row("Laat")).toContainText(/late/i);
		await expect(row("Weg")).toContainText(/away/i);
		await expect(row("Nergens")).toContainText(/not.clocked.in/i);
		// The roster start the late one is judged against is on the row too.
		await expect(row("Laat").getByRole("cell").nth(3)).not.toHaveText(
			/^\s*—?\s*$/,
		);
		await expect(row("Vroeg").getByRole("cell").nth(3)).toHaveText(
			/^\s*—\s*$/,
		);
	});
});
