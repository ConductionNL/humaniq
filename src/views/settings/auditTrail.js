// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.

/**
 * The Audittrail section on the admin settings page: the newest entries of
 * OpenRegister's readable audit list, narrowed to the humaniq register, each
 * as one sentence. humaniq writes no audit entry itself (design D1).
 *
 * @spec openspec/specs/record-audit-history/spec.md#requirement-the-admin-settings-shall-show-an-audittrail-section-across-the-humaniq-register-req-rah-003
 */

/**
 * How many entries the section shows.
 *
 * @type {number}
 */
export const AUDIT_ENTRY_COUNT = 10

/**
 * The sentence of each audit action; `{person}`, `{what}` and `{time}` are
 * filled in. An action outside this list reads with the fallback.
 *
 * @type {Object<string, string>}
 */
const SENTENCES = {
	read: '{person} viewed {what} at {time}',
	update: '{person} changed {what} at {time}',
	create: '{person} created {what} at {time}',
	delete: '{person} deleted {what} at {time}',
}

/**
 * The sentence of a change to a named record; `{name}` is the record.
 *
 * @type {string}
 */
const NAMED_UPDATE = '{person} changed {what} of {name} at {time}'

/**
 * The OpenRegister addresses the section reads and links to.
 *
 * @param {(path: string) => string} url Nextcloud's generateUrl.
 * @param {string} registerSlug The humaniq register's slug.
 * @return {{register: string, readable: string, page: string, export: string}}
 * @spec openspec/specs/record-audit-history/spec.md#requirement-the-admin-settings-shall-show-an-audittrail-section-across-the-humaniq-register-req-rah-003
 */
export function auditUrls(url, registerSlug) {
	return {
		register: url('/apps/openregister/api/registers/' + encodeURIComponent(registerSlug)),
		readable: url('/apps/openregister/api/audit-trails/readable'),
		page: url('/apps/openregister/audit-trails'),
		export: url('/apps/openregister/api/audit-trails/export'),
		objects: url('/apps/openregister/api/objects'),
	}
}

/**
 * The full trail page and the download, both narrowed to the register.
 *
 * @param {{page: string, export: string}} urls From {@link auditUrls}.
 * @param {number|string} registerId The register's id.
 * @return {{full: string, download: string}}
 * @spec openspec/specs/record-audit-history/spec.md#scenario-the-full-trail-opens-filtered
 */
export function auditLinks(urls, registerId) {
	const register = encodeURIComponent(String(registerId))
	return {
		full: urls.page + '?register=' + register,
		download: urls.export + '?register=' + register + '&format=csv',
	}
}

/**
 * Read the register's id, then its newest readable audit entries.
 *
 * @param {{get: (url: string, config?: object) => Promise<{data: object}>}} http An axios-like client.
 * @param {{register: string, readable: string}} urls From {@link auditUrls}.
 * @return {Promise<{registerId: number|string, entries: Array<object>}>}
 * @spec openspec/specs/record-audit-history/spec.md#requirement-the-admin-settings-shall-show-an-audittrail-section-across-the-humaniq-register-req-rah-003
 */
export async function loadAuditEntries(http, urls) {
	const register = await http.get(urls.register)
	const registerId = register.data?.id
	if (registerId === undefined || registerId === null || registerId === '') {
		throw new Error('The humaniq register has no id.')
	}

	const page = await http.get(urls.readable, { params: { register: registerId, limit: AUDIT_ENTRY_COUNT } })
	const entries = Array.isArray(page.data?.results) ? page.data.results : []
	const newest = entries.slice(0, AUDIT_ENTRY_COUNT)
	const names = await recordNames(http, urls, registerId, newest)
	return { registerId, entries: newest.map((entry) => (names.has(entry.objectUuid) ? { ...entry, objectName: names.get(entry.objectUuid) } : entry)) }
}

/**
 * The name of each record the entries are about, as OpenRegister names it
 * (the schema's objectNameField). A record without a name of its own (its
 * name is its uuid), one that is gone, or one the reader may not open is
 * left out, so its sentence says "a record".
 *
 * @param {{get: (url: string, config?: object) => Promise<{data: object}>}} http An axios-like client.
 * @param {{objects?: string}} urls From {@link auditUrls}.
 * @param {number|string} registerId The register's id.
 * @param {Array<object>} entries The entries.
 * @return {Promise<Map<string, string>>} Name per object uuid.
 * @spec openspec/specs/record-audit-history/spec.md#scenario-the-newest-entries-read-as-sentences
 */
