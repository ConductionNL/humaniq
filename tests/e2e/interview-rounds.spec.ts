/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Interview rounds of an application (interview-scheduling): reached from the
 * application's detail page, and closed on their own detail page with the only
 * two lifecycle edges an interview has.
 *
 * @e2e interview-scheduling::an-applications-interview-rounds-are-reachable-from-its-detail-page
 * @e2e interview-scheduling::interview-lifecycle-exposes-exactly-two-transitions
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

/** Read an object's id out of either payload shape OpenRegister returns. */
function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;

	return String(self.id || row?.id || "");
}

/** A menu item whose whole text is exactly `label`. */
function item(items: Locator, label: string): Locator {
	return items.filter({ hasText: new RegExp(`^\\s*${label}\\s*$`) });
}

/**
 * A widget of the detail page by its title. The page renders lower widgets
 * only when they come near the view, so scroll the page's scroller until the
 * card is drawn.
 */
async function widget(page: Page, title: string): Promise<Locator> {
	const card = page.locator(".cn-widget-wrapper").filter({
		has: page.locator(".cn-widget-wrapper__title", { hasText: new RegExp(`^\\s*${title}\\s*$`) }),
	}).first();
	for (let i = 0; i < 20 && !(await card.isVisible()); i++) {
		await page.mouse.move(700, 500);
		await page.mouse.wheel(0, 800);
		await page.waitForTimeout(400);
	}
	await card.scrollIntoViewIfNeeded();
	await expect(card).toBeVisible({ timeout: 30_000 });

	return card;
}

test.describe.serial("interview rounds of an application", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let administrationId = "";
	let applicationId = "";

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/${schema}`, { data });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const id = idOf(await response.json());
		expect(id).not.toBe("");
		cleanup.push({ schema, id });

		return id;
	}

	async function storedStatus(id: string): Promise<string> {
		const response = await api.get(`${OR_BASE}/Interview/${id}`);
		expect(response.ok()).toBeTruthy();

		return String(((await response.json()) as Record<string, unknown>).status ?? "");
	}

	/** A scheduled interview round for the fixture application. */
	async function round(day: string, location: string): Promise<string> {
		return create("Interview", {
			applicationId,
			scheduledStart: `${day}T09:00:00+00:00`,
			scheduledEnd: `${day}T10:00:00+00:00`,
			mode: "onsite",
			location,
			status: "scheduled",
			administrationId,
		});
	}

	/** The Status value in the Interview card. */
	function status(page: Page): Locator {
		return page
			.locator(".cn-object-data-widget__cell")
			.filter({ has: page.locator(".cn-object-data-widget__label", { hasText: /^\s*Status\s*$/ }) })
			.first();
	}

	/** Open the header Actions menu and return its items. */
	async function actionsMenu(page: Page): Promise<Locator> {
		await page.getByRole("button", { name: "Actions" }).first().click();
		const items = page.getByRole("menuitem");
		await expect(items.first()).toBeVisible();

		return items;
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

		const vacancyId = await create("Vacancy", { title: `Vacature ${RUN_ID}`, status: "concept", administrationId });
		applicationId = await create("job-application", {
			vacancyId,
			candidateName: `Kandidaat ${RUN_ID}`,
			email: `kandidaat.${RUN_ID}@example.invalid`,
			status: "nieuw",
			administrationId,
		});
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${row.schema}/${row.id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	// @e2e interview-scheduling::an-applications-interview-rounds-are-reachable-from-its-detail-page
	test("both interview rounds are listed on the application, and each row opens its own interview", async ({ page }) => {
		const first = await round("2026-11-02", `Kamer A ${RUN_ID}`);
		const second = await round("2026-11-09", `Kamer B ${RUN_ID}`);

		for (const [id, location] of [[first, `Kamer A ${RUN_ID}`], [second, `Kamer B ${RUN_ID}`]]) {
			await page.goto(`/index.php/apps/humaniq/applications/${applicationId}`);
			const card = await widget(page, "Interviews");
			const rows = card.locator("tr, [data-testid='cn-object-row']").filter({ hasText: new RegExp(`Kamer [AB] ${RUN_ID}`) });
			// Both rounds are on the page together.
			await expect(rows).toHaveCount(2, { timeout: 30_000 });
			const target = rows.filter({ hasText: location });
			await expect(target).toHaveCount(1);

			await target.first().click();
			await expect(page).toHaveURL(new RegExp(`/interviews/${id}`), { timeout: 20_000 });
			await expect(page.getByText(location).first()).toBeVisible({ timeout: 30_000 });
		}
	});

	// @e2e interview-scheduling::interview-lifecycle-exposes-exactly-two-transitions
	test("a scheduled interview offers only Complete and Cancel, and a completed one offers neither", async ({ page }) => {
		const id = await round("2026-11-16", `Kamer C ${RUN_ID}`);
		await page.goto(`/index.php/apps/humaniq/interviews/${id}`);
		await expect(status(page)).toContainText(/Scheduled/, { timeout: 30_000 });

		let items = await actionsMenu(page);
		await expect(item(items, "Complete")).toHaveCount(1);
		await expect(item(items, "Cancel")).toHaveCount(1);
		// No other lifecycle edge (back to scheduled, reopen) is offered.
		await expect(items.filter({ hasText: /schedul|reopen|heropen/i })).toHaveCount(0);

		await item(items, "Complete").click();
		await expect.poll(() => storedStatus(id), { timeout: 20_000 }).toBe("completed");
		await expect(status(page)).toContainText(/Completed/, { timeout: 20_000 });

		// Both edges are terminal: a completed interview offers neither again.
		await page.reload();
		await expect(status(page)).toContainText(/Completed/, { timeout: 30_000 });
		await page.getByRole("button", { name: "Actions" }).first().click();
		items = page.getByRole("menuitem");
		await expect(item(items, "Complete")).toHaveCount(0);
		await expect(item(items, "Cancel")).toHaveCount(0);
		await page.keyboard.press("Escape");
		const refused = await api.post(`${OR_API}/${id}/transition`, { data: { action: "annuleren" } });
		expect(refused.ok(), "annuleren is no edge from completed").toBe(false);
	});
});
