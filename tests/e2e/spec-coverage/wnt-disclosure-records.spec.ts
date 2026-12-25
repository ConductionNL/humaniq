/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The WNT fields on an employee and the annual disclosure rows, through the
 * register the app stores them in: a topfunctionaris mark that persists, an
 * exemption ground that stays distinct, a disclosure that publishes, and a
 * year's report that is the filtered set of rows. Assertions are unconditional
 * (ADR-074).
 */

import type { APIRequestContext } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "../base-url.ts";

const NC_URL = resolveBaseURL();
const OR = `${NC_URL}/index.php/apps/openregister/api/objects`;
const REGISTER = `${OR}/humaniq`;
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };
const RUN_ID = `e2e-wnt-${randomUUID().slice(0, 8)}`;
/* A year no real disclosure carries, so the filtered set holds only this run's rows. */
const YEAR = String(3000 + Math.floor(Math.random() * 6000));

type Row = Record<string, unknown>;

function idOf(row: Row): string {
	const self = (row["@self"] || {}) as Row;
	return String(self.id || row.id || "");
}

test.describe("wnt disclosure — the records", () => {
	let api: APIRequestContext;
	const created: Array<{ schema: string; id: string }> = [];

	test.beforeAll(async () => {
		api = await request.newContext({
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
			storageState: { cookies: [], origins: [] },
		});
	});

	test.afterAll(async () => {
		for (const { schema, id } of created.reverse()) {
			await api.delete(`${REGISTER}/${schema}/${id}`, { headers: HEADERS });
		}
		await api.dispose();
	});

	async function make(schema: string, data: Row): Promise<string> {
		const res = await api.post(`${REGISTER}/${schema}`, { headers: HEADERS, data });
		expect(res.ok(), `create ${schema}: ${res.status()} ${await res.text()}`).toBeTruthy();
		const id = idOf((await res.json()) as Row);
		expect(id, `${schema} must be a stored row`).toBeTruthy();
		created.push({ schema, id });
		return id;
	}

	async function read(schema: string, id: string): Promise<Row> {
		const res = await api.get(`${REGISTER}/${schema}/${id}`, { headers: HEADERS });
		expect(res.ok(), `read ${schema}: ${res.status()}`).toBeTruthy();
		return (await res.json()) as Row;
	}

	async function patch(schema: string, id: string, data: Row): Promise<void> {
		const res = await api.patch(`${REGISTER}/${schema}/${id}`, { headers: HEADERS, data });
		expect(res.ok(), `update ${schema}: ${res.status()} ${await res.text()}`).toBeTruthy();
	}

	async function newEmployee(extra: Row = {}): Promise<string> {
		return make("Employee", { lastName: `${RUN_ID} medewerker`, startDate: "2026-01-01", ...extra });
	}

	test("an employee is marked as topfunctionaris and the exemption ground stays empty", async () => {
		// @e2e wnt-disclosure::an-employee-is-marked-as-topfunctionaris
		const id = await newEmployee();
		expect((await read("Employee", id)).wntTopfunctionaris, "the mark defaults to false").toBe(false);

		await patch("Employee", id, { wntTopfunctionaris: true });
		const after = await read("Employee", id);
		expect(after.wntTopfunctionaris, "the mark persists").toBe(true);
		expect(after.wntUitzonderingReden ?? null, "the ground stays null until it is set").toBeNull();
	});

	test("a transitional exemption ground persists distinct from the other ground and from null", async () => {
		// @e2e wnt-disclosure::a-transitional-exemption-is-recorded
		const id = await newEmployee({ wntTopfunctionaris: true });

		await patch("Employee", id, { wntUitzonderingReden: "ontheffing-minister" });
		expect((await read("Employee", id)).wntUitzonderingReden).toBe("ontheffing-minister");

		await patch("Employee", id, { wntUitzonderingReden: "overgangsrecht" });
		expect((await read("Employee", id)).wntUitzonderingReden).toBe("overgangsrecht");

		// The ground is an enum: a value outside it is refused, not stored.
		const bad = await api.patch(`${REGISTER}/Employee/${id}`, {
			headers: HEADERS,
			data: { wntUitzonderingReden: "zomaar" },
		});
		expect(bad.ok(), "a ground outside the enum must be refused").toBeFalsy();
		expect((await read("Employee", id)).wntUitzonderingReden, "the refused write changes nothing").toBe(
			"overgangsrecht",
		);
	});

	test("a disclosure starts as concept and the publiceren transition publishes it", async () => {
		// @e2e wnt-disclosure::a-disclosure-is-recorded-and-published
		const employeeId = await newEmployee({ wntTopfunctionaris: true });
		const id = await make("WntDisclosure", {
			employeeId,
			year: YEAR,
			totalCompensation: 150000,
			status: "concept",
		});
		expect((await read("WntDisclosure", id)).status).toBe("concept");

		const res = await api.post(`${OR}/${id}/transition`, { headers: HEADERS, data: { action: "publiceren" } });
		expect(res.ok(), `publiceren failed: ${res.status()} ${await res.text()}`).toBeTruthy();
		expect((await read("WntDisclosure", id)).status).toBe("gepubliceerd");

		// Published is terminal for this transition: publishing again is refused.
		const again = await api.post(`${OR}/${id}/transition`, { headers: HEADERS, data: { action: "publiceren" } });
		expect(again.ok(), "a published disclosure cannot be published again").toBeFalsy();
	});

	test("a year's report is the set of its disclosure rows, filtered on the year", async () => {
		// @e2e wnt-disclosure::the-annual-report-is-the-filtered-set-not-a-separate-object
		const year = String(Number(YEAR) + 1);
		const ids: string[] = [];
		for (let i = 0; i < 3; i++) {
			const employeeId = await newEmployee({ wntTopfunctionaris: true });
			ids.push(
				await make("WntDisclosure", { employeeId, year, totalCompensation: 100000 + i, status: "concept" }),
			);
		}
		// A row of another year is the control that proves the filter filters.
		const otherEmployee = await newEmployee({ wntTopfunctionaris: true });
		const other = await make("WntDisclosure", {
			employeeId: otherEmployee,
			year: YEAR,
			totalCompensation: 1,
			status: "concept",
		});

		const res = await api.get(`${REGISTER}/WntDisclosure?year=${year}&_limit=50`, { headers: HEADERS });
		expect(res.ok(), `list failed: ${res.status()}`).toBeTruthy();
		const body = await res.json();
		const rows = (Array.isArray(body) ? body : body.results || []) as Row[];
		const got = rows.map(idOf).sort();

		expect(got, "exactly the three rows of that year").toEqual([...ids].sort());
		expect(got, "a row of another year is not in the set").not.toContain(other);
	});
});
