/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The reads and writes behind the hours leaf, in one place.
 *
 * The widget and the booking dialog both talk to the same two things: humaniq's
 * `TimeEntry` rows through OpenRegister's object API (ADR-022, so humaniq serves
 * no CRUD of its own), and the three timer endpoints, which exist only because
 * "one running timer per user" spans rows the caller does not send.
 *
 * Sharing this module is what keeps the two surfaces agreeing on the register
 * slug, the schema name and the shape of a filter. When they each carried their
 * own copy, a total and the rows behind it could be read from two different
 * places and nothing would say so.
 */

import axios from '@nextcloud/axios'
import { generateUrl } from '@nextcloud/router'

/**
 * humaniq's own OpenRegister register slug.
 *
 * The host object lives in the CONSUMING app's register; the hours do not. This
 * is deliberately not derived from the widget's `register` prop, which names the
 * host's.
 *
 * @type {string}
 */
export const HOURS_REGISTER = 'humaniq'

/**
 * The schema every booking and every running timer is a row of.
 *
 * @type {string}
 */
export const TIME_ENTRY_SCHEMA = 'TimeEntry'

/**
 * The `origin` value marking an entry as a running timer.
 *
 * Equal to `RunningTimerService::ORIGIN_TIMER` and to the enum member on the
 * schema. The server decides what a timer is; this constant only lets the client
 * recognise one it is handed.
 *
 * @type {string}
 */
export const ORIGIN_TIMER = 'timer'

/**
 * Read the estimate summary for one host object: estimated, spent and
 * remaining, in total and per role.
 *
 * Asked of humaniq rather than derived in the browser, because the remainder is
 * the same number an enforced ceiling is applied against on the server. Two
 * derivations of one figure drift, and the one a reader sees would be the one
 * that is wrong (REQ-HL-EST-002).
 *
 * @param {string} domainObjectType The `<app>:<schema>` literal of the host object.
 * @param {string} domainObjectRef  The host object's uuid.
 *
 * @return {Promise<object|null>} The summary, or null when there is nothing to ask about.
 *
 * @throws {Error} When humaniq refuses or cannot answer.
 */
export async function fetchEstimate(domainObjectType, domainObjectRef) {
	if (!domainObjectType || !domainObjectRef) {
		return null
	}

	const url = generateUrl(
		'/apps/humaniq/api/time-entries/estimate?domainObjectType={domainObjectType}&domainObjectRef={domainObjectRef}',
		{ domainObjectType, domainObjectRef },
	)

	const response = await fetch(url, { headers: { 'OCS-APIRequest': 'true' } })
	if (!response.ok) {
		throw new Error(`estimate request failed: ${response.status}`)
	}

	return await response.json()
}

/**
 * Read every time entry booked against one host object.
 *
 * Asks for the entries rather than for a total, because the tile shows two
 * figures, the object's and the caller's own, and a second request for the
 * second figure would let the two disagree.
 *
 * @param {string} domainObjectType The `<app>:<schema>` literal of the host object.
 * @param {string} domainObjectRef  The host object's uuid.
 *
 * @return {Promise<object[]>} The entries, newest first is not guaranteed.
 *
 * @spec openspec/specs/hours-leaf/spec.md#requirement-the-hours-surface-lists-the-week-per-person
 */
export async function fetchEntries(domainObjectType, domainObjectRef) {
	// BARE property names, not `filter[...]`. Measured against a live instance,
	// same register, same schema, 9 rows in total:
	//
	//   ?origin=migration          -> 1 row
	//   ?filter[origin]=migration  -> 0 rows
	//   ?origin=manual             -> 8 rows   (8 + 1 = 9, the whole set)
	//
	// A `filter[x]` key is read as a filter on a property literally named
	// `filter[x]`, which no schema has, so EVERY such query returns the empty
	// set. Nothing errors. The tile would have summed nothing and rendered `0`
	// on every object forever, which is exactly what an object with no hours
	// renders, and exactly the defect this whole leaf exists to remove.
	const url = generateUrl(`/apps/openregister/api/objects/${HOURS_REGISTER}/${TIME_ENTRY_SCHEMA}`)
	const { data } = await axios.get(url, {
		params: {
			domainObjectType,
			domainObjectRef,
			_limit: 100,
		},
	})

	if (Array.isArray(data?.results) === true) {
		return data.results
	}

	return Array.isArray(data) === true ? data : []
}

/**
 * The week on one host object, per person: `{ week, weekStart, weekEnd, total,
 * people: [{ userId, displayName, team, hours }] }`. The server counts only the
 * entries the caller may read.
 *
 * @param {string} domainObjectType The `<app>:<schema>` literal of the host object.
 * @param {string} domainObjectRef  The host object's uuid.
 * @param {string} [date]           Any day of the week, `YYYY-MM-DD`; today when left out.
 *
 * @return {Promise<object|null>} The week, or null when there is nothing to ask about.
 *
 * @throws {Error} When humaniq refuses or cannot answer.
 */
