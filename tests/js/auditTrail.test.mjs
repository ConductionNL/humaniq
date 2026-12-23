/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The admin page's Audittrail section: entries read as sentences, the list is
 * narrowed to the humaniq register, and the links carry the same filter.
 *
 * @spec openspec/specs/record-audit-history/spec.md#requirement-the-admin-settings-shall-show-an-audittrail-section-across-the-humaniq-register-req-rah-003
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'
import { AUDIT_ENTRY_COUNT, auditLinks, auditSentence, auditTime, auditUrls, loadAuditEntries } from '../../src/views/settings/auditTrail.js'

/** Fill `{name}` placeholders, like @nextcloud/l10n's translate does. */
const translate = (text, vars = {}) => text.replace(/{(\w+)}/g, (match, key) => (key in vars ? vars[key] : match))
const now = new Date(2026, 10, 14, 16, 0)
const url = (path) => '/index.php' + path

test('a read entry reads as a sentence with who and when', () => {
	const entry = { action: 'read', userName: 'Ruud Visser', user: 'ruud', created: new Date(2026, 10, 14, 10, 12).toISOString(), changed: [] }
	assert.equal(auditSentence(entry, translate, now), 'Ruud Visser viewed a record at 10:12')
})

test('a change entry names the changed fields', () => {
	const entry = { action: 'update', user: 'ruud', created: new Date(2026, 10, 13, 9, 5).toISOString(), changed: { salary: { old: 1, new: 2 }, iban: { old: 'a', new: 'b' } } }
	assert.equal(auditSentence(entry, translate, now), 'ruud changed salary, iban at 13-11-2026 09:05')
})

test('a change entry leaves out the metadata OpenRegister records beside the fields', () => {
	const entry = { action: 'update', userName: 'admin', created: '2026-11-14T10:12:00', changed: { '@self': { old: {}, new: {} }, id: { old: null, new: 'u-1' }, iban: { old: 'NL91', new: 'NL02' } } }
	assert.equal(auditSentence(entry, translate, now), 'admin changed iban at 10:12')
	const onlyMetadata = { action: 'update', userName: 'admin', created: '2026-11-14T10:12:00', changed: { '@self': { old: {}, new: {} } } }
	assert.equal(auditSentence(onlyMetadata, translate, now), 'admin changed a record at 10:12')
})

test('create, delete and an unknown action read too, and nobody reads as someone', () => {
	const at = new Date(2026, 10, 14, 8, 0).toISOString()
	assert.equal(auditSentence({ action: 'create', userName: 'Femke', created: at }, translate, now), 'Femke created a record at 08:00')
	assert.equal(auditSentence({ action: 'delete', created: at }, translate, now), 'someone deleted a record at 08:00')
	assert.equal(auditSentence({ action: 'lock', userName: 'Femke', created: at }, translate, now), 'Femke: lock on a record at 08:00')
	assert.equal(auditTime('not a date', now), '')
})

test('the list is read for the humaniq register, ten at most', async () => {
	const urls = auditUrls(url, 'humaniq')
	const calls = []
	const results = Array.from({ length: 12 }, (_, i) => ({ uuid: 'a' + i }))
	const http = {
		get: async (address, config) => {
			calls.push([address, config])
			return address === urls.register ? { data: { id: 7, slug: 'humaniq' } } : { data: { results } }
		},
	}
	const loaded = await loadAuditEntries(http, urls)
	assert.equal(loaded.registerId, 7)
	assert.equal(loaded.entries.length, AUDIT_ENTRY_COUNT)
	assert.deepEqual(calls, [
		['/index.php/apps/openregister/api/registers/humaniq', undefined],
		['/index.php/apps/openregister/api/audit-trails/readable', { params: { register: 7, limit: 10 } }],
	])
	await assert.rejects(loadAuditEntries({ get: async () => ({ data: {} }) }, urls), /no id/)
})

test('the full trail and the download carry the register filter', () => {
	assert.deepEqual(auditLinks(auditUrls(url, 'humaniq'), 7), {
		full: '/index.php/apps/openregister/audit-trails?register=7',
		download: '/index.php/apps/openregister/api/audit-trails/export?register=7&format=csv',
	})
})

test('the section is on the admin page', () => {
	const page = readFileSync(new URL('../../src/views/settings/AdminSettings.vue', import.meta.url), 'utf8')
	assert.match(page, /data-testid="humaniq-admin-audit-trail"/)
	assert.match(page, /loadAuditEntries/)
})

test('a named record reads by its name; viewed, created and deleted name the record, not its fields', () => {
	const at = new Date(2026, 10, 14, 10, 12).toISOString()
	assert.equal(auditSentence({ action: 'read', userName: 'Ruud Visser', objectName: 'Femke van Dijk', created: at, changed: [] }, translate, now), 'Ruud Visser viewed Femke van Dijk at 10:12')
	assert.equal(auditSentence({ action: 'update', userName: 'admin', objectName: 'Femke van Dijk', created: at, changed: { iban: {}, '@self': {} } }, translate, now), 'admin changed iban of Femke van Dijk at 10:12')
	assert.equal(auditSentence({ action: 'create', userName: 'Femke', created: at, changed: { iban: {}, status: {} } }, translate, now), 'Femke created a record at 10:12')
	assert.equal(auditSentence({ action: 'delete', userName: 'Femke', objectName: 'Femke van Dijk', created: at }, translate, now), 'Femke deleted Femke van Dijk at 10:12')
})

test('the entries carry the name OpenRegister gives each record, once per record, and only a real name', async () => {
	const urls = auditUrls(url, 'humaniq')
	const objects = []
	const results = [
		{ uuid: 'a1', objectUuid: 'e-1', schema: 3, action: 'read' },
		{ uuid: 'a2', objectUuid: 'e-1', schema: 3, action: 'update' },
		{ uuid: 'a3', objectUuid: 'e-2', schema: 3, action: 'read' },
		{ uuid: 'a4', objectUuid: 'gone', schema: 3, action: 'delete' },
	]
	const http = {
		get: async (address) => {
			if (address === urls.register) return { data: { id: 7 } }
			if (address === urls.readable) return { data: { results } }
			objects.push(address)
			if (address.endsWith('/e-1')) return { data: { '@self': { name: 'Femke van Dijk' } } }
			if (address.endsWith('/e-2')) return { data: { '@self': { name: 'e-2' } } }
			throw new Error('404')
		},
	}
	const loaded = await loadAuditEntries(http, urls)
	assert.deepEqual(objects.sort(), [
		'/index.php/apps/openregister/api/objects/7/3/e-1',
		'/index.php/apps/openregister/api/objects/7/3/e-2',
		'/index.php/apps/openregister/api/objects/7/3/gone',
	])
	assert.deepEqual(loaded.entries.map((entry) => entry.objectName), ['Femke van Dijk', 'Femke van Dijk', undefined, undefined])
})
