/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The `?timer=start` deep link on Mijn uren: start a general timer, or show
 * the one already running, and never start a second.
 *
 * Kept apart from the component so the rule is testable without a browser.
 * The server already refuses a second timer with 409 and hands back the one
 * that runs, so the link is idempotent twice over: it reads before it starts,
 * and a start that loses a race still answers with the running entry.
 */

/**
 * The query key and value that ask Mijn uren to start a general timer.
 *
 * @type {{key: string, value: string}}
 */
export const TIMER_START_QUERY = { key: 'timer', value: 'start' }

/**
 * Whether a route query asks for a general timer to start.
 *
 * @param {object|null|undefined} query The route's query object.
 *
 * @return {boolean}
 *
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-timer-starts-from-a-link
 */
export function asksToStartTimer(query) {
	const value = query?.[TIMER_START_QUERY.key]
	const first = Array.isArray(value) ? value[0] : value

	return first === TIMER_START_QUERY.value
}

/**
 * The query to keep once the deep link is handled: the same query without
 * the timer key, so a reload or a back navigation does not ask again.
 *
 * @param {object|null|undefined} query The route's query object.
 *
 * @return {object}
 *
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-timer-starts-from-a-link
 */
export function queryWithoutTimer(query) {
	const rest = { ...(query ?? {}) }
	delete rest[TIMER_START_QUERY.key]

	return rest
}

/**
 * Resolve the timer Mijn uren shows, starting a general one when the link asks
 * for it and none is running.
 *
 * @param {object} args The inputs.
 * @param {object|null|undefined} args.query The route's query object.
 * @param {() => Promise<object|null>} args.fetchRunning Resolves to the running entry, or null.
 * @param {(type: string, ref: string) => Promise<object>} args.start Starts a timer and answers {status, entry?, error?}.
 *
 * @return {Promise<{entry: object|null, started: boolean, error: string|null}>}
 *
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-timer-starts-from-a-link
 */
export async function resolveTimer({ query, fetchRunning, start }) {
	const running = await fetchRunning()
	if (running !== null && running !== undefined) {
		return { entry: running, started: false, error: null }
	}

	if (asksToStartTimer(query) === false) {
		return { entry: null, started: false, error: null }
	}

	return startOutcome(await start('', ''))
}

/**
 * What a general-timer start means for the bar: the entry the server handed
 * back (started, or the one that already ran), or the error of a refusal.
 *
 * @param {object|null|undefined} result The start answer {status, entry?, error?}.
 *
 * @return {{entry: object|null, started: boolean, error: string|null}}
 *
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-timer-starts-from-a-link
 */
function startOutcome(result) {
	const entry = result?.entry ?? null
	if (entry !== null) {
		return { entry, started: result.status === 'running', error: null }
	}

	return { entry: null, started: false, error: result?.error ?? null }
}
