/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A performance review walked on its own detail page, and found from the
 * employee's dossier (performance-reviews).
 *
 * Every transition is pressed in the page header's Actions menu, which posts
 * to OpenRegister's lifecycle endpoint; the stored record is read back after
 * each press, so the screen and the record are both held.
 *
 * @e2e performance-reviews::review-walks-the-full-lifecycle
 * @e2e performance-reviews::heropenen-allows-correction
 * @e2e performance-reviews::dossier-shows-the-employees-reviews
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

/** The labels the page gives each lifecycle edge (src/manifest.d/hr-performance.json). */
const SUBMIT = "Submit";
const DISCUSS = "Discuss";
const FINALISE = "Finalise";
const REOPEN = "Reopen";

/** How the Status cell names each stored status (x-enum-labels in hr-performance.json). */
const LABELS: Record<string, string> = {
	concept: "Draft",
	ingediend: "Submitted",
	besproken: "Discussed",
	vastgesteld: "Finalised",
};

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

test.describe.serial("a performance review on its detail page", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let administrationId = "";
	let employeeId = "";
	let cycleId = "";

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/${schema}`, { data });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const id = idOf(await response.json());
		expect(id).not.toBe("");
		cleanup.push({ schema, id });

		return id;
	}

	async function stored(id: string): Promise<Record<string, unknown>> {
		const response = await api.get(`${OR_BASE}/PerformanceReview/${id}`);
		expect(response.ok()).toBeTruthy();

		return (await response.json()) as Record<string, unknown>;
	}

	async function storedStatus(id: string): Promise<string> {
		return String((await stored(id)).status ?? "");
	}

	/** A fresh review of the fixture employee, in status concept. */
	async function draft(extra: Record<string, unknown> = {}): Promise<string> {
		return create("PerformanceReview", {
			employeeId,
			cycleId,
			status: "concept",
			rating: "goed",
			afspraken: `Afspraak ${RUN_ID}`,
			administrationId,
			...extra,
		});
	}

	/** The Status value in the Review card. */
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

	/** Press one lifecycle item and wait until OpenRegister stores the new status. */
	async function press(page: Page, id: string, label: string, to: string): Promise<void> {
		const shown = LABELS[to];
		const items = await actionsMenu(page);
		await item(items, label).click();
		await expect.poll(() => storedStatus(id), { timeout: 20_000 }).toBe(to);
		await expect(status(page)).toContainText(shown, { timeout: 20_000 });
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

		employeeId = await create("Employee", {
			firstName: "Beoordeeld",
			lastName: `Fixture ${RUN_ID}`,
			email: `beoordeeld.${RUN_ID}@example.invalid`,
			startDate: "2022-01-01",
			administrationId,
		});
		cycleId = await create("ReviewCycle", {
			name: `Jaargesprek ${RUN_ID}`,
			year: 2026,
			type: "jaargesprek",
			status: "concept",
			administrationId,
		});
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${row.schema}/${row.id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	// @e2e performance-reviews::review-walks-the-full-lifecycle
	test("Submit, Discuss and Finalise walk a review to vastgesteld and stamp besprokenOp and vastgesteldDoor", async ({ page }) => {
		const id = await draft();
		await page.goto(`/index.php/apps/humaniq/reviews/${id}`);
		await expect(status(page)).toContainText(/Draft/, { timeout: 30_000 });

		// From concept only Submit is offered: no jump to Finalise.
		const items = await actionsMenu(page);
		await expect(item(items, SUBMIT)).toHaveCount(1);
		await expect(item(items, DISCUSS)).toHaveCount(0);
		await expect(item(items, FINALISE)).toHaveCount(0);
		await page.keyboard.press("Escape");

		await press(page, id, SUBMIT, "ingediend");
		await press(page, id, DISCUSS, "besproken");
		expect(String((await stored(id)).besprokenOp ?? ""), "bespreken stamps besprokenOp").not.toBe("");

		// The acting admin is not the reviewed employee, so the guard lets it pass.
		await press(page, id, FINALISE, "vastgesteld");
		const done = await stored(id);
		expect(String(done.besprokenOp ?? "")).not.toBe("");
		expect(String(done.vastgesteldDoor ?? ""), "vaststellen stamps vastgesteldDoor").toBe(ADMIN_CREDENTIALS.username);
	});

	// @e2e performance-reviews::heropenen-allows-correction
	test("Reopen takes a vastgesteld review back to besproken, from where Finalise is the only way back", async ({ page }) => {
		const id = await draft();
		for (const action of ["indienen", "bespreken", "vaststellen"]) {
			const moved = await api.post(`${OR_API}/${id}/transition`, { data: { action } });
			expect(moved.ok(), `${action} must land: ${await moved.text()}`).toBeTruthy();
		}
		expect(await storedStatus(id)).toBe("vastgesteld");

		await page.goto(`/index.php/apps/humaniq/reviews/${id}`);
		await expect(status(page)).toContainText(/Finalised/, { timeout: 30_000 });
		await press(page, id, REOPEN, "besproken");

		// From besproken the menu offers Finalise and nothing that skips it.
		await page.reload();
		await expect(status(page)).toContainText(/Discussed/, { timeout: 30_000 });
		const items = await actionsMenu(page);
		await expect(item(items, FINALISE)).toHaveCount(1);
		await expect(item(items, REOPEN)).toHaveCount(0);
		await expect(item(items, SUBMIT)).toHaveCount(0);
		await page.keyboard.press("Escape");

		await press(page, id, FINALISE, "vastgesteld");
	});

	// @e2e performance-reviews::dossier-shows-the-employees-reviews
	test("the employee's dossier lists the review under Reviews and the row opens it", async ({ page }) => {
		// An employee of their own, so the card holds this one review only.
		const reviewed = await create("Employee", {
			firstName: "Dossier",
			lastName: `Fixture ${RUN_ID}`,
			email: `dossier.${RUN_ID}@example.invalid`,
			startDate: "2022-01-01",
			administrationId,
		});
		const id = await draft({ employeeId: reviewed, besprokenOp: "2026-06-15" });
		await page.goto(`/index.php/apps/humaniq/employees/${reviewed}`);

		const card = await widget(page, "Reviews");
		const row = card.locator("tr, [data-testid='cn-object-row']").filter({ hasText: /Draft/ });
		await expect(row).toHaveCount(1, { timeout: 30_000 });
		// The row carries this review's rating and gesprek date.
		await expect(row).toContainText("Good");
		await expect(row).toContainText("June 15");

		await row.click();
		await expect(page).toHaveURL(new RegExp(`/reviews/${id}`), { timeout: 20_000 });
		await expect(status(page)).toContainText(/Draft/, { timeout: 30_000 });
	});
});
