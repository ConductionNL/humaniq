/*!
 * SPDX-License-Identifier: EUPL-1.2
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 */

/**
 * The Dutch routes of the Mijn HR pages and the English route each one moved to.
 * A bookmark or link to an old route redirects to its new one (fleet rule: routes
 * are English, labels stay Dutch in the Dutch translation).
 *
 * @spec openspec/specs/mijn-hr-self-service/spec.md
 */
export const LEGACY_MIJN_ROUTES = {
	"/mijn": "/my",
	"/mijn/uren": "/my/hours",
	"/mijn/urenstaten": "/my/timesheets",
	"/mijn/dag-afsluiten": "/my/close-day",
	"/mijn/loonstroken": "/my/payslips",
	"/mijn/beoordelingen": "/my/reviews",
	"/mijn/doelen": "/my/goals",
	"/mijn/verlof-kopen-verkopen": "/my/leave-trading",
	"/mijn/gebruikelijk-loon": "/my/usual-wage",
	"/mijn/aanbevelingen": "/my/referrals",
	"/mijn-hr/gebruikelijk-loon": "/my/usual-wage",
};

/**
 * Router redirect routes for every legacy Mijn route; the query string and hash
 * travel along, so a link such as `/mijn/uren?timer=start` keeps working.
 *
 * @spec openspec/specs/mijn-hr-self-service/spec.md
 * @return {Array<{path: string, redirect: (to: object) => object}>} The redirect routes.
 */
export function legacyMijnRedirects() {
	return Object.entries(LEGACY_MIJN_ROUTES).map(([legacyPath, path]) => ({
		path: legacyPath,
		redirect: (to) => ({ path, query: to.query, hash: to.hash }),
	}));
}
