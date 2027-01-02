// SPDX-License-Identifier: EUPL-1.2
// SPDX-FileCopyrightText: 2026 Conduction B.V.
import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { LEGACY_MIJN_ROUTES, legacyMijnRedirects } from '../../src/services/legacyMijnRoutes.js'

const manifest = JSON.parse(readFileSync(new URL('../../src/manifest.effective.json', import.meta.url), 'utf8'))
const routes = new Set(manifest.pages.map((page) => page.route))

test('every legacy Dutch route redirects to an English route that a page declares', () => {
	for (const [legacyPath, path] of Object.entries(LEGACY_MIJN_ROUTES)) {
		assert.ok(routes.has(path), `${legacyPath} redirects to ${path}, which no page declares`)
		assert.ok(!routes.has(legacyPath), `${legacyPath} is still a page route`)
	}
})

test('a redirect keeps the query string and hash', () => {
	const route = legacyMijnRedirects().find((entry) => entry.path === '/mijn/uren')
	assert.deepEqual(
		route.redirect({ query: { timer: 'start' }, hash: '#x' }),
		{ path: '/my/hours', query: { timer: 'start' }, hash: '#x' },
	)
})

test('no page id or route under the manifest is Dutch Mijn any more', () => {
	for (const page of manifest.pages) {
		assert.ok(!/^Mijn/.test(page.id), `${page.id} is a Dutch page id`)
		assert.ok(!String(page.route).startsWith('/mijn'), `${page.route} is a Dutch route`)
	}
})
