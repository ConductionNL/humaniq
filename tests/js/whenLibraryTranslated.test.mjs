// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The app and admin pages mount once the library's strings are registered
// (nextcloud-vue#3647: t() is not reactive), and at once when the library
// returns nothing.
//
// Usage:
//   node --test tests/js/whenLibraryTranslated.test.mjs

import assert from 'node:assert/strict'
import { test } from 'node:test'
import { whenLibraryTranslated } from '../../src/utils/whenLibraryTranslated.js'

test('mounts at once when the library returned nothing', () => {
	let mounted = 0
	whenLibraryTranslated(undefined, () => mounted++)
	assert.equal(mounted, 1)
})

test('mounts after the reader catalogue is registered', async () => {
	let resolve
	const ready = new Promise((r) => {
		resolve = r
	})
	let mounted = 0
	whenLibraryTranslated(ready, () => mounted++)
	assert.equal(mounted, 0)
	resolve()
	await ready
	assert.equal(mounted, 1)
})

test('still mounts when the catalogue could not be fetched', async () => {
	const ready = Promise.reject(new Error('offline'))
	let mounted = 0
	whenLibraryTranslated(ready, () => mounted++)
	await ready.catch(() => {})
	await Promise.resolve()
	assert.equal(mounted, 1)
})
