/*!
 * Humaniq v2 component registry (ADR-036).
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Kind-tagged map passed as the `registry` prop to CnAppRoot. Humaniq ships
 * almost exclusively declarative `type: "index"` / `type: "detail"` pages,
 * which the library renders generically from each page's register+schema
 * config. The exceptions are the pro-forma payslip simulator
 * (proforma-payslip design.md D6) and the multi-administratie switcher
 * (multi-administratie design.md D4/D5): manifest v2 has no declarative
 * primitive for a persist-nothing interactive compute-form, nor for an
 * active-tenant indicator + switch backed by GET/POST endpoints, so each is
 * a host-app SFC registered here under `kind: "page"`.
 *
 * `stat` (kind: "widget") is a WORKAROUND, not a host-app SFC: the library's
 * `CnStatWidget` self-registers the `stat` key into its dashboardWidgetRegistry
 * via a bare side-effect import (`CnWidgetGrid/registerDashboardWidgets.js`
 * imports `CnStatWidget/index.js`), the same pattern that previously shipped
 * `object-list` and `map` as dead widgets before those two were pinned with an
 * explicit inline `registerDashboardWidget()` call. `stat` never got that
 * treatment, so webpack's production tree-shaking drops the self-registration
 * from Humaniq's own bundle (confirmed: `registerDashboardWidget(` does not
 * appear anywhere in the built `js/humaniq-main.js`, only in its source map) and
 * every one of the 31 `widgetKey: "stat"` placements across the manifest
 * (Dashboard KPIs + detail-page stat tiles) resolves to nothing and renders
 * `CnUnknownWidget` ("Widget unavailable"). Registering the library's own
 * `CnStatWidget` here under `kind: "widget"` uses the SAME consumer-override
 * path `CnWidgetGrid` already checks first (`effectiveRegistry` /
 * `cnRegistry` inject), so it resolves regardless of whether the fragile
 * side-effect import survives bundling. Remove this entry if a future
 * `@conduction/nextcloud-vue` release inline-registers `stat` the same way
 * `object-list` / `map` were fixed.
 *
 * `actions` (kind: "widget") — live-verified 2026-07-16 gap, same family as
 * `stat`: 14 `type:"detail"` pages declared a page-level `config.headerActions`
 * (the shape CnDetailPage.vue's own `headerActions` prop expects), but a v2
 * manifest with ANY `widgets[]` entry whose `slot:"body"` (every page in this
 * manifest) makes `CnPageRenderer` take the `widgetsBySlot.has('body')`
 * branch — it renders `CnWidgetGrid` directly and NEVER instantiates
 * `CnDetailPage` at all, so `config.headerActions` never reaches anywhere.
 * `CnPageRenderer` DOES render a `widgets[]` entry whose `slot:"header-actions"`
 * (via the same `CnWidgetGrid`), but `CnActionButtons` — the component that
 * shape actually needs — was never wired into `BUILT_IN_WIDGETS` as a
 * resolvable `widgetKey`. Registering it here (same override path as `stat`)
 * lets each page place `{ widgetKey:"actions", slot:"header-actions",
 * props:{ actions:[...] } }`; `CnActionButtons` resolves `@objectId`/
 * `@object.<field>` tokens itself via the `cnDetailObjectContext` inject
 * `CnPageRenderer` provides regardless of which slot renders it, so no
 * object-context wiring is lost by skipping CnDetailPage.
 *
 * `lifecycle-actions` (kind: "widget") — live-verified 2026-07-16 gap, the
 * worst of the three: 20 `type:"detail"` pages (TimesheetDetail,
 * ExpenseDetail, LoonaangifteFilingDetail, PensionFilingDetail, …) declare a
 * page-level `config.lifecycleActions` (the shape `CnDetailPage.vue`'s own
 * `lifecycleActions` prop expects, mounting the library's
 * `CnLifecycleActions`). Same root cause as `actions` above — every page has
 * a `slot:"body"` widget, so `CnPageRenderer` renders `CnWidgetGrid` directly
 * and NEVER instantiates `CnDetailPage`, so `config.lifecycleActions` never
 * reaches anywhere. This meant every approve/reject/submit/reopen button in
 * the app — humaniq's core submit-approve-reject workflow — was unclickable.
 *
 * UNLIKE `actions`, this isn't a drop-in registration: `CnLifecycleActions`
 * takes plain props (`object-id`, `object`, `config`) and does NOT inject
 * `cnObjectContext` / `cnDetailObjectContext` itself the way
 * `CnActionButtons` / `CnAuditTrailWidget` do. `CnWidgetGrid` merges the
 * detail context into every widget's props as `objectData` (not `object`),
 * so `CnLifecycleActions` dropped in directly would receive `objectId`
 * correctly but `object` would stay `null` — and every one of these 20 pages
 * declares an explicit `config.transitions` array, which makes
 * `CnLifecycleActions` filter client-side by `object[config.field]`, so a
 * null `object` means every transition silently fails to match and renders
 * NO buttons at all (a second-order phantom underneath the first). See
 * `./widgets/LifecycleActionsWidget.vue` for the thin bridge that renames
 * `objectData` → `object` and backstops the `@reload` event (CnWidgetGrid
 * renders widgets `v-bind`-only, so nothing above ever hears it — the v2
 * detail context's own `or-object-{id}` live-update subscription is the
 * primary refresh path; see that file's docblock).
 *
 * `chart` (kind: "widget") — humaniq-dashboard-steering-indicators: the SAME
 * `effectiveRegistry`-wins-over-catalog override mechanism as `stat`, but
 * for a DIFFERENT reason. `CnChartWidget` IS reachable via the dashboard
 * catalog (`registerDashboardWidget('chart', …)` is called directly inside
 * `CnWidgetGrid/registerDashboardWidgets.js`'s own module body, not behind a
 * second bare side-effect import the way `CnStatWidget`'s registration was —
 * so it does not share `stat`'s specific tree-shaking defect). The problem
 * is chrome, not resolution: `CnChartWidget` was built to be embedded inside
 * `CnDashboardPage`'s own per-widget template, which supplies `title`/the
 * shared Actions menu from the SURROUNDING markup — it declares no `title`
 * prop and does not self-wrap in `CnWidgetWrapper` the way `CnStatWidget` /
 * `CnWidgetObjectTable` do. `CnWidgetGrid` (the only renderer humaniq's pages
 * take, since every page has a `slot:"body"` widget) mounts it bare, so an
 * un-bridged `widgetKey:"chart"` would render as an unlabelled canvas.
 * `./widgets/TrendChartWidget.vue` bridges it — a title bar identical to
 * every object-table widget's, everything else forwarded through
 * `v-bind="$attrs"` unchanged. Remove this override (point `component`
 * straight at the library's `CnChartWidget`) once a future
 * `@conduction/nextcloud-vue` release gives the catalog's chart widget its
 * own chrome the way `CnWidgetObjectTable` already has.
 */

