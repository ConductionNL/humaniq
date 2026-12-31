/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An onboarding case walked on its own detail page (onboarding-wizard).
 *
 * Every transition is pressed in the page header's Actions menu, which posts
 * to OpenRegister's lifecycle endpoint; the stored status is read back after
 * each press. Mark ready and Start carry RightToWorkGuard (people-dossier-
 * completeness), so the full happy path needs a right-to-work check on file;
 * it is walked below with a passing check, and refused without one.
 *
 * @e2e onboarding-wizard::detail-page-drives-the-lifecycle
 * @e2e onboarding-wizard::cancellation-from-any-pre-afgerond-state
 * @e2e onboarding-wizard::illegal-jump-is-rejected
 * @e2e onboarding-wizard::case-walks-the-happy-path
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

/** The labels the page gives each lifecycle edge (src/manifest.d/hr-onboarding.json). */
const CONFIRM = "Confirm contract";
const VALIDATE = "Validate data";
const READY = "Mark ready";
const START = "Start";
const COMPLETE = "Complete";
const CANCEL = "Cancel";

/** Read an object's id out of either payload shape OpenRegister returns. */
function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;

	return String(self.id || row?.id || "");
}

test.describe.serial("an onboarding case on its detail page", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];
	let administrationId = "";
	let employeeId = "";

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/${schema}`, { data });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const id = idOf(await response.json());
		expect(id).not.toBe("");
		cleanup.push({ schema, id });

		return id;
	}

	async function storedStatus(id: string): Promise<string> {
		const response = await api.get(`${OR_BASE}/Onboarding/${id}`);
		expect(response.ok()).toBeTruthy();

		return String(((await response.json()) as Record<string, unknown>).status ?? "");
	}

	/** A fresh case for the new hire, in status aangenomen. */
	async function hired(): Promise<string> {
		return create("Onboarding", {
			employeeId,
			startDate: "2027-02-01",
			status: "aangenomen",
		});
	}

	/** The Status value in the Case card. */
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
	async function press(page: Page, id: string, item: string, to: string, shown: RegExp): Promise<void> {
		const items = await actionsMenu(page);
		await items.filter({ hasText: new RegExp(`^\\s*${item}\\s*$`) }).click();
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
			firstName: "Instroom",
			lastName: `Fixture ${RUN_ID}`,
			email: `instroom.${RUN_ID}@example.invalid`,
			startDate: "2027-02-01",
			administrationId,
		});
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${row.schema}/${row.id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	// @e2e onboarding-wizard::detail-page-drives-the-lifecycle
	test("Confirm contract moves the page to Contract signed and offers Validate data", async ({ page }) => {
		const id = await hired();
		await page.goto(`/index.php/apps/humaniq/onboardings/${id}`);
		await expect(status(page)).toContainText(/aangenomen|Hired/i, { timeout: 30_000 });

		// From Hired: Confirm contract, no jump to Mark ready or Start.
		let items = await actionsMenu(page);
		await expect(items.filter({ hasText: new RegExp(`^\\s*${CONFIRM}\\s*$`) })).toHaveCount(1);
		await expect(items.filter({ hasText: new RegExp(`^\\s*${READY}\\s*$`) })).toHaveCount(0);
		await expect(items.filter({ hasText: new RegExp(`^\\s*${START}\\s*$`) })).toHaveCount(0);
		await page.keyboard.press("Escape");

		// WHEN Confirm contract: the page reflects contract_getekend and offers Validate data.
		await press(page, id, CONFIRM, "contract_getekend", /contract_getekend|Contract signed/i);
		items = await actionsMenu(page);
		await expect(items.filter({ hasText: new RegExp(`^\\s*${VALIDATE}\\s*$`) })).toHaveCount(1);
		await expect(items.filter({ hasText: new RegExp(`^\\s*${CONFIRM}\\s*$`) })).toHaveCount(0);
	});

	// @e2e onboarding-wizard::cancellation-from-any-pre-afgerond-state
	test("Cancel from Details verified ends Cancelled, and a cancelled case offers no Cancel", async ({ page }) => {
		const id = await hired();
		for (const action of ["contract_bevestigen", "gegevens_valideren"]) {
			const moved = await api.post(`${OR_API}/${id}/transition`, { data: { action } });
			expect(moved.ok(), `${action} must land: ${await moved.text()}`).toBeTruthy();
		}
		expect(await storedStatus(id)).toBe("gegevens_gevalideerd");

		await page.goto(`/index.php/apps/humaniq/onboardings/${id}`);
		await expect(status(page)).toContainText(/gegevens_gevalideerd|Details verified/i, { timeout: 30_000 });
		await press(page, id, CANCEL, "geannuleerd", /geannuleerd|Cancelled/i);

		// A cancelled case offers no Cancel, and the engine refuses it too.
		await page.reload();
		await expect(status(page)).toContainText(/geannuleerd|Cancelled/i, { timeout: 30_000 });
		await page.getByRole("button", { name: "Actions" }).first().click();
		await expect(page.getByRole("menuitem").filter({ hasText: new RegExp(`^\\s*${CANCEL}\\s*$`) })).toHaveCount(0);
		const refused = await api.post(`${OR_API}/${id}/transition`, { data: { action: "annuleren" } });
		expect(refused.ok(), "annuleren is no edge from geannuleerd").toBe(false);
		expect(await storedStatus(id)).toBe("geannuleerd");
	});

	// @e2e onboarding-wizard::illegal-jump-is-rejected
	test("a jump from Hired to Complete is refused by the engine and the page stays on Hired", async ({ page }) => {
		const id = await hired();
		await page.goto(`/index.php/apps/humaniq/onboardings/${id}`);
		await expect(status(page)).toContainText(/aangenomen|Hired/i, { timeout: 30_000 });

		// WHEN the afronden action is attempted from aangenomen: no such edge.
		const refused = await api.post(`${OR_API}/${id}/transition`, { data: { action: "afronden" } });
		expect(refused.ok(), "afronden is no edge from aangenomen").toBe(false);
		expect(await storedStatus(id)).toBe("aangenomen");

		// THEN the case still reads Hired and still offers only its own next step.
		await page.reload();
		await expect(status(page)).toContainText(/aangenomen|Hired/i, { timeout: 30_000 });
		const items = await actionsMenu(page);
		await expect(items.filter({ hasText: new RegExp(`^\\s*${CONFIRM}\\s*$`) })).toHaveCount(1);
		await expect(items.filter({ hasText: new RegExp(`^\\s*${START}\\s*$`) })).toHaveCount(0);
	});

	// @e2e onboarding-wizard::case-walks-the-happy-path
	test("a case with a passing right-to-work check walks the page from Hired to Completed", async ({ page }) => {
		const id = await hired();
		await create("RightToWorkCheck", {
			employeeId,
			documentType: "paspoort",
			nationality: "NLD",
			documentExpiry: "2031-01-01",
			method: "handmatig",
			result: "geslaagd",
			reason: "",
			checkedBy: "hr",
			checkedOn: "2027-01-15",
		});
		await page.goto(`/index.php/apps/humaniq/onboardings/${id}`);
		await expect(status(page)).toContainText(/aangenomen|Hired/i, { timeout: 30_000 });

		await press(page, id, CONFIRM, "contract_getekend", /contract_getekend|Contract signed/i);
		await press(page, id, VALIDATE, "gegevens_gevalideerd", /gegevens_gevalideerd|Details verified/i);
		await press(page, id, READY, "gereed_eerste_werkdag", /gereed_eerste_werkdag|Ready for first day/i);
		await press(page, id, START, "proeftijd_lopend", /proeftijd_lopend|Probation/i);
		await press(page, id, COMPLETE, "afgerond", /afgerond|Completed/i);
	});

	// @e2e onboarding-wizard::case-walks-the-happy-path
	test("without a right-to-work check on file Mark ready is refused on the page and the case stays on Details verified", async ({ page }) => {
		const bare = await create("Employee", {
			firstName: "Zonder",
			lastName: `Controle ${RUN_ID}`,
			email: `zonder.${RUN_ID}@example.invalid`,
			startDate: "2027-02-01",
			administrationId,
		});
		const id = await create("Onboarding", { employeeId: bare, startDate: "2027-02-01", status: "aangenomen" });
		for (const action of ["contract_bevestigen", "gegevens_valideren"]) {
			const moved = await api.post(`${OR_API}/${id}/transition`, { data: { action } });
			expect(moved.ok(), `${action} must land: ${await moved.text()}`).toBeTruthy();
		}

		await page.goto(`/index.php/apps/humaniq/onboardings/${id}`);
		await expect(status(page)).toContainText(/gegevens_gevalideerd|Details verified/i, { timeout: 30_000 });

		// WHEN Mark ready is pressed: the guard names the missing check on the page and nothing moves.
		const items = await actionsMenu(page);
		await items.filter({ hasText: new RegExp(`^\\s*${READY}\\s*$`) }).click();
		await expect(page.getByText(/right-to-work/i).first()).toBeVisible({ timeout: 20_000 });
		expect(await storedStatus(id)).toBe("gegevens_gevalideerd");
		await expect(status(page)).toContainText(/gegevens_gevalideerd|Details verified/i);
	});
});
