/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A general timer: one that runs without a case, ticket or project, started
 * from the API or from the `?timer=start` link the Launchpad hours widget opens.
 *
 * The one-timer rule is per USER and the acting admin is shared across the
 * timer specs, so every test starts and ends with nothing running.
 *
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md
 */

import type { APIRequestContext } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "../base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects`;
const HUMANIQ_API = `${NC_URL}/index.php/apps/humaniq/api`;
const HEADERS = {
	"OCS-APIRequest": "true",
	"Content-Type": "application/json",
};

/** The uuid of an OpenRegister row, wherever the response carries it. */
function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;
	return String(self.id || row?.id || "");
}

test.describe.configure({ mode: "serial" });

test.describe("hours leaf — a general timer without an object", () => {
	let api: APIRequestContext;
	const cleanup: string[] = [];

	/** Stop whatever runs and remember its row for cleanup. */
	async function stopAny(): Promise<void> {
		const res = await api.post(`${HUMANIQ_API}/time-entries/timer/stop`, { headers: HEADERS, data: {} });
		if (res.ok()) {
			const id = idOf((await res.json()).entry);
			if (id !== "") {
				cleanup.push(id);
			}
		}
	}

	test.beforeAll(async () => {
		api = await request.newContext({ httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" } });
		await stopAny();
	});

	test.afterAll(async () => {
		await stopAny();
		for (const id of cleanup) {
			await api.delete(`${OR_BASE}/humaniq/TimeEntry/${id}`, { headers: HEADERS });
		}
		await api.dispose();
	});

	test("a start without an object runs a general timer", async () => {
		// @e2e hours-leaf::starting-a-general-timer
		const res = await api.post(`${HUMANIQ_API}/time-entries/timer/start`, { headers: HEADERS, data: {} });

		expect(res.status(), await res.text()).toBe(200);
		const body = await res.json();
		expect(body.status).toBe("running");
		const id = idOf(body.entry);
		expect(id, "the general timer must be a stored row").toBeTruthy();

		const stored = await (await api.get(`${OR_BASE}/humaniq/TimeEntry/${id}`, { headers: HEADERS })).json();
		expect(stored.origin).toBe("timer");
		expect(stored.endedAt ?? "").toBe("");
		expect(stored.domainObjectType ?? "", "a general timer has no host object").toBe("");
		expect(stored.domainObjectRef ?? "").toBe("");
	});

	test("a running general timer refuses a second start of either kind", async () => {
		// @e2e hours-leaf::a-general-timer-blocks-a-second-timer
		const running = await (await api.get(`${HUMANIQ_API}/time-entries/timer`, { headers: HEADERS })).json();
		const runningId = idOf(running.entry);
		expect(runningId).toBeTruthy();

		const general = await api.post(`${HUMANIQ_API}/time-entries/timer/start`, { headers: HEADERS, data: {} });
		const onObject = await api.post(`${HUMANIQ_API}/time-entries/timer/start`, {
			headers: HEADERS,
			data: { domainObjectType: "dossiq:case", domainObjectRef: randomUUID() },
		});

		expect(general.status()).toBe(409);
		expect(idOf((await general.json()).entry)).toBe(runningId);
		expect(onObject.status()).toBe(409);
		expect(idOf((await onObject.json()).entry)).toBe(runningId);

		await stopAny();
	});

	test("half a reference is refused and writes nothing", async () => {
		// @e2e hours-leaf::half-a-reference-is-still-refused
		const res = await api.post(`${HUMANIQ_API}/time-entries/timer/start`, {
			headers: HEADERS,
			data: { domainObjectRef: randomUUID() },
		});

		expect(res.status()).toBe(400);
		const running = await (await api.get(`${HUMANIQ_API}/time-entries/timer`, { headers: HEADERS })).json();
		expect(running.status).toBe("none");
	});

	test("MyHoursTimer: the link starts one general timer, and opening it again starts no second", async ({ page }) => {
		// @e2e hours-leaf::launchpad-starts-the-timer-from-a-link
		// @e2e hours-leaf::the-running-general-timer-is-visible
		await page.goto(`${NC_URL}/index.php/apps/humaniq/mijn/uren?timer=start`);

		const bar = page.getByTestId("my-hours-timer");
		await expect(bar.getByTestId("my-hours-timer-stop")).toBeVisible({ timeout: 30_000 });
		await expect(bar.getByTestId("my-hours-timer-state")).toContainText(/general timer|algemene timer/i);
		await expect(page, "the handled link drops its query").not.toHaveURL(/timer=start/);

		const first = await (await api.get(`${HUMANIQ_API}/time-entries/timer`, { headers: HEADERS })).json();
		const firstId = idOf(first.entry);
		expect(firstId).toBeTruthy();

		await page.goto(`${NC_URL}/index.php/apps/humaniq/mijn/uren?timer=start`);
		await expect(bar.getByTestId("my-hours-timer-stop")).toBeVisible({ timeout: 30_000 });

		const second = await (await api.get(`${HUMANIQ_API}/time-entries/timer`, { headers: HEADERS })).json();
		expect(idOf(second.entry), "a second visit shows the same timer").toBe(firstId);

		await bar.getByTestId("my-hours-timer-stop").click();
		await expect(bar.getByTestId("my-hours-timer-start")).toBeVisible();
		cleanup.push(firstId);
	});
});
