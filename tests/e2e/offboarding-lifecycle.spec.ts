/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An offboarding case walked on its own detail page (offboarding-wizard).
 *
 * Every transition is pressed in the page header's Actions menu, which posts
 * to OpenRegister's lifecycle endpoint; the stored status is read back from
 * OpenRegister after each press, so the screen and the record are both held.
 *
 * @e2e offboarding-wizard::detail-page-drives-the-lifecycle
 * @e2e offboarding-wizard::case-walks-the-happy-path
 * @e2e offboarding-wizard::cancellation-from-any-pre-afgerond-state
 * @e2e offboarding-wizard::illegal-jump-is-rejected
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
const PLAN = "Plan completion";
const READY = "Mark final settlement ready";
const COMPLETE = "Complete";
const CANCEL = "Cancel";

/** Read an object's id out of either payload shape OpenRegister returns. */
function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;

	return String(self.id || row?.id || "");
}

test.describe.serial("an offboarding case on its detail page", () => {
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
		const response = await api.get(`${OR_BASE}/Offboarding/${id}`);
		expect(response.ok()).toBeTruthy();

		return String(((await response.json()) as Record<string, unknown>).status ?? "");
	}

	/** A fresh case for the departing employee, in status aangekondigd. */
	async function announced(): Promise<string> {
		return create("Offboarding", {
			employeeId,
			lastWorkingDay: "2026-12-31",
			reason: "opzegging-werknemer",
			status: "aangekondigd",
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
			firstName: "Vertrek",
			lastName: `Fixture ${RUN_ID}`,
			email: `vertrek.${RUN_ID}@example.invalid`,
			startDate: "2022-01-01",
			administrationId,
		});
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${row.schema}/${row.id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	// @e2e offboarding-wizard::detail-page-drives-the-lifecycle
	// @e2e offboarding-wizard::case-walks-the-happy-path
	test("Plan completion, Mark final settlement ready and Complete walk the case to afgerond", async ({ page }) => {
		const id = await announced();
		await page.goto(`/index.php/apps/humaniq/offboardings/${id}`);
		await expect(status(page)).toContainText(/aangekondigd|Announced/i, { timeout: 30_000 });

		// From aangekondigd only Plan completion and Cancel are offered: no jump
		// to Complete.
		let items = await actionsMenu(page);
		await expect(items.filter({ hasText: new RegExp(`^\\s*${PLAN}\\s*$`) })).toHaveCount(1);
		await expect(items.filter({ hasText: new RegExp(`^\\s*${READY}\\s*$`) })).toHaveCount(0);
		await expect(items.filter({ hasText: new RegExp(`^\\s*${COMPLETE}\\s*$`) })).toHaveCount(0);
		await page.keyboard.press("Escape");

		// WHEN Plan completion: the page reflects afronding_gepland ...
		await press(page, id, PLAN, "afronding_gepland", /afronding_gepland|Wrap-up planned/i);
		// ... and offers Mark final settlement ready.
		items = await actionsMenu(page);
		await expect(items.filter({ hasText: new RegExp(`^\\s*${READY}\\s*$`) })).toHaveCount(1);
		await expect(items.filter({ hasText: new RegExp(`^\\s*${PLAN}\\s*$`) })).toHaveCount(0);
		await page.keyboard.press("Escape");

		// The rest of the happy path ends at afgerond.
		await press(page, id, READY, "eindafrekening_gereed", /eindafrekening_gereed|Final settlement ready/i);
		await press(page, id, COMPLETE, "afgerond", /afgerond|Completed/i);
	});

	// @e2e offboarding-wizard::cancellation-from-any-pre-afgerond-state
	test("Cancel from eindafrekening_gereed ends geannuleerd, and a closed case offers no Cancel", async ({ page }) => {
		const id = await announced();
		for (const action of ["afronding_plannen", "eindafrekening_gereedmelden"]) {
			const moved = await api.post(`${OR_API}/${id}/transition`, { data: { action } });
			expect(moved.ok(), `${action} must land: ${await moved.text()}`).toBeTruthy();
		}
		expect(await storedStatus(id)).toBe("eindafrekening_gereed");

		await page.goto(`/index.php/apps/humaniq/offboardings/${id}`);
		await expect(status(page)).toContainText(/eindafrekening_gereed|Final settlement ready/i, { timeout: 30_000 });
		await press(page, id, CANCEL, "geannuleerd", /geannuleerd|Cancelled/i);

		// Neither a cancelled nor a completed case offers Cancel.
		await page.reload();
		await expect(status(page)).toContainText(/geannuleerd|Cancelled/i, { timeout: 30_000 });
		await page.getByRole("button", { name: "Actions" }).first().click();
		await expect(page.getByRole("menuitem").filter({ hasText: new RegExp(`^\\s*${CANCEL}\\s*$`) })).toHaveCount(0);
		await page.keyboard.press("Escape");

		const done = await announced();
		for (const action of ["afronding_plannen", "eindafrekening_gereedmelden", "afronden"]) {
			const moved = await api.post(`${OR_API}/${done}/transition`, { data: { action } });
			expect(moved.ok(), `${action} must land: ${await moved.text()}`).toBeTruthy();
		}
		await page.goto(`/index.php/apps/humaniq/offboardings/${done}`);
		await expect(status(page)).toContainText(/afgerond|Completed/i, { timeout: 30_000 });
		await page.getByRole("button", { name: "Actions" }).first().click();
		await expect(page.getByRole("menuitem").filter({ hasText: new RegExp(`^\\s*${CANCEL}\\s*$`) })).toHaveCount(0);
		// And the engine refuses it too.
		const refused = await api.post(`${OR_API}/${done}/transition`, { data: { action: "annuleren" } });
		expect(refused.ok(), "annuleren is no edge from afgerond").toBe(false);
		expect(await storedStatus(done)).toBe("afgerond");
	});

	// @e2e offboarding-wizard::illegal-jump-is-rejected
	test("a jump from Announced to Complete is refused by the engine and the page stays on Announced", async ({ page }) => {
		const id = await announced();
		await page.goto(`/index.php/apps/humaniq/offboardings/${id}`);
		await expect(status(page)).toContainText(/aangekondigd|Announced/i, { timeout: 30_000 });

		// WHEN the afronden action is attempted from aangekondigd: no such edge.
		const refused = await api.post(`${OR_API}/${id}/transition`, { data: { action: "afronden" } });
		expect(refused.ok(), "afronden is no edge from aangekondigd").toBe(false);
		expect(await storedStatus(id)).toBe("aangekondigd");

		// THEN the case still reads Announced and still offers Plan completion, not Complete.
		await page.reload();
		await expect(status(page)).toContainText(/aangekondigd|Announced/i, { timeout: 30_000 });
		const items = await actionsMenu(page);
		await expect(items.filter({ hasText: new RegExp(`^\\s*${PLAN}\\s*$`) })).toHaveCount(1);
		await expect(items.filter({ hasText: new RegExp(`^\\s*${COMPLETE}\\s*$`) })).toHaveCount(0);
	});
});
