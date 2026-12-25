/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The guards on the loonbeslag activate, settle and withdraw endpoints, in the
 * order the spec fixes: the caller's role first, then the id, then the status.
 * A garnishment must not be probe-able by a caller who may not touch it, and a
 * refused transition must leave the record exactly as it was. Assertions are
 * unconditional (ADR-074).
 */

import type { APIRequestContext } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "../base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects/humaniq/Loonbeslag`;
const API = `${NC_URL}/index.php/apps/humaniq/api/loonbeslag`;
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };
const RUN_ID = `e2e-beslag-${randomUUID().slice(0, 8)}`;

test.describe("loonbeslag — transition guards", () => {
	let api: APIRequestContext;
	const created: string[] = [];
	const users: string[] = [];

	test.beforeAll(async () => {
		api = await request.newContext({ httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" } });
	});

	test.afterAll(async () => {
		for (const id of created) {
			await api.delete(`${OR_BASE}/${id}`, { headers: HEADERS });
		}
		for (const uid of users) {
			await api.delete(`${NC_URL}/ocs/v2.php/cloud/users/${uid}`, { headers: HEADERS });
		}
		await api.dispose();
	});

	async function newBeslag(): Promise<string> {
		const res = await api.post(OR_BASE, {
			headers: HEADERS,
			data: {
				employeeId: randomUUID(),
				creditor: `${RUN_ID} schuldeiser`,
				dossierRef: `${RUN_ID}-dossier`,
				totalClaim: 1000,
				orderedAmount: 100,
				beslagvrijeVoet: 1500,
				status: "concept",
				effectiveFrom: "2026-01-01",
			},
		});
		expect(res.ok(), `fixture creation failed: ${res.status()} ${await res.text()}`).toBeTruthy();
		const body = await res.json();
		const id = String(body["@self"]?.id ?? body.id ?? "");
		expect(id, "the fixture must be a stored row").toBeTruthy();
		created.push(id);
		return id;
	}

	async function statusOf(id: string): Promise<string> {
		const res = await api.get(`${OR_BASE}/${id}`, { headers: HEADERS });
		expect(res.ok(), `read failed: ${res.status()}`).toBeTruthy();
		return String((await res.json()).status);
	}

	test("a caller outside admin and HR is refused before any lookup", async () => {
		// @e2e loonbeslag::a-non-adminhr-caller-is-refused-before-any-resolve
		const uid = `e2e-plain-${randomUUID().slice(0, 8)}`;
		const password = `Pw-${randomUUID()}`;
		const made = await api.post(`${NC_URL}/ocs/v2.php/cloud/users?format=json`, {
			headers: HEADERS,
			data: { userid: uid, password },
		});
		expect(made.ok(), `user creation failed: ${made.status()}`).toBeTruthy();
		users.push(uid);

		const id = await newBeslag();
		// storageState is emptied: the project default is the admin's session cookie.
		const plain = await request.newContext({
			storageState: { cookies: [], origins: [] },
			httpCredentials: { username: uid, password, send: "always" },
		});
		try {
			// The same answer for a record that exists and one that does not: a
			// refused caller cannot tell the two apart.
			const real = await plain.post(`${API}/activate`, { headers: HEADERS, data: { loonbeslagId: id } });
			const ghost = await plain.post(`${API}/activate`, {
				headers: HEADERS,
				data: { loonbeslagId: randomUUID() },
			});
			expect(real.status()).toBe(403);
			expect(ghost.status()).toBe(403);
		} finally {
			await plain.dispose();
		}

		expect(await statusOf(id), "a refused caller changes nothing").toBe("concept");
	});

	test("an unknown loonbeslagId is a 404 and never reaches the write", async () => {
		// @e2e loonbeslag::an-unauthorized-or-unknown-loonbeslagid-never-reaches-the-write
		const res = await api.post(`${API}/settle`, {
			headers: HEADERS,
			data: { loonbeslagId: randomUUID() },
		});
		expect(res.status()).toBe(404);
		expect((await res.json()).error, "the refusal carries a sentence").toBeTruthy();
	});

	test("settle refuses a concept loonbeslag and leaves its status alone", async () => {
		// @e2e loonbeslag::settle-refuses-a-non-actief-loonbeslag
		const id = await newBeslag();
		const res = await api.post(`${API}/settle`, { headers: HEADERS, data: { loonbeslagId: id } });

		expect(res.status()).toBe(400);
		expect((await res.json()).error).toContain("concept");
		expect(await statusOf(id), "the refused settle must not write").toBe("concept");
	});

	test("positive control: activate then settle walk the record through its states", async () => {
		const id = await newBeslag();

		const activated = await api.post(`${API}/activate`, { headers: HEADERS, data: { loonbeslagId: id } });
		expect(activated.ok(), `activate failed: ${activated.status()} ${await activated.text()}`).toBeTruthy();
		expect(await statusOf(id)).toBe("actief");

		const settled = await api.post(`${API}/settle`, { headers: HEADERS, data: { loonbeslagId: id } });
		expect(settled.ok(), `settle failed: ${settled.status()} ${await settled.text()}`).toBeTruthy();
		expect(await statusOf(id)).toBe("voldaan");
	});
});
