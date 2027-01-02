<?php

/**
 * Pack Validator
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * Every gate an uploaded pack must pass before it can pay anybody
 * (jurisdiction-packs design.md D11, ADR-101 decision 4). All of them BLOCK at
 * upload; none of them is optional, because the payload of that endpoint
 * determines people's wages.
 *
 * | # | gate                                                        | failure |
 * |---|-------------------------------------------------------------|---------|
 * | 1 | Structure — envelope + leaves                                | reject  |
 * | 2 | Vocabulary — every `op` known                                | reject, naming the op |
 * | 3 | References — `@table.*` resolves; `@step.*` names an EARLIER step; DAG, no cycles | reject, naming the ref |
 * | 4 | Handler resolution — every `phpStep` on the allow-list       | reject, naming the handler |
 * | 5 | **Self-test dry-run — REQUIRED, >= 1 vector, run in-process** | reject on any mismatch |
 * | 6 | Provenance — unverified/placeholder leaves stamped, not blocked | activate + stamp |
 * | 8 | Bounds — step count + expression depth caps                  | reject over cap |
 * | 9 | No accidental shadowing of a bundled pack                    | reject unless explicitly overridden |
 *
 * (Gate 7, admin-only upload, is the controller's `AuthorizedAdminSetting`.)
 *
 * **Gate 5 is the keystone, and it pays for itself immediately.** A pack that
 * cannot reproduce its own declared arithmetic never activates — and the NL
 * pack's self-test block IS the 9 existing golden fixtures. So the machinery
 * that gates a third-party Estonian pack is the exact machinery that proves
 * the NL migration was behaviour-identical. One mechanism, two jobs, and the
 * acceptance contract is enforced by production code rather than by a test
 * someone could later "fix".
 *
 * **Forward references cannot exist**, so cycles cannot either: gate 3 walks
 * bindings and steps in declared order and rejects any reference to something
 * not yet declared. A pack is a finite DAG by construction, not by inspection.
 *
 * @category Payroll
 * @package  OCA\Humaniq\Payroll
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-005
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-006
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-008
 */

declare(strict_types=1);

namespace OCA\Humaniq\Payroll;

use OCA\Humaniq\Payroll\Dsl\DslException;
use OCA\Humaniq\Payroll\Dsl\PackInterpreter;
use OCA\Humaniq\Payroll\Dsl\RefResolver;
use OCA\Humaniq\Payroll\Dsl\Vocabulary;
use RuntimeException;

/**
 * Blocking validation for a jurisdiction pack.
 */
final class PackValidator {

	/**
	 * The maximum number of steps a pack may declare (REQ-JP-008).
	 *
	 * @var int
	 */
	public const MAX_STEPS = 200;

	/**
	 * The maximum number of bindings a pack may declare (REQ-JP-008).
	 *
	 * @var int
	 */
	public const MAX_BINDINGS = 200;

	/**
	 * The envelope fields every pack must declare.
	 *
	 * @var array<int, string>
	 */
	public const REQUIRED_FIELDS = ['id', 'jurisdiction', 'taxYear', 'packVersion', 'dslVersion', 'tables', 'currency', 'grossRef', 'inputs', 'steps', 'selfTest'];

	/**
	 * The interpreter contract this validator implements.
	 *
	 * @var string
	 */
	public const DSL_VERSION = '1.0';

	/**
	 * The keys every step/binding may carry regardless of op.
	 *
	 * @var array<int, string>
	 */
	private const COMMON_KEYS = ['id', 'op', 'incidence', 'when', 'round', '_note'];

	/**
	 * The per-op allow-list of declared keys. Anything outside it is rejected
	 * — which is how a pack carrying a class path, a callable or an inline
	 * code string is refused (REQ-JP-005).
	 *
	 * @var array<string, array<int, string>>
	 */
	private const OP_KEYS = [
		'rate' => ['base', 'rate'],
		'cappedRate' => ['base', 'rate', 'cap'],
		'bracket' => ['value', 'table', 'unit', 'mode'],
		'band' => ['value', 'table', 'unit'],
		'taper' => ['base', 'value', 'threshold', 'rate', 'floor'],
		'piecewiseAccrue' => ['value', 'segments', 'tail', 'zeroAbove', 'roundTerm'],
		'quantize' => ['value', 'step', 'mode'],
		'clamp' => ['value', 'min', 'max'],
		'match' => ['on', 'cases', 'default'],
		'expr' => ['expression'],
		'phpStep' => ['handler', 'params'],
	];

