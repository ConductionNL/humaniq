/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The hours card on a consuming page: what it says about an object, and the
 * timer it runs against that object (hours-leaf).
 *
 * THE HOST. humaniq has no page of its own that mounts the leaf, so these tests
 * use dossiq's case page, which places it (`case-kpis-hours`). The host comes
 * from the live instance: dossiq must be enabled and hold two cases whose type
 * places the card. When it does not, every test is skipped WITH the reason on
 * its annotation, because a skipped test reads like a passing one in every
 * count.
 *
 * Each test reads the card, not the API: the API's own answers are pinned in
 * tests/e2e/spec-coverage/hours-leaf-timer.spec.ts and the Newman collection.
 * OpenRegister is asked only where the scenario's THEN names what was stored.
 *
 * @e2e hours-leaf::the-object-genuinely-has-no-hours
 * @e2e hours-leaf::the-read-fails
 * @e2e hours-leaf::the-card-lists-no-bookings
 * @e2e hours-leaf::opening-the-hour-administration-for-a-case
 * @e2e hours-leaf::running-a-timer-against-a-case
 * @e2e hours-leaf::the-surface-while-the-timer-runs
 * @e2e hours-leaf::leaving-and-returning-mid-timer
 * @e2e hours-leaf::a-timer-running-against-a-different-object
 * @e2e hours-leaf::booking-hours-from-a-case
 * @e2e hours-leaf::the-controls-in-the-card-header
 * @e2e hours-leaf::the-action-menu-is-not-clipped-by-the-host
 */

import type { APIRequestContext, Page } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "./base-url.ts";

const NC_URL = resolveBaseURL();
const OR_BASE = `${NC_URL}/index.php/apps/openregister/api/objects`;
const HUMANIQ_API = `${NC_URL}/index.php/apps/humaniq/api`;
const HEADERS = { "OCS-APIRequest": "true", Accept: "application/json" };
const JSON_HEADERS = { ...HEADERS, "Content-Type": "application/json" };

const HOST_REGISTER = "dossiq";
const HOST_SCHEMA = "case";
const HOST_TYPE = `${HOST_REGISTER}:${HOST_SCHEMA}`;

/** Tells this run's entries apart from every other run's. */
const RUN_ID = `e2e-hlc-${Date.now()}-${randomUUID().slice(0, 8)}`;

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
 * The hours in a "12.5 h" style label, in any of the separators a locale uses.
 *
 * @param text The label.
 * @return The hours, or NaN when the label carries none.
 */
function hoursIn(text: string): number {
	const match = /(\d+(?:[.,]\d+)?)\s*h\b/.exec(text.replace(/\u00a0/g, " "));
	return match ? Number(match[1].replace(",", ".")) : Number.NaN;
}

/** Today as `YYYY-MM-DD`. */
function today(): string {
	const now = new Date();
	const pad = (n: number) => String(n).padStart(2, "0");
	return `${now.getFullYear()}-${pad(now.getMonth() + 1)}-${pad(now.getDate())}`;
}

/**
 * Whether dossiq's Overview tab places the hours card on a case of this type
 * without first asking the reader why they open it.
 *
 * @param type A dossiq caseType row.
 * @return True when a case of this type shows the leaf straight away.
 */
function placesTheHoursCard(type: Record<string, unknown>): boolean {
	const cards = Array.isArray(type?.overviewCards) ? (type.overviewCards as unknown[]) : [];
	const special = Array.isArray(type?.specialDataCategories) ? (type.specialDataCategories as unknown[]) : [];

	return (cards.length === 0 || cards.includes("case-kpis-hours")) && special.length === 0;
}

test.describe.configure({ mode: "serial" });

