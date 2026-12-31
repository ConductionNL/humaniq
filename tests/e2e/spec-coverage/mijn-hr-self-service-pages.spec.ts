/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The Mijn HR pages as the `admin` employee sees them (mijn-hr-self-service).
 *
 * @e2e mijn-hr-self-service::employee-sees-only-their-own-records
 * @e2e mijn-hr-self-service::payslip-page-offers-no-authoring
 * @e2e mijn-hr-self-service::fresh-dev-login-is-not-empty
 *
 * READ-ONLY: renders seeded state and creates nothing. Every assertion is
 * paired with a measured control so it can fail: the own-records test compares
 * the page with the register's own answer (more rows exist than the caller
 * owns), and the no-authoring test first proves the same hooks DO appear on a
 * page that offers authoring (/mijn/uren).
 *
 * Hooks are the library's stable test ids, not display copy:
 * `cn-cta-primary` (the Add button), `cn-row-actions` (per-row edit/delete),
 * `cn-object-row` (one table row).
 */

import type { Page } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "../base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects`;
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };

async function gotoRoute(page: Page, route: string): Promise<void> {
	await page.goto(`/index.php/apps/humaniq${route}`, {
		waitUntil: "domcontentloaded",
	});
	await expect(page.getByTestId("cn-page")).toBeVisible({ timeout: 30_000 });
}

async function register(schema: string): Promise<Array<Record<string, unknown>>> {
	const api = await request.newContext({
		httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
	});
	try {
		const res = await api.get(`${OR_BASE}/humaniq/${schema}?_limit=500`, {
			headers: HEADERS,
		});
		expect(res.ok(), `${schema} must be readable (${res.status()})`).toBeTruthy();
		const body = await res.json();
		return Array.isArray(body) ? body : body.results || [];
	} finally {
		await api.dispose();
	}
}

test.describe("Mijn HR pages for the admin employee", () => {
	// Scenario: Employee sees only their own records
	// @e2e mijn-hr-self-service::employee-sees-only-their-own-records
	test("MijnUren lists exactly the caller's time entries", async ({ page }) => {
		const rows = await register("TimeEntry");
		// The page also scopes to the active administration (ADM-001): admin's
		// ADM-002 entry is owned by the caller but not listed here.
		const mine = rows.filter(
			(r) => r.userId === "admin" && r.administrationId === "ADM-001",
		);
		expect(
			rows.length,
			"the fixture must hold more time entries than the caller owns",
		).toBeGreaterThan(mine.length);
		expect(mine.length, "the seed stamps Jansen's entries with admin").toBeGreaterThan(0);

		await gotoRoute(page, "/mijn/uren");
		await expect(page.getByTestId("cn-object-row")).toHaveCount(mine.length, {
			timeout: 30_000,
		});
	});

	// Scenario: Payslip page offers no authoring
	// @e2e mijn-hr-self-service::payslip-page-offers-no-authoring
	test("MijnLoonstroken renders payslips read-only", async ({ page }) => {
		// Control: a page that does author shows both affordances.
		await gotoRoute(page, "/mijn/uren");
		await expect(page.getByTestId("cn-object-row").first()).toBeVisible({
			timeout: 30_000,
		});
		await expect(page.getByTestId("cn-cta-primary").first()).toBeVisible();
		await expect(page.getByTestId("cn-row-actions").first()).toBeVisible();

		await gotoRoute(page, "/mijn/loonstroken");
		await expect(page.getByTestId("cn-object-row").first()).toBeVisible({
			timeout: 30_000,
		});
		await expect(page.getByTestId("cn-cta-primary")).toHaveCount(0);
		await expect(page.getByTestId("cn-row-actions")).toHaveCount(0);
	});

	// Scenario: Fresh dev login is not empty
	test("the Mijn pages each list at least one record", async ({ page }) => {
		for (const route of ["/mijn/uren", "/mijn/urenstaten", "/mijn/loonstroken"]) {
			await gotoRoute(page, route);
			await expect(
				page.getByTestId("cn-object-row").first(),
				`${route} lists a record for admin`,
			).toBeVisible({ timeout: 30_000 });
		}
		// The leave and expense entries of the Mijn group route to these pages.
		for (const route of ["/leave-requests", "/expenses"]) {
			await gotoRoute(page, route);
			await expect(
				page.getByTestId("cn-object-row").first(),
				`${route} lists a record for admin`,
			).toBeVisible({ timeout: 30_000 });
		}
	});
});
