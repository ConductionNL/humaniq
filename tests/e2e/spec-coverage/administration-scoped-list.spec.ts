/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Employees list follows the active administratie (multi-administratie,
 * REQ-MULTI-004).
 *
 * SCENARIO COVERED
 * ----------------
 *   multi-administratie: An active administratie resolves into the request and scopes the result
 *
 * The test reads the session's active administratie from humaniq's own
 * context endpoint, opens /employees, and checks the list request the page
 * sends: it must carry that administratie as a resolved value, never the
 * literal token. The total the page shows must equal the register's count for
 * that administratie, so it is neither 0 (the measured 2026-08-19 defect) nor
 * the unscoped total. It writes nothing.
 */

import { expect, request, test } from "@playwright/test";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "../base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects/humaniq`;

test("the Employees list asks for the active administratie's rows and shows exactly those", async ({
	page,
}) => {
	// @e2e multi-administratie::an-active-administratie-resolves-into-the-request-and-scopes-the-result
	const api = await request.newContext({
		extraHTTPHeaders: { "OCS-APIRequest": "true" },
		httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
	});
	const context = await api.get(
		`${NC_URL}/index.php/apps/humaniq/api/administration/context`,
	);
	expect(context.ok(), "the administratie context is readable").toBeTruthy();
	const active = String((await context.json()).activeAdministrationId || "");
	expect(active, "the session has an active administratie").not.toBe("");

	const total = async (query: string): Promise<number> => {
		const response = await api.get(`${OR_BASE}/Employee?_limit=1${query}`);
		expect(response.ok()).toBeTruthy();

		return Number((await response.json()).total);
	};
	const scoped = await total(
		`&administrationId=${encodeURIComponent(active)}`,
	);
	const all = await total("");
	await api.dispose();
	expect(
		scoped,
		"the seed holds employees in the active administratie",
	).toBeGreaterThan(0);
	expect(
		all,
		"and employees outside it, so scoping is observable",
	).toBeGreaterThan(scoped);

	const listRequest = page.waitForRequest(
		(r) =>
			r.method() === "GET" &&
			/\/api\/(v1\/)?objects\/humaniq\/Employee(\?|$)/.test(r.url()) &&
			r.url().includes("administrationId"),
		{ timeout: 60_000 },
	);
	await page.goto("/index.php/apps/humaniq/employees");
	const sent = new URL((await listRequest).url());

	expect(
		sent.searchParams.get("administrationId"),
		"the list request carries the active administratie, resolved",
	).toBe(active);
	expect(
		sent.search,
		"the literal token never reaches the API",
	).not.toContain("workspace");
	await expect(
		page.getByText(new RegExp(`^Showing \\d+ of ${scoped}$`)),
		"the page shows the active administratie's rows only",
	).toBeVisible({ timeout: 30_000 });
});