test.describe("the hours card on a consuming page", () => {
	let api: APIRequestContext;
	/** A case with this run's bookings on it. */
	let caseA = "";
	/** A case nobody books on in this run; its timer tests start from empty. */
	let caseB = "";
	let hostUnavailable = "";
	const cleanup: string[] = [];

	/**
	 * Skip with the reason on the annotation when the instance has no host.
	 *
	 * @param testInfo The running test.
	 */
	function needHost(testInfo: { annotations: { type: string; description?: string }[] }): void {
		if (hostUnavailable !== "") {
			testInfo.annotations.push({ type: "skip-reason", description: hostUnavailable });
			test.skip(true, hostUnavailable);
		}
	}

	/**
	 * Open a case and wait for the card.
	 *
	 * @param page The page.
	 * @param id The case uuid.
	 * @return The card.
	 */
	async function openCard(page: Page, id: string) {
		await page.goto(`/index.php/apps/${HOST_REGISTER}/cases/${id}`, { waitUntil: "domcontentloaded" });
		const card = page.getByTestId("hq-hours-widget");
		await expect(card, "the leaf must render on the case page").toBeVisible({ timeout: 30_000 });

		return card;
	}

	/**
	 * Open the card's action menu. The trigger is scrolled into view first and
	 * left to settle: the menu closes on any scroll (it is positioned against
	 * the viewport), so a click that has to scroll first would close it again.
	 *
	 * @param card The card.
	 */
	async function openMenu(card: ReturnType<Page["getByTestId"]>): Promise<void> {
		const trigger = card.getByTestId("hq-hours-actions");
		// The host page keeps loading its other widgets after the card shows,
		// and a scroll they cause closes the menu by design. Press again until
		// the menu stays open, rather than racing the host.
		await expect(async () => {
			await trigger.scrollIntoViewIfNeeded();
			await card.page().waitForTimeout(300);
			if ((await trigger.getAttribute("aria-expanded")) !== "true") {
				await trigger.click();
			}
			await card.page().waitForTimeout(300);
			await expect(trigger).toHaveAttribute("aria-expanded", "true", { timeout: 1_000 });
		}).toPass({ timeout: 20_000 });
	}

	/**
	 * Book hours on an object through OpenRegister, as another app would.
	 *
	 * @param ref The host uuid.
	 * @param hours The hours.
	 * @param description The description.
	 */
	async function book(ref: string, hours: number, description: string): Promise<void> {
		const res = await api.post(`${OR_BASE}/humaniq/TimeEntry`, {
			headers: JSON_HEADERS,
			data: {
				userId: ADMIN_CREDENTIALS.username,
				date: today(),
				hours,
				description,
				domainObjectType: HOST_TYPE,
				domainObjectRef: ref,
				origin: "manual",
			},
		});
		expect(res.ok(), `seeding ${hours} h failed ${res.status()}: ${await res.text()}`).toBe(true);
		cleanup.push(idOf(await res.json()));
	}

	/**
	 * Every entry on an object, as OpenRegister stores them.
	 *
	 * @param ref The host uuid.
	 * @return The rows.
	 */
	async function entriesOn(ref: string): Promise<Record<string, unknown>[]> {
		const res = await api.get(`${OR_BASE}/humaniq/TimeEntry?domainObjectRef=${encodeURIComponent(ref)}&_limit=500`, {
			headers: HEADERS,
		});
		expect(res.ok()).toBe(true);

		return (await res.json())?.results ?? [];
	}

	test.beforeAll(async () => {
		api = await request.newContext({
			httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" },
			storageState: { cookies: [], origins: [] },
		});

		const apps = await api.get(`${NC_URL}/ocs/v2.php/cloud/apps?filter=enabled&format=json`, { headers: HEADERS });
		const enabled: string[] = apps.ok() ? ((await apps.json())?.ocs?.data?.apps ?? []) : [];
		if (enabled.includes(HOST_REGISTER) === false) {
			hostUnavailable = `${HOST_REGISTER} is not enabled on this instance, and its case page is the page that places the leaf.`;
			return;
		}

		const types = await api.get(`${OR_BASE}/${HOST_REGISTER}/caseType?_limit=500`, { headers: HEADERS });
		expect(types.ok(), `listing case types failed ${types.status()}`).toBe(true);
		const placing = new Set(
			((await types.json())?.results ?? [])
				.filter((type: Record<string, unknown>) => placesTheHoursCard(type))
				.map((type: Record<string, unknown>) => idOf(type)),
		);
		const cases = await api.get(`${OR_BASE}/${HOST_REGISTER}/${HOST_SCHEMA}?_limit=500`, { headers: HEADERS });
		expect(cases.ok(), `listing cases failed ${cases.status()}`).toBe(true);
		const hosts = ((await cases.json())?.results ?? [])
			.filter((row: Record<string, unknown>) => placing.has(String(row?.caseType ?? "")))
			.map((row: Record<string, unknown>) => idOf(row));

		// Two cases with NO entries yet, so "no hours" is a fact about the data.
		const empty: string[] = [];
		for (const id of hosts) {
			if ((await entriesOn(id)).length === 0) {
				empty.push(id);
			}
			if (empty.length === 2) {
				break;
			}
		}
		if (empty.length < 2) {
			hostUnavailable = `${HOST_REGISTER} holds fewer than two cases without hours whose type places the hours card; run occ dossiq:demo:seed first.`;
			return;
		}
		[caseA, caseB] = empty;

		// The one-timer rule is per user; leave nothing running from an earlier run.
		await api.post(`${HUMANIQ_API}/time-entries/timer/stop`, { headers: JSON_HEADERS, data: {} });
	});

	test.afterAll(async () => {
		await api.post(`${HUMANIQ_API}/time-entries/timer/stop`, { headers: JSON_HEADERS, data: {} });
		for (const ref of [caseA, caseB]) {
			if (ref === "") {
				continue;
			}
			for (const row of await entriesOn(ref)) {
				cleanup.push(idOf(row));
			}
		}
		for (const id of new Set(cleanup)) {
			if (id !== "") {
				await api.delete(`${OR_BASE}/humaniq/TimeEntry/${id}`, { headers: HEADERS });
			}
		}
		await api.dispose();
	});

	// @e2e hours-leaf::the-object-genuinely-has-no-hours
	test("an object with no hours reads 0 and says so", async ({ page }, testInfo) => {
		needHost(testInfo);
		const card = await openCard(page, caseA);

		// THEN the figure is 0, read from a week that WAS read ...
		const week = card.getByTestId("hq-hours-week");
		await expect(week).toContainText(/\d/, { timeout: 15_000 });
		expect(hoursIn(await week.innerText()), `the week line reads "${await week.innerText()}"`).toBe(0);
		// ... with an explicit empty line, and no error.
		await expect(card.getByTestId("hq-hours-week-empty")).toBeVisible();
		await expect(card.getByTestId("hq-hours-week-unread")).toHaveCount(0);
		await expect(card.getByRole("alert")).toHaveCount(0);
	});

	// @e2e hours-leaf::the-read-fails
	test("a week that cannot be read is never drawn as 0", async ({ page }, testInfo) => {
		needHost(testInfo);
		await page.route("**/apps/humaniq/api/time-entries/week**", (route) =>
			route.fulfill({ status: 500, contentType: "application/json", body: JSON.stringify({ message: "boom" }) }),);
		const card = await openCard(page, caseA);

		// THEN an error line, and the card says the week is unknown ...
		await expect(card.getByRole("alert")).toBeVisible({ timeout: 15_000 });
		await expect(card.getByTestId("hq-hours-week-unread")).toBeVisible();
		// ... and nowhere a 0 that reads as "no hours".
		await expect(card.getByTestId("hq-hours-week-empty")).toHaveCount(0);
		await expect(card.getByTestId("hq-hours-week")).toHaveCount(0);
		await expect(card.getByTestId("hq-hours-people")).toHaveCount(0);
	});

	// @e2e hours-leaf::the-card-lists-no-bookings
	test("the card shows the totals and none of the bookings behind them", async ({ page }, testInfo) => {
		needHost(testInfo);
		await book(caseA, 1.5, `${RUN_ID} first booking`);
		await book(caseA, 2, `${RUN_ID} second booking`);
		await book(caseA, 0.5, `${RUN_ID} third booking`);

		const card = await openCard(page, caseA);
		const week = card.getByTestId("hq-hours-week");
		await expect.poll(async () => hoursIn(await week.innerText()), { timeout: 15_000 }).toBe(4);
		await expect(card.getByTestId("hq-hours-person")).toHaveCount(1);
		await expect(card.getByTestId("hq-hours-person")).toContainText(/4\s*h/);

		// None of the three bookings is listed on the card.
		await expect(card).not.toContainText(RUN_ID);
		await expect(card).not.toContainText("booking");
		// They stay reachable through View hours in the action menu.
		await openMenu(card);
		await expect(card.getByTestId("hq-hours-view")).toBeVisible();
	});

	// @e2e hours-leaf::opening-the-hour-administration-for-a-case
	test("View hours opens the hour administration narrowed to this case", async ({ page }, testInfo) => {
		needHost(testInfo);
		// One booking on another object, which the narrowed list must leave out.
		await book(caseB, 1, `${RUN_ID} elsewhere`);

		const card = await openCard(page, caseA);
		await openMenu(card);
		const view = card.getByTestId("hq-hours-view");
		await expect(view).toBeVisible();
		const href = (await view.getAttribute("href")) ?? "";
		expect(href, "the link names the object's type").toContain(`domainObjectType=${encodeURIComponent(HOST_TYPE)}`);
		expect(href, "the link names the object's uuid").toContain(`domainObjectRef=${caseA}`);

		await view.click();
		await expect(page).toHaveURL(/\/apps\/humaniq\//, { timeout: 30_000 });
		// Every booking behind the total, not a recent few, and only this object's.
		// The list does not show descriptions, so it is read by its count and its
		// hours: the three bookings on this case (1.5, 2 and 0.5 h), and not the
		// 1 h booked on the other case.
		await expect(page.getByText(/Showing 3 of 3/), "the three bookings on this case, no more").toBeVisible({ timeout: 30_000 });
		const rows = page.locator("tbody tr");
		await expect(rows).toHaveCount(3);
		const hours: string[] = [];
		for (const row of await rows.all()) {
			const cells = (await row.locator("td").allInnerTexts()).map((text) => text.trim());
			hours.push(cells.find((text) => /^\d+(?:[.,]\d+)?$/.test(text)) ?? "");
		}
		expect(hours.sort(), "the hours column of the three rows").toEqual(["0.5", "1.5", "2"]);
	});

	// @e2e hours-leaf::running-a-timer-against-a-case
	// @e2e hours-leaf::the-surface-while-the-timer-runs
	// @e2e hours-leaf::leaving-and-returning-mid-timer
	// @e2e hours-leaf::a-timer-running-against-a-different-object
	test("a timer runs against the case, survives leaving it, and blocks a second one", async ({ page }, testInfo) => {
		needHost(testInfo);
		test.setTimeout(180_000);
		let card = await openCard(page, caseA);
		const week = card.getByTestId("hq-hours-week");
		await expect(week).toContainText(/\d/, { timeout: 15_000 });
		const before = hoursIn(await week.innerText());

		const timer = card.getByTestId("hq-hours-timer");
		await expect(timer).toHaveAttribute("aria-label", "Start a timer");
		await timer.click();

		// WHILE it runs: elapsed time in place of the figures, and a stop control.
		const running = card.getByTestId("hq-hours-running");
		await expect(running).toBeVisible({ timeout: 15_000 });
		await expect(running).toContainText(/\d+:\d{2}:\d{2}/);
		await expect(card.getByTestId("hq-hours-people")).toHaveCount(0);
		await expect(card.getByTestId("hq-hours-timer")).toHaveAttribute("aria-label", "Stop the timer");

		// The running entry is stored on the case, with no end.
		const open = (await entriesOn(caseA)).filter((row) => !row.endedAt && row.origin === "timer");
		expect(open.length, "one open timer entry on the case").toBe(1);
		expect(open[0].domainObjectType).toBe(HOST_TYPE);

		// ANOTHER case: the timer is running elsewhere, and its stopwatch stays, disabled.
		card = await openCard(page, caseB);
		await expect(card.getByTestId("hq-hours-running-elsewhere")).toBeVisible({ timeout: 15_000 });
		const elsewhere = card.getByTestId("hq-hours-timer");
		await expect(elsewhere).toBeVisible();
		await expect(elsewhere).toBeDisabled();
		await expect(elsewhere).toHaveAttribute("aria-label", "You already have a timer running on another item");
		await expect(card.getByTestId("hq-hours-running")).toHaveCount(0);

		// BACK on the first case, in a fresh page load: still running, counting from the stored start.
		await page.goto("/index.php/apps/dossiq/", { waitUntil: "domcontentloaded" });
		await page.waitForTimeout(2_000);
		card = await openCard(page, caseA);
		const back = card.getByTestId("hq-hours-running");
		await expect(back).toBeVisible({ timeout: 15_000 });
		const shown = /(\d+):(\d{2}):(\d{2})/.exec(await back.innerText());
		expect(shown, "the elapsed time is shown").not.toBeNull();
		const seconds = Number(shown![1]) * 3600 + Number(shown![2]) * 60 + Number(shown![3]);
		expect(seconds, "counted from the stored start, not from this mount").toBeGreaterThanOrEqual(2);
		await expect(card.getByTestId("hq-hours-timer")).toHaveAttribute("aria-label", "Stop the timer");

		// STOP: the entry gets its end, and the card's total takes it up without a reload.
		await card.getByTestId("hq-hours-timer").click();
		await expect(card.getByTestId("hq-hours-running")).toHaveCount(0, { timeout: 15_000 });
		await expect(card.getByTestId("hq-hours-timer")).toHaveAttribute("aria-label", "Start a timer");
		const closed = (await entriesOn(caseA)).filter((row) => row.origin === "timer");
		expect(closed.length, "still one timer row, now closed").toBe(1);
		expect(closed[0].endedAt, "the stop wrote the end").toBeTruthy();
		const derived = Number(closed[0].hours);
		await expect
			.poll(async () => hoursIn(await card.getByTestId("hq-hours-week").innerText()), { timeout: 15_000 })
			.toBeCloseTo(before + derived, 1);
	});

	// @e2e hours-leaf::booking-hours-from-a-case
	test("Book hours opens a dialog over the case that books a span on it", async ({ page }, testInfo) => {
		needHost(testInfo);
		test.setTimeout(120_000);
		const card = await openCard(page, caseB);
		const week = card.getByTestId("hq-hours-week");
		await expect(week).toContainText(/\d/, { timeout: 15_000 });
		const before = hoursIn(await week.innerText());
		const url = page.url();

		await openMenu(card);
		await card.getByTestId("hq-hours-book").click();

		// A humaniq dialog over the host page: the case stays where it is.
		const dialog = page.getByTestId("hq-hours-booking-dialog");
		await expect(dialog).toBeVisible({ timeout: 15_000 });
		expect(page.url(), "the reader stays on the case").toBe(url);
		// The object's reference is the integration's, not a field to type or edit.
		const fields = dialog.locator("input, textarea, select");
		const values = await fields.evaluateAll((els) => els.map((el) => (el as HTMLInputElement).value));
		expect(values.some((value) => value.includes(caseB) || value.includes(HOST_TYPE)), "no field offers the reference").toBe(false);
		await expect(fields).toHaveCount(4);

		// The day, a start and an end; an end before the start is refused.
		const description = `${RUN_ID} dialog`;
		await dialog.getByTestId("hq-hours-booking-date").fill(today());
		await dialog.getByTestId("hq-hours-booking-start").fill("09:00");
		await dialog.getByTestId("hq-hours-booking-end").fill("08:30");
		await dialog.getByTestId("hq-hours-booking-description").fill(description);
		await expect(dialog.getByTestId("hq-hours-booking-hours")).toHaveText(/The end has to be after the start/);
		await dialog.getByTestId("hq-hours-booking-submit").click();
		await expect(dialog, "the refused span leaves the dialog open").toBeVisible();
		expect((await entriesOn(caseB)).some((row) => row.description === description), "nothing was written").toBe(false);

		// A valid span: the derived hours are shown before booking.
		await dialog.getByTestId("hq-hours-booking-end").fill("10:30");
		await expect(dialog.getByTestId("hq-hours-booking-hours")).toHaveText(/1\.5 hours will be booked/);
		await dialog.getByTestId("hq-hours-booking-submit").click();
		await expect(dialog).toBeHidden({ timeout: 20_000 });

		// Stored in the clocked shape, on this case, with the server's derived hours.
		const entry = (await entriesOn(caseB)).find((row) => row.description === description);
		expect(entry, "the booking is stored").toBeTruthy();
		expect(entry!.domainObjectType).toBe(HOST_TYPE);
		expect(entry!.domainObjectRef).toBe(caseB);
		expect(entry!.startedAt, "written with a start").toBeTruthy();
		expect(entry!.endedAt, "written with an end").toBeTruthy();
		expect(Number(entry!.hours), "the server derived the hours from the span").toBe(1.5);

		// The card takes it up without a reload.
		await expect.poll(async () => hoursIn(await week.innerText()), { timeout: 15_000 }).toBe(before + 1.5);
	});
	// @e2e hours-leaf::the-controls-in-the-card-header
	test("the header carries icon and title left, a stopwatch and one action button right", async ({ page }, testInfo) => {
		needHost(testInfo);
		const card = await openCard(page, caseA);
		const header = card.locator(".hq-hours__header");
		await expect(header).toBeVisible();

		// Left: the card's icon and its title.
		const icon = header.locator(".hq-hours__icon");
		const caption = card.getByTestId("hq-hours-caption");
		await expect(icon).toBeVisible();
		await expect(caption).toHaveText(/\S/);

		// Right: the stopwatch and then ONE action button, nothing else to press.
		const controls = header.locator(".hq-hours__controls");
		await expect(controls.locator("button:visible")).toHaveCount(2);
		const timer = card.getByTestId("hq-hours-timer");
		const actions = card.getByTestId("hq-hours-actions");
		await expect(timer).toBeVisible();
		await expect(actions).toBeVisible();
		const iconBox = (await icon.boundingBox())!;
		const captionBox = (await caption.boundingBox())!;
		const timerBox = (await timer.boundingBox())!;
		const actionsBox = (await actions.boundingBox())!;
		expect(iconBox.x, "the icon stands before the title").toBeLessThan(captionBox.x);
		expect(captionBox.x + captionBox.width, "the title is left of the controls").toBeLessThanOrEqual(timerBox.x);
		expect(timerBox.x + timerBox.width, "the stopwatch stands before the action button").toBeLessThanOrEqual(actionsBox.x);

		// Book hours and View hours are not buttons of their own on the card ...
		await expect(card.getByTestId("hq-hours-book")).toHaveCount(0);
		await expect(card.getByTestId("hq-hours-view")).toHaveCount(0);
		// ... they are the action button's menu, and only those two.
		await openMenu(card);
		const items = card.getByRole("menuitem");
		await expect(items).toHaveCount(2);
		await expect(items.nth(0)).toHaveText(/Book hours|Uren boeken/);
		await expect(items.nth(1)).toHaveText(/View hours|Uren bekijken/);

		// The header is drawn like the host's other card headers: the same
		// title weight as another card's heading on the page.
		const weights = await page.evaluate(() => {
			const own = document.querySelector("[data-testid=\"hq-hours-caption\"]");
			const other = Array.from(document.querySelectorAll("h2, h3, h4")).find(
				(el) => !el.closest("[data-testid=\"hq-hours-widget\"]") && el.closest("[class*=card], [class*=widget]") && (el as HTMLElement).offsetParent !== null,
			);
			return {
				own: own ? getComputedStyle(own).fontWeight : "",
				other: other ? getComputedStyle(other).fontWeight : "",
			};
		});
		expect(weights.other, "the host page draws another card heading").not.toBe("");
		expect(weights.own, "the title weight matches the host's card headings").toBe(weights.other);
	});

	// @e2e hours-leaf::the-action-menu-is-not-clipped-by-the-host
	test("the action menu shows whole over the host and closes on outside press, Escape, scroll and resize", async ({ page }, testInfo) => {
		needHost(testInfo);
		const card = await openCard(page, caseA);
		const list = card.locator(".hq-hours__menu-list");

		/**
		 * Every corner of every item answers a hit test with the item itself:
		 * nothing clips or covers any part of the menu.
		 */
		async function wholeMenuVisible(): Promise<void> {
			await expect(list).toBeVisible();
			const hidden = await list.evaluate((el) => {
				const misses: string[] = [];
				for (const item of Array.from(el.querySelectorAll("[role=menuitem]"))) {
					const box = item.getBoundingClientRect();
					const points = [
						[box.left + 2, box.top + 2],
						[box.right - 2, box.top + 2],
						[box.left + 2, box.bottom - 2],
						[box.right - 2, box.bottom - 2],
					];
					for (const [x, y] of points) {
						const hit = document.elementFromPoint(x, y);
						if (hit === null || (hit !== item && !item.contains(hit))) {
							misses.push(`${(item as HTMLElement).innerText} at ${Math.round(x)},${Math.round(y)}`);
						}
					}
				}
				return misses;
			});
			expect(hidden, "parts of the menu are clipped or covered").toEqual([]);
		}

		// The card sits in a host cell that clips its overflow; the menu must not.
		const clipped = await card.evaluate((el) => {
			for (let node = el.parentElement; node; node = node.parentElement) {
				const style = getComputedStyle(node);
				if (/(auto|scroll|hidden)/.test(style.overflow + style.overflowY)) {
					return true;
				}
			}
			return false;
		});
		expect(clipped, "the host places the card in a cell that clips or scrolls").toBe(true);

		await openMenu(card);
		await wholeMenuVisible();

		// A press outside closes it (on the host page's heading: a press on
		// the page chrome could navigate away).
		await page.locator("h1").first().click();
		await expect(list).toHaveCount(0);

		// Escape closes it and hands focus back to the trigger.
		await openMenu(card);
		await wholeMenuVisible();
		await page.keyboard.press("Escape");
		await expect(list).toHaveCount(0);
		await expect(card.getByTestId("hq-hours-actions")).toBeFocused();

		// A scroll closes it.
		await openMenu(card);
		await page.evaluate(() => window.dispatchEvent(new Event("scroll")));
		await expect(list).toHaveCount(0);

		// A resize closes it.
		await openMenu(card);
		const size = page.viewportSize()!;
		await page.setViewportSize({ width: size.width - 40, height: size.height });
		await expect(list).toHaveCount(0);
		await page.setViewportSize(size);
	});
});
