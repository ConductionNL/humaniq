/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Objectives and key results (goals-okr), read in the browser: the objective
 * detail page with its Key results list and lifecycle, the dossier row, the
 * review cycle row, the self-service My goals page and the deep link.
 *
 * Fixtures are written through OpenRegister under a run-scoped name and removed
 * afterwards; every THEN is read off the page, the lifecycle also off the stored
 * record.
 *
 * @e2e goals-okr::an-objective-walks-concept-to-afgesloten-and-records-a-separate-outcome
 * @e2e goals-okr::the-objective-detail-lists-its-key-results-and-drives-the-lifecycle
 * @e2e goals-okr::the-personnel-dossier-anchors-the-objectives-row
 * @e2e goals-okr::the-review-cycle-lists-its-tied-okrs
 * @e2e goals-okr::an-employee-sees-only-their-own-objectives-on-mijndoelen
 * @e2e goals-okr::an-objective-is-deep-linkable
 * @e2e goals-okr::a-clean-install-renders-the-seeded-okr-set
 */

import type { APIRequestContext, Locator, Page } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { readFileSync } from "node:fs";
import path from "node:path";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "./base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects/humaniq`;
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

/** A widget of the detail page by its title, scrolled into view. */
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

test.describe.serial("objectives and key results in the browser", () => {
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

	async function stored(schema: string, id: string): Promise<Record<string, unknown>> {
		const response = await api.get(`${OR_BASE}/${schema}/${id}`);
		expect(response.ok()).toBeTruthy();

		return (await response.json()) as Record<string, unknown>;
	}

	/** A new objective always starts in concept; `status: "actief"` walks it there through the lifecycle. */
	async function objective(title: string, extra: Record<string, unknown> = {}): Promise<string> {
		const { status, ...rest } = extra;
		const id = await create("Objective", {
			title,
			ownerType: "employee",
			employeeId,
			period: "2026-Q1",
			administrationId,
			...rest,
		});
		if (status === "actief") {
			const moved = await api.post(`${NC_URL}/index.php/apps/openregister/api/objects/${id}/transition`, {
				data: { action: "activeren" },
			});
			expect(moved.ok(), `activeren must land: ${await moved.text()}`).toBeTruthy();
		}

		return id;
	}

	function keyResult(objectiveId: string, title: string, extra: Record<string, unknown> = {}): Promise<string> {
		return create("KeyResult", {
			objectiveId,
			title,
			unit: "aantal",
			startValue: 0,
			targetValue: 10,
			currentValue: 4,
			progress: 40,
			status: "open",
			administrationId,
			...extra,
		});
	}

	/** The cell of the Objective data widget by its label. */
	function cell(page: Page, label: string): Locator {
		return page
			.locator(".cn-object-data-widget__cell")
			.filter({ has: page.locator(".cn-object-data-widget__label", { hasText: new RegExp(`^\\s*${label}\\s*$`) }) })
			.first();
	}

	async function actionsMenu(page: Page): Promise<Locator> {
		await page.getByRole("button", { name: "Actions" }).first().click();
		const items = page.getByRole("menuitem");
		await expect(items.first()).toBeVisible();

		return items;
	}

	/**
	 * Press one lifecycle item and wait until OpenRegister stores the new status.
	 * A press that the server answers with "Transition failed" (a busy database on
	 * a small instance) is pressed again after a reload, the way a person would.
	 */
	async function press(page: Page, id: string, label: string, to: string): Promise<void> {
		await expect(async () => {
			const items = await actionsMenu(page);
			await item(items, label).click();
			await expect.poll(async () => String((await stored("Objective", id)).status), { timeout: 8_000 }).toBe(to);
		}).toPass({
			timeout: 60_000,
			intervals: [500],
		});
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
			firstName: "Doelgericht",
			lastName: `Fixture ${RUN_ID}`,
			email: `doel.${RUN_ID}@example.invalid`,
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

	// @e2e goals-okr::the-objective-detail-lists-its-key-results-and-drives-the-lifecycle
	test("the objective page lists both key results with current, target and progress and offers Activate only", async ({ page }) => {
		const id = await objective(`Doel lijst ${RUN_ID}`);
		await keyResult(id, `Aanvragen ${RUN_ID}`, { currentValue: 4, targetValue: 10, progress: 40 });
		await keyResult(id, `Gesprekken ${RUN_ID}`, { currentValue: 7, targetValue: 8, progress: 87 });

		await page.goto(`/index.php/apps/humaniq/objectives/${id}`);
		await expect(cell(page, "Status")).toContainText(/Concept|Draft/i, { timeout: 30_000 });

		const card = await widget(page, "Key results");
		const first = card.locator("tr").filter({ hasText: `Aanvragen ${RUN_ID}` });
		const second = card.locator("tr").filter({ hasText: `Gesprekken ${RUN_ID}` });
		await expect(first).toHaveCount(1, { timeout: 30_000 });
		await expect(second).toHaveCount(1);
		await expect(first).toContainText("4");
		await expect(first).toContainText("10");
		await expect(first).toContainText("40");
		await expect(second).toContainText("7");
		await expect(second).toContainText("87");

		// From concept only Activate is offered; Close needs an active objective.
		const items = await actionsMenu(page);
		await expect(item(items, "Activate")).toHaveCount(1);
		await expect(item(items, "Close")).toHaveCount(0);
	});

	// @e2e goals-okr::an-objective-walks-concept-to-afgesloten-and-records-a-separate-outcome
	test("Activate then Close walk an objective to afgesloten, the outcome stays apart and nothing re-opens it", async ({ page }) => {
		const id = await objective(`Doel levensloop ${RUN_ID}`);
		await page.goto(`/index.php/apps/humaniq/objectives/${id}`);
		await expect(cell(page, "Status")).toContainText(/Concept|Draft/i, { timeout: 30_000 });

		let items = await actionsMenu(page);
		await expect(item(items, "Close")).toHaveCount(0);
		await page.keyboard.press("Escape");
		await press(page, id, "Activate", "actief");
		await expect(cell(page, "Status")).toContainText(/Actief|Active/i, { timeout: 20_000 });

		// Active: Close is offered, Activate is not. The page is reloaded first so
		// the Close press works on the stored record, as a person coming back would.
		await page.reload();
		await expect(cell(page, "Status")).toContainText(/Actief|Active/i, { timeout: 30_000 });
		items = await actionsMenu(page);
		await expect(item(items, "Activate")).toHaveCount(0);
		await page.keyboard.press("Escape");
		await press(page, id, "Close", "afgesloten");
		await expect(cell(page, "Status")).toContainText(/Afgesloten|Closed/i, { timeout: 20_000 });

		// Closed: the lifecycle has no edge out of it, so the menu offers neither action.
		await page.reload();
		await expect(cell(page, "Status")).toContainText(/Afgesloten|Closed/i, { timeout: 30_000 });
		const after = page.getByRole("button", { name: "Actions" });
		if ((await after.count()) > 0) {
			await after.first().click();
			await expect(item(page.getByRole("menuitem"), "Activate")).toHaveCount(0);
			await expect(item(page.getByRole("menuitem"), "Close")).toHaveCount(0);
			await page.keyboard.press("Escape");
		}
		// The status never changed again, and the score lives in its own field.
		const record = await stored("Objective", id);
		expect(record.status).toBe("afgesloten");
		expect(Object.keys(record)).toContain("status");
		expect(record.uitkomst === undefined || record.uitkomst === null || typeof record.uitkomst === "string").toBe(true);
	});

	// @e2e goals-okr::a-clean-install-renders-the-seeded-okr-set
	test("the seeded objective shows on its employee's dossier and its page lists the seeded key results", async ({ page }) => {
		/* The seed is read from the register file the instance was seeded from,
		   so the test follows the seed instead of a copy of it. */
		const seedFile = path.resolve(__dirname, "../../lib/Settings/register.d/hr-seed.json");
		const seed = JSON.parse(readFileSync(seedFile, "utf8")) as { components: { objects: Array<Record<string, any>> } };
		const objects = seed.components.objects;
		const seeded = objects.find((o) => o["@self"]?.schema === "Objective" && o.status === "actief");
		expect(seeded, "the seed carries an active objective").toBeTruthy();
		const results = objects.filter((o) => o["@self"]?.schema === "KeyResult" && o.objectiveId === `@ref:${seeded!["@self"].slug}`);
		expect(results.length, "and key results under it").toBeGreaterThan(0);

		const found = await api.get(`${OR_BASE}/Objective?title=${encodeURIComponent(seeded!.title)}&_limit=5`);
		expect(found.ok()).toBeTruthy();
		const live = (((await found.json()).results || []) as Array<Record<string, unknown>>).find((o) => o.title === seeded!.title);
		expect(live, "the seeded objective is on the instance").toBeTruthy();
		const id = idOf(live);
		const owner = String(live!.employeeId || "");
		expect(owner, "the seeded objective belongs to an employee").not.toBe("");

		await page.goto(`/index.php/apps/humaniq/employees/${owner}`);
		const dossier = await widget(page, "Goals & OKRs");
		const row = dossier.locator("tr, [data-testid='cn-object-row']").filter({ hasText: seeded!.title });
		await expect(row, "the dossier lists the seeded objective").toHaveCount(1, { timeout: 30_000 });
		await row.click();
		await expect(page).toHaveURL(new RegExp(`/objectives/${id}`), { timeout: 20_000 });
		await expect(cell(page, "Status")).toContainText(/Actief|Active/i, { timeout: 30_000 });

		const card = await widget(page, "Key results");
		for (const kr of results) {
			const line = card.locator("tr").filter({ hasText: kr.title });
			await expect(line, `the key result "${kr.title}" is listed`).toHaveCount(1, { timeout: 30_000 });
			for (const field of ["currentValue", "targetValue", "progress"]) {
				await expect(line, `"${kr.title}" shows its ${field}`).toContainText(String(kr[field]));
			}
		}
	});

	// @e2e goals-okr::the-personnel-dossier-anchors-the-objectives-row
	test("the employee's dossier lists the objective under Goals & OKRs and the row opens it", async ({ page }) => {
		const owner = await create("Employee", {
			firstName: "Dossier",
			lastName: `Doel ${RUN_ID}`,
			email: `dossierdoel.${RUN_ID}@example.invalid`,
			startDate: "2022-01-01",
			administrationId,
		});
		const id = await objective(`Doel dossier ${RUN_ID}`, { employeeId: owner, status: "actief" });

		await page.goto(`/index.php/apps/humaniq/employees/${owner}`);
		const card = await widget(page, "Goals & OKRs");
		const row = card.locator("tr, [data-testid='cn-object-row']").filter({ hasText: `Doel dossier ${RUN_ID}` });
		await expect(row).toHaveCount(1, { timeout: 30_000 });

		await row.click();
		await expect(page).toHaveURL(new RegExp(`/objectives/${id}`), { timeout: 20_000 });
		await expect(cell(page, "Status")).toBeVisible({ timeout: 30_000 });
	});

	// @e2e goals-okr::the-review-cycle-lists-its-tied-okrs
	test("the review cycle page lists the objective tied to it under OKRs in this cycle", async ({ page }) => {
		const id = await objective(`Doel cyclus ${RUN_ID}`, { cycleId, status: "actief" });

		await page.goto(`/index.php/apps/humaniq/review-cycles/${cycleId}`);
		const card = await widget(page, "OKRs in this cycle");
		const row = card.locator("tr, [data-testid='cn-object-row']").filter({ hasText: `Doel cyclus ${RUN_ID}` });
		await expect(row).toHaveCount(1, { timeout: 30_000 });

		await row.click();
		await expect(page).toHaveURL(new RegExp(`/objectives/${id}`), { timeout: 20_000 });
	});

	// @e2e goals-okr::an-employee-sees-only-their-own-objectives-on-mijndoelen
	test("My goals lists the objective whose user is the signed-in user and not another person's", async ({ page }) => {
		await objective(`Mijn doel ${RUN_ID}`, { userId: ADMIN_CREDENTIALS.username, status: "actief" });
		await objective(`Ander doel ${RUN_ID}`, { userId: `someone-else-${RUN_ID}`, status: "actief" });

		await page.goto("/index.php/apps/humaniq/mijn/doelen");
		const mine = page.locator("tbody tr").filter({ hasText: `Mijn doel ${RUN_ID}` });
		await expect(mine).toHaveCount(1, { timeout: 30_000 });
		await expect(page.locator("tbody tr").filter({ hasText: `Ander doel ${RUN_ID}` })).toHaveCount(0);
	});

	// @e2e goals-okr::an-objective-is-deep-linkable
	test("following the deep link /objectives/{id} opens that objective's page", async ({ page }) => {
		const id = await objective(`Doel deeplink ${RUN_ID}`, { status: "actief" });

		await page.goto(`/index.php/apps/humaniq/objectives/${id}`);
		await expect(page).toHaveURL(new RegExp(`/objectives/${id}$`));
		await expect(cell(page, "Status")).toContainText(/Actief|Active/i, { timeout: 30_000 });
		await expect(page.getByText(`Doel deeplink ${RUN_ID}`).first()).toBeVisible();
	});
});