	/**
	 * The golden-vector self-test (gate 5).
	 *
	 * @var PackSelfTester
	 */
	private readonly PackSelfTester $selfTester;

	/**
	 * @param Vocabulary $vocab The closed DSL vocabulary.
	 * @param PackInterpreter $interpreter The interpreter used for the self-test dry-run.
	 * @param CalculationInputMapper $mapper The boundary mapper, shared with the façade.
	 * @param StepHandlerRegistry|null $handlers The escape-hatch allow-list (defaults to the shipped, empty one).
	 */
	public function __construct(
		private readonly Vocabulary $vocab = new Vocabulary(),
		PackInterpreter $interpreter = new PackInterpreter(),
		CalculationInputMapper $mapper = new CalculationInputMapper(),
		private readonly ?StepHandlerRegistry $handlers = null,
	) {
		$this->selfTester = new PackSelfTester(interpreter: $interpreter, mapper: $mapper);
	}//end __construct()

	/**
	 * Run every blocking gate. Returns the provenance of any unverified or
	 * placeholder leaves the pack resolved (gate 6 — stamped, never blocking).
	 *
	 * @param JurisdictionPack $pack The pack to validate.
	 * @param TaxTables $tables The tables the pack's `@table.*` refs resolve against.
	 * @param PackRepository|null $bundled The bundled packs, for the shadowing gate.
	 * @param bool $override Whether an admin explicitly activated this pack as a recorded override.
	 *
	 * @return array<int, array<string, mixed>> The unverified/placeholder provenance to stamp on runs.
	 *
	 * @throws DslException When any gate fails, naming the offending op, ref, handler or bound.
	 *
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-005
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-006
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-008
	 */
	public function validate(JurisdictionPack $pack, TaxTables $tables, ?PackRepository $bundled = null, bool $override = false): array {
		$this->structure($pack);
		$this->bounds($pack);
		$this->shadowing($pack, $bundled, $override);
		$this->declarations($pack, $tables);

		return $this->selfTester->run($pack, $tables);
	}//end validate()

	/**
	 * Gate 1 — the envelope and its leaves.
	 *
	 * @param JurisdictionPack $pack The pack.
	 *
	 * @return void
	 *
	 * @throws DslException When a required field is absent or ill-typed.
	 */
	private function structure(JurisdictionPack $pack): void {
		$raw = $pack->raw();

		foreach (self::REQUIRED_FIELDS as $field) {
			if (array_key_exists($field, $raw) === false) {
				throw new DslException('Pack: verplicht veld "' . $field . '" ontbreekt.');
			}
		}

		$this->identity($pack);

		if ($pack->steps() === []) {
			throw new DslException('Pack: "steps" mag niet leeg zijn.');
		}

		if ($this->vocab->refs()->isRef($pack->grossRef()) === false) {
			throw new DslException('Pack: "grossRef" moet een verwijzing zijn naar de brutobasis waarvan de incidence-fold aftrekt, kreeg "' . $pack->grossRef() . '".');
		}

	}//end structure()

	/**
	 * The identity leaves: jurisdiction, tax year and the two versions.
	 *
	 * @param JurisdictionPack $pack The pack.
	 *
	 * @return void
	 *
	 * @throws DslException When an identity leaf is ill-formed or unsupported.
	 */
	private function identity(JurisdictionPack $pack): void {
		if (preg_match('/^[A-Z]{2}$/', $pack->jurisdiction()) !== 1) {
			throw new DslException('Pack: "jurisdiction" moet een ISO 3166-1 alpha-2 code zijn, kreeg "' . $pack->jurisdiction() . '".');
		}

		if ($pack->taxYear() < 1900 || $pack->taxYear() > 2999) {
			throw new DslException('Pack: "taxYear" moet een jaartal zijn, kreeg "' . $pack->taxYear() . '".');
		}

		$this->versions($pack);

	}//end identity()