import { CnActionButtons, CnDeltaWidget, CnStatWidget } from '@conduction/nextcloud-vue'
import { defineAsyncComponent } from 'vue'
import { proposeRaiseForSelection } from './dialogs/proposeRaiseForSelection.js'
import { registerTrainingAttended, registerTrainingNotAttended } from './dialogs/registerTrainingAttendance.js'
import { openIntegriqConnections } from './services/connectionRegistry.js'
import EndpointTableWidget from './widgets/EndpointTableWidget.js'
import RecordRouteTableWidget from './widgets/RecordRouteTableWidget.js'

// The app's own SFCs load on first use, each in its own chunk: a page that
// shows none of them no longer parses them with the main bundle.
const CompCycleRunDialog = defineAsyncComponent(() => import(/* webpackChunkName: "registry-CompCycleRunDialog" */ './dialogs/CompCycleRunDialog.vue'))
const HireApplicationDialog = defineAsyncComponent(() => import(/* webpackChunkName: "registry-HireApplicationDialog" */ './dialogs/HireApplicationDialog.vue'))
const MyHoursTimer = defineAsyncComponent(() => import(/* webpackChunkName: "registry-MyHoursTimer" */ './views/MyHoursTimer.vue'))
const AdministrationSwitcher = defineAsyncComponent(() => import(/* webpackChunkName: "registry-AdministrationSwitcher" */ './views/AdministrationSwitcher.vue'))
const FlowDetailSidebar = defineAsyncComponent(() => import(/* webpackChunkName: "registry-FlowDetailSidebar" */ './views/flows/FlowDetailSidebar.vue'))
const ProformaPayslip = defineAsyncComponent(() => import(/* webpackChunkName: "registry-ProformaPayslip" */ './views/ProformaPayslip.vue'))
const ApplicationAnswersWidget = defineAsyncComponent(() => import(/* webpackChunkName: "registry-ApplicationAnswersWidget" */ './widgets/ApplicationAnswersWidget.vue'))
const ApprovalsInboxWidget = defineAsyncComponent(() => import(/* webpackChunkName: "registry-ApprovalsInboxWidget" */ './widgets/ApprovalsInboxWidget.vue'))
const DevicePushWidget = defineAsyncComponent(() => import(/* webpackChunkName: "registry-DevicePushWidget" */ './widgets/DevicePushWidget.vue'))
const EmployeeHistoryWidget = defineAsyncComponent(() => import(/* webpackChunkName: "registry-EmployeeHistoryWidget" */ './widgets/EmployeeHistoryWidget.vue'))
const LifecycleActionsWidget = defineAsyncComponent(() => import(/* webpackChunkName: "registry-LifecycleActionsWidget" */ './widgets/LifecycleActionsWidget.vue'))
const OnCallAverages = defineAsyncComponent(() => import(/* webpackChunkName: "registry-OnCallAverages" */ './widgets/OnCallAverages.vue'))
const OrgChartWidget = defineAsyncComponent(() => import(/* webpackChunkName: "registry-OrgChartWidget" */ './widgets/OrgChartWidget.vue'))
const PayrollPacksWidget = defineAsyncComponent(() => import(/* webpackChunkName: "registry-PayrollPacksWidget" */ './widgets/PayrollPacksWidget.vue'))
const SurveyAnswerWidget = defineAsyncComponent(() => import(/* webpackChunkName: "registry-SurveyAnswerWidget" */ './widgets/SurveyAnswerWidget.vue'))
const SurveyQuestionsWidget = defineAsyncComponent(() => import(/* webpackChunkName: "registry-SurveyQuestionsWidget" */ './widgets/SurveyQuestionsWidget.vue'))
const TrendChartWidget = defineAsyncComponent(() => import(/* webpackChunkName: "registry-TrendChartWidget" */ './widgets/TrendChartWidget.vue'))
const VacancyQuestionsWidget = defineAsyncComponent(() => import(/* webpackChunkName: "registry-VacancyQuestionsWidget" */ './widgets/VacancyQuestionsWidget.vue'))
const YearTransitionWidget = defineAsyncComponent(() => import(/* webpackChunkName: "registry-YearTransitionWidget" */ './widgets/YearTransitionWidget.vue'))

