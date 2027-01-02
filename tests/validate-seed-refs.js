#!/usr/bin/env node
// SPDX-License-Identifier: EUPL-1.2
// Copyright (C) 2026 Conduction B.V.
//
// validate-seed-refs.js — asserts that every object reference in humaniq's SEED
// data is written in a form OpenRegister can actually import.
//
// Why this exists (the defect it closes):
//
//   Seed objects live in lib/Settings/register.d/*.json under
//   `components.objects` and address each other by slug. The properties that
//   carry those references are declared `$ref: <Schema>` and are normally also
//   `format: uuid` (OpenRegister's own ValidateObject rewrites a `$ref`
//   relation property to a uuid-patterned string, so the relation IS a uuid by
//   OpenRegister's model). A literal slug therefore fails validation inside
//   saveObject() and the whole seed object is DROPPED — silently, as a log
//   line, while the import as a whole still reports success.
//
//   On 2026-08-21 that had eaten 103 of the 107 references in the seed set:
//   a fresh install (and every CI e2e run) came up with a largely empty
//   register. It surfaced only as an unrelated-looking e2e failure — the
//   seeded 2026-05 payslip never rendering on /mijn/loonstroken.
//
// THE SANCTIONED FORM (read from OpenRegister's
// lib/Service/Configuration/ImportHandler.php::resolveSeedReferenceTokens()):
//
//   "employeeId": "@ref:employee-jansen"                — by slug
//   "employeeId": "@ref:Employee:employee-jansen"       — by schema + slug
//
//   ImportHandler runs BEFORE the import loop. It mints/reuses a stable UUID
//   for every referenced target, writes it into that target's `@self.id`, then
//   replaces the tokens with that UUID — so validation never sees a slug. The
//   token must span the WHOLE string value (a token embedded in a longer
//   string is not recognised); it is matched recursively through nested
//   objects and arrays. A bare `@ref:<slug>` whose slug exists on more than
//   one object is AMBIGUOUS: ImportHandler logs a warning and leaves the token
//   unresolved, which then fails validation exactly like a bare slug did.
//
//   NOTE: ImportHandler only scans `components.objects`. Seed placed at the
//   top-level `objects` key is imported but its tokens are never resolved.
//
// WHAT THIS SCRIPT ENFORCES
//
//   For every seed object property whose schema declaration carries `$ref`:
//     1. a uuid value                      → OK (already resolved / real id)
//     2. `@ref:<slug>` / `@ref:<schema>:<slug>` that resolves to exactly one
//        seeded object                     → OK
//     3. `@ref:...` that resolves to nothing, or ambiguously → FAIL
//        (a dangling token is worse than a bare slug: it looks fixed)
//     4. a bare slug naming a seeded object → FAIL (must be promoted to
//        `@ref:`; this is the original defect)
//     5. a bare slug naming NOTHING        → FAIL, unless listed in
//        KNOWN_UNRESOLVED below. These are seed rows pointing at target
//        objects that were never authored; promoting them to `@ref:` would
//        only hide the missing target. The allowlist is exact and is itself
//        checked: a stale entry (the reference is gone, or its target now
//        exists) fails too, so the list cannot rot.
//
//   The merge is the same one SettingsService::loadConfiguration() performs —
//   base humaniq_register.json plus every register.d fragment in sorted order,
//   deep-merged, lists concatenated — because that is the document
//   ImportHandler actually receives. Checking a single fragment in isolation
//   would mis-resolve schemas that several fragments contribute to
//   (Employee, EmploymentContract and TimeEntry are each split across two).
//
// Usage:
//   node tests/validate-seed-refs.js
//
// Exit codes:
//   0 — every seed reference is importable
//   1 — at least one reference would be dropped or dangles

"use strict";

const fs = require("fs");
const path = require("path");

