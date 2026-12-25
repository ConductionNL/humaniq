/*!
 * SPDX-FileCopyrightText: 2026 Conduction B.V.
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The upload gates of the jurisdiction pack endpoint, driven through the
 * running app: a pack that breaks a gate is refused with a sentence that names
 * the offence, and nothing is stored. A well-formed pack is the positive
 * control, so a refusal means the gate bit and not that the endpoint is down.
 * Assertions are unconditional (ADR-074).
 */

import type { APIRequestContext } from "@playwright/test";

import { expect, request, test } from "@playwright/test";
import { randomUUID } from "node:crypto";
import { ADMIN_CREDENTIALS, resolveBaseURL } from "../base-url.ts";

const NC_URL = resolveBaseURL();
const PACKS = `${NC_URL}/index.php/apps/humaniq/api/payroll/packs`;
const HEADERS = { "OCS-APIRequest": "true", "Content-Type": "application/json" };

/* A pack id no other run uses, so a stored pack of this run is ours to remove. */
const PACK_ID = `zz-e2e-${randomUUID().slice(0, 8)}`;

type Step = Record<string, unknown>;

function exprStep(id: string, incidence: string, expression: string): Step {
	return { id, op: "expr", incidence, expression, round: { mode: "nearest", unit: "cent" } };
}

function vector(net: number): Record<string, unknown> {
	return { period: "2026-02", input: { gross: 100000 }, expected: { "@net": net } };
}

/** A minimal pack that passes every gate. */
function pack(overrides: Record<string, unknown> = {}): Record<string, unknown> {
	return {
		id: PACK_ID,
		jurisdiction: "ZZ",
		taxYear: 2026,
		packVersion: "1.0.0",
		dslVersion: "1.0",
		tables: "nl-2026",
		currency: "EUR",
		grossRef: "@input.gross",
		inputs: { gross: { type: "cents", required: true } },
		bindings: [],
		steps: [exprStep("tax", "reduces-net", "@input.gross * 10 / 100")],
		selfTest: { vectors: [vector(90000)] },
		...overrides,
	};
}

test.describe("jurisdiction packs — the upload gates", () => {
	let api: APIRequestContext;

	test.beforeAll(async () => {
		api = await request.newContext({ httpCredentials: { ...ADMIN_CREDENTIALS, send: "always" } });
	});

	test.afterAll(async () => {
		// Best effort: a pack is withdrawn by its object id, not by the pack id it
		// declares. (Withdrawing answered 500 on the sqlite sandbox stack; the
		// result is not asserted here for that reason.)
		for (const row of await listedPacks()) {
			if (row.packId === PACK_ID && row.active) {
				await api.post(`${PACKS}/${row.id}/deactivate`, { headers: HEADERS });
			}
		}
		await api.dispose();
	});

	/** Upload and return the status and the refusal sentence. */
	async function upload(body: Record<string, unknown>, override = false) {
		const res = await api.post(PACKS, { headers: HEADERS, data: { pack: body, override } });
		const json = await res.json().catch(() => ({}));
		return { status: res.status(), error: String(json.error ?? ""), json };
	}

	async function listedPacks(): Promise<Array<{ id: string; packId: string; active: boolean }>> {
		const res = await api.get(PACKS, { headers: HEADERS });
		expect(res.ok(), `pack list failed: ${res.status()}`).toBeTruthy();
		const body = await res.json();
		return (body.packs as Array<Record<string, unknown>>).map((p) => ({
			id: String(p.id),
			packId: String(p.packId),
			active: p.active === true,
		}));
	}

	async function listedIds(): Promise<string[]> {
		return (await listedPacks()).map((p) => p.packId);
	}

	test("an unknown op is rejected, naming it, and nothing is stored", async () => {
		// @e2e jurisdiction-packs::an-unknown-op-is-rejected-rather-than-ignored
		const bad = pack({ steps: [{ id: "x", op: "eval", incidence: "informative" }] });
		const res = await upload(bad);

		expect(res.status).toBe(400);
		expect(res.error).toContain('onbekende op "eval"');
		expect(await listedIds(), "a refused pack must not be stored").not.toContain(PACK_ID);
	});

	test("a pack cannot supply executable code", async () => {
		// @e2e jurisdiction-packs::a-pack-cannot-supply-executable-code
		const step = exprStep("x", "informative", "1");
		step.class = "OCA\\Humaniq\\Payroll\\PayrollCalculator::calculate";
		const res = await upload(pack({ steps: [step] }));

		expect(res.status).toBe(400);
		expect(res.error).toContain("nooit code, een class-pad of een callable");
	});

	test("a pack whose self-tests fail is rejected with both values", async () => {
		// @e2e jurisdiction-packs::a-pack-whose-self-tests-fail-is-rejected
		const res = await upload(pack({ selfTest: { vectors: [vector(99999)] } }));

		expect(res.status).toBe(400);
		expect(res.error).toContain("verwacht 99999 cent, berekend 90000 cent");
	});

	test("a pack with no self-test vectors is rejected", async () => {
		// @e2e jurisdiction-packs::a-pack-with-no-self-test-vectors-is-rejected
		const res = await upload(pack({ selfTest: { vectors: [] } }));

		expect(res.status).toBe(400);
		expect(res.error).toContain("ten minste één golden vector");
	});

	test("an upload cannot silently replace the bundled NL pack", async () => {
		// @e2e jurisdiction-packs::an-upload-cannot-silently-replace-the-bundled-nl-pack
		const res = await upload(pack({ id: "nl-2026", jurisdiction: "NL" }));

		expect(res.status).toBe(400);
		expect(res.error).toContain("beheerder moet deze override expliciet activeren");
	});

	test("a dangling table reference is rejected, naming it", async () => {
		// @e2e jurisdiction-packs::a-dangling-reference-is-rejected
		const res = await upload(
			pack({ steps: [exprStep("tax", "reduces-net", "@table.loonheffing.doesNotExist")] }),
		);

		expect(res.status).toBe(400);
		expect(res.error).toContain("@table.loonheffing.doesNotExist");
	});

	test("a well-formed pack is accepted and listed as active", async () => {
		const res = await upload(pack());

		expect(res.status, `a valid pack must be accepted: ${res.error}`).toBe(200);
		expect(res.json.packId).toBe(PACK_ID);
		expect(res.json.overridesBundled).toBe(false);
		expect(await listedIds(), "positive control: the accepted pack is listed").toContain(PACK_ID);

		const stored = (await listedPacks()).find((p) => p.packId === PACK_ID);
		expect(stored?.active, "an accepted pack is active").toBe(true);
	});
});