async function recordNames(http, urls, registerId, entries) {
	const records = new Map()
	for (const entry of entries) {
		if (urls.objects && entry.objectUuid && entry.schema !== undefined && entry.schema !== null) {
			records.set(entry.objectUuid, entry.schema)
		}
	}

	const names = new Map()
	await Promise.all([...records].map(async ([uuid, schema]) => {
		try {
			const response = await http.get(urls.objects + '/' + encodeURIComponent(String(registerId)) + '/' + encodeURIComponent(String(schema)) + '/' + encodeURIComponent(uuid))
			const name = String(response.data?.['@self']?.name ?? '').trim()
			if (name !== '' && name !== uuid) {
				names.set(uuid, name)
			}
		} catch {
			// Gone or not readable: the sentence says "a record".
		}
	}))

	return names
}

/**
 * Two digits.
 *
 * @param {number} n The number.
 * @return {string}
 */
function pad(n) {
	return String(n).padStart(2, '0')
}

/**
 * When an entry was written: the time on the same day, else the date and the time.
 *
 * @param {string|null|undefined} created The entry's `created`.
 * @param {Date} now Now.
 * @return {string}
 * @spec openspec/specs/record-audit-history/spec.md#scenario-the-newest-entries-read-as-sentences
 */
export function auditTime(created, now) {
	const at = new Date(created ?? '')
	if (Number.isNaN(at.getTime())) {
		return ''
	}

	const time = pad(at.getHours()) + ':' + pad(at.getMinutes())
	if (at.toDateString() === now.toDateString()) {
		return time
	}

	return at.getDate() + '-' + (at.getMonth() + 1) + '-' + at.getFullYear() + ' ' + time
}

/**
 * One entry as a sentence: who, what and when.
 *
 * @param {object} entry A readable audit entry.
 * @param {(text: string, vars?: object) => string} translate Translates an English source string.
 * @param {Date} now Now.
 * @return {string}
 * @spec openspec/specs/record-audit-history/spec.md#scenario-the-newest-entries-read-as-sentences
 */
export function auditSentence(entry, translate, now) {
	const person = personOf(entry, translate)
	const fields = changedFields(entry)
	const name = String(entry.objectName ?? '').trim()
	const time = auditTime(entry.created, now)

	if (entry.action === 'update' && fields.length > 0) {
		return changeSentence({ person, what: fields.join(', '), name, time }, translate)
	}

	// Viewed, created and deleted name the record, not its fields.
	const record = name || translate('a record')
	const sentence = SENTENCES[entry.action]
	if (sentence === undefined) {
		return translate('{person}: {action} on {what} at {time}', { person, action: String(entry.action ?? ''), what: record, time })
	}

	return translate(sentence, { person, what: record, time })
}

/**
 * The fields an entry changed. OpenRegister also records its own metadata
 * (`@self`) and the id in `changed`; those are not fields a person changed.
 *
 * @param {object} entry A readable audit entry.
 * @return {Array<string>}
 * @spec openspec/specs/record-audit-history/spec.md#scenario-the-newest-entries-read-as-sentences
 */
function changedFields(entry) {
	if (entry.changed === null || typeof entry.changed !== 'object' || Array.isArray(entry.changed)) {
		return []
	}

	return Object.keys(entry.changed).filter((field) => field !== 'id' && !field.startsWith('@'))
}

/**
 * Who wrote an entry; nobody reads as someone.
 *
 * @param {object} entry A readable audit entry.
 * @param {(text: string, vars?: object) => string} translate Translates an English source string.
 * @return {string}
 */
function personOf(entry, translate) {
	return String(entry.userName || entry.user || '') || translate('someone')
}

/**
 * A change as a sentence, naming the record when it has a name.
 *
 * @param {{person: string, what: string, name: string, time: string}} parts The sentence's parts.
 * @param {(text: string, vars?: object) => string} translate Translates an English source string.
 * @return {string}
 * @spec openspec/specs/record-audit-history/spec.md#scenario-the-newest-entries-read-as-sentences
 */
function changeSentence(parts, translate) {
	const { person, what, name, time } = parts
	return name !== ''
		? translate(NAMED_UPDATE, { person, what, name, time })
		: translate(SENTENCES.update, { person, what, time })
}
