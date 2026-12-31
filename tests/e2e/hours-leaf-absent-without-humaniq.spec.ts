/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * With humaniq switched off, a consuming page draws no hours surface at all
 * (hours-leaf::the-surface-is-absent-when-humaniq-is).
 *
 * WHY A BROWSER. The failure this guards against is a tile that reads `0` on an
 * instance without humaniq, which is exactly what a case with no hours reads.
 * Only the rendered page can show that the card is missing rather than empty.
 *
 * THE HOST is dossiq's case page, which places the `humaniq-hours` leaf. The
 * test disables humaniq through occ, opens the case, and re-enables humaniq in
 * afterAll whatever happened. Then it opens the same case again and expects the
 * card back, so the absence is proven against a locator that does find the
 * card when humaniq is there. Without occ (an instance this run cannot reach)
 * or without a hosting case, the test is skipped WITH the reason on its
 * annotation.
 *
 * @e2e hours-leaf::the-surface-is-absent-when-humaniq-is
 */

import type { APIRequestContext, Page } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { spawnSync } from "node:child_process";
import { join } from "node:path";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "./base-url.ts";
import { occPrefix } from "./shared-instance.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects`;
const HEADERS = { "OCS-APIRequest": "true", Accept: "application/json" };
const SERVER_ROOT = process.env.NEXTCLOUD_ROOT || join(__dirname, "../../../..");

/**
 * Run occ on the instance under test.
 *
 * @param args The occ arguments.
 * @return Exit status and output.
 */
function occ(args: string[]): { status: number; out: string } {
	const [command, ...prefix] = occPrefix();
	const run = spawnSync(command, [...prefix, ...args], { cwd: SERVER_ROOT, encoding: "utf8", timeout: 300_000 });

	return { status: run.status ?? 1, out: `${run.stdout || ""}${run.stderr || ""}${run.error ? String(run.error) : ""}` };
}

/**
 * The uuid of an OpenRegister row, wherever the response carries it.
 *
 * @param row The row.
 * @return The uuid, or ''.
 */
function idOf(row: Record<string, unknown> | undefined): string {
	const self = (row?.["@self"] || {}) as Record<string, unknown>;
	return String(self.id || row?.uuid || row?.id || "");
}

/**
 * Open a case and wait until the page has drawn its cards. Never networkidle:
 * Nextcloud keeps polling, so it never settles (ADR-074 rule 4).
 *
 * @param page The page.
 * @param id The case uuid.
 */
async function openCase(page: Page, id: string): Promise<void> {
	await page.goto(`/index.php/apps/dossiq/cases/${id}`, { waitUntil: "domcontentloaded" });
	await expect(page.getByText("Case number").first(), "the case page draws its cards").toBeVisible({ timeout: 30_000 });
}

test.describe.configure({ mode: "serial" });

test.describe("the hours surface without humaniq", () => {
	let api: APIRequestContext;
	let hostId = "";
	let unavailable = "";
	let disabled = false;

	test.beforeAll(async () => {
		api = await request.newContext({
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
			storageState: { cookies: [], origins: [] },
		});
		const probe = occ(["app:list", "--enabled", "--output=json"]);
		if (probe.status !== 0 || probe.out.includes('"humaniq"') === false || probe.out.includes('"dossiq"') === false) {
			unavailable = `occ is not reachable for this instance, or humaniq and dossiq are not both enabled (${probe.out.slice(0, 200)}).`;
			return;
		}

		const types = await api.get(`${OR_BASE}/dossiq/caseType?_limit=500`, { headers: HEADERS });
		const placing = new Set(
			((await types.json())?.results ?? [])
				.filter((type: Record<string, unknown>) => {
					const cards = Array.isArray(type?.overviewCards) ? (type.overviewCards as unknown[]) : [];
					const special = Array.isArray(type?.specialDataCategories) ? (type.specialDataCategories as unknown[]) : [];
					return (cards.length === 0 || cards.includes("case-kpis-hours")) && special.length === 0;
				})
				.map((type: Record<string, unknown>) => idOf(type)),
		);
		const cases = await api.get(`${OR_BASE}/dossiq/case?_limit=500`, { headers: HEADERS });
		hostId = idOf(((await cases.json())?.results ?? []).find((row: Record<string, unknown>) => placing.has(String(row?.caseType ?? ""))));
		if (hostId === "") {
			unavailable = "dossiq holds no case whose type places the hours card; run occ dossiq:demo:seed first.";
		}
	});

	test.afterAll(async () => {
		// Whatever happened, humaniq is switched back on: every later spec needs it.
		if (disabled === true) {
			const back = occ(["app:enable", "humaniq"]);
			expect(back.status, `re-enabling humaniq failed: ${back.out}`).toBe(0);
		}
		await api.dispose();
	});

	// @e2e hours-leaf::the-surface-is-absent-when-humaniq-is
	test("a case page draws no hours card, and no 0, while humaniq is off", async ({ page }, testInfo) => {
		if (unavailable !== "") {
			testInfo.annotations.push({ type: "skip-reason", description: unavailable });
			test.skip(true, unavailable);
		}
		test.setTimeout(300_000);

		// Control: with humaniq on, the same case shows the card.
		await openCase(page, hostId);
		await expect(page.getByTestId("hq-hours-widget"), "the card is there while humaniq is").toBeVisible({ timeout: 30_000 });

		const off = occ(["app:disable", "humaniq"]);
		expect(off.status, `disabling humaniq failed: ${off.out}`).toBe(0);
		disabled = true;

		const leafRequests: string[] = [];
		page.on("request", (req) => {
			if (/humaniq-leaves\.js/.test(req.url()) === true) {
				leafRequests.push(req.url());
			}
		});
		await openCase(page, hostId);

		// THEN no hours surface at all: no leaf bundle, no card, no hours tile.
		expect(leafRequests, "no page enqueues the leaf of an app that is off").toEqual([]);
		await expect(page.getByTestId("hq-hours-widget")).toHaveCount(0);
		await expect(page.getByText(/^Hours booked$/)).toHaveCount(0);
		await expect(page.getByText(/\b0\s*h\b/)).toHaveCount(0);

		const on = occ(["app:enable", "humaniq"]);
		expect(on.status, `re-enabling humaniq failed: ${on.out}`).toBe(0);
		disabled = false;

		// And back: the absence was humaniq's, not a broken locator.
		await openCase(page, hostId);
		await expect(page.getByTestId("hq-hours-widget"), "the card returns with humaniq").toBeVisible({ timeout: 30_000 });
	});
});
