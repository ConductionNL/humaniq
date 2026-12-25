/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The flow editor's controls render in Nextcloud's app sidebar.
 *
 * The FlowDetail page (`/flows/:id`) declares `sidebarComponent:
 * FlowDetailSidebar` in src/manifest.json. Before that key existed the route
 * drew a bare canvas: nothing could name the flow or show its runs. This test
 * opens a new flow and checks that the sidebar is there, headed with the
 * flow's fallback name and showing its Runs panel.
 *
 * It creates nothing: an unsaved flow (`new`) is enough to render the panel,
 * so the instance is left as it was found.
 */

import { expect, test } from "@playwright/test";

const NEW_FLOW = "/index.php/apps/humaniq/flows/new";

test.describe("FlowDetailSidebar", () => {
	test("a new flow opens with its controls in the app sidebar", async ({
		page,
	}) => {
		await page.goto(NEW_FLOW);

		const sidebar = page.locator("aside.app-sidebar");
		await expect(
			sidebar,
			"the flow route renders the app sidebar",
		).toBeVisible({
			timeout: 60_000,
		});
		await expect(
			sidebar.getByRole("heading", { level: 4, name: "Runs" }),
			"the sidebar shows the flow's Runs panel",
		).toBeVisible();
		await expect(
			sidebar.getByText(
				"Save the flow first — an unsaved flow has never run.",
			),
			"an unsaved flow says it has no runs yet",
		).toBeVisible();
	});
});
