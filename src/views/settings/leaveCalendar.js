// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2027 Conduction B.V.

/**
 * The leave calendar section on the admin settings page: read the configured
 * calendar and the calendars the administrator can edit, and save a choice as
 * `leave_calendar_principal` and `leave_calendar_uri`, the keys the leave
 * sync reads.
 *
 * @spec openspec/specs/leave-calendar-nc/spec.md#requirement-an-administrator-picks-the-leave-calendar-in-the-admin-settings
 */

/**
 * What the section shows before the server answers, or when it cannot be read.
 *
 * @return {{principal: string, uri: string, options: Array<{principal: string, uri: string, name: string}>}}
 */
export function emptyLeaveCalendar() {
	return { principal: '', uri: '', options: [] }
}

/**
 * The server's answer, with every part present. A configured calendar that is
 * not among the options (another user's calendar) is added, so the choice shows.
 *
 * @param {object|undefined} data The response body.
 * @return {{principal: string, uri: string, options: Array<{principal: string, uri: string, name: string}>}}
 */
export function normaliseLeaveCalendar(data) {
	const principal = text(data?.principal)
	const uri = text(data?.uri)
	const options = calendarOptions(data?.options)
	if (principal !== '' && uri !== '' && !options.some((option) => sameCalendar(option, { principal, uri }))) {
		options.push({ principal, uri, name: uri })
	}
	return { principal, uri, options }
}

/**
 * A string value, or empty for anything else.
 *
 * @param {unknown} value The value.
 * @return {string}
 */
function text(value) {
	return typeof value === 'string' ? value : ''
}

/**
 * The well-formed options, each named by its name or else its uri.
 *
 * @param {unknown} options The answered options.
 * @return {Array<{principal: string, uri: string, name: string}>}
 */
function calendarOptions(options) {
	return (Array.isArray(options) ? options : [])
		.filter((option) => typeof option?.principal === 'string' && typeof option?.uri === 'string')
		.map((option) => ({ principal: option.principal, uri: option.uri, name: String(option.name || option.uri) }))
}

/**
 * Whether two calendar references name the same calendar.
 *
 * @param {{principal: string, uri: string}|null} a One calendar.
 * @param {{principal: string, uri: string}|null} b The other.
 * @return {boolean}
 */
export function sameCalendar(a, b) {
	return Boolean(a && b) && a.principal === b.principal && a.uri === b.uri
}

/**
 * The option that is configured now, or null when none is.
 *
 * @param {{principal: string, uri: string, options: Array<object>}} setting The normalised setting.
 * @return {{principal: string, uri: string, name: string}|null}
 */
export function chosenCalendar(setting) {
	return setting.options.find((option) => sameCalendar(option, setting)) || null
}

/**
 * Read the setting.
 *
 * @param {{get: function(string): Promise<{data: object}>}} axios The HTTP client.
 * @param {string} url The leave calendar settings URL.
 * @return {Promise<{principal: string, uri: string, options: Array<object>}>}
 */
export async function loadLeaveCalendar(axios, url) {
	const response = await axios.get(url)
	return normaliseLeaveCalendar(response?.data)
}

/**
 * Save a calendar, or clear the choice with a null calendar.
 *
 * @param {{put: function(string, object): Promise<{data: object}>}} axios The HTTP client.
 * @param {{url: string, calendar: {principal: string, uri: string}|null}} request The settings URL and the chosen calendar.
 * @return {Promise<{principal: string, uri: string, options: Array<object>}>}
 */
export async function saveLeaveCalendar(axios, { url, calendar }) {
	const body = calendar ? { principal: calendar.principal, uri: calendar.uri } : { principal: '', uri: '' }
	const response = await axios.put(url, body)
	return normaliseLeaveCalendar(response?.data)
}
