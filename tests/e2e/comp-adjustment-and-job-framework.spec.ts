/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * A compensation adjustment walked on its detail page, and the job framework
 * (normfuncties) as a contract's detail page shows it, read in the browser.
 *
 * Fixtures are written through OpenRegister under a run-scoped name and removed
 * afterwards; every THEN is read off the page, the lifecycle also off the
 * stored record.
 *
 * @e2e comp-cycles::a-rejected-proposal-returns-to-draft-for-revision
 * @e2e comp-cycles::the-proposer-cannot-approve-their-own-adjustment
 * @e2e functiehuis-hr21::a-contract-detail-shows-its-assigned-normfunctie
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

test.describe.serial("a compensation adjustment and the job framework", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let administrationId = "";
	let employeeId = "";
	let contractId = "";
	let cycleId = "";
	const lastName = `Loon ${RUN_ID}`;

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/${schema}`, { data });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const id = idOf(await response.json());
		expect(id).not.toBe("");
		cleanup.push({ schema, id });

		return id;
	}

	async function storedStatus(schema: string, id: string): Promise<string> {
		const response = await api.get(`${OR_BASE}/${schema}/${id}`);
		expect(response.ok()).toBeTruthy();

		return String(((await response.json()) as Record<string, unknown>).status ?? "");
	}

	/** A draft adjustment of the fixture employee. */
	function adjustment(extra: Record<string, unknown> = {}): Promise<string> {
		return create("CompAdjustment", {
			cycleId,
			employeeId,
			contractId,
			currentSalary: 300000,
			proposedSalary: 315000,
			effectiveDate: "2027-01-01",
			rationale: `Verhoging ${RUN_ID}`,
			status: "draft",
			administrationId,
			...extra,
		});
	}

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

	/**
	 * Press one lifecycle item and wait until OpenRegister stores the new status.
	 * A press the server answers with "Transition failed" (a busy database on a
	 * small instance) is pressed again, the way a person would.
	 */
	async function press(page: Page, id: string, label: string, to: string): Promise<void> {
		await expect(async () => {
			const items = await actionsMenu(page);
			await item(items, label).click();
			await expect.poll(() => storedStatus("CompAdjustment", id), { timeout: 8_000 }).toBe(to);
		}).toPass({ timeout: 60_000, intervals: [500] });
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
			firstName: "Salaris",
			lastName,
			email: `salaris.${RUN_ID}@example.invalid`,
			startDate: "2022-01-01",
			administrationId,
		});
		contractId = await create("EmploymentContract", {
			employeeId,
			type: "permanent",
			startDate: "2022-01-01",
			hoursPerWeek: 38,
			administrationId,
		});
		cycleId = await create("CompReviewCycle", {
			name: `Ronde ${RUN_ID}`,
			period: "2027",
			effectiveDate: "2027-01-01",
			status: "open",
			administrationId,
		});
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${row.schema}/${row.id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	// @e2e comp-cycles::a-rejected-proposal-returns-to-draft-for-revision
	test("Propose then Reject send an adjustment back to draft, where Propose is offered again", async ({ page }) => {
		const id = await adjustment();
		await page.goto(`/index.php/apps/humaniq/comp-adjustments/${id}`);
		await expect(status(page)).toContainText(/Draft/i, { timeout: 30_000 });

		await press(page, id, "Propose", "proposed");
		await page.reload();
		await expect(status(page)).toContainText(/Proposed/i, { timeout: 30_000 });

		await press(page, id, "Reject", "draft");
		await page.reload();
		await expect(status(page)).toContainText(/Draft/i, { timeout: 30_000 });

		// Back in draft the proposal can be corrected and proposed again.
		const items = await actionsMenu(page);
		await expect(item(items, "Propose")).toHaveCount(1);
		await expect(item(items, "Reject")).toHaveCount(0);
	});

	// @e2e comp-cycles::the-proposer-cannot-approve-their-own-adjustment
	test("the person who proposed an adjustment cannot approve it: the status stays proposed", async ({ page }) => {
		// The proposer is stamped on the record, as the proposal endpoints stamp it.
		const id = await adjustment({ proposedBy: ADMIN_CREDENTIALS.username });
		await page.goto(`/index.php/apps/humaniq/comp-adjustments/${id}`);
		await expect(status(page)).toContainText(/Draft/i, { timeout: 30_000 });
		await press(page, id, "Propose", "proposed");
		await page.reload();
		await expect(status(page)).toContainText(/Proposed/i, { timeout: 30_000 });

		// The proposer is the signed-in admin; pressing Approve must be refused by the guard.
		const items = await actionsMenu(page);
		await item(items, "Approve").click();
		const dialog = page.getByRole("dialog");
		await dialog.getByRole("textbox").fill(`Akkoord ${RUN_ID}`);
		await dialog.getByRole("button", { name: "Approve" }).click();
		await page.waitForTimeout(3_000);
		expect(await storedStatus("CompAdjustment", id)).toBe("proposed");

		await page.reload();
		await expect(status(page)).toContainText(/Proposed/i, { timeout: 30_000 });
		expect(await storedStatus("CompAdjustment", id)).toBe("proposed");
	});

	// @e2e functiehuis-hr21::a-contract-detail-shows-its-assigned-normfunctie
	test("a contract's page shows the normfunctie it is assigned to", async ({ page }) => {
		const naam = `Functie ${RUN_ID}`;
		const normfunctieId = await create("Normfunctie", {
			functiecode: `F-${RUN_ID}`,
			naam,
			functiegroep: "Uitvoerend",
			caoSchaal: "6",
			bron: "eigen",
			status: "actief",
			administrationId,
		});
		const linked = await create("EmploymentContract", {
			employeeId,
			type: "permanent",
			startDate: "2023-01-01",
			hoursPerWeek: 36,
			normfunctieId,
			administrationId,
		});

		await page.goto(`/index.php/apps/humaniq/contracts/${linked}`);
		const related = await widget(page, "Related");
		await expect(related).toContainText(naam, { timeout: 30_000 });
	});
});
