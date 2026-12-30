/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The `?timer=start` deep link on Mijn uren starts a general timer once: it
 * shows a running timer instead of starting a second, starts nothing without
 * the query, and drops the query so a reload asks nothing.
 *
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-timer-starts-from-a-link
 */

import assert from 'node:assert/strict'
import { test } from 'node:test'
import { asksToStartTimer, queryWithoutTimer, resolveTimer } from '../../src/utils/generalTimerDeepLink.js'

/**
 * A start double that records its calls and answers like the server.
 *
 * @param {object} answer The server's answer.
 *
 * @return {{calls: Array, start: Function}}
 */
function recordingStart(answer) {
	const calls = []

	return {
		calls,
		start: async (type, ref) => {
			calls.push([type, ref])

			return answer
		},
	}
}

test('only timer=start asks for a timer', () => {
	assert.equal(asksToStartTimer({ timer: 'start' }), true)
	assert.equal(asksToStartTimer({ timer: ['start', 'x'] }), true)
	assert.equal(asksToStartTimer({ timer: 'stop' }), false)
	assert.equal(asksToStartTimer({}), false)
	assert.equal(asksToStartTimer(undefined), false)
})

test('the handled query keeps everything but the timer key', () => {
	assert.deepEqual(queryWithoutTimer({ timer: 'start', page: '2' }), { page: '2' })
	assert.deepEqual(queryWithoutTimer(null), {})
})

test('the link starts a general timer when none runs', async () => {
	const { calls, start } = recordingStart({ status: 'running', entry: { id: 'general-1' } })

	const result = await resolveTimer({ query: { timer: 'start' }, fetchRunning: async () => null, start })

	assert.deepEqual(calls, [['', '']], 'A general timer sends neither half of the object reference.')
	assert.equal(result.entry.id, 'general-1')
	assert.equal(result.started, true)
})

test('the link shows a running timer and starts no second one', async () => {
	const { calls, start } = recordingStart({ status: 'running', entry: { id: 'never' } })

	const result = await resolveTimer({ query: { timer: 'start' }, fetchRunning: async () => ({ id: 'running-1' }), start })

	assert.deepEqual(calls, [])
	assert.equal(result.entry.id, 'running-1')
	assert.equal(result.started, false)
})

test('a start that loses the race shows the timer the server hands back', async () => {
	const { start } = recordingStart({ status: 'already-running', entry: { id: 'other-tab' } })

	const result = await resolveTimer({ query: { timer: 'start' }, fetchRunning: async () => null, start })

	assert.equal(result.entry.id, 'other-tab')
	assert.equal(result.started, false)
})

test('without the link nothing starts', async () => {
	const { calls, start } = recordingStart({ status: 'running', entry: { id: 'never' } })

	const result = await resolveTimer({ query: {}, fetchRunning: async () => null, start })

	assert.deepEqual(calls, [])
	assert.equal(result.entry, null)
})

test('a refused start reports its error', async () => {
	const { start } = recordingStart({ status: 'invalid', error: 'nee' })

	const result = await resolveTimer({ query: { timer: 'start' }, fetchRunning: async () => null, start })

	assert.equal(result.entry, null)
	assert.equal(result.error, 'nee')
})
