/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Two pages reached from the app navigation, opened the way a user opens them.
 *
 * SCENARIOS COVERED
 * -----------------
 *   humaniq-test-coverage-baseline: The Timesheets index page renders via Playwright
 *   proforma-payslip: The menu entry opens the simulator without touching the register
 *   humaniq-timesheet-approval: Humaniq is reachable from the app menu
 *
 * Both go through the real router, the effective manifest and CnPageRenderer:
 * the page is opened by URL and by clicking its navigation entry, never by
 * calling a controller.
 *
 * The simulator test counts PayrollRun, Payslip and Employee objects before and
 * after a calculation, so it proves that nothing was written rather than
 * assuming it. It writes nothing itself.
 */

import type { APIRequestContext, Locator, Page } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "../base-url.ts";

const NC_URL = resolveBaseURL();
const APP = "/index.php/apps/humaniq";
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects/humaniq`;

/**
 * The link of a navigation entry, with its group opened first when the entry
 * sits inside a collapsed one.
 *
 * @param page The page.
 * @param entryId The manifest id the entry carries in its data-testid.
 * @param groupId The manifest id of the group that holds it.
 * @return The entry's link.
 */
async function navLink(
	page: Page,
	entryId: string,
	groupId: string,
): Promise<Locator> {
	const link = page
		.getByTestId(`cn-nav-entry-${entryId}`)
		.locator("a.app-navigation-entry-link")
		.first();
	if (!(await link.isVisible().catch(() => false))) {
		const group = page.getByTestId(`cn-nav-entry-${groupId}`);
		await expect(
			group,
			`the ${groupId} group is in the navigation`,
		).toBeVisible({
			timeout: 60_000,
		});
		await group.locator(".icon-collapse").first().click();
	}
	await expect(
		link,
		`the ${entryId} entry is in the navigation`,
	).toBeVisible();

	return link;
}

/**
 * How many objects of a schema the humaniq register holds.
 *
 * @param api An authenticated request context.
 * @param schema The schema slug.
 * @return The total OpenRegister reports.
 */
async function count(api: APIRequestContext, schema: string): Promise<number> {
	const response = await api.get(`${OR_BASE}/${schema}?_limit=1`);
	expect(response.ok(), `${schema} must be countable`).toBeTruthy();

	return Number((await response.json()).total);
}

test.describe("pages opened from the app navigation", () => {
	test("the Timesheets index renders by URL and from its navigation entry", async ({
		page,
	}) => {
		// @e2e humaniq-test-coverage-baseline::the-timesheets-index-page-renders-via-playwright
		await page.goto(`${APP}/timesheets`);
		await expect(
			page.getByRole("heading", {
				level: 1,
				name: "Timesheets",
				exact: true,
			}),
			"the Timesheets index renders when opened directly",
		).toBeVisible({ timeout: 60_000 });
		await expect(
			page.getByRole("button", { name: "Filter by Period" }),
			"the index draws its manifest columns",
		).toBeVisible();

		await page.goto(`${APP}/payroll/proforma`);
		await expect(
			page.getByRole("heading", { name: "Timesheets", exact: true }),
		).toHaveCount(0);

		// The spec names the entry's old TimesheetsGroup; the menu now keeps it
		// under PlanningGroup, and the entry itself is unchanged.
		const link = await navLink(page, "Timesheets", "PlanningGroup");
		await link.click();
		await expect(page).toHaveURL(/\/apps\/humaniq\/timesheets$/);
		await expect(
			page.getByRole("heading", {
				level: 1,
				name: "Timesheets",
				exact: true,
			}),
			"the navigation entry opens the same index",
		).toBeVisible();
	});

	test("Humaniq is in Nextcloud's app menu and opens on the timesheets list", async ({
		page,
	}) => {
		// @e2e humaniq-timesheet-approval::humaniq-is-reachable-from-the-app-menu
		await page.goto("/index.php/apps/dashboard/");
		const menu = page.getByRole("navigation", { name: "Applications" });
		await expect(menu, "the Nextcloud app menu is drawn").toBeVisible({
			timeout: 60_000,
		});
		// Nextcloud 35 draws the app menu as one button that opens a launcher.
		await menu
			.getByRole("button", { name: "Open apps menu", exact: true })
			.click();
		const entry = page
			.getByRole("link", { name: "Humaniq", exact: true })
			.or(page.getByRole("menuitem", { name: "Humaniq", exact: true }))
			.first();
		await expect(entry, "Humaniq is listed in the app menu").toBeVisible();
		await entry.click();

		await expect(page).toHaveURL(/\/apps\/humaniq\/timesheets$/, {
			timeout: 60_000,
		});
		await expect(
			page.getByRole("heading", {
				level: 1,
				name: "Timesheets",
				exact: true,
			}),
			"the SPA shell opens at the timesheets list",
		).toBeVisible({ timeout: 60_000 });
	});

	test("the simulator opens from the menu, shows the net pay and saves nothing", async ({
		page,
	}) => {
		// @e2e proforma-payslip::the-menu-entry-opens-the-simulator-without-touching-the-register
		const api = await request.newContext({
			extraHTTPHeaders: { "OCS-APIRequest": "true" },
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
		});
		const schemas = ["PayrollRun", "Payslip", "Employee"];
		const before = await Promise.all(schemas.map((s) => count(api, s)));

		await page.goto(`${APP}/timesheets`);
		const link = await navLink(page, "ProformaPayslipMenu", "PayrollGroup");
		await link.click();
		await expect(page).toHaveURL(/\/apps\/humaniq\/payroll\/proforma$/);

		await page.getByLabel("Gross monthly salary (EUR)").fill("3800");
		await page.getByText("White table (wit)").click();
		await page
			.getByLabel("Wage period (YYYY-MM, defaults to the current month)")
			.fill("2026-02");
		await page.getByRole("button", { name: "Calculate" }).click();

		await expect(
			page.getByText(/3\.081,17|3,081\.17|3081[.,]17/).first(),
			"the breakdown shows the anchor's net pay",
		).toBeVisible({ timeout: 30_000 });

		const after = await Promise.all(schemas.map((s) => count(api, s)));
		expect(after, "no PayrollRun, Payslip or Employee was created").toEqual(
			before,
		);
		await api.dispose();
	});
});