const REPO_ROOT = path.resolve(__dirname, "..");
const BASE_REGISTER = path.join(
	REPO_ROOT,
	"lib",
	"Settings",
	"humaniq_register.json",
);
const FRAGMENT_DIR = path.join(REPO_ROOT, "lib", "Settings", "register.d");
// Example records ship in demo.d and are imported with the demo dataset; their
// relations must resolve against the merged register and each other.
const EXAMPLES_DIR = path.join(REPO_ROOT, "lib", "Settings", "demo.d");

const UUID_RE =
	/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/;
const REF_PREFIX = "@ref:";

// Seed references whose TARGET OBJECT DOES NOT EXIST anywhere in the seed set.
//
// DELIBERATELY EMPTY, and it should stay that way. This list briefly held 24
// entries: the employees De Vries, Bakker and De Groot were referenced by
// contracts, timesheets, bookings, expenses, leave balances, sick-leave cases,
// attendance and org assignments, and PayrollGLPost pointed at a payroll run —
// none of which had ever been authored (`git log -S` confirmed the references
// were born dangling). The four missing objects now exist in hr-seed.json and
// every reference resolves.
//
// Adding an entry here is an EXEMPTION, not a fix: the seed object will still
// be dropped on import. It exists only so a reference waiting on data that has
// to be authored elsewhere can be recorded honestly instead of being papered
// over with an `@ref:` token that resolves to nothing. Write the reason next
// to the entry, and delete it as soon as the target lands.
//
// Format: '<referring object slug>.<property> -> <missing target slug>'
const KNOWN_UNRESOLVED = [];

function isPlainObject(value) {
	return (
		value !== null &&
		typeof value === "object" &&
		Array.isArray(value) === false
	);
}

/**
 * Deep-merge an overlay onto a base, mirroring
 * SettingsService::deepMergeConfig() / mergeConfigValue() exactly: two arrays
 * concatenate, two objects merge key-wise, anything else overwrites.
 */
function deepMerge(base, overlay) {
	for (const [key, value] of Object.entries(overlay)) {
		/* Skip the prototype keys. Seed files are repo-controlled, so this is
		   not a live attack surface, but a merge that walks __proto__ writes
		   onto Object.prototype and corrupts every later object in the
		   process - including the seed objects this script then validates,
		   which would make its verdict meaningless. */
		if (
			key === "__proto__" ||
			key === "constructor" ||
			key === "prototype"
		) {
			continue;
		}
		const current = base[key];
		if (Array.isArray(value) && Array.isArray(current)) {
			base[key] = current.concat(value);
		} else if (isPlainObject(value) && isPlainObject(current)) {
			deepMerge(current, value);
		} else {
			base[key] = value;
		}
	}
	return base;
}

function loadJson(file) {
	return JSON.parse(fs.readFileSync(file, "utf8"));
}

/** Build the effective register document the way SettingsService does. */
function buildEffectiveRegister() {
	const config = loadJson(BASE_REGISTER);
	const listJson = (dir) =>
		fs
			.readdirSync(dir)
			.filter((f) => f.endsWith(".json"))
			.sort()
			.map((f) => path.join(dir, f));
	const fragments = [...listJson(FRAGMENT_DIR), ...listJson(EXAMPLES_DIR)];
	// Remember which fragment each seed object came from, for readable output.
	const sourceBySlug = new Map();
	for (const fragment of fragments) {
		const data = loadJson(fragment);
		for (const object of (data.components && data.components.objects) ||
			[]) {
			const slug = object["@self"] && object["@self"].slug;
			if (slug) sourceBySlug.set(slug, fragment);
		}
		deepMerge(config, data);
	}
	return { config, sourceBySlug, fragments };
}

/** The `$ref` target of a property declaration, or null when it is not a relation. */
function relationTarget(property) {
	if (isPlainObject(property) === false) return null;
	if (typeof property.$ref === "string") return property.$ref;
	if (
		isPlainObject(property.items) &&
		typeof property.items.$ref === "string"
	)
		return property.items.$ref;
	return null;
}

/**
 * Fail when seed sits at the top-level `objects` key: ImportHandler imports it
 * but NEVER token-resolves it, so seed there can only ever hold real uuids.
 *
 * @param {object} config The effective register.
 */
