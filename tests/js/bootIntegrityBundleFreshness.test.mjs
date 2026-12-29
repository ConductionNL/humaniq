/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The bundle-freshness check of boot-integrity, run against throwaway trees.
 *
 * The script finds its repository root from its own location, so each test
 * copies it (and its hash helper) into a temporary tree with a `src/` folder
 * and a fake bundle, and runs it as a child process.
 *
 * @spec openspec/specs/boot-integrity/spec.md
 */

import assert from 'node:assert/strict'
import { execFileSync, spawnSync } from 'node:child_process'
import { copyFileSync, mkdirSync, mkdtempSync, rmSync, utimesSync, writeFileSync } from 'node:fs'
import { createRequire } from 'node:module'
import { tmpdir } from 'node:os'
import { dirname, join } from 'node:path'
import { after, describe, it } from 'node:test'
import { fileURLToPath } from 'node:url'

const SCRIPTS = join(dirname(fileURLToPath(import.meta.url)), '..', '..', 'scripts')
const trees = []

/**
 * A tree with the check, a src/ file and a bundle.
 *
 * @return {string} The tree's root.
 */
function tree() {
	const root = mkdtempSync(join(tmpdir(), 'humaniq-fresh-'))
	trees.push(root)
	mkdirSync(join(root, 'scripts', 'lib'), { recursive: true })
	mkdirSync(join(root, 'src'))
	mkdirSync(join(root, 'js'))
	copyFileSync(join(SCRIPTS, 'check-bundle-freshness.js'), join(root, 'scripts', 'check-bundle-freshness.js'))
	copyFileSync(join(SCRIPTS, 'lib', 'source-hash.js'), join(root, 'scripts', 'lib', 'source-hash.js'))
	writeFileSync(join(root, 'src', 'main.js'), 'export default 1\n')
	writeFileSync(join(root, 'js', 'humaniq-main.js'), '// bundle\n')
	return root
}

/**
 * Run the check.
 *
 * @param {string} root The tree.
 * @param {string[]} args Extra arguments.
 * @return {{status: number, out: string}} Exit status and all output.
 */
function check(root, args = []) {
	const result = spawnSync(process.execPath, [join(root, 'scripts', 'check-bundle-freshness.js'), ...args], { encoding: 'utf8' })
	return { status: result.status, out: result.stdout + result.stderr }
}

/**
 * Record what the bundle was built from, as the postbuild step does.
 *
 * @param {string} root The tree.
 * @return {void}
 */
function recordBuild(root) {
	const { computeSourceHash } = createRequire(import.meta.url)(join(root, 'scripts', 'lib', 'source-hash.js'))
	const current = computeSourceHash(root)
	writeFileSync(join(root, 'js', 'build-info.json'), JSON.stringify({ sourceHash: current.sourceHash, listedBy: current.listedBy, builtAt: 'then', appVersion: '1.0.0' }))
}

after(() => {
	for (const root of trees) {
		rmSync(root, { recursive: true, force: true })
	}
})

