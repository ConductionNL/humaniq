// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// The backend key scanner: which catalogue keys the server can translate, and
// every t()/n() call whose key is not written at the call declared with where
// its keys come from. It runs before any key leaves l10n/<lang>.json, so a key
// the server translates is never dropped.
//
// @spec FINISH-ORDER.md DECISIONS 29 Nov 2026 (fleet backend l10n catalogue size, option (a): a scanner for dynamically translated backend keys first)
//
// Usage:
//   node --test tests/js/backend-l10n-keys.test.mjs (package.json `test:js`)

import assert from 'node:assert/strict'
import { createRequire } from 'node:module'
import path from 'node:path'
import { describe, test } from 'node:test'
import { fileURLToPath } from 'node:url'

const require = createRequire(import.meta.url)
const {
	backendKeys,
	concatenatedLiterals,
	phpCode,
	dynamicSitesIn,
	literalsIn,
	pluralForms,
	scan,
	siteProblems,
} = require('../../scripts/backend-l10n-keys.js')

const ROOT = path.resolve(path.dirname(fileURLToPath(import.meta.url)), '..', '..')

describe('literalsIn', () => {
	test('reads PHP single- and double-quoted strings with their escapes', () => {
		const found = literalsIn(
			String.raw`$l->t('It\'s done'); $x = "Say \"yes\"";`,
		)
		assert.ok(found.has("It's done"))
		assert.ok(found.has('Say "yes"'))
	})

	test('reads JSON strings and XML element text', () => {
		const found = literalsIn('{"title": "Cases"}\n<name>Case handling</name>')
		assert.ok(found.has('Cases'))
		assert.ok(found.has('Case handling'))
	})

	test("joins literals concatenated with PHP's dot into the one key they make", () => {
		const php =
			"private const BODY_KEY = 'We received it. '\n\t\t. 'We will contact you.';"
		assert.ok(literalsIn(php).has('We received it. We will contact you.'))
	})

	test('reads a double-quoted \\$ as a dollar sign, with the other escapes', () => {
		assert.deepEqual(concatenatedLiterals(String.raw`"For %1\$s.\n" . "Done"`), [
			'For %1$s.\nDone',
		])
	})
})

describe('phpCode', () => {
	test('reads only the code of a template, not the HTML quotes around it', () => {
		const tpl = '<nav aria-label="<?php p($l->t(\'Week\')); ?>">x</nav>'
		assert.deepEqual(phpCode(tpl), [" p($l->t('Week')); "])
		assert.ok(literalsIn(tpl).has('Week'))
	})
})

describe('backendKeys', () => {
	test('keeps the keys the server tree writes and drops the rest', () => {
		assert.deepEqual(
			backendKeys(['Save', 'Only the browser says this'], new Set(['Save'])),
			['Save'],
		)
	})

	test('keeps a plural key only when both forms are written', () => {
		const plural = '_%n task_::_%n tasks_'
		assert.deepEqual(pluralForms(plural), ['%n task', '%n tasks'])
		assert.deepEqual(backendKeys([plural], new Set(['%n task', '%n tasks'])), [
			plural,
		])
		assert.deepEqual(backendKeys([plural], new Set(['%n task'])), [])
	})
})

describe('dynamicSitesIn', () => {
	test('finds a t() whose key is a variable, and names it by method and expression', () => {
		const php =
			'class A {\n\tpublic function say(string $text): string {\n\t\treturn $this->l10n->t($text);\n\t}\n}\n'
		assert.deepEqual(dynamicSitesIn('lib/A.php', php), [
			{ site: 'lib/A.php::say::$text', line: 3 },
		])
	})

	test('passes a literal key, positional or named, and a call without arguments', () => {
		const php =
			"$this->l10n->t('Save'); $this->l10n->t(text: 'Open'); $l->n('%n task', '%n tasks', 2); $x->t();"
		assert.deepEqual(dynamicSitesIn('lib/B.php', php), [])
	})

	test('reads the whole first argument, nested brackets included', () => {
		const php =
			'function subject() { return $l->t(self::SUBJECT_KEYS[$delivery->kind], [$name]); }'
		assert.equal(
			dynamicSitesIn('lib/C.php', php)[0].site,
			'lib/C.php::subject::self::SUBJECT_KEYS[$delivery->kind]',
		)
	})
})

describe('siteProblems', () => {
	const found = [{ site: 'lib/A.php::say::$text', line: 3 }]

	test('fails a site nobody declared', () => {
		assert.equal(siteProblems(found, {}).length, 1)
	})

	test('fails a declared site that is gone from the code', () => {
		assert.equal(
			siteProblems([], { 'lib/A.php::say::$text': { source: 'tree' } }).length,
			1,
		)
	})

	test('fails an external site that lists no keys, and passes one that does', () => {
		assert.equal(
			siteProblems(found, { 'lib/A.php::say::$text': { source: 'external' } })
				.length,
			1,
		)
		assert.deepEqual(
			siteProblems(found, {
				'lib/A.php::say::$text': { source: 'external', keys: ['Hello'] },
			}),
			[],
		)
	})
})

describe('the app as it ships', () => {
	const result = scan(ROOT)

	test('declares every dynamic t()/n() site', () => {
		assert.deepEqual(result.problems, [])
	})

	test('counts the keys PHP translates through a constant as backend keys', () => {
		// RegisterHoursLeafListener::LABEL_SOURCE, read through static::.
		assert.ok(result.keys.includes('Hours'))
		assert.ok(result.keys.length < result.total)
	})
})
