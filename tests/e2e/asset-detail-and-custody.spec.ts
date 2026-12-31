/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Company property on its pages (asset-management): an asset's page shows its
 * data, offers only the custody transitions its status allows and lists who
 * held it; a laptop's page leaves the three company-car fields out; an old
 * vehicle address lands on the asset; an uitgifte's page names the asset and
 * the employee; a returned asset goes back into stock with Release.
 *
 * The scenarios name the seeded bus, laptop and Visser uitgifte; the run makes
 * the same shapes under its own names so the test never depends on demo data.
 *
 * @e2e asset-management::asset-detail-shows-lifecycle-actions-and-uitgifte-history
 * @e2e asset-management::lifecycle-blocks-writing-off-an-issued-asset
 * @e2e asset-management::a-non-vehicle-assets-detail-page-hides-the-fiscal-fields
 * @e2e asset-management::a-stale-vehicle-url-redirects-instead-of-404ing
 * @e2e asset-management::assignment-detail-resolves-both-ends
 * @e2e asset-management::returned-asset-can-re-enter-stock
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
const PLATE = `V-${RUN_ID}`;
const FISCAL = ["List price", "Fuel type", "Company car tax category"];
const ALL_ACTIONS = ["Issue", "Check in", "Release", "Write off"];

/** Read an object's id out of either payload shape OpenRegister returns. */
function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;

	return String(self.id || row?.id || "");
}

/** A widget of the detail page by its title; lower widgets draw when they come near the view. */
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

/** One labelled cell of the data card. */
function cell(page: Page, label: string): Locator {
	return page
		.locator(".cn-object-data-widget__cell")
		.filter({ has: page.locator(".cn-object-data-widget__label", { hasText: new RegExp(`^\\s*${label}\\s*$`) }) });
}

/** The rows of an object-list card. */
function rows(card: Locator): Locator {
	return card.locator("tbody tr, [data-testid='cn-object-row']");
}

/** The labels of the header Actions menu that are lifecycle transitions. */
async function offered(page: Page): Promise<string[]> {
	await page.getByRole("button", { name: "Actions" }).first().click();
	const items = page.getByRole("menuitem");
	await expect(items.first()).toBeVisible();
	const texts = (await items.allInnerTexts()).map((text) => text.trim());
	await page.keyboard.press("Escape");

	return ALL_ACTIONS.filter((action) => texts.includes(action));
}

