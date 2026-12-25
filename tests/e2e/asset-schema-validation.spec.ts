/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * What the Asset and AssetAssignment schemas accept and refuse when written
 * through OpenRegister (asset-management): a new asset in stock with its
 * defaults, an unknown category, a non-vehicle asset without fiscal facts, an
 * open uitgifte with its defaults, and an uitgifte without an asset.
 *
 * @e2e asset-management::schema-validates-a-new-asset-in-stock
 * @e2e asset-management::unknown-category-rejected
 * @e2e asset-management::a-non-vehicle-asset-is-unaffected-by-the-conditional
 * @e2e asset-management::open-uitgifte-is-valid
 * @e2e asset-management::missing-asset-reference-rejected
 */

import type { APIRequestContext } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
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

test.describe.serial("asset schemas accept and refuse writes", () => {
	let api: APIRequestContext;
	let administrationId = "";
	const cleanup: Array<{ schema: string; id: string }> = [];

	async function create(schema: string, data: Record<string, unknown>) {
		return api.post(`${OR_BASE}/${schema}`, { data: { administrationId, ...data } });
	}

	async function created(schema: string, data: Record<string, unknown>): Promise<Record<string, unknown>> {
		const response = await create(schema, data);
		expect(response.ok(), `${schema} must be created: ${await response.text()}`).toBeTruthy();
		const row = (await response.json()) as Record<string, unknown>;
		cleanup.push({ schema, id: idOf(row) });

		return row;
	}

	test.beforeAll(async () => {
		api = await request.newContext({
			extraHTTPHeaders: HEADERS,
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
		});
		const context = await api.get(`${NC_URL}/index.php/apps/humaniq/api/administration/context`);
		expect(context.ok()).toBeTruthy();
		administrationId = String(((await context.json()) as Record<string, unknown>).activeAdministrationId ?? "");
	});

	test.afterAll(async () => {
		for (const row of cleanup.reverse()) {
			await api.delete(`${OR_BASE}/${row.schema}/${row.id}`).catch(() => undefined);
		}
		await api.dispose();
	});

	// @e2e asset-management::schema-validates-a-new-asset-in-stock
	test("a new phone in stock is stored active, with every optional field empty", async () => {
		const row = await created("Asset", { name: `Fairphone ${RUN_ID}`, category: "phone", status: "available" });

		expect(row.active).toBe(true);
		expect(row.status).toBe("available");
		for (const field of ["serialNumber", "licencePlate", "purchaseDate", "purchaseValue", "listPrice", "fuelType", "companyCarTaxCategory"]) {
			expect(row[field] ?? null, `${field} stays empty`).toBeNull();
		}
	});

	// @e2e asset-management::unknown-category-rejected
	test("a category outside the list is refused and nothing is stored", async () => {
		const name = `Bureau ${RUN_ID}`;
		const response = await create("Asset", { name, category: "furniture", status: "available" });

		expect(response.ok(), "furniture is not an asset category").toBeFalsy();
		expect(response.status()).toBeGreaterThanOrEqual(400);
		expect(response.status()).toBeLessThan(500);

		const found = await api.get(`${OR_BASE}/Asset?name=${encodeURIComponent(name)}`);
		const body = (await found.json()) as { results?: unknown[] };
		expect(body.results ?? []).toHaveLength(0);
	});

	// @e2e asset-management::a-non-vehicle-asset-is-unaffected-by-the-conditional
	test("work shoes are accepted without any company-car facts", async () => {
		const row = await created("Asset", { name: `Werkschoenen ${RUN_ID}`, category: "clothing", status: "available" });

		expect(row.category).toBe("clothing");
		expect(row.listPrice ?? null).toBeNull();
		expect(row.fuelType ?? null).toBeNull();
		expect(row.companyCarTaxCategory ?? null).toBeNull();
	});

	// @e2e asset-management::open-uitgifte-is-valid
	test("an open uitgifte is stored not returned, receipt unsigned and no contribution", async () => {
		const employee = await created("Employee", {
			firstName: "Bo",
			lastName: `Uitgifte ${RUN_ID}`,
			email: `uitgifte.${RUN_ID}@example.invalid`,
			startDate: "2021-03-01",
		});
		const asset = await created("Asset", { name: `Latitude ${RUN_ID}`, category: "laptop", status: "available" });
		const row = await created("AssetAssignment", {
			assetId: idOf(asset),
			employeeId: idOf(employee),
			issuedOn: "2026-06-15",
		});

		expect(row.returnedOn ?? null).toBeNull();
		expect(row.issueReceiptSigned).toBe(false);
		expect(Number(row.employeeContribution)).toBe(0);
	});

	// @e2e asset-management::missing-asset-reference-rejected
	test("an uitgifte without an asset is refused", async () => {
		const employee = await created("Employee", {
			firstName: "Cas",
			lastName: `Zonderasset ${RUN_ID}`,
			email: `zonder.${RUN_ID}@example.invalid`,
			startDate: "2021-03-01",
		});
		const response = await create("AssetAssignment", { employeeId: idOf(employee), issuedOn: "2026-06-15" });

		expect(response.ok(), "assetId is required").toBeFalsy();
		expect(response.status()).toBeGreaterThanOrEqual(400);
		expect(response.status()).toBeLessThan(500);
	});
});
