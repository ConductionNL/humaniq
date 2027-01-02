// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

import {
	buildManifest,
	CnPageRenderer,
	createLeanWebHistory,
	defaultPageTypes,
	registerBuiltinDashboardWidgets,
	registerBuiltinIntegrations,
	registerIcons,
	registerTranslations,
} from '@conduction/nextcloud-vue'
import { loadTranslations, translatePlural as n, translate as t } from '@nextcloud/l10n'
import { generateUrl } from '@nextcloud/router'
import { createApp, h, markRaw } from 'vue'
import { createRouter, createWebHistory } from 'vue-router'
import App from './App.vue'
import appIcons from './icons.js'
import { registerAgendaLeaf } from './integrations/registerAgendaLeaf.js'
import { registerHoursLeaf } from './integrations/registerHoursLeaf.js'
import bundledManifest from './manifest.json'
import menuLayout from './menu-layout.json'
import pinia from './pinia.js'
import { registerServiceWorkers } from './pwa/registerServiceWorker.js'
import registry from './registry.js'
import { legacyMijnRedirects } from './services/legacyMijnRoutes.js'
import { whenLibraryTranslated } from './utils/whenLibraryTranslated.js'

// Library CSS — must be explicit import (webpack tree-shakes side-effect imports from aliased packages)
// The library stylesheet is linked by templates/index.php (css/nextcloud-vue.css,
// copied by LibraryStylesheetCopy), not inserted from this bundle as text.
// gridstack is a REQUIRED peer of @conduction/nextcloud-vue that no consumer
// declares, and its stylesheet is the silent half: humaniq ships two
// `type: "dashboard"` pages, and gridstack v12 sizes every item with
// `width: var(--gs-column-width)`. Without this import each dashboard item
// renders 0 px wide with NO console error — heights still look right (those
// come from JS) while widths collapse. nc-vue's own `css/index.css` does not
// bundle it (verified: no `--gs-column-width` anywhere in that file).
import 'gridstack/dist/gridstack.min.css'
// Global (unscoped) app styles
import './assets/app.css'

// Dashboard widget catalog. `CnWidgetGrid` resolves six keys (`object-list`,
// `stats-block`, `chart`, `map`, `table`, `related`) only through a catalog
// that fills itself when `CnWidgetGrid/registerDashboardWidgets.js` is
// evaluated. The published `dist/esm/index.js` re-exports from that module
// without importing it for its side effect, so unless the binding is used the
// catalog stays empty: measured before the first fix, `EmployeeDetail` rendered
// blank with 13 `[CnWidgetGrid] Unknown widgetKey` warnings, and nine detail
// pages depend on these keys.
//
// Calling the library's documented `registerBuiltinDashboardWidgets()` uses the
// binding, which forces the module to evaluate. It is imported from the package
// root rather than from a `dist/` path, so it resolves identically against the
// published package and against a local library checkout (`USE_LOCAL_LIB=true`,
// where no `dist/` exists). dossiq, keepiq, pipelinq, planninq and shillinq
// bootstrap the same way.
registerBuiltinDashboardWidgets()

// Object sidebar tabs. CnObjectSidebar renders one tab per integration in the
// registry (ADR-019). OpenRegister's bootstrap registers the built-ins (files,
// notes, tags, tasks, audit trail) only on OpenRegister's own pages: on a
// humaniq page `window.OCA.OpenRegister.integrations` is at most the queue stub
// our leaves install, so the sidebar falls back to this bundle's own registry,
// which was empty. Every detail sidebar rendered without a single tab (the
// employee's Audit trail tab, record-audit-history REQ-RAH-002, among them).
// Registering into the bundle's registry fills that fallback; when a real
// shared registry is installed the sidebar reads that one, which already holds
// the built-ins, and this is a no-op for it.
registerBuiltinIntegrations()

// Register the app's schema/menu icons + lib translations once at bootstrap.
// Without the icon registration every manifest `icon` name fails the CnIcon
// registry lookup and falls back to a help-circle.
registerIcons(appIcons)

