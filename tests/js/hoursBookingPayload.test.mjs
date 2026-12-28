/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The entry a booking becomes: the day shape, the clocked shape only when
 * both ends are there, and a trimmed description only when it has text.
 *
 * @spec openspec/specs/hours-leaf/spec.md#requirement-hours-can-be-added-from-the-surface-that-shows-them
 */

import assert from 'node:assert/strict'
import { test } from 'node:test'

// @nextcloud/event-bus wants a window when it is imported.
globalThis.window = globalThis
const { bookingPayload } = await import('../../src/integrations/hoursApi.js')

const DAY = { domainObjectType: 'humaniq:task', domainObjectRef: 'abc', date: '2026-12-23', hours: 2 }

test('a bare booking is the day shape', () => {
	assert.deepEqual(bookingPayload(DAY), DAY)
})

test('a clocked booking carries its start and end', () => {
	const clocked = { ...DAY, startedAt: '2026-12-23T09:00:00+01:00', endedAt: '2026-12-23T11:00:00+01:00' }
	assert.deepEqual(bookingPayload(clocked), clocked)
})

test('a booking with only one end is the day shape', () => {
	assert.deepEqual(bookingPayload({ ...DAY, startedAt: '2026-12-23T09:00:00+01:00' }), DAY)
	assert.deepEqual(bookingPayload({ ...DAY, endedAt: '2026-12-23T11:00:00+01:00' }), DAY)
})

test('a description is trimmed, and an empty one is left out', () => {
	assert.deepEqual(bookingPayload({ ...DAY, description: '  Review  ' }), { ...DAY, description: 'Review' })
	assert.deepEqual(bookingPayload({ ...DAY, description: '   ' }), DAY)
	assert.deepEqual(bookingPayload({ ...DAY, description: null }), DAY)
})
