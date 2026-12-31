/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin page's Audit trail tab (admin-settings spec).
 *
 * SCENARIO COVERED
 * ----------------
 *   admin-settings: An admin opens the Audit trail tab
 *
 * The test first reads one humaniq record through OpenRegister, so the trail
 * holds a fresh entry on any instance, then opens the tab. It checks the URL
 * fragment, the newest entries, and that General's sections are not mounted
 * beside it. It writes no record.
 */

import { expect, request, test } from "@playwright/test";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "../base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects/humaniq`;

test("the Audit trail tab keeps #audit in the address and shows only the newest entries", async ({
	page,
}) => {
	// @e2e admin-settings::an-admin-opens-the-audit-trail-tab
	const api = await request.newContext({
		extraHTTPHeaders: { "OCS-APIRequest": "true" },
		httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
	});
	const list = await api.get(`${OR_BASE}/Employee?_limit=1`);
	expect(list.ok(), "an employee must be readable").toBeTruthy();
	const row = ((await list.json()).results || [])[0] || {};
	const id = String(row["@self"]?.id || row.id || "");
	expect(id, "the seed must hold an employee to read").not.toBe("");
	expect(
		(await api.get(`${OR_BASE}/Employee/${id}`)).ok(),
		"reading the employee leaves a trail entry",
	).toBeTruthy();
	await api.dispose();

	await page.goto("/index.php/settings/admin/humaniq");
	await expect(
		page.getByRole("heading", { name: "Version information" }),
		"the page opens on General",
	).toBeVisible({ timeout: 60_000 });

	await page.getByRole("tab", { name: "Audit trail" }).click();

	await expect(page).toHaveURL(/#audit$/);
	await expect(
		page.getByRole("heading", { level: 2, name: "Audit trail" }),
	).toBeVisible();
	await expect(
		page
			.getByText(/^\S+ (viewed|changed|created|deleted) a record at /)
			.first(),
		"the tab lists the newest audit entries",
	).toBeVisible();
	await expect(
		page.getByRole("heading", { name: "Version information" }),
		"General's sections are not mounted on the Audit trail tab",
	).toHaveCount(0);
	await expect(
		page.getByRole("heading", { name: "Sign-in methods" }),
	).toHaveCount(0);
});
