/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The fragment pipeline as the app boots it: src/main.js hands the merged
 * manifest (not the raw base import) to the router and to CnAppRoot, every
 * indexScaffold instance expands into one concrete index page, and the
 * manifest prop is not deep-converted to reactive objects when it mounts.
 *
 * @spec openspec/specs/humaniq-manifest-pipeline/spec.md#requirement-humaniq-builds-its-effective-manifest-via-the-shared-buildmanifest-pipeline
 * @spec openspec/specs/humaniq-manifest-pipeline/spec.md#requirement-the-static-bundled-manifest-does-not-pay-per-boot-reactive-conversion-cost-req-mpipe-011
 */

import assert from 'node:assert/strict'
import { readdirSync, readFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const require = createRequire(import.meta.url)
const ROOT = fileURLToPath(new URL('../../', import.meta.url))
const { buildEffectiveManifest } = require('../verify-manifest-parity.js')

const readJson = (relative) => JSON.parse(readFileSync(ROOT + relative, 'utf8'))
const fragmentFiles = () => readdirSync(ROOT + 'src/manifest.d').filter((file) => file.endsWith('.json')).sort()

test('main.js passes the merged manifest, not the base import, to the router and to CnAppRoot', () => {
	const main = readFileSync(ROOT + 'src/main.js', 'utf8')

	assert.match(main, /require\.context\('\.\/manifest\.d\/', false, \/\\\.json\$\/\)/)
	assert.match(main, /const mergedManifest = buildManifest\(bundledManifest, fragments, menuLayout\)/)
	assert.match(main, /routesFromManifest\(mergedManifest\)/)
	assert.match(main, /manifest: mergedManifest,/)

	// The base import is read once, as buildManifest's first argument, and nowhere else.
	const uses = main.split('\n').filter((line) => /\bbundledManifest\b/.test(line) && !/^\s*(\/\/|\*)/.test(line))
	assert.equal(uses.length, 2, uses.join('\n'))
	assert.match(uses[0], /^import bundledManifest from '\.\/manifest\.json'/)
	assert.match(uses[1], /buildManifest\(bundledManifest,/)
})

test('the merged manifest is assembled from the fragments plus the base', () => {
	const base = readJson('src/manifest.json')
	const effective = buildEffectiveManifest()
	const ids = new Set(effective.pages.map((page) => page.id))

	for (const page of base.pages) {
		assert.ok(ids.has(page.id), `base page ${page.id} is in the merged manifest`)
	}
	for (const file of fragmentFiles()) {
		const fragment = readJson('src/manifest.d/' + file)
		for (const page of fragment.pages ?? []) {
			assert.ok(ids.has(page.id), `${file}: page ${page.id} is in the merged manifest`)
		}
	}
	assert.ok(effective.pages.length > base.pages.length)
})

test('every indexScaffold instance expands into one concrete index page from the one template', () => {
	const templates = []
	const instances = []
	for (const file of fragmentFiles()) {
		const fragment = readJson('src/manifest.d/' + file)
		templates.push(...(fragment.pageTemplates ?? []))
		instances.push(...(fragment.pageInstances ?? []).filter((instance) => instance.templateRef === 'indexScaffold'))
	}
	assert.equal(templates.filter((template) => template.id === 'indexScaffold').length, 1, 'one index template')
	assert.ok(instances.length >= 60, `at least the original 60 index pages are templated, found ${instances.length}`)

	const effective = buildEffectiveManifest()
	assert.equal(effective.pageInstances, undefined, 'no unexpanded instance reaches the app')

	for (const instance of instances) {
		const pages = effective.pages.filter((page) => page.id === instance.params.id)
		assert.equal(pages.length, 1, `${instance.params.id} expands to exactly one page`)
		const [page] = pages
		assert.equal(page.type, 'index', `${page.id} is an index page`)
		assert.equal(page.route, instance.params.route, `${page.id} keeps its route`)
		assert.equal(page.config.register, instance.register, `${page.id} keeps its register`)
		assert.equal(page.config.schema, instance.schema, `${page.id} keeps its schema`)
		assert.ok(Array.isArray(page.config.columns), `${page.id} has its columns`)
	}
})

test('the manifest prop is not deep-observed when the root component mounts', async () => {
	const { JSDOM } = require('jsdom')
	const dom = new JSDOM('<!doctype html><div id="app"></div>')
	globalThis.window = dom.window
	globalThis.document = dom.window.document
	globalThis.SVGElement = dom.window.SVGElement
	globalThis.Element = dom.window.Element

	const { createApp, defineComponent, h, isReactive } = await import('vue')
	const manifest = buildEffectiveManifest()
	let seen = null

	const Root = defineComponent({
		props: { manifest: { type: Object, required: true } },
		setup(props) {
			seen = props
			return () => h('ul', props.manifest.pages.map((page) => h('li', page.id)))
		},
	})

	const app = createApp({ render: () => h(Root, { manifest }) })
	app.mount(document.getElementById('app'))

	assert.ok(isReactive(seen), 'the props object itself is (shallowly) reactive')
	assert.equal(isReactive(seen.manifest), false, 'the manifest is not converted')
	assert.equal(isReactive(seen.manifest.pages), false, 'its pages array is not converted')
	assert.equal(isReactive(seen.manifest.pages[0].config), false, 'a page config is not converted')
	assert.equal(seen.manifest, manifest, 'the component reads the very object it was handed')
	assert.equal(document.querySelectorAll('#app li').length, manifest.pages.length, 'every page still renders')

	app.unmount()
})
