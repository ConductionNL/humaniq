// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.
//
// The leave calendar section of the admin settings (scenario "admin picks the calendar").
//
// @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings

import assert from 'node:assert/strict'
import { test } from 'node:test'
import {
	chosenCalendar,
	emptyLeaveCalendar,
	loadLeaveCalendar,
	normaliseLeaveCalendar,
	saveLeaveCalendar,
} from '../../src/views/settings/leaveCalendar.js'

const URL = '/apps/humaniq/api/settings/leave-calendar'
const VERLOF = { principal: 'principals/users/admin', uri: 'verlof', name: 'Verlof' }

test('nothing configured and nothing answered shows an empty choice', () => {
	assert.deepEqual(normaliseLeaveCalendar(undefined), emptyLeaveCalendar())
	assert.equal(chosenCalendar(emptyLeaveCalendar()), null)
})

test('the configured calendar is the chosen option, and one outside the list is added by its uri', () => {
	const mine = normaliseLeaveCalendar({ principal: VERLOF.principal, uri: 'verlof', options: [VERLOF] })
	assert.deepEqual(chosenCalendar(mine), VERLOF)

	const other = normaliseLeaveCalendar({ principal: 'principals/users/hr', uri: 'hr-verlof', options: [VERLOF] })
	assert.deepEqual(chosenCalendar(other), { principal: 'principals/users/hr', uri: 'hr-verlof', name: 'hr-verlof' })
	assert.equal(other.options.length, 2)
})

test('an option without a name is named by its uri, a malformed one is dropped', () => {
	const setting = normaliseLeaveCalendar({ options: [{ principal: 'p', uri: 'team' }, { uri: 'x' }, null] })
	assert.deepEqual(setting.options, [{ principal: 'p', uri: 'team', name: 'team' }])
})

test('the admin picks a calendar and saves: the principal and uri are sent', async () => {
	const sent = []
	const axios = {
		get: async () => ({ data: { principal: '', uri: '', options: [VERLOF] } }),
		put: async (url, body) => {
			sent.push([url, body])
			return { data: { ...body, options: [VERLOF] } }
		},
	}
	const before = await loadLeaveCalendar(axios, URL)
	assert.equal(chosenCalendar(before), null)

	const after = await saveLeaveCalendar(axios, { url: URL, calendar: before.options[0] })
	assert.deepEqual(sent, [[URL, { principal: 'principals/users/admin', uri: 'verlof' }]])
	assert.deepEqual(chosenCalendar(after), VERLOF)
})

test('saving no calendar clears both values', async () => {
	const sent = []
	const axios = { put: async (url, body) => (sent.push(body), { data: body }) }
	await saveLeaveCalendar(axios, { url: URL, calendar: null })
	assert.deepEqual(sent, [{ principal: '', uri: '' }])
})
