/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A vacancy walked through its publish workflow on its detail page
 * (recruiting-vacancies): Publish from concept, Close from published, and
 * nothing offered once it is closed.
 *
 * @e2e recruiting-vacancies::detail-page-walks-the-publish-workflow
 */

import type { APIRequestContext, Locator, Page } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "./base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects/humaniq`;
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };
const RUN_ID = randomUUID().slice(0, 6);
const PUBLISH = "Publish";
const CLOSE = "Close";

test.describe.serial("a vacancy on its detail page", () => {
	let api: APIRequestContext;
	let vacancyId = "";
	const title = `Vacature ${RUN_ID}`;

	async function storedStatus(): Promise<string> {
		const response = await api.get(`${OR_BASE}/Vacancy/${vacancyId}`);
		expect(response.ok()).toBeTruthy();

		return String(((await response.json()) as Record<string, unknown>).status ?? "");
	}

	async function actionsMenu(page: Page): Promise<Locator> {
		await page.getByRole("button", { name: "Actions" }).first().click();
		const items = page.getByRole("menuitem");
		await expect(items.first()).toBeVisible();

		return items;
	}

	function item(items: Locator, label: string): Locator {
		return items.filter({ hasText: new RegExp(`^\\s*${label}\\s*$`) });
	}

	async function open(page: Page): Promise<void> {
		await page.goto(`/index.php/apps/humaniq/vacancies/${vacancyId}`);
		await expect(page.getByText(title).first()).toBeVisible({ timeout: 30_000 });
	}

	test.beforeAll(async () => {
		api = await request.newContext({
			extraHTTPHeaders: HEADERS,
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
		});
		const context = await api.get(`${NC_URL}/index.php/apps/humaniq/api/administration/context`);
		const administrationId = String(((await context.json()) as Record<string, unknown>).activeAdministrationId ?? "");
		const created = await api.post(`${OR_BASE}/Vacancy`, { data: { title, status: "concept", administrationId } });
		expect(created.ok(), `Vacancy fixture must be created: ${await created.text()}`).toBeTruthy();
		const row = (await created.json()) as Record<string, any>;
		vacancyId = String(row["@self"]?.id || row.id || "");
		expect(vacancyId).not.toBe("");
	});

	test.afterAll(async () => {
		await api.delete(`${OR_BASE}/Vacancy/${vacancyId}`).catch(() => undefined);
		await api.dispose();
	});

	// @e2e recruiting-vacancies::detail-page-walks-the-publish-workflow
	test("Publish moves a concept vacancy to published and offers Close, not Publish", async ({ page }) => {
		await open(page);
		let items = await actionsMenu(page);
		await expect(item(items, PUBLISH)).toHaveCount(1);
		await expect(item(items, CLOSE), "a concept vacancy cannot be closed").toHaveCount(0);

		await item(items, PUBLISH).click();
		await expect.poll(storedStatus, { timeout: 20_000 }).toBe("gepubliceerd");

		await page.reload();
		items = await actionsMenu(page);
		await expect(item(items, CLOSE)).toHaveCount(1);
		await expect(item(items, PUBLISH), "Publish is no edge from published").toHaveCount(0);
	});

	test("Close ends the vacancy and a closed one offers no lifecycle step", async ({ page }) => {
		await open(page);
		const items = await actionsMenu(page);
		await item(items, CLOSE).click();
		await expect.poll(storedStatus, { timeout: 20_000 }).toBe("gesloten");

		await page.reload();
		const after = await actionsMenu(page);
		await expect(item(after, CLOSE)).toHaveCount(0);
		await expect(item(after, PUBLISH)).toHaveCount(0);
	});
});
