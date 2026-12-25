/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * humaniq's settings dialog lists only humaniq's notification rules
 * (humaniq-notifications, REQ-NTF-003).
 *
 * SCENARIO COVERED
 * ----------------
 *   humaniq-notifications: The settings show only humaniq's rules
 *
 * OpenRegister's preference endpoint answers the rules of every app the
 * user can reach (on a bare install at least OpenRegister's own
 * data-subject-request reminders beside humaniq's). The test reads that
 * list, opens the user settings dialog from humaniq's navigation and checks
 * the Notifications pane names humaniq's schemas and none of another app's.
 * It writes nothing.
 */

import { expect, request, test } from "@playwright/test";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "../base-url.ts";

const NC_URL = resolveBaseURL();

type Rule = { application: string; schemaTitle?: string };

test("the Notifications pane of humaniq's settings lists humaniq's rules only", async ({
	page,
}) => {
	// @e2e humaniq-notifications::the-settings-show-only-humaniqs-rules
	const api = await request.newContext({
		extraHTTPHeaders: { "OCS-APIRequest": "true" },
		httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
	});
	const response = await api.get(
		`${NC_URL}/index.php/apps/openregister/api/notification-preferences`,
	);
	expect(response.ok(), "the preference list is readable").toBeTruthy();
	const rules: Rule[] = (await response.json()).results ?? [];
	await api.dispose();

	const titles = (own: boolean): string[] => [
		...new Set(
			rules
				.filter((rule) => (rule.application === "humaniq") === own)
				.map((rule) => String(rule.schemaTitle ?? ""))
				.filter((title) => title !== ""),
		),
	];
	const ours = titles(true);
	const theirs = titles(false).filter((title) => !ours.includes(title));
	expect(ours.length, "humaniq declares rules").toBeGreaterThan(0);
	expect(
		theirs.length,
		"another app declares rules too, so the scoping is observable",
	).toBeGreaterThan(0);

	await page.goto("/index.php/apps/humaniq/");
	await expect(page.getByTestId("cn-nav")).toBeVisible({ timeout: 30_000 });
	await page.getByTestId("cn-nav-settings").locator("button").first().click();
	await page
		.getByTestId("cn-nav-personal-settings")
		.locator("a")
		.first()
		.click();

	const dialog = page
		.getByRole("dialog")
		.filter({ hasText: "User settings" });
	await expect(dialog).toContainText("Notifications", { timeout: 30_000 });
	await expect(dialog).toContainText(ours[0], { timeout: 30_000 });
	for (const title of theirs) {
		await expect(dialog).not.toContainText(title);
	}
});