	/**
	 * Refuse a pack whose own version is not semver or whose DSL version this interpreter does not run.
	 *
	 * @param JurisdictionPack $pack The pack.
	 *
	 * @return void
	 *
	 * @throws DslException When either version is wrong.
	 */
	private function versions(JurisdictionPack $pack): void {
		if (preg_match('/^\d+\.\d+\.\d+$/', $pack->packVersion()) !== 1) {
			throw new DslException('Pack: "packVersion" moet semver zijn, kreeg "' . $pack->packVersion() . '".');
		}

		if ($pack->dslVersion() !== self::DSL_VERSION) {
			throw new DslException('Pack: "dslVersion" ' . $pack->dslVersion() . ' wordt niet ondersteund door deze interpreter (' . self::DSL_VERSION . ').');
		}

	}//end versions()

	/**
	 * Gate 8 — declared bounds, so a pack cannot exhaust the host.
	 *
	 * @param JurisdictionPack $pack The pack.
	 *
	 * @return void
	 *
	 * @throws DslException When a bound is exceeded.
	 */
	private function bounds(JurisdictionPack $pack): void {
		if (count($pack->steps()) > self::MAX_STEPS) {
			throw new DslException('Pack: ' . count($pack->steps()) . ' stappen overschrijdt de bovengrens van ' . self::MAX_STEPS . '.');
		}

		if (count($pack->bindings()) > self::MAX_BINDINGS) {
			throw new DslException('Pack: ' . count($pack->bindings()) . ' bindings overschrijdt de bovengrens van ' . self::MAX_BINDINGS . '.');
		}

	}//end bounds()

	/**
	 * Gate 9 — an uploaded pack may not silently claim a `(jurisdiction, taxYear)`
	 * a bundled pack already owns. NL is the regression contract; it does not
	 * get overwritten by a stray upload.
	 *
	 * @param JurisdictionPack $pack The pack.
	 * @param PackRepository|null $bundled The bundled packs.
	 * @param bool $override Whether an admin explicitly activated this as a recorded override.
	 *
	 * @return void
	 *
	 * @throws DslException When the pack would shadow a bundled pack without an explicit override.
	 */
	private function shadowing(JurisdictionPack $pack, PackRepository|null $bundled, bool $override): void {
		if ($pack->isBundled() === true || $bundled === null || $override === true) {
			return;
		}

		if ($bundled->bundledFor($pack->jurisdiction(), $pack->taxYear()) !== null) {
			throw new DslException(
				'Pack: er is al een meegeleverd pack voor ' . $pack->jurisdiction() . ' ' . $pack->taxYear() . '. Een upload mag dat niet stilzwijgend overschrijven — een beheerder moet deze override expliciet activeren.'
			);
		}

	}//end shadowing()

	/**
	 * Gates 2, 3 and 4 over every binding and step, in declared order.
	 *
	 * @param JurisdictionPack $pack The pack.
	 * @param TaxTables $tables The tables.
	 *
	 * @return void
	 *
	 * @throws DslException When an op, reference or handler does not resolve.
	 */
	private function declarations(JurisdictionPack $pack, TaxTables $tables): void {
		$check = $this->declarationCheck(pack: $pack, tables: $tables);
		foreach ($pack->bindings() as $binding) {
			$this->declareBinding(binding: $binding, check: $check);
		}

		foreach ($pack->steps() as $step) {
			$this->declareStep(step: $step, check: $check);
		}

		$check->where = '"grossRef"';
		$this->refs(refs: [$pack->grossRef()], check: $check);

	}//end declarations()

	/**
	 * A declaration check over the pack's inputs, with no binding or step declared yet.
	 *
	 * @param JurisdictionPack $pack   The pack.
	 * @param TaxTables        $tables The tables.
	 *
	 * @return PackDeclarationCheck
	 */
	private function declarationCheck(JurisdictionPack $pack, TaxTables $tables): PackDeclarationCheck {
		$check = new PackDeclarationCheck();
		$check->tables = $tables;
		$check->scope = [
			'input' => array_keys($pack->inputs()),
			'binding' => [],
			'step' => [],
		];

		return $check;
	}//end declarationCheck()

