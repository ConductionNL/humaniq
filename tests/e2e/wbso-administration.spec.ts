/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The WBSO administration, read in the browser.
 *
 * The hours statement detail page shows the projected afdracht next to the
 * amount RvO confirmed, with a warning only when both are set and differ. The
 * WBSO menu entry follows the wbso feature toggle, which is off by default.
 * Fixtures are two run-scoped draft hours statements (the lifecycle starts
 * every statement in draft), created through OpenRegister
 * and removed afterwards.
 *
 * @e2e wbso-administration::projected-and-rvo-amounts-appear-side-by-side
 * @e2e wbso-administration::the-wbso-menu-toggles-with-the-feature-flag
 */

import type { APIRequestContext } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "./base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects/humaniq`;
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };
const RUN_ID = randomUUID().slice(0, 6);
const WARNING = "The amount RvO confirmed differs from the afdracht we projected.";

/** Read an object's id out of either payload shape OpenRegister returns. */
function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;

	return String(self.id || row?.id || "");
}

test.describe.serial("the WBSO administration", () => {
	let api: APIRequestContext;
	const cleanup: string[] = [];
	let administrationId = "";
	const ids = { differs: "", matches: "" };

	async function statement(data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/HoursStatement`, {
			data: { administrationId, projectId: `rd-${RUN_ID}`, status: "draft", ...data },
		});
		expect(response.ok(), `HoursStatement fixture must be created: ${await response.text()}`).toBeTruthy();
		const id = idOf(await response.json());
		expect(id).not.toBe("");
		cleanup.push(id);

		return id;
	}

	test.beforeAll(async () => {
		api = await request.newContext({
			extraHTTPHeaders: HEADERS,
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
		});
		const context = await api.get(`${NC_URL}/index.php/apps/humaniq/api/administration/context`);
		expect(context.ok()).toBeTruthy();
		administrationId = String(((await context.json()) as Record<string, unknown>).activeAdministrationId ?? "");

		ids.differs = await statement({ quarter: "2026-Q1", hours: 312.5, projectedAmount: 4062.5, rvoAmount: 3900 });
		ids.matches = await statement({ quarter: "2026-Q2", hours: 200, projectedAmount: 2600, rvoAmount: 2600 });
	});

	test.afterAll(async () => {
		for (const id of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/HoursStatement/${id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	// @e2e wbso-administration::the-wbso-menu-toggles-with-the-feature-flag
	test("the WBSO menu entry stays hidden while the toggle is off", async ({ page }) => {
		await page.goto("/index.php/apps/humaniq/");
		const nav = page.locator("#app-navigation-vue");
		const group = nav.getByText("Leave & absence", { exact: true }).first();
		await expect(group).toBeVisible();
		await group.click();
		await expect(nav.getByText("Timesheets", { exact: true }).first()).toBeVisible();
		await expect(nav.getByText("WBSO hours statements", { exact: true })).toHaveCount(0);
	});

	// @e2e wbso-administration::projected-and-rvo-amounts-appear-side-by-side
	test("a statement whose RvO amount differs shows both amounts and the warning", async ({ page }) => {
		await page.goto(`/index.php/apps/humaniq/wbso/hours-statements/${ids.differs}`);
		await expect(page.getByText("Projected afdracht").first()).toBeVisible({ timeout: 30_000 });
		await expect(page.getByText("RvO amount").first()).toBeVisible();
		await expect(page.getByText(WARNING)).toBeVisible();
	});

	test("a statement whose RvO amount matches shows no warning", async ({ page }) => {
		await page.goto(`/index.php/apps/humaniq/wbso/hours-statements/${ids.matches}`);
		await expect(page.getByText("RvO amount").first()).toBeVisible({ timeout: 30_000 });
		await expect(page.getByText(WARNING)).toHaveCount(0);
	});
});
