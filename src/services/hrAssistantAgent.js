// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The agent name the HR question assistant carries in Hermiq; the same name
 * `OfferHrAssistantListener::NAME` offers its template under.
 */
export const HR_ASSISTANT_AGENT = 'HR-vraagbaak'

/** Page ids of the employee's self-service area (the `MyHrGroup` menu group and its pages). */
const SELF_SERVICE_PAGE_IDS = new Set([
	'MyHr',
	'MyAnnouncements',
	'MyHours',
	'MyTimesheets',
	'MyCloseDay',
	'MyExpenses',
	'MyLeave',
	'MyPayslips',
	'MyDetails',
	'MyChangeRequests',
	'MySideActivities',
	'MyMeasures',
	'MyAttendance',
	'MyReviews',
	'MyGoals',
	'MySurveys',
	'MyLeaveTrading',
	'MyChoiceBudget',
	'MyUsualWage',
	'MyDepartment',
	'MyDepartmentUnit',
	'MyApprovals',
	'MyDeputies',
	'MyVacancies',
	'MyReferrals',
])

/**
 * Whether a route belongs to Mijn HR, the employee's self-service area: its
 * path is `/my` or below it, or its page id is one of the self-service page
 * ids (some keep a path such as `/my-approvals`). Other `My...` pages, such as
 * the settings and report pages, are not self-service.
 *
 * @spec openspec/specs/hr-policy-assistant/spec.md#requirement-the-assistant-shall-answer-from-the-employers-published-policies-and-cite-them-req-hpa-001
 * @param {{path?: string, name?: string|symbol}|null|undefined} route The current route.
 * @return {boolean} True on a Mijn HR route.
 */
export function isMijnHrRoute(route) {
	if (!route) {
		return false
	}
	const path = typeof route.path === 'string' ? route.path : ''
	if (path === '/my' || path.startsWith('/my/')) {
		return true
	}
	return typeof route.name === 'string' && SELF_SERVICE_PAGE_IDS.has(route.name)
}

/**
 * The agent the AI companion starts on for a route: the HR question assistant
 * on Mijn HR routes (design D3), otherwise none, so the library keeps its
 * page-relevance default.
 *
 * @spec openspec/specs/hr-policy-assistant/spec.md#requirement-the-assistant-shall-answer-from-the-employers-published-policies-and-cite-them-req-hpa-001
 * @param {{path?: string, name?: string|symbol}|null|undefined} route The current route.
 * @return {string} The agent name, or '' for the library default.
 */
export function defaultAgentFor(route) {
	return isMijnHrRoute(route) ? HR_ASSISTANT_AGENT : ''
}
