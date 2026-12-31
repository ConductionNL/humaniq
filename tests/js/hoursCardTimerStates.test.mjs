/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The hours card's timer and week states. The computed properties that decide
 * "this item is being timed", "a timer runs elsewhere" and the stopwatch's name
 * are cut out of the single-file component and run against fake state, and the
 * template's branch order is read, because the SFC cannot be imported in node.
 *
 * @spec openspec/specs/hours-leaf/spec.md
 */

import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import { test } from 'node:test'

const sfc = readFileSync(new URL('../../src/integrations/CnHoursWidget.vue', import.meta.url), 'utf8')

/**
 * The body of the method or computed property `name` of the component.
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
 * A fake component instance with the timer computed properties wired in.
 *
 * @param {object|null} running The running timer entry, or null.
 * @param {string} objectId The object on screen.
 * @return {object} The instance.
 */
function card(running, objectId) {
	const t = (app, text) => text
	const vm = { running, objectId }
	for (const name of ['runningHere', 'canUseTimer', 'timerTitle']) {
		const fn = new Function('t', `return function () {${body(name)}}`)(t)
		Object.defineProperty(vm, name, { get: () => fn.call(vm) })
	}
	return vm
}

test('leaving and returning: the timer on this item shows as running here with a stop control', () => {
	const vm = card({ domainObjectRef: 'case-1', startedAt: '2026-12-27T09:00:00Z' }, 'case-1')
	assert.equal(vm.runningHere, true)
	assert.equal(vm.canUseTimer, true)
	assert.equal(vm.timerTitle, 'Stop the timer')
	assert.match(body('elapsed'), /startedAt/, 'the elapsed time counts from the stored start')
})

test('mounting reads the running timer from the server, so a reload finds it again', () => {
	const mounted = sfc.slice(sfc.indexOf('\tmounted() {'))
	assert.match(mounted.slice(0, mounted.indexOf('\n\t},')), /this\.loadRunning\(\)/)
})

test('a timer running on another item leaves this card idle, with the stopwatch disabled and named', () => {
	const vm = card({ domainObjectRef: 'case-2', startedAt: '2026-12-27T09:00:00Z' }, 'case-1')
	assert.equal(vm.runningHere, false)
	assert.equal(vm.canUseTimer, false)
	assert.equal(vm.timerTitle, 'You already have a timer running on another item')
	assert.match(sfc, /:disabled="busy \|\| !canUseTimer"\s+[^>]*:aria-label="timerTitle"|:aria-label="timerTitle"/)
	assert.match(sfc, /data-testid="hq-hours-running-elsewhere"/)
})

test('with no timer running the stopwatch starts one', () => {
	const vm = card(null, 'case-1')
	assert.equal(vm.runningHere, false)
	assert.equal(vm.canUseTimer, true)
	assert.equal(vm.timerTitle, 'Start a timer')
})

test('a week that could not be read is told apart from a week with no hours', () => {
	const unread = sfc.indexOf('data-testid="hq-hours-week-unread"')
	const people = sfc.indexOf('data-testid="hq-hours-people"')
	const empty = sfc.indexOf('data-testid="hq-hours-week-empty"')
	assert.ok(unread > 0 && people > unread && empty > people, 'unread, then the people, then the empty line')
	assert.match(sfc, /v-if="weekUnread"/)
	assert.match(sfc, /v-else-if="people\.length > 0"/)
	assert.match(sfc, /No hours recorded on this item this week/)
})

test('the card lists the week per person and never the single bookings', () => {
	const template = sfc.slice(0, sfc.indexOf('<script>'))
	const lists = [...template.matchAll(/v-for="([^"]+)"/g)].map((m) => m[1])
	assert.ok(lists.some((l) => l.startsWith('person in people')))
	assert.equal(lists.some((l) => /entr(y|ies)|booking/i.test(l)), false)
})

/**
 * The computed property `name` of the component, run against a fake instance.
 *
 * @param {string} name The computed property.
 * @param {object} state The instance state it reads.
 * @return {*} What it returns.
 */
function computed(name, state) {
	const vm = { ...state }
	for (const dependency of ['weekUnread']) {
		const fn = new Function(`return function () {${body(dependency)}}`)()
		Object.defineProperty(vm, dependency, { get: () => fn.call(vm) })
	}
	return new Function(`return function () {${body(name)}}`)().call(vm)
}

/**
 * @spec openspec/specs/hours-leaf/spec.md#scenario-the-read-fails
 */
test('an unreadable week says nothing instead of a total of 0', () => {
	const week = { week: 52, weekStart: '2026-12-21', weekEnd: '2026-12-27', total: 0 }

	assert.equal(computed('weekUnread', { week: null, error: '' }), true, 'no answer yet reads as unreadable')
	assert.equal(computed('weekUnread', { week, error: 'The request failed' }), true, 'an error reads as unreadable')
	assert.equal(computed('weekLine', { week: null, error: '' }), '', 'no week line is drawn for an unreadable week')
})

/**
 * @spec openspec/specs/hours-leaf/spec.md#scenario-the-object-genuinely-has-no-hours
 */
test('a week that was read with no hours is a read week, not an unreadable one', () => {
	const week = { week: 52, weekStart: '2026-12-21', weekEnd: '2026-12-27', total: 0 }

	assert.equal(computed('weekUnread', { week, error: '' }), false, 'a successful empty read is not unreadable')
})
