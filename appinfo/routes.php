<?php
// SPDX-License-Identifier: EUPL-1.2

declare(strict_types=1);

/*
 * Humaniq routes. The app is OpenRegister-backed: the Timesheet/Expense pages are
 * declarative manifest pages that read and write the humaniq register directly via
 * the @conduction/nextcloud-vue object store, so there are no domain CRUD
 * routes here — only the SPA shell + the bundled-manifest endpoint (ADR-024 §4).
 */

// Every unversioned API route is also served under /api/v1/; see ApiPathAliases.
return \OCA\Humaniq\Middleware\Support\ApiPathAliases::withVersionedAliases([
    'routes' => [
        // The OpenAPI document of humaniq's own API, public, served under /api/v1/ too.
        ['name' => 'openApi#show', 'url' => '/api/openapi.json', 'verb' => 'GET'],
        // SPA shell — boots the Vue manifest renderer.
        // First-time setup wizard (ADR-042) - the standard CnSetupWizard contract.
        ['name' => 'setup#status',    'url' => '/api/setup/status',            'verb' => 'GET'],
        ['name' => 'setup#saveConfig', 'url' => '/api/setup/config',            'verb' => 'POST'],
        ['name' => 'setup#runAction', 'url' => '/api/setup/action/{actionId}', 'verb' => 'POST', 'requirements' => ['actionId' => '[a-z0-9\\-]+']],
        // allowed-expense-categories: which categories employees may claim (read: signed-in users, save: admin).
        ['name' => 'expenseCategory#index', 'url' => '/api/expense-categories', 'verb' => 'GET'],
        ['name' => 'expenseCategory#update', 'url' => '/api/expense-categories', 'verb' => 'PUT'],
        // sign-in-and-hosting-are-the-platforms: the Inloggen admin section reads and saves Nextcloud's own sign-in settings (admin only).
        // feature-toggle-surface: OpenRegister's settings plane for humaniq, read and saved by CnFeatureToggles (update is admin only).
        ['name' => 'settings#index', 'url' => '/api/settings', 'verb' => 'GET'],
        ['name' => 'settings#update', 'url' => '/api/settings', 'verb' => 'PUT'],
        // Per-user preferences (column layouts, saved-view menu, dashboard layouts), read and written by nextcloud-vue.
        ['name' => 'preferences#getPreference', 'url' => '/api/preferences/{key}', 'verb' => 'GET'],
        ['name' => 'preferences#setPreference', 'url' => '/api/preferences/{key}', 'verb' => 'PUT'],
        ['name' => 'signInSettings#show', 'url' => '/api/settings/sign-in', 'verb' => 'GET'],
        ['name' => 'signInSettings#update', 'url' => '/api/settings/sign-in', 'verb' => 'PUT'],
        // leave-calendar-nc: the admin settings pick the calendar approved leave is written to (admin only).
        ['name' => 'leaveCalendarSettings#show', 'url' => '/api/settings/leave-calendar', 'verb' => 'GET'],
        ['name' => 'leaveCalendarSettings#update', 'url' => '/api/settings/leave-calendar', 'verb' => 'PUT'],
        ['name' => 'page#index',    'url' => '/',             'verb' => 'GET'],
        // ADR-024 §4 — manifest endpoint (bundled blob).
        ['name' => 'page#manifest', 'url' => '/api/manifest', 'verb' => 'GET'],
        // humaniq-docudesk-documents — guarded trigger for the EmploymentContractDetail
        // "Genereer arbeidsovereenkomst" manifest api-call action (design.md D7).
        ['name' => 'document#generate', 'url' => '/api/documents/generate', 'verb' => 'POST'],
        // payroll-annual-statement-action: queue a finished year's annual statements (HR or payroll).
        ['name' => 'annualStatementBatch#queueJaaropgaven', 'url' => '/api/documents/jaaropgaven', 'verb' => 'POST'],
        // matrix-rows-without-a-requirement REQ-TA-008: the caller clocks in and out from My attendance.
        ['name' => 'attendanceClock#clockIn', 'url' => '/api/attendance/clock-in', 'verb' => 'POST'],
        ['name' => 'attendanceClock#clockOut', 'url' => '/api/attendance/clock-out', 'verb' => 'POST'],
        ['name' => 'attendanceClock#close', 'url' => '/api/attendance/{id}/close', 'verb' => 'POST'],
        // day-timeline REQ-DTL-003: the caller's own day timeline; no user parameter, no admin path.
        ['name' => 'dayTimeline#timeline', 'url' => '/api/my-day/timeline', 'verb' => 'GET'],
        // close-day-page REQ-DTL-CD-004: the caller's own close-day rows and discards; no user parameter, no admin path.
        ['name' => 'closeDay#rows',    'url' => '/api/my-day/close',         'verb' => 'GET'],
        ['name' => 'closeDay#discard', 'url' => '/api/my-day/close/discard', 'verb' => 'POST'],
        ['name' => 'closeDay#answer',  'url' => '/api/my-day/close/answer',  'verb' => 'POST'],
        // matrix-rows-without-a-requirement REQ-TA-007: who is present, late or away today.
        ['name' => 'attendanceClock#today', 'url' => '/api/attendance/today', 'verb' => 'GET'],
        // matrix-rows-without-a-requirement REQ-RULE-010: the Compliance check page's audit.
        ['name' => 'complianceCheck#check', 'url' => '/api/compliance/check', 'verb' => 'GET'],
        // people-esign-hr-documents: send a generated HR document for signature (HR or admin).
        ['name' => 'documentSigning#requestSignature', 'url' => '/api/documents/{id}/request-signature', 'verb' => 'POST'],
        // reporting-pay-transparency: the gender pay gap report (HR and accountants), and its CSV.
        ['name' => 'payTransparency#report', 'url' => '/api/reports/pay-transparency', 'verb' => 'GET'],
        ['name' => 'payTransparency#export', 'url' => '/api/reports/pay-transparency/export', 'verb' => 'POST'],
        // payroll-core-engine — guarded trigger for the PayrollRunDetail
        // "(Her)berekenen" manifest api-call action (design.md D6).
        ['name' => 'payroll#calculate', 'url' => '/api/payroll/calculate', 'verb' => 'POST'],
        ['name' => 'payrollCheck#check', 'url' => '/api/payroll/check', 'verb' => 'POST'],
        ['name' => 'payrollHandoff#compile', 'url' => '/api/payroll/handoffs/compile', 'verb' => 'POST'],
        ['name' => 'payrollHandoff#checkIntake', 'url' => '/api/payroll/handoffs/check-intake', 'verb' => 'POST'],
        ['name' => 'thirdPartyReport#assemble', 'url' => '/api/third-party/reports/assemble', 'verb' => 'POST'],
        ['name' => 'thirdPartyReport#statements', 'url' => '/api/third-party/reports/{reportId}/statements', 'verb' => 'POST'],
        ['name' => 'loonaangifteMessage#render', 'url' => '/api/loonaangifte/filings/{filingId}/message', 'verb' => 'POST'],
        ['name' => 'loonaangifteMessage#correction', 'url' => '/api/loonaangifte/filings/{filingId}/correction', 'verb' => 'POST'],
        // payroll-mutation-reports — guarded, admin/HR-only trigger for the
        // PayrollRunDetail "Mutatieoverzicht" manifest api-call action
        // (design.md D6).
        ['name' => 'payroll#mutations', 'url' => '/api/payroll/mutations', 'verb' => 'POST'],
        // proforma-payslip — persist-nothing "Simuleer loonstrook" pro-forma
        // simulation, RBAC-gated capability probe (design.md D4).
        ['name' => 'payroll#proforma', 'url' => '/api/payroll/proforma', 'verb' => 'POST'],
        // single-person-modes — self-service, read-only gebruikelijkloon
        // status for the caller's own DGA record (design.md D5): resolve-first
        // then 404 (no own Employee / not a DGA collapse to the same status),
        // reuses NlDgaChecks' predicate, persists nothing. BEFORE the SPA
        // catch-all per REQ-SPM-006.
        ['name' => 'payroll#dgaStatus', 'url' => '/api/payroll/dga-status', 'verb' => 'GET'],
        // retro-adjustments — guarded "Herrekenen" trigger for the
        // PayrollAdjustmentDetail manifest api-call action (design.md D8).
        ['name' => 'payroll#adjust', 'url' => '/api/payroll/adjust', 'verb' => 'POST'],
        // wkr-administration — guarded, admin/HR-only trigger for the
        // WkrAssessmentDetail "Beoordelen" manifest api-call action
        // (design.md D6).
        ['name' => 'payroll#wkrAssess', 'url' => '/api/payroll/wkr-assess', 'verb' => 'POST'],
        // jurisdiction-packs — admin-only pack upload. ONE endpoint, no CRUD
        // (ADR-022). Every blocking gate lives in PackValidator (design.md
        // D11); this route adds only the admin check.
        ['name' => 'jurisdictionPack#upload', 'url' => '/api/payroll/packs', 'verb' => 'POST'],
        // payroll-pack-and-cao-updates REQ-PKU-001/002/003: the packs list, the year check and withdrawing a pack.
        ['name' => 'jurisdictionPack#index', 'url' => '/api/payroll/packs', 'verb' => 'GET'],
        ['name' => 'jurisdictionPack#resolution', 'url' => '/api/payroll/packs/resolution', 'verb' => 'GET'],
        ['name' => 'jurisdictionPack#deactivate', 'url' => '/api/payroll/packs/{id}/deactivate', 'verb' => 'POST'],
        // rostering — guarded trigger for the RosterDetail "ATW-controle"
        // manifest api-call action (design.md D5).
        ['name' => 'roster#check', 'url' => '/api/roster/check', 'verb' => 'POST'],
        // agenda-rostering-and-resource-booking (pln-leave-in-roster): who on a roster is planned while away
        ['name' => 'roster#leave', 'url' => '/api/roster/{rosterId}/leave', 'verb' => 'GET'],
        // leave-against-a-department-schedule — one org unit's leave over a
        // period, composed on read (REQ-LVM-S01), and the coverage warning an
        // approver is shown before approving (REQ-LVM-S02). Reads only: the
        // transitions stay the ones LeaveRequest already declares.
        ['name' => 'leaveSchedule#schedule', 'url' => '/api/leave/schedule', 'verb' => 'GET'],
        ['name' => 'leaveSchedule#coverage', 'url' => '/api/leave/coverage', 'verb' => 'GET'],
        // people-formation-positions REQ-FRM-002: occupancy of a unit's formation places, computed on read.
        ['name' => 'formation#occupancy', 'url' => '/api/formation/occupancy', 'verb' => 'GET'],
        // reporting-personnel-budget-and-scenarios D3/D4: a scenario's budget and two scenarios against the baseline (HR and accountants only).
        ['name' => 'formationBudget#budget', 'url' => '/api/formation/budget', 'verb' => 'GET'],
        ['name' => 'formationBudget#compare', 'url' => '/api/formation/compare', 'verb' => 'GET'],
        // people-employment-history REQ-EHI-001/003: one employee's history and concurrent employments, composed on read.
        ['name' => 'employeeHistory#history', 'url' => '/api/employees/{id}/history', 'verb' => 'GET'],
        // people-dossier-completeness REQ-DCP-002: one personnel file's completeness, and every readable file with a gap.
        ['name' => 'dossier#status', 'url' => '/api/employees/{id}/dossier-status', 'verb' => 'GET'],
        // people-flex-contract-rules: the fixed-term chain of a contract, and the on-call average hours (HR).
        ['name' => 'flexContract#onCallAverages', 'url' => '/api/contracts/on-call-averages', 'verb' => 'GET'],
        ['name' => 'flexContract#chain', 'url' => '/api/contracts/{id}/chain', 'verb' => 'GET'],
        // education-staff-deployment-and-count D3: every teacher's deployment plan for one school and school year.
        ['name' => 'deployment#orgUnit', 'url' => '/api/deployment/org-units/{id}', 'verb' => 'GET'],
        ['name' => 'deployment#iptoExport', 'url' => '/api/deployment/ipto-export', 'verb' => 'POST'],
        // people-org-chart-view: the organisation chart of the caller's administration on a date.
        ['name' => 'orgChart#chart', 'url' => '/api/org/chart', 'verb' => 'GET'],
        ['name' => 'dossier#incomplete', 'url' => '/api/dossier/incomplete', 'verb' => 'GET'],
        // self-service-approvals-inbox REQ-API-001/002: the caller's approvals inbox, open or decided.
        ['name' => 'approvals#index', 'url' => '/api/approvals', 'verb' => 'GET'],
        // hiring-offboarding-completion REQ-OFC-001/003/004: the leavers' reasons, revoke access, calculate the transition payment.
        ['name' => 'offboarding#exitReasons', 'url' => '/api/offboarding/exit-reasons', 'verb' => 'GET'],
        ['name' => 'offboarding#revokeAccess', 'url' => '/api/offboarding/{id}/revoke-access', 'verb' => 'POST'],
        ['name' => 'offboarding#transitionPayment', 'url' => '/api/offboarding/{id}/transition-payment', 'verb' => 'POST'],
        // hiring-candidate-assessment REQ-CAS-001/002: the average score per criterion and the ranked vacancy matches.
        ['name' => 'recruiting#evaluationSummary', 'url' => '/api/applications/{id}/evaluation-summary', 'verb' => 'GET'],
        // hiring-cv-profile-extraction REQ-CAS-004: fill an empty profile from the CV through filinq.
        ['name' => 'applicationCv#readCv', 'url' => '/api/applications/{id}/read-cv', 'verb' => 'POST'],
        // hiring-document-to-employee REQ-HTE-003: read the case's documents through filinq; make the contract from a read contract.
        ['name' => 'onboardingDocument#readDocument', 'url' => '/api/onboarding/{id}/read-document', 'verb' => 'POST'],
        ['name' => 'onboardingDocument#contractFromDocument', 'url' => '/api/onboarding/{id}/contract-from-document', 'verb' => 'POST'],
        ['name' => 'recruiting#matches', 'url' => '/api/vacancies/{id}/matches', 'verb' => 'GET'],
        ['name' => 'hire#matches', 'url' => '/api/applications/{id}/hire-matches', 'verb' => 'GET'],
        ['name' => 'hire#hire', 'url' => '/api/applications/{id}/hire', 'verb' => 'POST'],
        // self-service-announcements-and-digest REQ-AND-001/002: the caller's announcements, their confirmation, and HR's overview.
        ['name' => 'announcement#mine', 'url' => '/api/announcements/mine', 'verb' => 'GET'],
        ['name' => 'announcement#confirmations', 'url' => '/api/announcements/confirmations', 'verb' => 'GET'],
        ['name' => 'announcement#confirm', 'url' => '/api/announcements/{announcementId}/confirm', 'verb' => 'POST'],
        ['name' => 'employeeHistory#employments', 'url' => '/api/employees/{id}/employments', 'verb' => 'GET'],
        // talent-training-and-lms REQ-TRN-002: the people feed a learning platform reads, filtered by the caller's RBAC.
        ['name' => 'learning#people', 'url' => '/api/learning/people', 'verb' => 'GET'],
        // agenda-rostering-and-resource-booking — the agenda for one subject
        // (REQ-AGD-001), who is free in a window and for how many hours
        // (REQ-AGD-002), and planned against contracted forward from a date
        // (REQ-ROST-C03). Reads only: every planning object is written through
        // OpenRegister's own object API.
        ['name' => 'agenda#agenda', 'url' => '/api/agenda', 'verb' => 'GET'],
        ['name' => 'agenda#availability', 'url' => '/api/availability', 'verb' => 'GET'],
        ['name' => 'agenda#capacity', 'url' => '/api/capacity', 'verb' => 'GET'],
        // comp-cycles — guarded trigger for the CompAdjustmentDetail
        // "Effectueren" manifest api-call action (design.md D6).
        ['name' => 'comp#effectuate', 'url' => '/api/comp/effectuate', 'verb' => 'POST'],
        // comp-collective-raise-and-step-increase D8: propose, approve and effectuate a whole cycle.
        ['name' => 'compCycle#proposeCollective', 'url' => '/api/comp/cycles/propose', 'verb' => 'POST'],
        ['name' => 'compCycle#approveCycle', 'url' => '/api/comp/cycles/approve', 'verb' => 'POST'],
        ['name' => 'compCycle#effectuateCycle', 'url' => '/api/comp/cycles/effectuate', 'verb' => 'POST'],
        // matrix-rows-without-a-requirement REQ-COMP-009: the cycle's raises against its budget.
        ['name' => 'compCycle#budget', 'url' => '/api/comp/cycles/budget', 'verb' => 'GET'],
        // absence-deadlines-and-signals D3: the 42-week notification to UWV, generated from the case.
        ['name' => 'uwvNotification#generate', 'url' => '/api/sick-leave/{id}/uwv-notification', 'verb' => 'POST'],
        // multi-administratie — guarded per-user active-administration
        // selection + context for the switcher (design.md D4/D5). BEFORE the
        // SPA catch-all per REQ-MULTI-003.
        ['name' => 'administration#setActive', 'url' => '/api/administration/active', 'verb' => 'POST'],
        ['name' => 'administration#context', 'url' => '/api/administration/context', 'verb' => 'GET'],
        // leave-buy-sell — guarded "Verrekenen" trigger for the
        // LeaveTransactionDetail manifest api-call action (design.md D4/D6):
        // settle is deliberately NOT a bare lifecycleActions button. BEFORE
        // the SPA catch-all per REQ-BUYSELL-004.
        ['name' => 'leave#settle', 'url' => '/api/leave/settle', 'verb' => 'POST'],
        ['name' => 'leaveCost#cost', 'url' => '/api/leave/requests/{id}/cost', 'verb' => 'GET'],
        ['name' => 'monthlyHours#monthly', 'url' => '/api/hours/monthly', 'verb' => 'GET'],
        // loonbeslag — guarded, admin/HR-only activate/settle/withdraw
        // triggers for the LoonbeslagDetail manifest api-call actions
        // (design.md D5/D6): Loonbeslag.status carries no
        // x-openregister-lifecycle map. BEFORE the SPA catch-all.
        ['name' => 'loonbeslag#activate', 'url' => '/api/loonbeslag/activate', 'verb' => 'POST'],
        ['name' => 'loonbeslag#settle', 'url' => '/api/loonbeslag/settle', 'verb' => 'POST'],
        ['name' => 'loonbeslag#withdraw', 'url' => '/api/loonbeslag/withdraw', 'verb' => 'POST'],
        // avg-dsr — guarded, admin-only AVG data-subject-rights endpoints
        // (design.md D3): export (Art 15/20), erase preview (mandatory,
        // zero-write) + confirm (retention-guarded, REQ-DSR-005/-006), and
        // rectify (Art 16, no retention guard). BEFORE the SPA catch-all.
        ['name' => 'avgDsr#export', 'url' => '/api/dsr/export', 'verb' => 'POST'],
        ['name' => 'avgDsr#erasePreview', 'url' => '/api/dsr/erase-preview', 'verb' => 'POST'],
        ['name' => 'avgDsr#eraseConfirm', 'url' => '/api/dsr/erase-confirm', 'verb' => 'POST'],
        ['name' => 'avgDsr#rectify', 'url' => '/api/dsr/rectify', 'verb' => 'POST'],
        // receipt-ocr — guarded trigger for the ExpenseDetail "Extract
        // receipt data" manifest api-call action (design.md D7): resolve-first
        // RBAC (ObjectService::find under ambient RBAC) then an explicit
        // admin-or-owner ownership check.
        ['name' => 'expense#extractReceipt', 'url' => '/api/expenses/extract-receipt', 'verb' => 'POST'],
        // matrix-rows-without-a-requirement REQ-RCPT-008: the VAT to reclaim per month.
        ['name' => 'expenseVat#overview', 'url' => '/api/expenses/vat', 'verb' => 'GET'],
        // offer-esign — guarded, admin/HR-only trigger for the
        // ApplicationDetail "request-offer-signature" manifest api-call
        // action (design.md D8): resolve-first RBAC (ObjectService::find
        // under ambient RBAC) + aanbod-stage guard BEFORE any docudesk call.
        ['name' => 'offer#requestSignature', 'url' => '/api/offer/request-signature', 'verb' => 'POST'],
        // interview-scheduling — guarded, admin/HR-only trigger for the
        // InterviewDetail "Sync naar agenda" manifest api-call action
        // (design.md D6): resolve-first RBAC (ObjectService::find under
        // ambient RBAC) BEFORE any calendar write.
        ['name' => 'interview#sync', 'url' => '/api/interviews/sync', 'verb' => 'POST'],
        // employer-cost-rate — the humaniq half of ADR-081's
        // `hourlyCost = wageCost + Σ additions`. Read-only and derived: a rate
        // is computed from the contract on every call rather than stored, so
        // there is no second copy to go stale when a contract or CLA changes.
        // POST rather than GET because the caller SENDS its own additions
        // (Shillinq's ledger-derived overhead/equipment) in the body; nothing
        // is written. Resolve-first RBAC (ObjectService::find under ambient
        // RBAC) BEFORE any salary-derived figure is produced — ADR-005 Rule 3.
        ['name' => 'employerCostRate#show', 'url' => '/api/employees/cost-rate', 'verb' => 'POST'],
        // humaniq-dashboard-steering-indicators — guarded read-only analytics
        // for the Dashboard's five trend widgets + Obligations list
        // (design.md D3/D4): both actions resolve the caller's active
        // administration server-side and require an hr/accountant
        // AdministrationAccess role — no administrationId request
        // parameter is ever read. BEFORE the SPA catch-all.
        ['name' => 'analytics#trends', 'url' => '/api/analytics/trends', 'verb' => 'GET'],
        ['name' => 'analytics#obligations', 'url' => '/api/analytics/obligations', 'verb' => 'GET'],
        // matrix-rows-without-a-requirement REQ-DSI-010: the billable share per team and per person.
        ['name' => 'analytics#billableShare', 'url' => '/api/analytics/billable-share', 'verb' => 'GET'],
        ['name' => 'analytics#billableSharePeople', 'url' => '/api/analytics/billable-share/people', 'verb' => 'GET'],
        // department-figures: units side by side (HR/accountant), the caller's own units, and one unit.
        ['name' => 'departmentFigures#units', 'url' => '/api/analytics/units', 'verb' => 'GET'],
        ['name' => 'departmentFigures#myUnits', 'url' => '/api/analytics/my-units', 'verb' => 'GET'],
        ['name' => 'departmentFigures#unitFigures', 'url' => '/api/analytics/unit-figures', 'verb' => 'GET'],
        // expenses-travel-calculation: a commuting distance from the route planner, and the yearly mobility figures.
        ['name' => 'travel#routeDistance', 'url' => '/api/travel/route-distance', 'verb' => 'POST'],
        // people-register-prefill: fill a company car from the RDW and an employee from the BRP (HR or admin).
        ['name' => 'registerPrefill#brpAvailable', 'url' => '/api/prefill/brp-available', 'verb' => 'GET'],
        ['name' => 'registerPrefill#vehicle', 'url' => '/api/prefill/vehicle/{assetId}', 'verb' => 'POST'],
        ['name' => 'registerPrefill#employee', 'url' => '/api/prefill/employee/{employeeId}', 'verb' => 'POST'],
        ['name' => 'travel#wpmReport', 'url' => '/api/travel/wpm-report', 'verb' => 'POST'],
        // hours-leaf-for-any-object — the three timer endpoints behind the hours
        // leaf. ONE constraint, no CRUD (ADR-022): entries are read and written
        // declaratively through OpenRegister's object API everywhere else, and
        // the only thing that cannot be expressed that way is "one running timer
        // per user", which spans rows the caller does not send. None of the
        // three accepts an entry id, so every one resolves from the caller and
        // there is no reference to tamper with. BEFORE the SPA catch-all.
        // estimate-spent-and-remaining-on-an-hours-leaf REQ-HL-EST-002: the
        // derived figures behind the KPI tile. A read, and the remainder it
        // answers is computed here rather than stored anywhere.
        ['name' => 'timeEntry#estimate',   'url' => '/api/time-entries/estimate',    'verb' => 'GET'],
        // time-entries-summary: the caller's own hours of one day, for a host
        // app's day overview (dossiq's Close out your day). Caller-scoped, no user parameter.
        ['name' => 'timeEntry#summary',    'url' => '/api/time-entries/summary',     'verb' => 'GET'],
        // hours-per-person-week: the week's hours on one object, per person, as far as the caller may see them.
        ['name' => 'objectHours#week',     'url' => '/api/time-entries/week',        'verb' => 'GET'],
        // general-timer-without-object: the case, ticket or project an entry without an object is linked to when booked.
        ['name' => 'hostObjectSearch#search', 'url' => '/api/time-entries/host-objects', 'verb' => 'GET'],
        // time-non-project-activities D2/D3: one timesheet's week view (booked entries, leave and sickness lines, totals per kind), for a caller who may read that timesheet.
        ['name' => 'timesheetWeek#week',   'url' => '/api/timesheets/week',          'verb' => 'GET'],
        ['name' => 'timeEntry#timer',      'url' => '/api/time-entries/timer',       'verb' => 'GET'],
        ['name' => 'timeEntry#startTimer', 'url' => '/api/time-entries/timer/start', 'verb' => 'POST'],
        ['name' => 'timeEntry#stopTimer',  'url' => '/api/time-entries/timer/stop',  'verb' => 'POST'],
        // talent-engagement-surveys: open (HR), answer (the invited employee), results (HR), design D1-D3.
        ['name' => 'survey#open', 'url' => '/api/surveys/{id}/open', 'verb' => 'POST'],
        ['name' => 'survey#respond', 'url' => '/api/surveys/{id}/responses', 'verb' => 'POST'],
        ['name' => 'survey#results', 'url' => '/api/surveys/results', 'verb' => 'GET'],
        // SPA catch-all — Vue history mode; specific routes MUST precede this.
        // self-service-mobile (design.md D1): the web manifest and service worker of the
        // installable Mijn HR. Public static assets, declared before the catch-all.
        // configuration-store D1: the Marketplace page and the setup wizard's Sjablonen
        // step read and install configuration sets through OpenRegister's store plane.
        // The controller is OpenRegister's, bound under this app's namespace in
        // Application::register(); humaniq holds no store code of its own.
        ['name' => 'store#search',  'url' => '/api/store/items', 'verb' => 'GET'],
        ['name' => 'store#install', 'url' => '/api/store/items/{slug}/install', 'verb' => 'POST', 'requirements' => ['slug' => '[a-z0-9][a-z0-9-]*[a-z0-9]']],
        ['name' => 'pwa#manifest',      'url' => '/manifest.webmanifest', 'verb' => 'GET'],
        ['name' => 'pwa#serviceWorker', 'url' => '/service-worker.js',    'verb' => 'GET'],
        ['name' => 'page#catchAll', 'url' => '/{path}', 'verb' => 'GET', 'requirements' => ['path' => '.+'], 'defaults' => ['path' => '']],
    ],
]);
