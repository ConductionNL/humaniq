/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin page splits into the tabs of board HuSettings (hydra
 * admin-settings-tabs): General with the version card and sign-in, then
 * Roles and rights, Expense categories and Audit trail. Only the open tab is
 * mounted, the open tab is in the fragment, and every section the page had
 * sits in the panel of its tab.
 *
 * @spec openspec/specs/admin-settings/spec.md#requirement-the-admin-page-splits-into-tabs
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'
import { ADMIN_TAB_IDS, adminTabs } from '../../src/views/settings/adminTabs.js'

const ROOT = fileURLToPath(new URL('../../', import.meta.url))
const PAGE = readFileSync(`${ROOT}src/views/settings/AdminSettings.vue`, 'utf8')
const TEMPLATE = PAGE.slice(0, PAGE.indexOf('</CnAdminSettingsShell>'))
const t = (app, text) => `${app}:${text}`

/**
 * The section names in a piece of the template.
 *
 * @param {string} source A piece of the template.
 * @return {string[]} The names, in order.
 */
function sectionNames(source) {
	return [...source.matchAll(/<CnSettingsSection\s+:name="t\('humaniq', '([^']+)'\)"/g)].map((match) => match[1])
}

/**
 * The template of one tab's panel; General is the default slot.
 *
 * @param {string} id A tab id.
 * @return {string} The panel's template.
 */
function panel(id) {
	if (id === 'general') {
		return TEMPLATE.slice(TEMPLATE.indexOf('tabInFragment>'), TEMPLATE.indexOf('<template #tab-'))
	}
	const open = `<template #tab-${id}>`
	const start = TEMPLATE.indexOf(open)
	assert.ok(start > -1, `slot tab-${id}`)
	return TEMPLATE.slice(start, TEMPLATE.indexOf('\n\t\t\t</template>', start))
}

test('the strip draws General, Roles and rights, Expense categories and Audit trail', () => {
	assert.deepEqual(adminTabs(t), [
		{ id: 'general', label: 'humaniq:General' },
		{ id: 'roles', label: 'humaniq:Roles and rights' },
		{ id: 'expenses', label: 'humaniq:Expense categories' },
		{ id: 'audit', label: 'humaniq:Audit trail' },
	])
	assert.deepEqual(adminTabs(t).map((tab) => tab.id), [...ADMIN_TAB_IDS])
})

test('the shell shows the version card, underlines the strip, mounts only the open tab and keeps it in the fragment', () => {
	const shell = TEMPLATE.slice(TEMPLATE.indexOf('<CnAdminSettingsShell'), TEMPLATE.indexOf('tabInFragment>') + 'tabInFragment>'.length)
	assert.match(shell, /look="board"/)
	assert.match(shell, /:tabs="adminTabs"/)
	assert.match(shell, /tabsVariant="underline"/)
	assert.match(shell, /\blazyTabs\b/)
	assert.doesNotMatch(shell, /showVersionCard/)
})

test('every section sits in the panel of its tab', () => {
	assert.deepEqual(sectionNames(panel('general')), ['Sign-in', 'Modules'])
	assert.deepEqual(sectionNames(panel('roles')), ['Roles and rights'])
	assert.deepEqual(sectionNames(panel('expenses')), ['Expense categories'])
	assert.deepEqual(sectionNames(panel('audit')), ['Audit trail'])
	assert.equal(sectionNames(TEMPLATE).length, 5)
})

test('the Modules section on General mounts the feature toggles for humaniq', () => {
	const general = panel('general')
	const modules = general.slice(general.indexOf("t('humaniq', 'Modules')"))
	assert.match(modules, /data-testid="humaniq-admin-modules"/)
	assert.match(modules, /<CnFeatureToggles\s+appId="humaniq"\s*\/>/)
	assert.match(PAGE, /import \{[^}]*\bCnFeatureToggles\b[^}]*\} from '@conduction\/nextcloud-vue'/)
	assert.match(PAGE, /components: \{[^}]*\bCnFeatureToggles,/s)
})

test('the General tab mounts the Leave calendar section, which picks a calendar with a labelled select', () => {
	const general = panel('general')
	assert.match(general, /<LeaveCalendarSection \/>/)
	assert.ok(general.indexOf('<LeaveCalendarSection') < general.indexOf("t('humaniq', 'Modules')"), 'it stands above Modules')
	const section = readFileSync(`${ROOT}src/views/settings/LeaveCalendarSection.vue`, 'utf8')
	assert.match(section, /data-testid="humaniq-admin-leave-calendar"/)
	assert.match(section, /<NcSelect v-model="choice"[^>]*:inputLabel="t\('humaniq', 'Calendar for leave'\)"/s)
	assert.match(section, /@click="save"/)
	assert.match(section, /generateUrl\('\/apps\/humaniq\/api\/settings\/leave-calendar'\)/)
})

test('there is no slot for a tab the strip does not draw', () => {
	const slots = [...TEMPLATE.matchAll(/<template #tab-([a-z-]+)>/g)].map((match) => match[1])
	assert.deepEqual(slots, ADMIN_TAB_IDS.slice(1))
})
