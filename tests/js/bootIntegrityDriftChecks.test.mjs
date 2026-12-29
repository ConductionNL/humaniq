/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The dependency-drift checks of boot-integrity, run against throwaway trees.
 *
 * Each script finds its repository root from its own location, so the tests
 * copy it into a temporary `scripts/` folder beside a fixture lockfile and a
 * fixture `node_modules/` or `vendor/`, and run it as a child process.
 *
 * @spec openspec/specs/boot-integrity/spec.md
 */

import assert from 'node:assert/strict'
import { spawnSync } from 'node:child_process'
import { copyFileSync, mkdirSync, mkdtempSync, rmSync, writeFileSync } from 'node:fs'
import { tmpdir } from 'node:os'
import { dirname, join } from 'node:path'
import { after, describe, it } from 'node:test'
import { fileURLToPath } from 'node:url'

const SCRIPTS = join(dirname(fileURLToPath(import.meta.url)), '..', '..', 'scripts')
const trees = []

/**
 * A fresh tree holding a copy of one check script.
 *
 * @param {string} script The script file name.
 * @return {string} The tree's root.
 */
function treeWith(script) {
	const root = mkdtempSync(join(tmpdir(), 'humaniq-boot-'))
	trees.push(root)
	mkdirSync(join(root, 'scripts'))
	copyFileSync(join(SCRIPTS, script), join(root, 'scripts', script))
	return root
}

/**
 * Run a check in its tree.
 *
 * @param {string} root The tree.
 * @param {string} script The script file name.
 * @return {{status: number, out: string}} Exit status and all output.
 */
function run(root, script) {
	const result = spawnSync(process.execPath, [join(root, 'scripts', script)], { encoding: 'utf8' })
	return { status: result.status, out: result.stdout + result.stderr }
}

/**
 * Write a JSON file, creating its folder.
 *
 * @param {string} file The path.
 * @param {object} data The content.
 * @return {void}
 */
function writeJson(file, data) {
	mkdirSync(dirname(file), { recursive: true })
	writeFileSync(file, JSON.stringify(data))
}

/**
 * A node tree whose lockfile pins the library at one version and whose install holds another.
 *
 * @param {string} locked The locked version.
 * @param {string} installed The installed version.
 * @return {string} The tree's root.
 */
function nodeTree(locked, installed) {
	const root = treeWith('check-node-deps-drift.js')
	writeJson(join(root, 'package-lock.json'), { packages: { 'node_modules/@conduction/nextcloud-vue': { version: locked } } })
	writeJson(join(root, 'node_modules', '@conduction', 'nextcloud-vue', 'package.json'), { version: installed })
	return root
}

after(() => {
	for (const root of trees) {
		rmSync(root, { recursive: true, force: true })
	}
})

describe('boot-integrity dependency drift', () => {
	/** @spec openspec/specs/boot-integrity/spec.md#scenario-a-drifted-node_modules-install-fails-loudly */
	it('fails with both versions when node_modules disagrees with the lockfile', () => {
		const { status, out } = run(nodeTree('2.2.0-vue3.2', '1.0.0-beta.215'), 'check-node-deps-drift.js')
		assert.equal(status, 1)
		assert.match(out, /locked 2\.2\.0-vue3\.2, installed 1\.0\.0-beta\.215/)
	})

	/** @spec openspec/specs/boot-integrity/spec.md#scenario-a-correctly-installed-tree-passes */
	it('passes when the installed version equals the locked one', () => {
		const { status, out } = run(nodeTree('2.2.0-vue3.2', '2.2.0-vue3.2'), 'check-node-deps-drift.js')
		assert.equal(status, 0)
		assert.match(out, /PASS/)
	})

	/** @spec openspec/specs/boot-integrity/spec.md#scenario-a-missing-vendor-package-is-distinguished-from-a-permission-failure */
	it('reports a missing vendor package as not installed, and says whether vendor is writable', () => {
		const root = treeWith('check-composer-deps-drift.js')
		writeJson(join(root, 'composer.lock'), { packages: [], 'packages-dev': [{ name: 'conduction/hydra-gates', version: '1.4.0' }] })
		mkdirSync(join(root, 'vendor'))
		const { status, out } = run(root, 'check-composer-deps-drift.js')
		assert.equal(status, 1)
		assert.match(out, /conduction\/hydra-gates: locked 1\.4\.0, NOT INSTALLED/)
		assert.doesNotMatch(out, /installed 1\.4\.0/)
		assert.match(out, /vendor\/ writable by this account: (yes|NO)/)
	})
})
