/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The navigation follows the mode of the active administratie (single-person-modes).
 *
 * The CI seed ships one administratie per mode: ADM-001 (standard), ADM-004
 * (dga_single_person) and ADM-005 (eenmanszaak_no_payroll). Each test makes one
 * of them active, loads the app and reads the menu by manifest id, which
 * CnAppNav renders as `data-testid="cn-nav-entry-<id>"` and which no locale
 * translates. The administratie that was active before the run is restored
 * afterwards.
 */

import type { APIRequestContext, Page } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "../base-url.ts";

const NC_URL = resolveBaseURL();
const API = `${NC_URL}/index.php/apps/humaniq/api/administration`;
const HEADERS = { "OCS-APIRequest": "true", Accept: "application/json" };

const STANDARD = "ADM-001";
const DGA = "ADM-004";
const NO_PAYROLL = "ADM-005";

/** Entries a single-person administratie has no use for. */
const TEAM_ENTRIES = [
	"OrgUnits",
	"OrgAssignments",
	"TimesheetApproval",
	"TeamUrengoedkeuring",
	"LeaveApproval",
	"TeamVerlofgoedkeuring",
	"ExpenseApproval",
	"TeamDeclaratiegoedkeuring",
	"PlanningGroup",
];

/** Entries every mode keeps. */
const PEOPLE_ENTRIES = ["Employees", "EmploymentContracts"];

/** The payroll entries an eenmanszaak without payroll does not get. */
const PAYROLL_ENTRIES = ["PayrollGroup", "Payslips", "PayrollRuns", "ProformaPayslipMenu"];

/** The menu groups that hold the entries above. */
const GROUPS = ["EmployeesGroup", "VerlofVerzuimGroup", "ExpensesGroup", "PayrollGroup", "PlanningGroup"];

let api: APIRequestContext;
let previous: string | null = null;

/**
 * Make an administratie the caller's active one.
 *
 * @param id The administrationId.
 */
async function activate(id: string): Promise<void> {
	const res = await api.post(`${API}/active`, {
		headers: { ...HEADERS, "Content-Type": "application/json" },
		data: { administrationId: id },
	});
	expect(res.status(), `activating ${id}`).toBe(200);
}

/**
 * Open the app and wait for its navigation.
 *
 * @param page The page.
 * @return The navigation root.
 */
async function openApp(page: Page) {
	// The Dashboard sits outside every group. The bare app URL redirects to
	// Timesheets, and the menu opens the group that holds the current page.
	await page.goto("/apps/humaniq/dashboard", { waitUntil: "domcontentloaded" });
	const nav = page.locator('[data-testid="cn-nav"]');
	await expect(nav).toBeVisible({ timeout: 30_000 });
	// The Employees group renders in every mode, so it marks the menu as built.
	await expect(nav.locator('[data-testid="cn-nav-entry-EmployeesGroup"]')).toBeAttached({ timeout: 30_000 });
	// The menu renders a group's entries only while the group is open, so open
	// each closed group the mode shows. Clicking an open group closes it.
	for (const id of GROUPS) {
		const group = nav.locator(`[data-testid="cn-nav-entry-${id}"]`);
		if ((await group.count()) === 0) {
			continue;
		}
		const toggle = group.locator("a").first();
		if ((await toggle.getAttribute("aria-expanded")) !== "true") {
			await toggle.click();
		}
		await expect(toggle, `${id} is open`).toHaveAttribute("aria-expanded", "true");
	}
	// Employees renders in every mode, so it marks the groups as open.
	await expect(nav.locator('[data-testid="cn-nav-entry-Employees"]')).toBeAttached({ timeout: 30_000 });
	return nav;
}

/**
 * The mode the server stamped into this page load.
 *
 * @param page The page.
 * @return The decoded `activeAdministrationMode` initial state.
 */
async function stampedMode(page: Page): Promise<string> {
	return page.evaluate(() => {
		const el = document.querySelector(
			"#initial-state-humaniq-activeAdministrationMode",
		) as HTMLInputElement | null;
		return el ? JSON.parse(atob(el.value)) : "";
	});
}

test.describe("the navigation follows the administratie's mode", () => {
	test.describe.configure({ mode: "serial" });

	test.beforeAll(async () => {
		api = await request.newContext({ httpCredentials: ADMIN_CREDENTIALS });
		const res = await api.get(`${API}/context`, { headers: HEADERS });
		expect(res.ok(), "administration context").toBeTruthy();
		const body = await res.json();
		previous = body.activeAdministrationId ?? null;
		const modes = Object.fromEntries(
			(body.administrations ?? []).map((a: Record<string, string>) => [a.administrationId, a.mode]),
		);
		expect(modes[STANDARD], "the seed carries a standard administratie").toBe("standard");
		expect(modes[DGA], "the seed carries a DGA administratie").toBe("dga_single_person");
		expect(modes[NO_PAYROLL], "the seed carries an eenmanszaak without payroll").toBe("eenmanszaak_no_payroll");
	});

	test.afterAll(async () => {
		if (previous) {
			await activate(previous);
		}
		await api.dispose();
	});

	// @e2e single-person-modes::a-dgasingleperson-caller-does-not-see-org-chart-or-team-approval-menus
	// @e2e single-person-modes::a-dgasingleperson-caller-still-sees-salarissen
	test("a DGA administratie hides the team menus and keeps payroll", async ({ page }) => {
		await activate(DGA);
		const nav = await openApp(page);

		expect(await stampedMode(page)).toBe("dga_single_person");
		for (const id of TEAM_ENTRIES) {
			await expect(nav.locator(`[data-testid="cn-nav-entry-${id}"]`), `${id} is hidden`).toHaveCount(0);
		}
		for (const id of [...PEOPLE_ENTRIES, ...PAYROLL_ENTRIES]) {
			await expect(nav.locator(`[data-testid="cn-nav-entry-${id}"]`), `${id} stays`).toBeAttached();
		}
	});

	// @e2e single-person-modes::an-eenmanszaaknopayroll-caller-sees-no-payroll-menus
	test("an eenmanszaak without payroll hides the payroll menus", async ({ page }) => {
		await activate(NO_PAYROLL);
		const nav = await openApp(page);

		expect(await stampedMode(page)).toBe("eenmanszaak_no_payroll");
		for (const id of PAYROLL_ENTRIES) {
			await expect(nav.locator(`[data-testid="cn-nav-entry-${id}"]`), `${id} is hidden`).toHaveCount(0);
		}
		for (const id of PEOPLE_ENTRIES) {
			await expect(nav.locator(`[data-testid="cn-nav-entry-${id}"]`), `${id} stays`).toBeAttached();
		}
	});

	// @e2e single-person-modes::a-standard-caller-sees-every-existing-menu-entry-unchanged
	test("a standard administratie keeps every menu entry", async ({ page }) => {
		await activate(STANDARD);
		const nav = await openApp(page);

		expect(await stampedMode(page)).toBe("standard");
		for (const id of [...TEAM_ENTRIES, ...PEOPLE_ENTRIES, ...PAYROLL_ENTRIES]) {
			await expect(nav.locator(`[data-testid="cn-nav-entry-${id}"]`), `${id} renders`).toBeAttached();
		}
	});
});
