// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The merged manifest lists each wizard page once in the menu, and the
// normfuncties reference page lets HR add and edit functions but never delete
// them.

import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { test } from "node:test";

const manifest = JSON.parse(
	readFileSync(
		new URL("../../src/manifest.effective.json", import.meta.url),
		"utf8",
	),
);

/**
 * Every menu entry, groups and their children alike.
 *
 * @param {Array<object>} items The menu entries.
 * @return {Array<object>} The flattened entries.
 */
function flatten(items) {
	return items.flatMap((item) => [item, ...flatten(item.children ?? [])]);
}

const entries = flatten(manifest.menu);

// @e2e onboarding-wizard::menu-group-tuple-matches-the-coordination-pin
test("no menu id appears twice, so a wizard group is never duplicated", () => {
	const seen = new Map();
	for (const entry of entries) {
		seen.set(entry.id, (seen.get(entry.id) ?? 0) + 1);
	}
	const duplicates = [...seen].filter(([, count]) => count > 1).map(([id]) => id);
	assert.deepEqual(duplicates, []);
});

// @e2e offboarding-wizard::existing-menu-group-is-extended-not-duplicated
test("Onboardings and Offboardings each appear once and open an existing page", () => {
	for (const id of ["Onboardings", "Offboardings"]) {
		const matches = entries.filter((entry) => entry.id === id);
		assert.equal(matches.length, 1, `${id} appears once in the menu`);
		const page = manifest.pages.find((p) => p.id === matches[0].route);
		assert.ok(page, `${id} points at a page that exists`);
		assert.equal(page.type, "index");
	}
});

// @e2e functiehuis-hr21::the-reference-page-carries-no-create-affordance
test("the normfuncties page adds and edits but never deletes", () => {
	const page = manifest.pages.find((p) => p.id === "Normfuncties");
	assert.ok(page, "the Normfuncties page exists");
	const config = page.config;
	assert.equal(config.allowCreate, true);
	assert.equal(config.actionToggles.showAdd, true);
	assert.equal(config.actionToggles.showEditAction, true);
	assert.equal(config.actionToggles.showDeleteAction, false);
	assert.equal(config.actionToggles.showMassDelete, false);
	assert.deepEqual(config.defaultFilters, { status: "actief" });
});