function rejectTopLevelObjects(config) {
	if (Array.isArray(config.objects) && config.objects.length > 0) {
		console.error(
			"[validate-seed-refs] FAIL — seed objects found at the top-level `objects` key.",
		);
		console.error(
			"  ImportHandler::resolveSeedReferenceTokens() only scans components.objects;",
		);
		console.error(
			"  @ref: tokens placed here are never resolved. Move them under components.objects.",
		);
		process.exit(1);
	}
}

/**
 * Slug to the schemas of the objects carrying it. More than one makes a bare
 * @ref ambiguous.
 *
 * @param {Array<object>} objects The seed objects.
 * @return {Map<string, Array<string>>} The index.
 */
function slugIndex(objects) {
	const bySlug = new Map();
	for (const object of objects) {
		const self = object["@self"] || {};
		if (!self.slug) continue;
		if (bySlug.has(self.slug) === false) bySlug.set(self.slug, []);
		bySlug.get(self.slug).push(self.schema);
	}
	return bySlug;
}

/**
 * Why an `@ref:` value does not resolve, or null when it does.
 *
 * @param {string} value The `@ref:[<Schema>:]<slug>` value.
 * @param {Map<string, Array<string>>} bySlug The slug index.
 * @return {string|null} The reason, starting after the value.
 */
function refProblem(value, bySlug) {
	const reference = value.slice(REF_PREFIX.length);
	const colon = reference.indexOf(":");
	const slug = colon === -1 ? reference : reference.slice(colon + 1);
	const qualifier = colon === -1 ? null : reference.slice(0, colon);
	const targets = bySlug.get(slug) || [];
	if (targets.length === 0) {
		return `DANGLING: no seed object has slug "${slug}".`;
	}
	if (qualifier === null && targets.length > 1) {
		return (
			`AMBIGUOUS: slug "${slug}" exists on ${targets.join(", ")}.` +
			` ImportHandler leaves this unresolved; use "@ref:<Schema>:${slug}".`
		);
	}
	if (qualifier !== null && targets.includes(qualifier) === false) {
		return `no "${qualifier}" object has slug "${slug}" (found on ${targets.join(", ")}).`;
	}
	return null;
}

/**
 * Why a bare, non-uuid value on a relation property does not import, or null
 * when KNOWN_UNRESOLVED allows it (recorded in `tally.unresolvedSeen`).
 *
 * @param {string} value The value.
 * @param {string} key `<slug>.<property> -> <value>`.
 * @param {Map<string, Array<string>>} bySlug The slug index.
 * @param {object} tally The running tally.
 * @return {string|null} The reason, starting after the value.
 */
function bareValueProblem(value, key, bySlug, tally) {
	if (bySlug.has(value)) {
		return (
			`BARE SLUG on a $ref property.` +
			` "${value}" is a seeded object; write it as "@ref:${value}" or it fails validation and the object is dropped.`
		);
	}
	if (KNOWN_UNRESOLVED.includes(key)) {
		tally.unresolvedSeen.add(key);
		return null;
	}
	return (
		`bare value on a $ref property and no seed object has that slug.` +
		' Author the target and use "@ref:", or add it to KNOWN_UNRESOLVED with a reason.'
	);
}

/**
 * Check one value of a relation property and count it in `tally`.
 *
 * @param {string} where Where the object comes from, for the message.
 * @param {object} self The object's `@self`.
 * @param {string} name The property name.
 * @param {*} value The value.
 * @param {Map<string, Array<string>>} bySlug The slug index.
 * @param {object} tally The running tally.
 */
function checkRelationValue(where, self, name, value, bySlug, tally) {
	if (typeof value !== "string" || value === "") return;
	tally.checked++;
	if (UUID_RE.test(value)) {
		tally.ok++;
		return;
	}
	const problem = value.startsWith(REF_PREFIX)
		? refProblem(value, bySlug)
		: bareValueProblem(
				value,
				`${self.slug}.${name} -> ${value}`,
				bySlug,
				tally,
			);
	if (problem === null) {
		tally.ok++;
		return;
	}
	tally.failures.push(`${where}\n      ${name}: "${value}" — ${problem}`);
}