	/**
	 * Check one binding, then declare it: no incidence, a `using` spec that
	 * passes gates 2, 3 and 4.
	 *
	 * @param array<string, mixed> $binding The binding.
	 * @param PackDeclarationCheck $check   The check so far.
	 *
	 * @return void
	 *
	 * @throws DslException When the binding is malformed or its spec does not resolve.
	 */
	private function declareBinding(array $binding, PackDeclarationCheck $check): void {
		$id = $this->declaredId($binding, 'binding');
		if (array_key_exists('incidence', $binding) === true) {
			throw new DslException('Pack: binding "' . $id . '" declareert incidence; alleen stappen doen dat (een binding is geen geld).');
		}

		$using = ($binding['using'] ?? null);
		if (is_array($using) === false) {
			throw new DslException('Pack: binding "' . $id . '" mist het veld "using".');
		}

		$check->where = 'binding "' . $id . '"';
		$this->spec(spec: $using, check: $check);
		$check->scope['binding'][] = $id;
	}//end declareBinding()

	/**
	 * Check one step, then declare it: one known incidence, a spec that
	 * passes gates 2, 3 and 4.
	 *
	 * @param array<string, mixed> $step  The step.
	 * @param PackDeclarationCheck $check The check so far.
	 *
	 * @return void
	 *
	 * @throws DslException When the step is malformed or its spec does not resolve.
	 */
	private function declareStep(array $step, PackDeclarationCheck $check): void {
		$id = $this->declaredId($step, 'step');
		$this->incidence($step, $id);
		$check->where = 'stap "' . $id . '"';
		$this->spec(spec: $step, check: $check);
		$check->scope['step'][] = $id;
	}//end declareStep()

	/**
	 * A declaration's id.
	 *
	 * @param array<string, mixed> $node The declaration.
	 * @param string $kind The declaration kind.
	 *
	 * @return string
	 *
	 * @throws DslException When the id is absent or malformed.
	 */
	private function declaredId(array $node, string $kind): string {
		$id = (string)($node['id'] ?? '');
		if (preg_match('/^[A-Za-z][A-Za-z0-9_]*$/', $id) !== 1) {
			throw new DslException('Pack: elke ' . $kind . ' heeft een alfanumerieke "id" nodig, kreeg "' . $id . '".');
		}

		return $id;
	}//end declaredId()

	/**
	 * Every step declares exactly one incidence from the closed vocabulary
	 * (REQ-JP-003), and never a net step — net is the interpreter's fold.
	 *
	 * @param array<string, mixed> $step The step.
	 * @param string $id The step id.
	 *
	 * @return void
	 *
	 * @throws DslException When the incidence is absent or unknown.
	 */
	private function incidence(array $step, string $id): void {
		$incidence = (string)($step['incidence'] ?? '');

		if (in_array($incidence, PackInterpreter::INCIDENCES, true) === false) {
			throw new DslException(
				'Pack: stap "' . $id . '" declareert incidence "' . $incidence . '"; toegestaan: ' . implode(', ', PackInterpreter::INCIDENCES) . '.'
			);
		}

	}//end incidence()

	/**
	 * Gate 2 + 4 for one spec, plus its references (gate 3).
	 *
	 * @param array<string, mixed> $spec  The declared spec.
	 * @param PackDeclarationCheck $check The ids declared so far, the tables and the label for error messages.
	 *
	 * @return void
	 *
	 * @throws DslException When the op, its keys, its handler or its refs are invalid.
	 */
	private function spec(array $spec, PackDeclarationCheck $check): void {
		$op = (string)($spec['op'] ?? '');
		$isPredicate = $this->isKnownPredicate(op: $op, check: $check);

		if ($isPredicate === false) {
			$this->keys(spec: $spec, check: $check);
		}

		if ($op === 'phpStep') {
			$this->handler($spec, $check->where);
		}

		$this->refs(refs: $this->collect($spec), check: $check);

	}//end spec()

	/**
	 * Whether a known op is a predicate; `derive` and an unknown op are refused.
	 *
	 * @param string               $op    The declared op.
	 * @param PackDeclarationCheck $check The check: the label for error messages.
	 *
	 * @return bool True for a predicate, false for a step op.
	 *
	 * @throws DslException When the op is `derive` or unknown.
	 */
	private function isKnownPredicate(string $op, PackDeclarationCheck $check): bool {
		$where = $check->where;
		if ($op === 'derive') {
			throw new DslException('Pack: ' . $where . ' gebruikt "derive" als op; "derive" hoort op de binding zelf, de berekening staat in "using".');
		}

		$isPredicate = in_array($op, $this->vocab->predicates()->vocabulary(), true);

		if ($this->vocab->ops()->has($op) === false && $isPredicate === false) {
			throw new DslException(
				'Pack: ' . $where . ' declareert de onbekende op "' . $op . '" (stap-ops: ' . implode(', ', $this->vocab->ops()->names()) . '; predicaten: ' . implode(', ', $this->vocab->predicates()->vocabulary()) . ').'
			);
		}

		return $isPredicate;
	}//end isKnownPredicate()

