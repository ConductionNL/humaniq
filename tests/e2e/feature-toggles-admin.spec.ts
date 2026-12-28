/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Modules section of Humaniq's admin settings (openspec change
 * feature-toggle-surface, task 2.2).
 *
 * The section mounts nextcloud-vue's CnFeatureToggles, which reads and saves
 * through GET/PUT /apps/humaniq/api/settings. That route is served by
 * OpenRegister's GenericSettingsController, so a failure here is either a
 * missing route, a missing OpenRegister contract, or a section that no longer
 * mounts. The spec does not assert a particular toggle: which toggles exist
 * depends on the register configuration of the build under test.
 */

import { expect, test } from "@playwright/test";

const ADMIN_SETTINGS = "/settings/admin/humaniq";

test.describe("feature toggles in the admin settings", () => {
	test("the settings API answers for an administrator", async ({ page }) => {
		await page.goto(ADMIN_SETTINGS, { waitUntil: "domcontentloaded" });
		const response = await page.request.get("/apps/humaniq/api/settings", {
			headers: { "OCS-APIREQUEST": "true", Accept: "application/json" },
		});
		expect(response.status(), "GET /api/settings is routed").toBe(200);
		expect(typeof (await response.json())).toBe("object");
	});

	test("the Modules section is on the General tab", async ({ page }) => {
		await page.goto(ADMIN_SETTINGS, { waitUntil: "domcontentloaded" });
		await expect(
			page.getByRole("heading", { name: "Modules" }).first(),
			"the Modules section renders its heading",
		).toBeVisible({ timeout: 30_000 });
	});
});
