/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The BHV certification pages sit in the manifest's menu under Verlof &
 * verzuim, and the entry leads to a page that exists. Read from the effective
 * manifest, the file the app renders its menu from.
 *
 * @spec openspec/specs/bhv-organisatie/spec.md#scenario-bhv-pages-are-reachable-under-verlof--verzuim
 */

import assert from 'node:assert/strict'
import fs from 'node:fs'
import { test } from 'node:test'

const effective = JSON.parse(fs.readFileSync(new URL('../../src/manifest.effective.json', import.meta.url), 'utf8'))
const group = effective.menu.find((entry) => entry.id === 'VerlofVerzuimGroup')
const entry = group?.children?.find((child) => child.id === 'BhvCertificeringen')

test('Verlof & verzuim lists the BHV certifications entry', () => {
	assert.ok(group, 'the VerlofVerzuimGroup menu group exists')
	assert.ok(entry, 'BhvCertificeringen is one of its children')
})

test('the BHV entry is not behind an administration-mode or permission gate', () => {
	assert.equal(entry.visibleIf, undefined)
	assert.equal(entry.permission, undefined)
})

test('the BHV entry leads to an index page that exists', () => {
	const page = effective.pages.find((candidate) => candidate.id === entry.route)
	assert.ok(page, `a page with id ${entry.route} exists`)
	assert.equal(page.type, 'index')
})

test('no other menu group carries the BHV entry', () => {
	const holders = effective.menu.filter((candidate) => (candidate.children ?? []).some((child) => child.id === 'BhvCertificeringen'))
	assert.deepEqual(holders.map((candidate) => candidate.id), ['VerlofVerzuimGroup'])
})
