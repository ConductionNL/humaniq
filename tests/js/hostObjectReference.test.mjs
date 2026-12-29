import assert from 'node:assert/strict'
import { readFileSync } from 'node:fs'
import test from 'node:test'

// hoursApi.js imports browser-only modules, so the pure helper is read from source and evaluated alone.
const source = readFileSync(new URL('../../src/integrations/hoursApi.js', import.meta.url), 'utf8')
const start = source.indexOf('export function referenceFields')
const body = source.slice(start, source.indexOf('\n}\n', start) + 3).replace('export function', 'function')
const referenceFields = new Function(`${body}; return referenceFields`)()

test('a chosen object writes both reference fields', () => {
	assert.deepEqual(referenceFields({ type: 'dossiq:case', ref: 'c-1' }), { domainObjectType: 'dossiq:case', domainObjectRef: 'c-1' })
})

test('half a choice writes neither field', () => {
	assert.deepEqual(referenceFields({ type: 'dossiq:case', ref: '  ' }), {})
	assert.deepEqual(referenceFields({ ref: 'c-1' }), {})
})

test('general time writes neither field', () => {
	assert.deepEqual(referenceFields(null), {})
})
