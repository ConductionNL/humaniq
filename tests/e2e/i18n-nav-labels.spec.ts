/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The app navigation follows the session language (hrmq-i18n-locale-completeness): a user in
 * Dutch sees the `Timesheets` entry as the catalogue's translation, a user in English sees the
 * English source. The Dutch value is read from the app's own l10n/source/nl.json at run time,
 * so the test follows the catalogue instead of a copy of it.
 *
 * @e2e hrmq-i18n-locale-completeness::dutch-session-locale-shows-dutch-labels-from-the-catalogue
 * @e2e hrmq-i18n-locale-completeness::english-session-locale-shows-english-labels
 */

import type { Page } from "@playwright/test";

import { expect, test } from "@playwright/test";
import { readFileSync } from "node:fs";
import path from "node:path";

const OCS = { "OCS-APIRequest": "true", Accept: "application/json" };

/** The catalogue's Dutch translation of a key, from the source the browser bundle is built from. */
function dutch(key: string): string {
	const file = path.resolve(__dirname, "../../l10n/source/nl.json");
	const catalogue = JSON.parse(readFileSync(file, "utf8")) as {
		translations: Record<string, string>;
	};

	return catalogue.translations[key];
}

/** Switch the signed-in account's language and return the account id and the language it had. */
async function setLanguage(
	page: Page,
	language: string,
): Promise<{ id: string; before: string }> {
	const me = await page.request.get("/ocs/v2.php/cloud/user?format=json", {
		headers: OCS,
	});
	expect(me.ok(), "the signed-in account must be readable").toBeTruthy();
	const account = (await me.json()).ocs.data as {
		id: string;
		language?: string;
	};
	const put = await page.request.put(
		`/ocs/v2.php/cloud/users/${encodeURIComponent(account.id)}?format=json`,
		{
			headers: OCS,
			form: { key: "language", value: language },
		},
	);
	expect(
		put.ok(),
		`the account's language must switch to ${language}`,
	).toBeTruthy();

	return { id: account.id, before: account.language || "en" };
}

/** The navigation entry the app draws, found by its visible label. */
function navEntry(page: Page, label: string) {
	return page
		.getByRole("navigation")
		.getByText(label, { exact: true })
		.first();
}

test.describe.serial("the navigation follows the session language", () => {
	let account = { id: "", before: "en" };

	test.afterAll(async ({ browser }) => {
		if (!account.id) return;
		const context = await browser.newContext();
		const page = await context.newPage();
		await page.goto("/index.php/apps/humaniq/");
		await setLanguage(page, account.before);
		await context.close();
	});

	test("a Dutch session shows the Timesheets entry as the catalogue translates it", async ({
		page,
	}) => {
		const label = dutch("Timesheets");
		expect(
			label,
			"the Dutch catalogue must translate the Timesheets key",
		).toBeTruthy();
		expect(
			label,
			"and the translation must differ from the English key",
		).not.toBe("Timesheets");

		account = await setLanguage(page, "nl");
		await page.goto("/index.php/apps/humaniq/");

		await expect(navEntry(page, label)).toBeVisible({ timeout: 30_000 });
		await expect(
			navEntry(page, "Timesheets"),
			"no English label beside it",
		).toHaveCount(0);
	});

	test("an English session shows the Timesheets entry as the English source key", async ({
		page,
	}) => {
		await setLanguage(page, "en");
		await page.goto("/index.php/apps/humaniq/");

		await expect(navEntry(page, "Timesheets")).toBeVisible({
			timeout: 30_000,
		});
		await expect(
			navEntry(page, dutch("Timesheets")),
			"no Dutch label beside it",
		).toHaveCount(0);
	});
});
