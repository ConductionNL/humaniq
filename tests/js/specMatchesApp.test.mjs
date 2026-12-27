/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The specs that describe the app as it is read the same facts from the same
 * files a reviewer would: the version in info.xml, the pages the manifest
 * fragments ship, and the widgets of the Dashboard page.
 *
 * @spec openspec/specs/beta-alignment/spec.md
 * @spec openspec/specs/humaniq-dashboard-steering-indicators/spec.md
 */

import assert from 'node:assert/strict'
import { readFileSync, readdirSync } from 'node:fs'
import { test } from 'node:test'

const root = new URL('../../', import.meta.url)
const readJson = (path) => JSON.parse(readFileSync(new URL(path, root), 'utf8'))

/**
 * The base manifest and every fragment's pages and page instances.
 *
 * @return {{pages: object[], instances: object[]}} What the shell merges.
 */
function manifestParts() {
	const base = readJson('src/manifest.json')
	const pages = [...(base.pages ?? [])]
	const instances = []
	for (const file of readdirSync(new URL('src/manifest.d/', root)).filter((name) => name.endsWith('.json'))) {
		const fragment = readJson(`src/manifest.d/${file}`)
		pages.push(...(fragment.pages ?? []))
		instances.push(...(fragment.pageInstances ?? []))
	}
	return { pages, instances }
}

// @spec openspec/specs/beta-alignment/spec.md#scenario-version-is-consistent-across-surfaces
test('info.xml is on the 0.3.x beta line', () => {
	const info = readFileSync(new URL('appinfo/info.xml', root), 'utf8')
	const version = info.match(/<version>([^<]+)<\/version>/)?.[1] ?? ''
	assert.match(version, /^0\.3\.\d+-beta\.\d+$/)
})

// @spec openspec/specs/beta-alignment/spec.md#scenario-the-manifest-ships-the-pages-the-copy-describes-for-the-register-schemas
test('every named register schema has an index page and a detail page', () => {
	const { pages, instances } = manifestParts()
	for (const schema of ['Employee', 'EmploymentContract', 'PayrollRun', 'Payslip']) {
		const index = instances.filter((entry) => entry.templateRef === 'indexScaffold' && entry.schema === schema)
		const detail = pages.filter((page) => page.type === 'detail' && page.config?.schema === schema)
		assert.ok(index.length > 0, `${schema} has no index page`)
		assert.ok(detail.length > 0, `${schema} has no detail page`)
	}
})

// @spec openspec/specs/humaniq-dashboard-steering-indicators/spec.md#scenario-the-widget-count-is-ten-and-none-is-a-stat
test('the Dashboard page holds ten widgets and no stat', () => {
	const dashboard = readJson('src/manifest.json').pages.find((page) => page.id === 'Dashboard')
	const widgets = dashboard.config.widgets
	assert.equal(widgets.length, 10)
	assert.equal(widgets.filter((widget) => widget.widgetKey === 'stat' || widget.type === 'stat').length, 0)
	const kinds = widgets.map((widget) => widget.widgetKey ?? widget.type)
	assert.deepEqual(
		['chart', 'delta', 'object-table'].map((kind) => kinds.filter((value) => value === kind).length),
		[6, 3, 1],
	)
})