// Contribute humaniq's hours leaf to OpenRegister's integration registry, so a
// consuming app (dossiq) can PLACE it rather than query humaniq's register from
// its own manifest. Installs a load-order-safe stub when OpenRegister's bundle
// has not initialised yet.
registerHoursLeaf()
registerAgendaLeaf()
// With the app id, a library that reads its strings from humaniq's own
// l10n/<lang>.js (or fetches only the reader's catalogue) can do so; the
// mount waits for a returned promise, because t() is not reactive.
let libraryTranslationsReady = null
try {
	libraryTranslationsReady = registerTranslations({ appId: 'humaniq' })
} catch (e) {
	// Non-fatal — lib translations fall back to English source.
	 
	console.warn('[humaniq] registerTranslations failed; falling back to English', e)
}

// Fire-and-forget translation load. Some Nextcloud installs only allow the
// JS/CSS allowlist through Apache — /custom_apps/<app>/l10n/<locale>.json
// 404s in those environments. Wrapping mount in the callback means silent
// boot failure. Strings fall back to their English source on miss.
/**
 *
 */
function tryLoadTranslations() {
	try {
		const result = loadTranslations('humaniq')
		if (result && typeof result.then === 'function') {
			result.then(() => {}, () => {})
		}
	} catch {
		// no-op
	}
}

// ADR-037/ADR-044 fragment pipeline: collect every src/manifest.d/*.json
// fragment and let the library's shared buildManifest() merge them onto the
// bundled base and apply menu-layout.json, then expand pageTemplates/
// pageInstances into concrete pages. The base manifest.json is only the shell
// ($schema/version/dependencies/deepLinks/runtime + menu group shells + the
// 3 app-shell pages); everything else lives in manifest.d/ — see its README.
//
// `require.context` is a WEBPACK build-time API, not CommonJS `require`: the
// bundler rewrites this call at compile time and no `require` exists at
// runtime. eslint's browser globals therefore report `no-undef` correctly —
// the code is right and the linter is right. Scoped to this one identifier so
// a genuinely undefined name elsewhere in the file still fails.
/* global require */
const fragmentCtx = require.context('./manifest.d/', false, /\.json$/)
const fragments = fragmentCtx
	.keys()
	.sort()
	.map((key) => fragmentCtx(key))
const mergedManifest = buildManifest(bundledManifest, fragments, menuLayout)

// Shallow-clone CnPageRenderer before handing it to vue-router. The library's
// barrel exports are frozen module records (nc-vue API friction, playbook
// §4.1) and `markRaw` writes a `__v_skip` marker through
// `Object.defineProperty`, which throws on a frozen object. Cloning yields an
// extensible object with the same resolved definition; `markRaw` then keeps Vue
// from making the component definition reactive inside the route record.
const RoutePageRenderer = markRaw({ ...CnPageRenderer })

/**
 * Build the vue-router config from the manifest. Each manifest page becomes
 * one route; the route name IS page.id (per the lib's manifest contract).
 *
 * @param {object} manifest The merged manifest (with `pages[]`).
 * @return {Array<object>} vue-router 4 routes config.
 */
function routesFromManifest(manifest) {
	const routes = manifest.pages.map((page) => ({
		name: page.id,
		path: page.route,
		component: RoutePageRenderer,
		props: page.route.includes(':'),
	}))
	// hrmq-asset-fleet-merge (design.md D6): the retired Vehicle/CarAssignment
	// pages' URL patterns redirect to their merged Asset/AssetAssignment
	// detail routes, so a stale bookmark or external link resolves instead of
	// 404ing. Manifest v2's page `type` enum has no redirect variant, so these
	// are hand-written routes (the catch-all below is the existing precedent
	// for a hand-written route living outside the manifest), added BEFORE the
	// catch-all so they take priority over it.
	routes.push({ path: '/vehicles/:id', redirect: (to) => '/assets/' + to.params.id })
	routes.push({ path: '/car-assignments/:id', redirect: (to) => '/asset-assignments/' + to.params.id })
	// Fleet rule: routes are English. The Mijn HR pages moved from `/mijn/...`
	// to `/my/...`, and the older `/mijn-hr/gebruikelijk-loon` path moved with
	// them, so every old bookmark and link resolves instead of falling through
	// to the catch-all below.
	routes.push(...legacyMijnRedirects())

	// Catch-all redirect to the first page. vue-router 4 REMOVED the bare
	// `path: '*'` wildcard: it matches nothing and raises no error, so any
	// unmatched route renders the shell with an empty <main>. The named
	// catch-all param below is its v4 replacement.
	routes.push({ path: '/:pathMatch(.*)*', redirect: '/timesheets' })
	return routes
}

