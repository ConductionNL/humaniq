/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A general entry (a stopped timer without a case, ticket or project) is linked
 * to its object from Mijn uren: the employee searches, picks a result, and the
 * entry is saved with both reference fields.
 *
 * The journey needs an object another app provides. It asks the search endpoint
 * for one, and is skipped WITH the reason when the live instance has none.
 *
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
 */

import type { APIRequestContext } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "../base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects`;
const HUMANIQ_API = `${NC_URL}/index.php/apps/humaniq/api`;
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };

/** The uuid of an OpenRegister row, wherever the response carries it. */
function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;
	return String(self.id || row?.id || "");
}

test.describe.configure({ mode: "serial" });

test.describe("hours — linking a general entry to its object", () => {
	let api: APIRequestContext;
	let entryId = "";

	test.beforeAll(async () => {
		api = await request.newContext({ httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" } });
		await api.post(`${HUMANIQ_API}/time-entries/timer/stop`, { headers: HEADERS, data: {} });
		const started = await api.post(`${HUMANIQ_API}/time-entries/timer/start`, { headers: HEADERS, data: {} });
		expect(started.status(), await started.text()).toBe(200);
		const stopped = await api.post(`${HUMANIQ_API}/time-entries/timer/stop`, { headers: HEADERS, data: {} });
		entryId = idOf((await stopped.json()).entry);
	});

	test.afterAll(async () => {
		if (entryId !== "") {
			await api.delete(`${OR_BASE}/humaniq/TimeEntry/${entryId}`, { headers: HEADERS });
		}
		await api.dispose();
	});

	test("the search answers a list of objects with their type and uuid", async () => {
		// @e2e hours-leaf::link-the-object-when-booking
		const res = await api.get(`${HUMANIQ_API}/time-entries/host-objects`, { headers: HEADERS, params: { text: "a" } });

		expect(res.status()).toBe(200);
		const body = await res.json();
		expect(Array.isArray(body.results)).toBe(true);
		for (const match of body.results) {
			expect(match.type).toMatch(/^[^:]+:[^:]+$/);
			expect(match.ref).toBeTruthy();
		}
	});

	test("Mijn uren links the entry to the chosen object", async ({ page }) => {
		// @e2e hours-leaf::link-the-object-when-booking
		expect(entryId, "the stopped general timer must be a stored row").toBeTruthy();
		const probe = await (await api.get(`${HUMANIQ_API}/time-entries/host-objects`, { headers: HEADERS, params: { text: "a" } })).json();
		test.skip(probe.results.length === 0, "no provider app holds an object to link on this instance");

		await page.goto(`${NC_URL}/index.php/apps/humaniq/mijn/uren`);
		const linker = page.getByTestId("general-entry-linker");
		await expect(linker).toBeVisible({ timeout: 30_000 });

		await linker.getByTestId("general-entry-search").first().fill("a");
		await linker.getByTestId("general-entry-choice").first().click();

		await expect.poll(async () => {
			const stored = await (await api.get(`${OR_BASE}/humaniq/TimeEntry/${entryId}`, { headers: HEADERS })).json();
			return Boolean(stored.domainObjectType) && Boolean(stored.domainObjectRef);
		}, { timeout: 15_000 }).toBe(true);
	});

	test("half a reference is refused on update", async () => {
		// @e2e hours-leaf::half-a-reference-is-still-refused
		const res = await api.patch(`${OR_BASE}/humaniq/TimeEntry/${entryId}`, { headers: HEADERS, data: { domainObjectType: "", domainObjectRef: "x" } });

		expect(res.status()).toBeGreaterThanOrEqual(400);
	});
});
