/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * An HR adviser adds an employee (employee-and-contract-records): the create
 * dialog on the Employees page saves a new Employee with only the two required
 * fields, and the new person shows up in the list. The test cleans up the
 * object it made through the OpenRegister API.
 */

import type { APIRequestContext, Page } from "@playwright/test";

import { appDialog } from "@conduction/nextcloud-vue/testing/playwright";
import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "../base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects`;
const HEADERS = { "OCS-APIRequest": "true", Accept: "application/json" };
const LAST_NAME = `Nieuw-${Date.now()}-${randomUUID().slice(0, 8)}`;

let api: APIRequestContext;

/**
 * Open a route of the humaniq router, whose base depends on whether the front
 * controller is active, so it is read from the running app.
 *
 * @param page The page.
 * @param route The route below the app base.
 */
async function gotoRoute(page: Page, route: string): Promise<void> {
	await page.goto("/index.php/apps/humaniq/", {
		waitUntil: "domcontentloaded",
	});
	const base = await page.evaluate(() =>
		(
			window as unknown as {
				OC?: { generateUrl?: (_p: string) => string };
			}
		).OC?.generateUrl?.("/apps/humaniq"),
	);
	expect(base, "OC.generateUrl resolves the router base").toBeTruthy();
	await page.goto(`${String(base).replace(/\/+$/, "")}${route}`, {
		waitUntil: "domcontentloaded",
	});
	await expect(
		page.locator("#app-content, .app-content").first(),
	).toBeVisible({ timeout: 15_000 });
	// On an instance whose setup was never finished, the "Set up Humaniq"
	// wizard opens over the page; it is not what this scenario is about.
	const wizard = page.locator('[data-testid-modal="cn-wizard-dialog"]');
	if (await wizard.isVisible({ timeout: 3_000 }).catch(() => false)) {
		await wizard
			.getByRole("button", { name: /^(Cancel|Annuleren)$/ })
			.click();
		await expect(wizard).toBeHidden({ timeout: 10_000 });
	}
}

/**
 * The Employee objects carrying this run's last name.
 *
 * @return The objects the register holds.
 */
async function created(): Promise<Array<Record<string, unknown>>> {
	const res = await api.get(
		`${OR_BASE}/humaniq/employee?lastName=${encodeURIComponent(LAST_NAME)}&_limit=10`,
		{
			headers: HEADERS,
		},
	);
	expect(res.ok(), `listing employees (${res.status()})`).toBeTruthy();
	const body = await res.json();
	const rows = (body?.results ?? body?.objects ?? []) as Array<
		Record<string, unknown>
	>;
	return rows.filter((row) => row.lastName === LAST_NAME);
}

test.describe("employee and contract records: adding an employee", () => {
	test.beforeAll(async () => {
		api = await request.newContext({
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
		});
	});

	test.afterAll(async () => {
		if (api) {
			for (const row of await created().catch(() => [])) {
				const self = row["@self"] as { id?: string } | undefined;
				const id = self?.id ?? (row.id as string | undefined);
				if (id) {
					await api
						.delete(`${OR_BASE}/humaniq/employee/${id}`, {
							headers: HEADERS,
						})
						.catch(() => {});
				}
			}
			await api.dispose();
		}
	});

	// @e2e employee-and-contract-records::an-hr-adviser-adds-an-employee
	test("an HR adviser adds an employee with a last name and a start date", async ({
		page,
	}) => {
		await gotoRoute(page, "/employees");

		await page
			.getByRole("button", { name: /Add Employee/i })
			.first()
			.click();
		const dialog = appDialog(page);
		await expect(dialog, "the create dialog opens").toBeVisible({
			timeout: 10_000,
		});

		await dialog
			.getByLabel(/^Last name/)
			.first()
			.fill(LAST_NAME);
		await dialog.locator("#cn-form-startDate").fill("2026-02-01");

		const save = dialog.getByRole("button", {
			name: /^(Create|Aanmaken)$/,
		});
		await expect(save, "the two required fields enable saving").toBeEnabled(
			{ timeout: 5_000 },
		);
		await save.click();

		await expect
			.poll(async () => (await created()).length, {
				message:
					"exactly one Employee with this last name exists in the humaniq register",
				timeout: 15_000,
			})
			.toBe(1);
		const [row] = await created();
		expect(
			row.startDate,
			"the start date entered in the dialog is stored",
		).toContain("2026-02-01");

		const close = dialog
			.getByRole("button", { name: /close|sluiten/i })
			.first();
		if (await close.isVisible().catch(() => false)) {
			await close.click();
		} else {
			await page.keyboard.press("Escape");
		}
		await expect(dialog, "the dialog closes after saving").toBeHidden({
			timeout: 10_000,
		});

		await expect(
			page.locator("#app-content, .app-content").first(),
			"the new employee appears in the list",
		).toContainText(LAST_NAME, { timeout: 15_000 });
	});
});
