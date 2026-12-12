/**
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Register the Mijn HR service worker (self-service-mobile design.md D1).
 *
 * Registering asks the employee nothing: no notification permission is
 * requested here, only by the opt-in setting on a tap (REQ-MOB-004).
 */

/**
 * Register the worker when the browser supports it.
 *
 * @param {string} appRoot The app's URL root, e.g. `/apps/humaniq` or `/index.php/apps/humaniq`.
 * @param {object} [nav] The navigator (injectable for tests).
 * @return {Promise<object|null>} The registration, or null when unsupported or refused.
 */
export function registerServiceWorker(appRoot, nav = (typeof navigator !== 'undefined' ? navigator : undefined)) {
	if (!nav || !nav.serviceWorker || typeof nav.serviceWorker.register !== 'function') {
		return Promise.resolve(null)
	}

	const root = String(appRoot).replace(/\/+$/, '')

	return nav.serviceWorker
		.register(root + '/service-worker.js', { scope: root + '/' })
		.catch(() => null)
}

/**
 * Register the worker on every URL root a page of the app can be served from.
 *
 * Nextcloud serves the app both on its rewritten root (`/apps/humaniq`) and on
 * `/index.php/apps/humaniq`; the home screen start URL in img/manifest.json is
 * the `index.php` form, because a static manifest cannot know whether the
 * instance rewrites URLs. A worker only controls pages under its own scope, so
 * it is registered on each distinct root.
 *
 * @param {Array<string>} appRoots The app's URL roots.
 * @param {object} [nav] The navigator (injectable for tests).
 * @return {Promise<Array<object|null>>} One registration (or null) per distinct root.
 */
export function registerServiceWorkers(appRoots, nav = (typeof navigator !== 'undefined' ? navigator : undefined)) {
	const roots = [...new Set(appRoots.map((root) => String(root).replace(/\/+$/, '')))]
	return Promise.all(roots.map((root) => registerServiceWorker(root, nav)))
}