export async function fetchWeek(domainObjectType, domainObjectRef, date) {
	if (!domainObjectType || !domainObjectRef) {
		return null
	}

	const params = { domainObjectType, domainObjectRef }
	if (typeof date === 'string' && date !== '') {
		params.date = date
	}
	const { data } = await axios.get(generateUrl('/apps/humaniq/api/time-entries/week'), { params })

	return data
}

/**
 * Book hours against a host object.
 *
 * Sends the day shape: a date and a number of hours. A person booking against a
 * case knows how long they spent on it; they do not generally know the clock
 * times, and asking for times they would have to invent is worse than asking for
 * the figure they have.
 *
 * The two reference fields are seeded by the integration and never offered for
 * editing, which is why neither appears in any `includeFields` allowlist.
 *
 * @param {object} booking                   The booking.
 * @param {string} booking.domainObjectType  The `<app>:<schema>` literal of the host object.
 * @param {string} booking.domainObjectRef   The host object's uuid.
 * @param {string} booking.date              The day worked, `YYYY-MM-DD`.
 * @param {number} booking.hours             The hours worked.
 * @param {string} [booking.description]     What was worked on.
 *
 * @return {Promise<object>} The created entry.
 *
 * @spec openspec/specs/hours-leaf/spec.md#requirement-hours-can-be-added-from-the-surface-that-shows-them
 *
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
 */
export async function bookHours(booking) {
	const url = generateUrl(`/apps/openregister/api/objects/${HOURS_REGISTER}/${TIME_ENTRY_SCHEMA}`)
	const { data } = await axios.post(url, bookingPayload(booking))

	return data
}

/**
 * The entry a booking becomes: the day shape, plus the clocked and described parts when present.
 *
 * @param {object} booking The booking, as `bookHours` takes it.
 * @return {object} The entry payload.
 */
export function bookingPayload(booking) {
	return {
		domainObjectType: booking.domainObjectType,
		domainObjectRef: booking.domainObjectRef,
		date: booking.date,
		hours: booking.hours,
		...clockedPart(booking),
		...descriptionPart(booking),
	}
}

/**
 * The clocked shape: a start and an end, from which the server derives the
 * hours the same way it does for a stopped timer. Sent only when both are
 * there, so a caller booking a bare count still writes the day shape.
 *
 * @param {object} booking The booking.
 * @return {object} `startedAt` and `endedAt`, or nothing.
 */
function clockedPart(booking) {
	if (typeof booking.startedAt === 'string' && typeof booking.endedAt === 'string') {
		return { startedAt: booking.startedAt, endedAt: booking.endedAt }
	}

	return {}
}

/**
 * The description, trimmed. Omitted rather than sent empty: OpenRegister
 * refuses `{}`, `[]` and `null` for an absent value, and its own message
 * suggests the null that fails.
 *
 * @param {object} booking The booking.
 * @return {object} `description`, or nothing.
 */
function descriptionPart(booking) {
	if (typeof booking.description === 'string' && booking.description.trim() !== '') {
		return { description: booking.description.trim() }
	}

	return {}
}

/**
 * The caller's running timer, or null.
 *
 * This is what lets a timer survive leaving the page: the surface asks rather
 * than remembering, so a timer started before navigating away is still running
 * on return, on any device.
 *
 * @return {Promise<?object>} The running entry, or null.
 *
 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-running-timer-survives-leaving-the-page
 */
export async function fetchRunningTimer() {
	const { data } = await axios.get(generateUrl('/apps/humaniq/api/time-entries/timer'))

	return data?.status === 'running' ? (data.entry || null) : null
}

/**
 * Start a timer against a host object.
 *
 * A refusal is an answer, not a failure: the server refuses a second timer with
 * 409 and hands back the entry that is already running, so the caller can say
 * WHICH object is being timed rather than only that something is.
 *
 * @param {string} domainObjectType The `<app>:<schema>` literal of the host object.
 * @param {string} domainObjectRef  The host object's uuid.
 *
 * @return {Promise<{status: string, entry?: object, error?: string}>} The outcome.
 *
 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-user-has-at-most-one-running-timer
 */
export async function startTimer(domainObjectType, domainObjectRef) {
	try {
		const { data } = await axios.post(
			generateUrl('/apps/humaniq/api/time-entries/timer/start'),
			{ domainObjectType, domainObjectRef },
		)

		return data
	} catch (e) {
		const data = e?.response?.data
		if (data !== undefined && data !== null && typeof data.status === 'string') {
			return data
		}

		throw e
	}
}