	/**
	 * Reject any key outside the op's allow-list — this is what refuses a step
	 * carrying a class path, a callable or an inline code string (REQ-JP-005).
	 *
	 * @param array<string, mixed> $spec  The declared spec.
	 * @param PackDeclarationCheck $check The check: the label for error messages.
	 *
	 * @return void
	 *
	 * @throws DslException When an unknown key is present.
	 */
	private function keys(array $spec, PackDeclarationCheck $check): void {
		$op = (string)($spec['op'] ?? '');
		$allowed = array_merge(self::COMMON_KEYS, (self::OP_KEYS[$op] ?? []));

		foreach (array_keys($spec) as $key) {
			if (in_array((string)$key, $allowed, true) === false) {
				throw new DslException(
					'Pack: ' . $check->where . ' declareert het onbekende veld "' . $key . '" voor op "' . $op . '". Een pack levert uitsluitend data — nooit code, een class-pad of een callable.'
				);
			}
		}

	}//end keys()

	/**
	 * Gate 4 — resolve the escape-hatch handler name against the compile-time
	 * allow-list, at VALIDATION time. An unknown handler rejects the upload,
	 * naming it; it never reaches a run to be silently skipped.
	 *
	 * @param array<string, mixed> $spec The declared spec.
	 * @param string $where A label for error messages.
	 *
	 * @return void
	 *
	 * @throws DslException When the handler is absent or not on the allow-list.
	 */
	private function handler(array $spec, string $where): void {
		$name = ($spec['handler'] ?? null);
		if (is_string($name) === false || trim($name) === '') {
			throw new DslException('Pack: ' . $where . ' gebruikt op "phpStep" maar declareert geen "handler"-naam.');
		}

		$registry = ($this->handlers ?? new StepHandlerRegistry());
		if ($registry->has($name) === false) {
			throw new DslException(
				'Pack: ' . $where . ' verwijst naar de onbekende phpStep-handler "' . $name . '". Handlers worden op validatietijd tegen een compile-time allow-list geresolved; een pack kan nooit zelf code leveren.'
			);
		}

	}//end handler()

	/**
	 * Gate 3 — every reference resolves, and names only things declared
	 * EARLIER (so the graph is acyclic by construction).
	 *
	 * @param array<int, string>   $refs  The references to check.
	 * @param PackDeclarationCheck $check The ids declared so far, the tables and the label for error messages.
	 *
	 * @return void
	 *
	 * @throws DslException When a reference does not resolve.
	 */
	private function refs(array $refs, PackDeclarationCheck $check): void {
		foreach ($refs as $ref) {
			foreach ($this->inner($ref) as $nested) {
				$this->ref(ref: $nested, check: $check);
			}

			$this->ref(ref: $ref, check: $check);
		}

	}//end refs()

	/**
	 * Check one reference.
	 *
	 * @param string               $ref   The reference.
	 * @param PackDeclarationCheck $check The ids declared so far, the tables and the label for error messages.
	 *
	 * @return void
	 *
	 * @throws DslException When the reference does not resolve.
	 */
	private function ref(string $ref, PackDeclarationCheck $check): void {
		$body = ltrim(substr($ref, 1));
		$namespace = strtok($body, '.[');

		if (in_array((string)$namespace, RefResolver::NAMESPACES, true) === false) {
			throw new DslException('Pack: ' . $check->where . ' gebruikt de onbekende verwijzing "' . $ref . '" (toegestaan: @' . implode(', @', RefResolver::NAMESPACES) . ').');
		}

		if ($namespace === 'table') {
			$this->tableRef(ref: $ref, check: $check);
			return;
		}

		if (in_array($namespace, ['period', 'pack'], true) === false) {
			$this->declaredEarlier(ref: $ref, check: $check);
		}

	}//end ref()

