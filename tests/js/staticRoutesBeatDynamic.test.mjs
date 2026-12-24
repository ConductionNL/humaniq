// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// humaniq-manifest-pipeline: a static route and a parameterised route that
// share a prefix (`/timesheets/approval` beside `/timesheets/:id`) come from
// different manifest.d fragments, so their order in the merged pages[] can
// change. The real vue-router matcher must still pick the static page.
//
// @e2e humaniq-manifest-pipeline::two-routes-that-share-a-staticdynamic-prefix-still-resolve-to-the-correct-page-after-reorderi

import assert from "node:assert/strict";
import { readFileSync } from "node:fs";
import { test } from "node:test";
import { createMemoryHistory, createRouter } from "vue-router";

const { pages } = JSON.parse(
	readFileSync(
		new URL("../../src/manifest.effective.json", import.meta.url),
		"utf8",
	),
);

const component = { render: () => null };

/**
 * Every static route whose parent also carries a `/:param` child route.
 *
 * @param {Array<object>} list The manifest pages.
 * @return {Array<object>} The static pages a parameterised sibling could swallow.
 */
function shadowable(list) {
	const dynamicParents = new Set(
		list
			.filter((page) => /\/:[^/]+$/.test(page.route))
			.map((page) => page.route.replace(/\/:[^/]+$/, "")),
	);
	return list.filter(
		(page) =>
			!page.route.includes(":") &&
			dynamicParents.has(page.route.replace(/\/[^/]+$/, "")),
	);
}

/**
 * A router over the pages in the given order, built the way src/main.js builds it.
 *
 * @param {Array<object>} list The manifest pages.
 * @return {object} The router.
 */
function routerOf(list) {
	return createRouter({
		history: createMemoryHistory(),
		routes: list.map((page) => ({
			name: page.id,
			path: page.route,
			component,
			props: page.route.includes(":"),
		})),
	});
}

test("the manifest has static routes that share a prefix with a detail route", () => {
	const paths = shadowable(pages).map((page) => page.route);
	assert.ok(paths.includes("/timesheets/approval"));
	assert.ok(paths.includes("/timesheets/team-approval"));
});

test("each such static route resolves to its own page in either declaration order", () => {
	const statics = shadowable(pages);
	for (const order of [pages, [...pages].reverse()]) {
		const router = routerOf(order);
		for (const page of statics) {
			assert.equal(
				router.resolve(page.route).name,
				page.id,
				page.route + " resolved to another page",
			);
		}
	}
	assert.equal(
		routerOf([...pages].reverse()).resolve("/timesheets/ts-1").name,
		"TimesheetDetail",
	);
});