/**
 * Stop the caller's running timer.
 *
 * Sends nothing. The entry is resolved from the caller, so stopping someone
 * else's timer is not a request that can be phrased.
 *
 * @return {Promise<{status: string, entry?: object}>} The outcome.
 *
 * @spec openspec/specs/hours-leaf/spec.md#requirement-a-running-timer-survives-leaving-the-page
 */
export async function stopTimer() {
	const { data } = await axios.post(generateUrl('/apps/humaniq/api/time-entries/timer/stop'), {})

	return data
}

/**
 * The link into humaniq's hour administration for one host object.
 *
 * The time-entry index and not the timesheet one. A timesheet is a person's
 * month; the question this link answers is "where does this object's total come
 * from", which is a set of entries across people and months.
 *
 * @param {string} domainObjectType The `<app>:<schema>` literal of the host object.
 * @param {string} domainObjectRef  The host object's uuid.
 *
 * @return {string} The url.
 *
 * @spec openspec/specs/hours-leaf/spec.md#requirement-hours-can-be-added-from-the-surface-that-shows-them
 */
export function administrationUrl(domainObjectType, domainObjectRef) {
	// BARE query keys, not `filter[...]`. CnIndexPage seeds its filters from the
	// route query through `resolveQueryFilters`, which takes every key that does
	// NOT start with an underscore and uses it verbatim as a filter name. A
	// `filter[domainObjectType]` key therefore becomes a filter on a property
	// literally called `filter[domainObjectType]`, which no schema has: the link
	// opens, the page renders, and the list is not narrowed to this object at
	// all. The deep-link shape the library documents is `/cases?caseType=X`.
	const query = new URLSearchParams({
		domainObjectType,
		domainObjectRef,
	})

	return `${generateUrl('/apps/humaniq/time-entries')}?${query.toString()}`
}

/**
 * Search the cases, tickets and projects an hours entry can be linked to.
 *
 * Asked of humaniq, which searches each provider app with the caller's own
 * access rules, so every result is an object the caller may open. Fewer than
 * two characters are not searched.
 *
 * @param {string} text The words typed by the employee.
 *
 * @return {Promise<Array<{type: string, ref: string, title: string, provider: string}>>} The matches.
 *
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
 */
export async function searchHostObjects(text) {
	const query = String(text ?? '').trim()
	if (query.length < 2) {
		return []
	}

	const response = await axios.get(generateUrl('/apps/humaniq/api/time-entries/host-objects'), { params: { text: query } })

	return Array.isArray(response?.data?.results) === true ? response.data.results : []
}

/**
 * The two reference fields of a chosen object, written together or not at all.
 *
 * @param {{type?: string, ref?: string}|null} choice The picked object, or null for general time.
 *
 * @return {{domainObjectType: string, domainObjectRef: string}|{}} Both fields, or neither.
 *
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
 */
export function referenceFields(choice) {
	const type = String(choice?.type ?? '').trim()
	const ref = String(choice?.ref ?? '').trim()

	return (type !== '' && ref !== '') ? { domainObjectType: type, domainObjectRef: ref } : {}
}

/**
 * The caller's own entries that name no host object yet: general time waiting to be linked.
 *
 * A running timer is left out, it has nothing to link until it is stopped.
 *
 * @param {string} userId The caller's Nextcloud uid.
 *
 * @return {Promise<object[]>} The entries.
 *
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
 */
export async function fetchGeneralEntries(userId) {
	const url = generateUrl(`/apps/openregister/api/objects/${HOURS_REGISTER}/${TIME_ENTRY_SCHEMA}`)
	const { data } = await axios.get(url, { params: { userId, _limit: 100 } })
	const rows = Array.isArray(data?.results) === true ? data.results : (Array.isArray(data) === true ? data : [])

	return rows.filter((row) => !row.domainObjectRef && !row.domainObjectType && row.origin !== ORIGIN_TIMER)
}

/**
 * Link one entry to the chosen object; both reference fields are sent, or the call is refused here.
 *
 * @param {string}                  id     The entry's id.
 * @param {{type: string, ref: string}} choice The picked object.
 *
 * @return {Promise<object>} The saved entry.
 *
 * @spec openspec/changes/general-timer-without-object/specs/hours-leaf/spec.md#requirement-a-general-entry-is-linked-to-its-object-when-booked
 */
export async function linkEntryToObject(id, choice) {
	const fields = referenceFields(choice)
	if (fields.domainObjectRef === undefined) {
		throw new Error('Choose a case, ticket or project first.')
	}

	const url = generateUrl(`/apps/openregister/api/objects/${HOURS_REGISTER}/${TIME_ENTRY_SCHEMA}/${id}`)
	const { data } = await axios.patch(url, fields)

	return data
}
