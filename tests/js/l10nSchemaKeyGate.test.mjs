/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * `npm run check:l10n` (tests/validate-l10n-parity.js) refuses a schema string
 * the catalogues do not carry, and a Dutch literal used as a schema source key.
 *
 * Each case copies the real repository surface the script reads (appinfo,
 * l10n, src, lib/Settings/register.d) into a throwaway directory, runs the
 * script there unchanged as the control (exit 0), then makes one edit to one
 * real register fragment and runs it again.
 *
 * @spec openspec/specs/humaniq-i18n-form-surface/spec.md
 */

import assert from 'node:assert/strict'
import { spawnSync } from 'node:child_process'
import fs from 'node:fs'
import os from 'node:os'
import path from 'node:path'
import { test } from 'node:test'
import { fileURLToPath } from 'node:url'

const HERE = path.dirname(fileURLToPath(import.meta.url))
const REPO = path.resolve(HERE, '..', '..')
const FRAGMENT = 'lib/Settings/register.d/hr-administratie.json'

/**
 * A throwaway copy of everything the parity script reads.
 *
 * @return {string} the copy's root
 */
function sandbox() {
	const root = fs.mkdtempSync(path.join(os.tmpdir(), 'l10n-gate-'))
	for (const dir of ['appinfo', 'l10n', 'src', 'lib/Settings/register.d']) {
		fs.cpSync(path.join(REPO, dir), path.join(root, dir), { recursive: true })
	}
	fs.mkdirSync(path.join(root, 'tests'))
	fs.copyFileSync(path.join(REPO, 'tests', 'validate-l10n-parity.js'), path.join(root, 'tests', 'validate-l10n-parity.js'))
	return root
}

/**
 * Run the parity script in `root`.
 *
 * @param {string} root - the sandbox
 * @return {{status: number, out: string}} exit code and combined output
 */
function check(root) {
	const run = spawnSync(process.execPath, ['tests/validate-l10n-parity.js'], { cwd: root, encoding: 'utf8' })
	return { status: run.status, out: `${run.stdout}${run.stderr}` }
}

/**
 * Give the first property of the first schema in the fragment a new title.
 *
 * @param {string} root - the sandbox
 * @param {string} title - the new property title
 * @return {string} the property's name
 */
function retitleFirstProperty(root, title) {
	const file = path.join(root, FRAGMENT)
	const doc = JSON.parse(fs.readFileSync(file, 'utf8'))
	const schema = Object.values(doc.components.schemas)[0]
	const [name] = Object.keys(schema.properties)
	schema.properties[name].title = title
	fs.writeFileSync(file, JSON.stringify(doc, null, '\t'))
	return name
}

test('the untouched repository passes (control)', () => {
	const root = sandbox()
	try {
		const { status, out } = check(root)
		assert.equal(status, 0, out)
	} finally {
		fs.rmSync(root, { recursive: true, force: true })
	}
})

test('a schema property title with no catalogue key fails, naming the file and the property', () => {
	const root = sandbox()
	try {
		const property = retitleFirstProperty(root, 'Quarterly zorble allowance')
		const { status, out } = check(root)
		assert.notEqual(status, 0, 'a missing schema key must fail the build')
		for (const locale of ['en', 'nl']) {
			assert.match(out, new RegExp(`schema string has no ${locale}\\.json key: "Quarterly zorble allowance"`))
		}
		assert.ok(out.includes(`${FRAGMENT}:${property}.title`), `the failure must name ${FRAGMENT} and ${property}.title:\n${out}`)
	} finally {
		fs.rmSync(root, { recursive: true, force: true })
	}
})

test('a Dutch schema title fails and says the schema title IS the translation key', () => {
	const root = sandbox()
	try {
		const property = retitleFirstProperty(root, 'Het aantal dagen van de medewerker')
		const { status, out } = check(root)
		assert.notEqual(status, 0, 'a Dutch source key must fail the build')
		assert.match(out, /Dutch literal still used as a source key: "Het aantal dagen van de medewerker"/)
		assert.ok(out.includes(`${FRAGMENT}:${property}.title`), out)
		assert.match(out, /a schema title IS the translation key/)
	} finally {
		fs.rmSync(root, { recursive: true, force: true })
	}
})