describe('boot-integrity bundle freshness', () => {
	/** @spec openspec/specs/boot-integrity/spec.md#scenario-a-bundle-older-than-its-declared-source-is-flagged */
	it('flags a bundle built before the last commit of src/', () => {
		const root = tree()
		const git = (...args) => execFileSync('git', ['-C', root, ...args], { env: { ...process.env, GIT_COMMITTER_DATE: '2026-08-19T12:43:00Z', GIT_AUTHOR_DATE: '2026-08-19T12:43:00Z' }, stdio: 'ignore' })
		git('init', '-q')
		git('add', 'src')
		git('-c', 'user.name=t', '-c', 'user.email=t@example.com', 'commit', '-q', '-m', 'src')
		writeFileSync(join(root, 'js', '.build-stamp'), '2026-07-30T16:25:00Z\n')

		const { status, out } = check(root)
		assert.equal(status, 1)
		assert.match(out, /the bundle predates committed src\/ by 19\.8 day\(s\)/)
	})

	/** @spec openspec/specs/boot-integrity/spec.md#scenario-a-bundle-older-than-its-declared-source-is-flagged */
	it('names each src/ file committed after the bundle, once, with its commit time', () => {
		const root = tree()
		const commit = (date, message) => {
			const env = { ...process.env, GIT_COMMITTER_DATE: date, GIT_AUTHOR_DATE: date }
			execFileSync('git', ['-C', root, 'add', 'src'], { env, stdio: 'ignore' })
			execFileSync('git', ['-C', root, '-c', 'user.name=t', '-c', 'user.email=t@example.com', 'commit', '-q', '-m', message], { env, stdio: 'ignore' })
		}
		execFileSync('git', ['-C', root, 'init', '-q'], { stdio: 'ignore' })
		commit('2026-07-01T10:00:00Z', 'before the build')
		writeFileSync(join(root, 'src', 'main.js'), 'export default 2\n')
		writeFileSync(join(root, 'src', 'extra.js'), 'export default 3\n')
		commit('2026-08-10T10:00:00Z', 'after the build')
		writeFileSync(join(root, 'src', 'main.js'), 'export default 4\n')
		commit('2026-08-19T12:43:00Z', 'after the build again')
		writeFileSync(join(root, 'js', '.build-stamp'), '2026-07-30T16:25:00Z\n')

		const { status, out } = check(root)
		assert.equal(status, 1)
		const named = out.split('\n').filter((line) => line.includes('newer than the bundle:'))
		assert.deepEqual(named.map((line) => line.trim()), [
			'newer than the bundle: src/main.js (2026-08-19T12:43:00.000Z)',
			'newer than the bundle: src/extra.js (2026-08-10T10:00:00.000Z)',
		])
	})

	/** @spec openspec/specs/boot-integrity/spec.md#scenario-a-bundle-older-than-its-declared-source-is-flagged */
	it('passes a bundle built after the last commit of src/', () => {
		const root = tree()
		const git = (...args) => execFileSync('git', ['-C', root, ...args], { env: { ...process.env, GIT_COMMITTER_DATE: '2026-07-01T10:00:00Z', GIT_AUTHOR_DATE: '2026-07-01T10:00:00Z' }, stdio: 'ignore' })
		git('init', '-q')
		git('add', 'src')
		git('-c', 'user.name=t', '-c', 'user.email=t@example.com', 'commit', '-q', '-m', 'src')
		writeFileSync(join(root, 'js', '.build-stamp'), '2026-07-30T16:25:00Z\n')

		const { status, out } = check(root)
		assert.equal(status, 0)
		assert.match(out, /PASS/)
		assert.doesNotMatch(out, /newer than the bundle/)
	})

	/** @spec openspec/specs/boot-integrity/spec.md#scenario-a-ci-clone-uniform-mtimes-still-detects-staleness */
	it('detects changed source by content when every mtime is the same', () => {
		const root = tree()
		recordBuild(root)
		writeFileSync(join(root, 'src', 'main.js'), 'export default 2\n')
		const same = new Date('2026-12-01T00:00:00Z')
		for (const file of ['src/main.js', 'js/humaniq-main.js', 'js/build-info.json']) {
			utimesSync(join(root, file), same, same)
		}

		const { status, out } = check(root, ['--sidecar'])
		assert.equal(status, 1)
		assert.match(out, /src\/ has changed since this bundle was built/)
	})

	/** @spec openspec/specs/boot-integrity/spec.md#scenario-a-ci-clone-uniform-mtimes-still-detects-staleness */
	it('passes by content when the bundle was built from this exact src/', () => {
		const root = tree()
		recordBuild(root)

		const { status, out } = check(root, ['--sidecar'])
		assert.equal(status, 0)
		assert.match(out, /built from this exact src/)
	})
})