	/**
	 * Refuse a reference to a binding, step or input that is not declared
	 * before the declaration being checked.
	 *
	 * @param string               $ref   The reference, its namespace input, binding or step.
	 * @param PackDeclarationCheck $check The ids declared so far and the label for error messages.
	 *
	 * @return void
	 *
	 * @throws DslException When the reference names nothing declared earlier.
	 */
	private function declaredEarlier(string $ref, PackDeclarationCheck $check): void {
		$body = ltrim(substr($ref, 1));
		$namespace = strtok($body, '.[');
		$name = (string)strtok('.[');
		if (in_array($name, ($check->scope[$namespace] ?? []), true) === false) {
			throw new DslException(
				'Pack: ' . $check->where . ' verwijst naar "' . $ref . '", die niet eerder is gedeclareerd. Een stap mag alleen naar eerdere stappen/bindings verwijzen (geen forward refs, dus geen cycles).'
			);
		}
	}//end declaredEarlier()

	/**
	 * Resolve a STATIC `@table.*` reference against the corpus. A reference
	 * carrying a dynamic `[...]` segment cannot be resolved without a run —
	 * gate 5's self-test dry-run covers those, since it executes every branch
	 * the pack's own vectors reach.
	 *
	 * @param string               $ref   The reference.
	 * @param PackDeclarationCheck $check The tables and the label for error messages.
	 *
	 * @return void
	 *
	 * @throws DslException When the leaf does not exist.
	 */
	private function tableRef(string $ref, PackDeclarationCheck $check): void {
		if (str_contains($ref, '[') === true) {
			return;
		}

		$path = substr($ref, strlen('@table.'));
		$cents = str_ends_with($path, ':cents');
		if ($cents === true) {
			$path = substr($path, 0, (0 - strlen(':cents')));
		}

		try {
			$check->tables->resolveLeaf(explode('.', $path), $cents);
		} catch (RuntimeException $e) {
			throw new DslException('Pack: ' . $check->where . ' verwijst naar de onbekende tabelwaarde "' . $ref . '" (' . $e->getMessage() . ').', 0, $e);
		}

	}//end tableRef()

	/**
	 * The references nested inside a reference's `[...]` index groups.
	 *
	 * @param string $ref The reference.
	 *
	 * @return array<int, string>
	 */
	private function inner(string $ref): array {
		$matches = [];
		preg_match_all('/\[(@[^\]]+)\]/', $ref, $matches);

		return $matches[1];
	}//end inner()

	/**
	 * Collect every reference a spec uses, parsing `expr` expressions through
	 * the closed grammar on the way (which enforces gate 2's vocabulary and
	 * gate 8's depth bound without executing anything).
	 *
	 * @param mixed $node The spec node.
	 *
	 * @return array<int, string>
	 *
	 * @throws DslException When an expression is malformed or too deep.
	 */
	private function collect(mixed $node): array {
		if (is_string($node) === true) {
			return ($this->vocab->refs()->isRef($node) === true) ? [$node] : [];
		}

		if (is_array($node) === false) {
			return [];
		}

		return array_merge($this->expressionRefs(node: $node), $this->childRefs(node: $node));
	}//end collect()

	/**
	 * The references the children of a spec node use; notes and the parsed
	 * `expression` are skipped.
	 *
	 * @param array<int|string, mixed> $node The spec node.
	 *
	 * @return array<int, string>
	 *
	 * @throws DslException When an expression is malformed or too deep.
	 *
	 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-005
	 */
	private function childRefs(array $node): array {
		$refs = [];
		foreach ($node as $key => $child) {
			if ($key !== '_note' && $key !== 'expression') {
				$refs = array_merge($refs, $this->collect($child));
			}
		}

		return $refs;
	}//end childRefs()

	/**
	 * The references an `expr` step's expression reads; none for any other node.
	 *
	 * @param array<array-key, mixed> $node The node.
	 *
	 * @return list<string>
	 */
	private function expressionRefs(array $node): array {
		if (($node['op'] ?? null) !== 'expr' || is_string(($node['expression'] ?? null)) === false) {
			return [];
		}

		$expr = $this->vocab->expr();
		return $expr->refsOf($expr->parse($node['expression']));
	}//end expressionRefs()

}//end class