export default {
	// --- Flows (ADR-110 Decision 4). Only the SIDEBAR is an app component;
	//     the list is an index over the `flows` source, the canvas the shared
	//     `flow` page type. CnFlowSidebar has to mount in the NC app
	//     sidebar for the canvas to keep full width. ---
	FlowDetailSidebar: { kind: 'page', component: FlowDetailSidebar },

	// comp-collective-raise-and-step-increase: run a compensation cycle step
	// for many people, with a dry-run preview first. Opened by the three
	// open-modal header actions on CompReviewCycleDetail.
	CompCycleRunDialog: {
		kind: 'modal',
		component: CompCycleRunDialog,
		_note: 'api-call cannot show what it will write before it writes, and the cycle steps touch every employee in scope; the dialog posts a dry run, shows it, and only then posts for real.',
	},
	// hiring-hire-to-employee: Create employee on a hired application. A host
	// modal and not api-call, because HR confirms the name and start date and
	// chooses between earlier records the server finds before anything is written.
	HireApplicationDialog: {
		kind: 'modal',
		component: HireApplicationDialog,
		_note: 'api-call cannot collect a start date or show the duplicate check before it writes; the dialog does both and posts POST /api/applications/{id}/hire.',
	},
	// The Employees list's "Propose a raise" bulk action. A handler, not an
	// open-modal bulk action: see proposeRaiseForSelection.js for why.
	proposeRaiseForSelection: {
		kind: 'handler',
		handler: proposeRaiseForSelection,
	},
	// talent-training-and-lms: the Trainings list's two bulk actions register
	// attendance for the selection, one transition per record.
	registerTrainingAttended: {
		kind: 'handler',
		handler: registerTrainingAttended,
	},
	registerTrainingNotAttended: {
		kind: 'handler',
		handler: registerTrainingNotAttended,
	},
	// platform-integrations-catalogue: the Integrations page's Add integration
	// header action leaves for integriq's Connections overview.
	openIntegriqConnections: {
		kind: 'handler',
		handler: openIntegriqConnections,
	},

	ProformaPayslip: {
		kind: 'page',
		component: ProformaPayslip,
		_note: 'proforma-payslip design.md D6 — persist-nothing interactive gross-to-net compute-form. open-form persists its object and api-call only interpolates fixed/@token params + toast, so neither manifest action can express "gather hypothetical inputs → POST → render breakdown, save nothing". Host-app SFC calling POST /api/payroll/proforma.',
	},
	// general-timer-without-object: the running-timer bar under the Mijn uren
	// header, and the `?timer=start` deep link the Launchpad hours widget opens.
	MyHoursTimer: {
		kind: 'page',
		component: MyHoursTimer,
		_note: 'An index page has no declarative primitive for the caller\'s running timer: it is one row resolved server-side from the caller, read and stopped through GET/POST /api/time-entries/timer*, and a deep link must start one only when none runs. Mounted through the MijnUren page\'s below-header slot.',
	},
	AdministrationSwitcher: {
		kind: 'page',
		component: AdministrationSwitcher,
		_note: 'multi-administratie design.md D4/D5 — the ADR-001 Rule 3 active-administratie indicator + switch. The manifest v2 renderer chrome exposes no topbar-switcher slot (the known v2 renderer chrome gap) and no declarative primitive can gather the caller\'s accessible administraties, POST a guarded switch, and re-scope sibling pages. Host-app SFC calling GET/POST /api/administration/*.',
	},
	stat: {
		kind: 'widget',
		component: CnStatWidget,
		defaultSize: { w: 4, h: 2 },
		minSize: { w: 2, h: 2 },
		maxSize: { w: 12, h: 4 },
		allowedSlots: ['body', 'sidebar'],
		propsSchema: null,
		_note: 'Explicit override for the library\'s CnStatWidget — see the module docblock above. Manifest widgets already pass the exact { title, icon, content } shape CnStatWidget expects, so no wrapper is needed.',
	},
	delta: {
		kind: 'widget',
		component: CnDeltaWidget,
		defaultSize: { w: 4, h: 2 },
		minSize: { w: 2, h: 2 },
		maxSize: { w: 12, h: 4 },
		allowedSlots: ['body', 'sidebar'],
		propsSchema: null,
		_note: 'Explicit override for the library\'s CnDeltaWidget, for exactly the reason `stat` needs one — see the module docblock above. CnDeltaWidget self-registers its key through the same bare side-effect import that gets tree-shaken out of Humaniq\'s bundle, so without this entry every `type:"delta"` placement resolves to nothing and renders blank. Manifest widgets already pass the { title, icon, content } shape it expects, so no wrapper is needed.',
	},
	// @custom-widget-ratchet exclude no built-in widget asks the browser for a push subscription on a tap and hands it to openregister's web-push endpoint
	'device-push': {
		kind: 'widget',
		component: DevicePushWidget,
		defaultSize: { w: 12, h: 2 },
		minSize: { w: 4, h: 2 },
		maxSize: { w: 12, h: 4 },
		allowedSlots: ['body', 'sidebar'],
		propsSchema: null,
		_note: 'self-service-mobile design.md D5, REQ-MOB-004: the opt-in for notifications on this device. Loading reads the state only; the permission prompt comes from the switch. openregister owns the subscription and the delivery.',
	},
	// @custom-widget-ratchet exclude no built-in widget renders endpoint rows on a dashboard with a per-row decision: object-table resolves to CnObjectListWidget, which reads register/schema and ignores endpointSource in nextcloud-vue 2.57.1, rowRoute is one static route while inbox rows open four different detail pages, and api-call row actions carry no row token for the transition
	'approvals-inbox': {
		kind: 'widget',
		component: ApprovalsInboxWidget,
		defaultSize: { w: 12, h: 6 },
		minSize: { w: 6, h: 4 },
		maxSize: { w: 12, h: 12 },
		allowedSlots: ['body'],
		propsSchema: null,
		_note: 'self-service-approvals-inbox REQ-API-001/002: the My approvals inbox over GET /api/approvals, open (waiting for the caller as manager or deputy, approve and reject in place through the OpenRegister transition) or decided (the last 90 days with each timeline). Composed server side under the caller\'s own rights; the widget only renders and posts the transition.',
	},
	// @custom-widget-ratchet exclude no widget key renders a unit tree (CnTreeView) or a drawn chart with a server layout (CnRelationshipGraph), and the root, date and people switches re-read the chart endpoint
	'org-chart': {
		kind: 'widget',
		component: OrgChartWidget,
		defaultSize: { w: 12, h: 10 },
		minSize: { w: 6, h: 6 },
		maxSize: { w: 12, h: 16 },
		allowedSlots: ['body'],
		propsSchema: null,
		_note: 'people-org-chart-view D4 (REQ-OCV-001/002): the organisation chart of GET /api/org/chart as an accessible tree and a drawn chart, for a root unit and a date, people on request.',
	},
	// @custom-widget-ratchet exclude no built-in widget takes a from and to date from the user and re-reads an endpoint with them, and the CSV download needs the same period
	'on-call-averages': {
		kind: 'widget',
		component: OnCallAverages,
		defaultSize: { w: 12, h: 8 },
		minSize: { w: 6, h: 4 },
		maxSize: { w: 12, h: 12 },
		allowedSlots: ['body'],
		propsSchema: null,
		_note: 'people-flex-contract-rules D4 (REQ-FLX-002): the on-call average hours over a period HR picks, with a CSV download, over GET /api/contracts/on-call-averages.',
	},
	// @custom-widget-ratchet exclude a file upload to an endpoint has no declarative primitive, and the validator's refusal must be shown in its own words next to the list the upload changes
	'payroll-packs': {
		kind: 'widget',
		component: PayrollPacksWidget,
		defaultSize: { w: 12, h: 8 },
		minSize: { w: 6, h: 4 },
		maxSize: { w: 12, h: 14 },
		allowedSlots: ['body'],
		propsSchema: null,
		_note: 'payroll-pack-and-cao-updates D5 (REQ-PKU-001/003): upload a pack with its tax tables (POST /api/payroll/packs), list the uploaded packs (GET) and withdraw one (POST /api/payroll/packs/{id}/deactivate). Every gate runs on the server; the widget reads the files and shows the answer.',
	},
	// @custom-widget-ratchet exclude no built-in widget takes a year from the user and re-reads an endpoint with it
	'year-transition': {
		kind: 'widget',
		component: YearTransitionWidget,
		defaultSize: { w: 12, h: 5 },
		minSize: { w: 6, h: 3 },
		maxSize: { w: 12, h: 8 },
		allowedSlots: ['body'],
		propsSchema: null,
		_note: 'payroll-pack-and-cao-updates D4 (REQ-PKU-002): which pack and tax tables a year resolves to, their origin, the unconfirmed figures and the self-test, over GET /api/payroll/packs/resolution (the answer occ humaniq:payroll:year-transition prints).',
	},
	// @custom-widget-ratchet exclude the library's CnFormBuilder has no widget key, and the questions it edits are written back onto the vacancy
	'vacancy-questions': {
		kind: 'widget',
		component: VacancyQuestionsWidget,
		defaultSize: { w: 12, h: 8 },
		minSize: { w: 6, h: 4 },
		maxSize: { w: 12, h: 14 },
		allowedSlots: ['body'],
		propsSchema: null,
		_note: 'hiring-portal-audiences D3 (REQ-PAU-002): HR edits Vacancy.questions with CnFormBuilder on VacancyDetail and saves them with a PATCH on the vacancy; portaliq shows them on the public apply form.',
	},
	// @custom-widget-ratchet exclude the library's CnFormBuilder has no widget key, and the questions it edits are written back onto the survey
	'survey-questions': {
		kind: 'widget',
		component: SurveyQuestionsWidget,
		defaultSize: { w: 12, h: 8 },
		minSize: { w: 6, h: 4 },
		maxSize: { w: 12, h: 14 },
		allowedSlots: ['body'],
		propsSchema: null,
		_note: 'talent-engagement-surveys D1 (REQ-SRV-001): HR edits Survey.questions with CnFormBuilder on SurveyDetail while the survey is a draft, and saves them with a PATCH on the survey.',
	},
	// @custom-widget-ratchet exclude answering posts to a humaniq endpoint that stores the answers without the employee; no built-in widget renders another object's questions as a form
	'survey-answer': {
		kind: 'widget',
		component: SurveyAnswerWidget,
		defaultSize: { w: 12, h: 10 },
		minSize: { w: 6, h: 4 },
		maxSize: { w: 12, h: 16 },
		allowedSlots: ['body'],
		propsSchema: null,
		_note: 'talent-engagement-surveys D1 (REQ-SRV-002): the employee answers the survey their invitation names; POST /api/surveys/{id}/responses marks the invitation answered and stores the answers without anything that names them.',
	},
	// @custom-widget-ratchet exclude the data widget renders an answers map as raw JSON, and each answer needs the question label from another object (the vacancy)
	'application-answers': {
		kind: 'widget',
		component: ApplicationAnswersWidget,
		defaultSize: { w: 8, h: 4 },
		minSize: { w: 4, h: 2 },
		maxSize: { w: 12, h: 10 },
		allowedSlots: ['body'],
		propsSchema: null,
		_note: 'hiring-portal-audiences D3 (REQ-PAU-002): the candidate\'s answers on ApplicationDetail, each under the question label read from the vacancy.',
	},
	// @custom-widget-ratchet exclude on a detail page no built-in widget key reaches a table that reads endpointSource: CnDetailWidgetHost canonicalises object-table to table, whose renderer CnObjectListWidget ignores endpointSource in nextcloud-vue 2.57.1; this mounts the library's own CnWidgetObjectTable
	'endpoint-table': {
		kind: 'widget',
		component: EndpointTableWidget,
		defaultSize: { w: 12, h: 4 },
		minSize: { w: 4, h: 2 },
		maxSize: { w: 12, h: 10 },
		allowedSlots: ['body'],
		propsSchema: null,
		_note: 'A table whose rows come from a humaniq endpoint (content.endpointSource), on detail pages: formation places on a unit, personnel-file status on an employee, the budget and comparison of a formation scenario. Dashboards keep type object-table, which CnDashboardPage resolves as written.',
	},
	// @custom-widget-ratchet exclude no built-in widget opens a different detail page per row of one endpoint table; object-table's rowRoute is one static route for every row
	'record-route-table': {
		kind: 'widget',
		component: RecordRouteTableWidget,
		defaultSize: { w: 12, h: 6 },
		minSize: { w: 4, h: 3 },
		maxSize: { w: 12, h: 12 },
		allowedSlots: ['body'],
		propsSchema: null,
		_note: 'matrix-rows-without-a-requirement REQ-RULE-010: a table of endpoint rows that are records of different schemas (the Compliance check violations), each row opening its own record through content.routes (detail page per schema) and content.routeField.',
	},
	// @custom-widget-ratchet exclude no built-in widget key renders a dated timeline whose rows each link to a different detail page; object-table's rowRoute is one static route for every row, and CnTimelineView has no widget key of its own
	'employee-history': {
		kind: 'widget',
		component: EmployeeHistoryWidget,
		defaultSize: { w: 12, h: 5 },
		minSize: { w: 4, h: 3 },
		maxSize: { w: 12, h: 10 },
		allowedSlots: ['body'],
		propsSchema: null,
		_note: 'people-employment-history REQ-EHI-001/003: the employee history (CnTimelineView over GET /api/employees/{id}/history, each event linking to its own record) and the concurrent-employments block (GET /api/employees/{id}/employments). Composed and filtered server side; the widget only renders. Built-ins cannot: object-table rowRoute is a single static route, and CnTimelineView has no widget key.',
	},
	chart: {
		kind: 'widget',
		component: TrendChartWidget,
		defaultSize: { w: 6, h: 4 },
		minSize: { w: 3, h: 3 },
		maxSize: { w: 12, h: 8 },
		allowedSlots: ['body'],
		propsSchema: null,
		_note: 'Chrome bridge for the library\'s CnChartWidget — see the module docblock above (`./widgets/TrendChartWidget.vue`: title bar via CnWidgetWrapper, everything else forwarded through v-bind="$attrs").',
	},
	actions: {
		kind: 'widget',
		component: CnActionButtons,
		defaultSize: { w: 12, h: 1 },
		minSize: { w: 2, h: 1 },
		maxSize: { w: 12, h: 2 },
		allowedSlots: ['header-actions'],
		propsSchema: null,
		_note: 'Wires the library\'s CnActionButtons into a widgetKey so a page-level `{ widgetKey:"actions", slot:"header-actions", props:{ actions:[...] } }` entry actually renders — see the module docblock above (defect: config.headerActions is dead code once a page has any body-slot widgets).',
	},
	'lifecycle-actions': {
		kind: 'widget',
		component: LifecycleActionsWidget,
		defaultSize: { w: 8, h: 1 },
		minSize: { w: 4, h: 1 },
		maxSize: { w: 12, h: 2 },
		allowedSlots: ['header-actions'],
		propsSchema: null,
		_note: 'Wires a host-app bridge (./widgets/LifecycleActionsWidget.vue) around the library\'s CnLifecycleActions into a widgetKey so a page-level `{ widgetKey:"lifecycle-actions", slot:"header-actions", props:{ config:{...} } }` entry actually renders — see the module docblock above (defect: config.lifecycleActions is dead code once a page has any body-slot widgets, AND CnLifecycleActions needs an `object` prop CnWidgetGrid never supplies under that name). Remove the bridge (register CnLifecycleActions here directly) if a future @conduction/nextcloud-vue release gives it its own cnDetailObjectContext inject the way CnActionButtons has.',
	},
}
