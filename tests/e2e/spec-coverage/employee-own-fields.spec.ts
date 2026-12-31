/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The employee page's "Own fields" card lists only properties the app does
 * not ship (employee-and-contract-records, employee-custom-fields-through-
 * the-register).
 *
 * SCENARIO COVERED
 * ----------------
 *   employee-and-contract-records: Shipped fields do not show twice
 *
 * On an install whose Employee schema carries only the shipped properties,
 * a seeded employee's page shows its shipped fields in their own cards
 * (Person, Employment & compliance) and an "Own fields" card with no field
 * at all. It writes nothing.
 */

import { expect, request, test } from "@playwright/test";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "../base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects/humaniq`;

test("an employee's shipped fields show in their own cards and Own fields lists none", async ({
	page,
}) => {
	// @e2e employee-and-contract-records::shipped-fields-do-not-show-twice
	const api = await request.newContext({
		extraHTTPHeaders: { "OCS-APIRequest": "true" },
		httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
	});
	const response = await api.get(`${OR_BASE}/Employee?_limit=1`);
	expect(response.ok(), "the seeded employees are readable").toBeTruthy();
	const employee = (await response.json()).results?.[0];
	await api.dispose();
	const id = String(employee?.["@self"]?.id ?? employee?.id ?? "");
	expect(id, "the seed holds an employee").not.toBe("");

	await page.goto(`/index.php/apps/humaniq/employees/${id}`);

	const person = page.locator('[data-cn-widget-id="data"]');
	const employment = page.locator('[data-cn-widget-id="data-2"]');
	const own = page.locator('[data-cn-widget-id="own-fields"]');

	await expect(person).toContainText("Last name", { timeout: 30_000 });
	await expect(person).toContainText(String(employee.lastName));
	await expect(employment).toContainText("Start date", { timeout: 15_000 });

	// The card mounts when it scrolls into view.
	await own.scrollIntoViewIfNeeded();
	await expect(own).toContainText("Own fields", { timeout: 15_000 });
	await expect(own).toContainText("No data available");
	await expect(own.locator(".cn-object-data-widget__cell")).toHaveCount(0);
	await expect(own).not.toContainText("Last name");
	await expect(own).not.toContainText("Start date");
});
