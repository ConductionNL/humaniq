/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Two hours-card scenarios that sit on a consuming app's page: the card takes
 * its host's title, and a compact header keeps the timer under the form. The
 * single-file component cannot be imported in node, so the `caption` computed
 * property is cut out and run against fake state, and the template's compact
 * header controls are read from the source.
 *
 * @spec openspec/specs/hours-leaf/spec.md
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const sfc = readFileSync(new URL('../../src/integrations/CnHoursWidget.vue', import.meta.url), 'utf8')

/**
 * The body of the computed property or method `name` of the component.
 *
 * @param {string} name The property name.
 * @return {string} Its body without the outer braces.
 */
function body(name) {
	const start = sfc.indexOf(`\n\t\t${name}() {`)
	assert.notEqual(start, -1, `${name} is missing from the component`)
	const open = sfc.indexOf('{', start)
	let depth = 0
	for (let i = open; i < sfc.length; i++) {
		if (sfc[i] === '{') depth++
		if (sfc[i] === '}') depth--
		if (depth === 0) return sfc.slice(open + 1, i)
	}
	throw new Error(`${name} does not close`)
}

/**
 * The card's caption for a host title.
 *
 * @param {string} title The title the host passes.
 * @return {string} The caption the card draws.
 */
function caption(title) {
	const t = (app, text) => text
	const fn = new Function('t', `return function () {${body('caption')}}`)(t)
	return fn.call({ title })
}

/**
 * The opening tag of the element carrying `data-testid`.
 *
 * @param {string} testid The data-testid value.
 * @return {string} The element's opening tag, attributes included.
 */
function openingTag(testid) {
	const at = sfc.indexOf(`data-testid="${testid}"`)
	assert.notEqual(at, -1, `${testid} is missing from the template`)
	return sfc.slice(sfc.lastIndexOf('<button', at), sfc.indexOf('>', at))
}

test('the card reads the title its host passes', () => {
	assert.equal(caption('Uren registreren'), 'Uren registreren')
})

test('without a host title the card falls back to "Hours booked"', () => {
	assert.equal(caption(''), 'Hours booked')
})

test('with a compact header the timer is a button under the form that starts the timer', () => {
	const tag = openingTag('hq-hours-form-timer')
	assert.match(tag, /v-if="compactHeader"/)
	assert.match(tag, /@click="toggleTimer"/)
	assert.match(sfc, /\{\{ t\('humaniq', 'Start timer'\) \}\}/)
})

test('the compact header drops the header stopwatch, so the form button is the one that starts the timer', () => {
	assert.match(openingTag('hq-hours-timer'), /v-if="!compactHeader"/)
})

test('while the timer runs on this object the compact header shows a stop button', () => {
	const tag = openingTag('hq-hours-stop-timer')
	assert.match(tag, /v-if="compactHeader"/)
	assert.match(tag, /@click="toggleTimer"/)
})
