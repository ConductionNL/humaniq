/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The collective agreement (CAO) reference pages and the contract's CAO, read
 * in the browser.
 *
 * @e2e cao-library::the-cao-reference-page-lists-the-seeded-caos-read-only
 * @e2e cao-library::seeded-sector-caos-appear-on-the-reference-page
 * @e2e cao-library::a-contract-detail-shows-its-cao
 */

import type { APIRequestContext, Locator, Page } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "./base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects`;
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };
const RUN_ID = randomUUID().slice(0, 6);
const SEEDED_CAOS = [
	"cao-generiek",
	"cao-metaal-techniek",
	"cao-horeca",
	"cao-rijk",
	"cao-gemeenten",
	"cao-onderwijs-po",
	"cao-onderwijs-vo",
	"cao-ziekenhuizen",
	"cao-zorg-vvt",
];

test.describe.serial("CAO reference pages", () => {
	let api: APIRequestContext;
	const cleanup: Array<{ schema: string; id: string }> = [];

	test.beforeAll(async () => {
		api = await request.newContext({
			extraHTTPHeaders: HEADERS,
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
		});
	});

	async function create(schema: string, data: Record<string, unknown>): Promise<string> {
		const response = await api.post(`${OR_BASE}/humaniq/${schema}`, { data });
		expect(response.ok(), `${schema} fixture must be created: ${await response.text()}`).toBeTruthy();
		const row = (await response.json()) as Record<string, any>;
		const id = String(row["@self"]?.id || row.id || "");
		expect(id, `${schema} fixture must have an id`).not.toBe("");
		cleanup.push({ schema, id });

		return id;
	}

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/humaniq/${row.schema}/${row.id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	/** The row of the Collective agreements table for one CAO id. */
	function caoRow(page: Page, caoId: string): Locator {
		return page.locator("tbody tr").filter({ has: page.getByRole("link", { name: caoId, exact: true }) });
	}

	test("the Collective agreements page lists the nine seeded CAOs, read-only", async ({ page }) => {
		await page.goto("/index.php/apps/humaniq/caos");
		await expect(page.getByRole("heading", { name: "Collective agreements" }).first()).toBeVisible();
		await expect(caoRow(page, "cao-horeca")).toHaveCount(1);

		for (const caoId of SEEDED_CAOS) {
			await expect(caoRow(page, caoId), `${caoId} is listed`).toHaveCount(1);
		}

		const horeca = caoRow(page, "cao-horeca");
		await expect(horeca).toContainText("CAO Horeca NL");
		await expect(horeca).toContainText("Horeca (hotel, restaurant, café, catering)");
		await expect(horeca).toContainText("2025-2026");

		// Reference data: the page offers no way to create a CAO.
		await expect(page.getByRole("button", { name: /^(add|new|create)\b/i })).toHaveCount(0);
		await expect(page.getByRole("link", { name: /^(add|new|create)\b/i })).toHaveCount(0);
	});

	test("the sector CAOs appear next to the generic one with their sector and version", async ({ page }) => {
		await page.goto("/index.php/apps/humaniq/caos");
		await expect(caoRow(page, "cao-generiek")).toHaveCount(1);

		const expected: Array<[string, string, string]> = [
			["cao-ziekenhuizen", "Ziekenhuizen (NVZ-leden)", "CAO Ziekenhuizen"],
			["cao-zorg-vvt", "Verpleeg-, verzorgingshuizen en thuiszorg (ActiZ-leden)", "2025-2026"],
			["cao-onderwijs-vo", "Voortgezet onderwijs", "2025-2027"],
			["cao-gemeenten", "Gemeenten (VNG-werkgevers)", "2025-2027"],
		];

		for (const [caoId, sector, other] of expected) {
			const row = caoRow(page, caoId);
			await expect(row, `${caoId} is listed`).toHaveCount(1);
			await expect(row).toContainText(sector);
			await expect(row).toContainText(other);
		}
	});

	test("opening a CAO shows its identity: id, name, sector, version and source", async ({ page }) => {
		await page.goto("/index.php/apps/humaniq/caos");
		await page.getByRole("link", { name: "cao-horeca", exact: true }).click();

		await expect(page).toHaveURL(/\/caos\/[0-9a-f-]{36}/);
		const main = page.locator("main, #content").first();
		await expect(main).toContainText("CAO Horeca NL");
		await expect(main).toContainText("Horeca (hotel, restaurant, café, catering)");
		await expect(main).toContainText("2025-2026");
		await expect(main).toContainText("CAO Horeca NL, cao-tekst 2025-2026");
	});

	test("a contract detail shows its CAO and scale in the contract data", async ({ page }) => {
		const context = await api.get(`${NC_URL}/index.php/apps/humaniq/api/administration/context`);
		expect(context.ok()).toBeTruthy();
		const administrationId = String(((await context.json()) as Record<string, unknown>).activeAdministrationId ?? "");
		expect(administrationId, "the admin has an active administration").not.toBe("");

		const employeeId = await create("Employee", {
			firstName: "Cao",
			lastName: `Lees ${RUN_ID}`,
			email: `cao.${RUN_ID}@example.invalid`,
			startDate: "2026-01-01",
			administrationId,
		});
		const contractId = await create("EmploymentContract", {
			employeeId,
			type: "permanent",
			startDate: "2026-01-01",
			hoursPerWeek: 38,
			cao: "cao-horeca",
			caoSchaal: "III",
			administrationId,
		});

		await page.goto(`/index.php/apps/humaniq/contracts/${contractId}`);
		await expect(page.getByText("Collective labour agreement", { exact: true }).first()).toBeVisible();

		const cao = page.getByText("Collective labour agreement", { exact: true }).first().locator("xpath=following::*[1]");
		await expect(cao).toHaveText("cao-horeca");
		const scale = page.getByText("Collective agreement scale", { exact: true }).first().locator("xpath=following::*[1]");
		await expect(scale).toHaveText("III");
	});
});