/**
 * Check every relation value of every seed object.
 *
 * A seed object that names another app's register (humaniq ships report templates
 * into OpenRegister's report-templates register) is imported into that register, so
 * its schema is not ours to check and it is skipped.
 *
 * @param {Array<object>} objects The seed objects.
 * @param {object} schemas Schema slug to schema.
 * @param {Map<string, string>} sourceBySlug Object slug to the file it came from.
 * @param {Set<string>} ownRegisters Slugs of the registers this app defines.
 * @return {object} The tally: failures, unresolvedSeen, ok and checked.
 */
function checkObjects(objects, schemas, sourceBySlug, ownRegisters) {
	const bySlug = slugIndex(objects);
	const tally = {
		failures: [],
		unresolvedSeen: new Set(),
		ok: 0,
		checked: 0,
	};
	for (const object of objects) {
		const self = object["@self"] || {};
		if (
			typeof self.register === "string" &&
			ownRegisters.has(self.register) === false
		)
			continue;
		const schema = schemas[self.schema];
		const where = `${sourceBySlug.get(self.slug) || "?"}  ${self.schema}/${self.slug}`;
		if (isPlainObject(schema) === false) {
			// OpenRegister skips an object whose schema it cannot find, with only a log line.
			tally.failures.push(
				`${where}\n      @self.schema: "${self.schema}" names no schema in the register`,
			);
			continue;
		}
		const properties = schema.properties || {};
		for (const [name, raw] of Object.entries(object)) {
			if (name.startsWith("@")) continue;
			if (relationTarget(properties[name]) === null) continue;
			for (const value of Array.isArray(raw) ? raw : [raw]) {
				checkRelationValue(where, self, name, value, bySlug, tally);
			}
		}
	}
	return tally;
}

/**
 * Print the failures and the stale allowlist entries, if any, and exit 1.
 *
 * @param {Array<string>} failures The failures.
 * @param {Array<string>} stale The stale KNOWN_UNRESOLVED entries.
 */
function failOnProblems(failures, stale) {
	if (failures.length === 0 && stale.length === 0) return;
	console.error("");
	if (failures.length > 0) {
		console.error(
			`[validate-seed-refs] FAIL — ${failures.length} seed reference(s) will not import:`,
		);
		for (const failure of failures) console.error(`  - ${failure}`);
	}
	if (stale.length > 0) {
		console.error("");
		console.error(
			`[validate-seed-refs] FAIL — ${stale.length} stale KNOWN_UNRESOLVED entr(ies); delete them:`,
		);
		for (const entry of stale) console.error(`  - ${entry}`);
	}
	process.exit(1);
}

function main() {
	const { config, sourceBySlug, fragments } = buildEffectiveRegister();
	const schemas = (config.components && config.components.schemas) || {};
	const objects = (config.components && config.components.objects) || [];

	rejectTopLevelObjects(config);
	const ownRegisters = new Set(
		Object.keys((config.components && config.components.registers) || {}),
	);
	const tally = checkObjects(objects, schemas, sourceBySlug, ownRegisters);

	// A stale allowlist entry is a failure of its own: it means the reference
	// was fixed or removed and the exemption was left behind.
	const stale = KNOWN_UNRESOLVED.filter(
		(entry) => tally.unresolvedSeen.has(entry) === false,
	);

	console.log(
		`[validate-seed-refs] ${fragments.length} fragments, ${objects.length} seed objects,` +
			` ${tally.checked} relation values checked.`,
	);
	console.log(
		`[validate-seed-refs] ${KNOWN_UNRESOLVED.length} known-unresolved references allowlisted` +
			" (missing target objects — see KNOWN_UNRESOLVED).",
	);

	failOnProblems(tally.failures, stale);

	console.log(
		`[validate-seed-refs] PASS — all ${tally.ok} seed relation values are importable.`,
	);
	process.exit(0);
}

main();