test.describe.serial("company property on its pages", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let administrationId = "";
	const ids = { visser: "", bus: "", laptop: "", phone: "", uitgifte: "" };
	const names = {
		visser: `Visser ${RUN_ID}`,
		bus: `Bus Transit ${RUN_ID}`,
		laptop: `Latitude ${RUN_ID}`,
		phone: `Fairphone ${RUN_ID}`,
	};

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/${schema}`, { data: { administrationId, ...data } });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const id = idOf(await response.json());
		expect(id).not.toBe("");
		cleanup.push({ schema, id });

		return id;
	}

	/** Walk an asset along lifecycle actions: a new object starts in available. */
	async function walk(id: string, actions: string[]): Promise<void> {
		for (const action of actions) {
			const moved = await api.post(`${OR_API}/${id}/transition`, { data: { action } });
			expect(moved.ok(), `Asset ${action}: ${await moved.text()}`).toBeTruthy();
		}
	}

	async function storedStatus(id: string): Promise<string> {
		const response = await api.get(`${OR_BASE}/Asset/${id}`);
		expect(response.ok()).toBeTruthy();

		return String(((await response.json()) as Record<string, unknown>).status ?? "");
	}

	test.beforeAll(async () => {
		api = await request.newContext({
			extraHTTPHeaders: HEADERS,
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
		});
		const context = await api.get(`${NC_URL}/index.php/apps/humaniq/api/administration/context`);
		expect(context.ok()).toBeTruthy();
		administrationId = String(((await context.json()) as Record<string, unknown>).activeAdministrationId ?? "");

		ids.visser = await create("Employee", {
			firstName: "Anne",
			lastName: names.visser,
			email: `visser.${RUN_ID}@example.invalid`,
			startDate: "2020-05-01",
		});
		ids.bus = await create("Asset", {
			name: names.bus,
			category: "vehicle",
			licencePlate: PLATE,
			status: "available",
			listPrice: 41250,
			fuelType: "diesel",
			companyCarTaxCategory: "standard",
		});
		await walk(ids.bus, ["issue"]);
		ids.laptop = await create("Asset", {
			name: names.laptop,
			category: "laptop",
			serialNumber: `SN-${RUN_ID}`,
			status: "available",
		});
		await walk(ids.laptop, ["issue"]);
		ids.phone = await create("Asset", { name: names.phone, category: "phone", status: "available" });
		await walk(ids.phone, ["issue", "checkIn"]);
		ids.uitgifte = await create("AssetAssignment", {
			assetId: ids.bus,
			employeeId: ids.visser,
			issuedOn: "2025-01-06",
			returnedOn: "2025-12-19",
			issueReceiptSigned: true,
		});
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${row.schema}/${row.id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	// @e2e asset-management::asset-detail-shows-lifecycle-actions-and-uitgifte-history
	// @e2e asset-management::lifecycle-blocks-writing-off-an-issued-asset
	test("the bus's page shows its plate, offers only Check in while issued, and lists the Visser uitgifte", async ({ page }) => {
		await page.goto(`/index.php/apps/humaniq/assets/${ids.bus}`);
		await expect(cell(page, "Licence plate")).toContainText(PLATE, { timeout: 30_000 });
		for (const label of FISCAL) {
			await expect(cell(page, label)).toHaveCount(1);
		}

		// Issued: Check in is the only way on. Write off is not offered, and the
		// lifecycle refuses it when it is asked for all the same.
		expect(await offered(page)).toEqual(["Check in"]);
		const refused = await api.post(`${OR_API}/${ids.bus}/transition`, { data: { action: "writeOff" } });
		expect(refused.ok(), "writeOff from issued must be refused").toBeFalsy();
		expect(await storedStatus(ids.bus)).toBe("issued");

		const card = await widget(page, "Asset assignments");
		const row = rows(card).filter({ hasText: names.visser });
		await expect(row).toHaveCount(1, { timeout: 30_000 });
		await expect(row).toContainText("2025");
		await row.click();
		await expect(page).toHaveURL(new RegExp(`/asset-assignments/${ids.uitgifte}$`), { timeout: 20_000 });
	});

	// @e2e asset-management::a-non-vehicle-assets-detail-page-hides-the-fiscal-fields
	test("the laptop's page leaves out the three company-car fields", async ({ page }) => {
		await page.goto(`/index.php/apps/humaniq/assets/${ids.laptop}`);
		await expect(cell(page, "Serial number")).toContainText(`SN-${RUN_ID}`, { timeout: 30_000 });
		await expect(cell(page, "Category")).toContainText(/laptop/i);
		for (const label of FISCAL) {
			await expect(cell(page, label)).toHaveCount(0);
		}
	});

	// @e2e asset-management::a-stale-vehicle-url-redirects-instead-of-404ing
	test("an old vehicle address opens the same asset", async ({ page }) => {
		await page.goto(`/index.php/apps/humaniq/vehicles/${ids.bus}`);
		await expect(page).toHaveURL(new RegExp(`/apps/humaniq/assets/${ids.bus}$`), { timeout: 20_000 });
		await expect(cell(page, "Licence plate")).toContainText(PLATE, { timeout: 30_000 });
	});

	// @e2e asset-management::assignment-detail-resolves-both-ends
	test("the uitgifte's Related panel names the bus and Visser, each opening its page", async ({ page }) => {
		await page.goto(`/index.php/apps/humaniq/asset-assignments/${ids.uitgifte}`);
		const related = await widget(page, "Related");
		const asset = related.getByText(names.bus).first();
		await expect(asset).toBeVisible({ timeout: 30_000 });
		await expect(related.getByText(names.visser).first()).toBeVisible();

		await asset.click();
		await expect(page).toHaveURL(new RegExp(`/assets/${ids.bus}$`), { timeout: 20_000 });

		await page.goto(`/index.php/apps/humaniq/asset-assignments/${ids.uitgifte}`);
		const again = await widget(page, "Related");
		await again.getByText(names.visser).first().click();
		await expect(page).toHaveURL(new RegExp(`/employees/${ids.visser}$`), { timeout: 20_000 });
	});

	// @e2e asset-management::returned-asset-can-re-enter-stock
	test("a checked-in phone goes back into stock with Release and can be issued again", async ({ page }) => {
		await page.goto(`/index.php/apps/humaniq/assets/${ids.phone}`);
		await expect(cell(page, "Status")).toContainText(/checkedIn|Checked in/i, { timeout: 30_000 });
		expect(await offered(page)).toEqual(["Release", "Write off"]);

		await page.getByRole("button", { name: "Actions" }).first().click();
		const release = page.getByRole("menuitem").filter({ hasText: /^\s*Release\s*$/ });
		await expect(release).toBeVisible();
		// Wait for the transition request itself: a click that lands before the menu is
		// wired up closes the menu without sending anything, and the poll below then
		// reads the old status.
		const sent = page.waitForResponse((r) => r.url().includes(`/${ids.phone}/transition`) && r.request().method() === "POST", { timeout: 20_000 });
		await release.click();
		expect((await sent).ok(), "Release must be accepted").toBeTruthy();
		await expect.poll(() => storedStatus(ids.phone), { timeout: 20_000 }).toBe("available");
		await expect(cell(page, "Status")).toContainText(/available/i, { timeout: 20_000 });

		expect(await offered(page)).toEqual(["Issue", "Write off"]);
	});
});
