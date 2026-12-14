/*
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A job application walked through the hiring pipeline on its own detail page
 * (recruiting-applications).
 *
 * Every transition is pressed in the page header's Actions menu, which posts to
 * OpenRegister's lifecycle endpoint; the stored status is read back after each
 * press.
 *
 * Not claimed: "rejection stamps the retention clock". Measured on a sandbox stack,
 * the stored application carries neither rejectedDate nor retentionExpiryDate after
 * Reject is pressed on this page, so that scenario is a finding, not a test.
 *
 * @e2e recruiting-applications::detail-page-drives-the-pipeline
 * @e2e recruiting-applications::application-walks-the-pipeline-to-hire
 * @e2e recruiting-applications::illegal-transition-rejected
 */

import type { APIRequestContext, Locator, Page } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "./base-url.ts";

const NC_URL = resolveBaseURL();
const OR_API = `${NC_URL}/index.php/apps/openregister/api/objects`;
const OR_BASE = `${OR_API}/humaniq`;
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };
const RUN_ID = randomUUID().slice(0, 6);

/** The labels the page gives each lifecycle edge (src/manifest.d/hr-ats.json). */
const SCREEN = "Screen";
const INVITE = "Invite";
const OFFER = "Make offer";
const HIRE = "Hire";
const REJECT = "Reject";

function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;

	return String(self.id || row?.id || "");
}

test.describe.serial("a job application on its detail page", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let administrationId = "";
	let vacancyId = "";

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/${schema}`, { data });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const id = idOf(await response.json());
		expect(id).not.toBe("");
		cleanup.push({ schema, id });

		return id;
	}

	async function stored(id: string): Promise<Record<string, unknown>> {
		const response = await api.get(`${OR_BASE}/job-application/${id}`);
		expect(response.ok()).toBeTruthy();

		return (await response.json()) as Record<string, unknown>;
	}

	async function storedStatus(id: string): Promise<string> {
		return String((await stored(id)).status ?? "");
	}

	/** A fresh application against the run's vacancy, in the given status. */
	async function application(status: string, extra: Record<string, unknown> = {}): Promise<string> {
		return create("job-application", {
			vacancyId,
			candidateName: `Kandidaat ${RUN_ID}`,
			email: `kandidaat.${RUN_ID}@example.invalid`,
			status,
			administrationId,
			...extra,
		});
	}

	/** The Status value on the page. */
	function status(page: Page): Locator {
		return page
			.locator(".cn-object-data-widget__cell")
			.filter({ has: page.locator(".cn-object-data-widget__label", { hasText: /^\s*Status\s*$/ }) })
			.first();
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

	async function press(page: Page, id: string, label: string, to: string): Promise<void> {
		const items = await actionsMenu(page);
		await item(items, label).click();
		await expect.poll(() => storedStatus(id), { timeout: 20_000 }).toBe(to);
	}

	test.beforeAll(async () => {
		api = await request.newContext({
			extraHTTPHeaders: HEADERS,
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
		});
		const context = await api.get(`${NC_URL}/index.php/apps/humaniq/api/administration/context`);
		expect(context.ok()).toBeTruthy();
		administrationId = String(((await context.json()) as Record<string, unknown>).activeAdministrationId ?? "");
		expect(administrationId).not.toBe("");
		vacancyId = await create("Vacancy", { title: `Vacature ${RUN_ID}`, administrationId });
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${row.schema}/${row.id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	async function openPage(page: Page, id: string): Promise<void> {
		await page.goto(`/index.php/apps/humaniq/applications/${id}`);
		await expect(page.getByText(`Kandidaat ${RUN_ID}`).first()).toBeVisible({ timeout: 30_000 });
	}

	test("Screen moves a new application to screening and offers Invite and Reject", async ({ page }) => {
		const id = await application("nieuw");
		await openPage(page, id);

		let items = await actionsMenu(page);
		await expect(item(items, SCREEN)).toHaveCount(1);
		await expect(item(items, REJECT)).toHaveCount(1);
		await page.keyboard.press("Escape");

		await press(page, id, SCREEN, "screening");
		await page.reload();
		items = await actionsMenu(page);
		await expect(item(items, INVITE)).toHaveCount(1);
		await expect(item(items, REJECT)).toHaveCount(1);
		await expect(item(items, SCREEN), "Screen is no edge from screening").toHaveCount(0);
	});

	test("a new application offers no jump to Hire, and the engine refuses it", async ({ page }) => {
		const id = await application("nieuw");
		await openPage(page, id);

		const items = await actionsMenu(page);
		await expect(item(items, HIRE)).toHaveCount(0);
		await expect(item(items, OFFER)).toHaveCount(0);
		await expect(item(items, INVITE)).toHaveCount(0);

		const refused = await api.post(`${OR_API}/${id}/transition`, { data: { action: "aannemen" } });
		expect(refused.ok(), "aannemen is only an edge from aanbod").toBe(false);
		expect(await storedStatus(id)).toBe("nieuw");
	});

	test("an application is walked from new to hired, and a hired one offers no further step", async ({ page }) => {
		const id = await application("nieuw");
		await openPage(page, id);

		await press(page, id, SCREEN, "screening");
		await page.reload();
		await press(page, id, INVITE, "gesprek");
		await page.reload();
		await press(page, id, OFFER, "aanbod");
		await page.reload();
		await press(page, id, HIRE, "aangenomen");
		await page.reload();

		const items = await actionsMenu(page);
		for (const label of [SCREEN, INVITE, OFFER, HIRE, REJECT]) {
			await expect(item(items, label), `${label} is no edge from aangenomen`).toHaveCount(0);
		}
	});

	test("Reject from screening ends the application and offers no further step", async ({ page }) => {
		const id = await application("nieuw", { talentPoolOptIn: false });
		const screened = await api.post(`${OR_API}/${id}/transition`, { data: { action: "screenen" } });
		expect(screened.ok(), `screenen must land: ${await screened.text()}`).toBeTruthy();
		expect(await storedStatus(id)).toBe("screening");

		await openPage(page, id);
		await press(page, id, REJECT, "afgewezen");

		await page.reload();
		const items = await actionsMenu(page);
		for (const label of [SCREEN, INVITE, OFFER, HIRE, REJECT]) {
			await expect(item(items, label), `${label} is no edge from afgewezen`).toHaveCount(0);
		}
	});
});