/**
 * The router base for THIS page load.
 *
 * ⚠️ `generateUrl('/apps/humaniq')` alone is not enough. Nextcloud serves the
 * app under BOTH `/apps/humaniq/...` and `/index.php/apps/humaniq/...`, but
 * `generateUrl()` returns only the form the instance is configured for. A
 * visitor arriving on the other form — a bookmark, an emailed deep link, an
 * integration that hardcodes `/index.php` — has a pathname the router cannot
 * strip its base from. No route matches, the catch-all takes over, and they
 * land on the dashboard with no error at all: the deep link is silently
 * swallowed.
 *
 * Measured on a live instance for learniq, across all 282 of its routes:
 * `/apps/learniq/courses` resolved to Courses, `/index.php/apps/learniq/courses`
 * resolved to the dashboard. Every route behaved the same way, so this is not
 * one broken page but every deep link in that URL form.
 *
 * Deriving the base from the pathname makes both forms resolve, because the
 * base then always matches the URL the visitor actually arrived on.
 *
 * @return {string} The base path vue-router should strip from the URL.
 */
function routerBase() {
	const match = window.location.pathname.match(/^(.*\/apps\/humaniq)(?:\/|$)/)
	return match ? match[1] : generateUrl('/apps/humaniq')
}

const router = createRouter({
	// The lean history saves the scroll position without a forced layout when the page is left.
	history: createLeanWebHistory(createWebHistory, routerBase()),
	routes: routesFromManifest(mergedManifest),
})

tryLoadTranslations()

// Pass shallow copies of the registry maps to CnAppRoot — the library exports
// `defaultPageTypes` (and our `registry`) as frozen module objects in some
// bundle shapes, so anything downstream that annotates them would throw against
// a frozen source map. Cloning yields extensible objects without altering
// resolved values.
const pageTypesProp = { ...defaultPageTypes }
const registryProp = { ...registry }

// Vue 3: `createApp(...).mount()` replaces `new Vue(...).$mount()`, and the
// render function passes props as a FLAT second argument to `h()` — the Vue 2
// `{ props: { … } }` nesting is silently ignored, which would leave CnAppRoot
// with no manifest at all.
const app = createApp({
	render: () => h(App, {
		manifest: mergedManifest,
		registry: registryProp,
		pageTypes: pageTypesProp,
	}),
})

// `t` / `n` are used bare in templates and as `this.t(…)` in methods. Vue 3 has
// no global `Vue.mixin`; a mixin is registered per app instance. Pinia is
// likewise a normal plugin now — `PiniaVuePlugin` was Vue-2 only.
app.mixin({ methods: { t, n } })
app.use(pinia)
app.use(router)
// Mount on the app's OWN host element (templates/index.php), never `#content`:
// Nextcloud core's layout.user.php already owns a `<div id="content">` that
// this template renders inside, and Vue 3 `mount()` renders INSIDE the match
// (Vue 2 `$mount()` REPLACED it). Selecting `#content` therefore resolved to
// core's wrapper, not ours. See the comment in templates/index.php.
whenLibraryTranslated(libraryTranslationsReady, () => app.mount('#humaniq-app'))

// self-service-mobile (design.md D1): the installable Mijn HR. Registering asks
// nothing of the employee; notification permission is only ever asked on a tap.
// Both roots: the page's own, and the `index.php` one the home screen opens.
registerServiceWorkers([generateUrl('/apps/humaniq'), generateUrl('/apps/humaniq', {}, { noRewrite: true })])
