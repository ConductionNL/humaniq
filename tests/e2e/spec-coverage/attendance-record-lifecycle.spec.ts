/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The attendance record's open and closed lifecycle, driven through the
 * register: a record walks close and reopen, a transition that is not declared
 * from the current state is refused, and a record without a clock-in is not
 * stored. Assertions are unconditional (ADR-074).
 */

import type { APIRequestContext } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "../base-url.ts";

const NC_URL = resolveBaseURL();
const OR = `${NC_URL}/index.php/apps/openregister/api/objects`;
const RECORDS = `${OR}/humaniq/AttendanceRecord`;
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };

type Row = Record<string, unknown>;

function idOf(row: Row): string {
	const self = (row["@self"] || {}) as Row;
	return String(self.id || row.id || "");
}

test.describe("attendance record — lifecycle", () => {
	let api: APIRequestContext;
	const created: string[] = [];

	test.beforeAll(async () => {
		api = await request.newContext({
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
			storageState: { cookies: [], origins: [] },
		});
	});

	test.afterAll(async () => {
		for (const id of created) {
			await api.delete(`${RECORDS}/${id}`, { headers: HEADERS });
		}
		await api.dispose();
	});

	async function newRecord(): Promise<string> {
		const res = await api.post(RECORDS, {
			headers: HEADERS,
			data: { employeeId: randomUUID(), date: "2026-07-09", clockIn: "2026-07-09T07:00:00Z" },
		});
		expect(res.ok(), `create failed: ${res.status()} ${await res.text()}`).toBeTruthy();
		const id = idOf((await res.json()) as Row);
		expect(id, "the record must be stored").toBeTruthy();
		created.push(id);
		return id;
	}

	async function statusOf(id: string): Promise<string> {
		const res = await api.get(`${RECORDS}/${id}`, { headers: HEADERS });
		expect(res.ok()).toBeTruthy();
		return String(((await res.json()) as Row).status);
	}

	function transition(id: string, action: string, data: Row = {}) {
		return api.post(`${OR}/${id}/transition`, { headers: HEADERS, data: { action, data } });
	}

	test("a record walks close and reopen", async () => {
		// @e2e time-attendance::record-walks-close-and-reopen
		const id = await newRecord();
		expect(await statusOf(id), "a new record starts open").toBe("open");

		// The transition carries the end of the day and the hours as its input.
		const closed = await transition(id, "sluiten", {
			clockOut: "2026-07-09T15:30:00Z",
			workedHours: 8.5,
		});
		expect(closed.ok(), `sluiten failed: ${closed.status()} ${await closed.text()}`).toBeTruthy();
		const row = (await (await api.get(`${RECORDS}/${id}`, { headers: HEADERS })).json()) as Row;
		expect(row.status).toBe("gesloten");
		expect(row.workedHours, "the carried hours are stored").toBe(8.5);

		const reopened = await transition(id, "heropenen");
		expect(reopened.ok(), `heropenen failed: ${reopened.status()} ${await reopened.text()}`).toBeTruthy();
		expect(await statusOf(id)).toBe("open");
	});

	test("an undeclared transition is refused and the status stays", async () => {
		// @e2e time-attendance::illegal-transition-rejected
		const id = await newRecord();
		const res = await transition(id, "heropenen");

		expect(res.ok(), "heropenen is only declared from gesloten").toBeFalsy();
		expect(await statusOf(id)).toBe("open");
	});

	test("a record without a clock-in is not stored", async () => {
		// @e2e time-attendance::incomplete-record-rejected
		const res = await api.post(RECORDS, {
			headers: HEADERS,
			data: { employeeId: randomUUID(), date: "2026-07-09" },
		});
		expect(res.ok(), "a required property missing must be refused").toBeFalsy();
		expect(res.status()).toBeGreaterThanOrEqual(400);
		expect(res.status()).toBeLessThan(500);
	});
});
