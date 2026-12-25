<?php

/**
 * Reference Resolver
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * The DSL's reference grammar (jurisdiction-packs design.md D3):
 * `@input.*`, `@table.*`, `@step.*`, `@binding.*`, `@period.*`, `@pack.*`.
 *
 * A reference may carry a dynamic path segment — `@table.loonheffing.schijven[@binding.schijvenSet]`
 * — whose `[...]` content is itself a reference (or a literal index). That is
 * what turns NL's `schijvenSet()` PHP branch into a data lookup (REQ-JP-004:
 * the table-set selection is selected by data, not by an interpreter branch).
 *
 * **The `:cents` suffix.** `lib/Standards/tables/nl-2026.json` carries NO unit
 * marker on its leaves: `loonheffing.Lv` is `54` (euro) and
 * `zvw.werkgeversheffing` is `6.1` (a percentage) — both bare numbers. A
 * generic `@table.*` reader therefore cannot know which leaves are money.
 * Rather than teach the interpreter which NL leaves are euros (that would put
 * jurisdiction knowledge back into PHP, defeating the whole change), the
 * referencing PACK declares the unit: `@table.loonheffing.Lv:cents` converts
 * via `TaxTables`' own euro-to-cents rule, and a bare ref passes the leaf
 * through unconverted. Unit knowledge lives in config; the conversion itself
 * stays exactly where it is today (design.md D4).
 *
 * Every resolved table leaf's `{source, verified, placeholder}` provenance is
 * recorded onto the context, so a run can stamp it (design.md D11 gate 6).
 *
 * @category Payroll
 * @package  OCA\Humaniq\Payroll\Dsl
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-002
 * @spec openspec/specs/jurisdiction-packs/spec.md#REQ-JP-006
 */

declare(strict_types=1);

namespace OCA\Humaniq\Payroll\Dsl;

use OCA\Humaniq\Payroll\PayPeriod;
use RuntimeException;
use Throwable;

/**
 * Resolves a `@...` reference string against a `StepContext`.
 */
final class RefResolver {

	/**
	 * The closed set of reference namespaces.
	 *
	 * @var array<int, string>
	 */
	public const NAMESPACES = ['input', 'table', 'step', 'binding', 'period', 'pack'];

	/**
	 * The only cast suffix the reference grammar accepts.
	 *
	 * @var string
	 */
	private const CENTS_SUFFIX = ':cents';

	/**
	 * Whether a declared value is a reference rather than a literal.
	 *
	 * @param mixed $value The declared value.
	 *
	 * @return bool
	 */
	public function isRef(mixed $value): bool {
		return (is_string($value) === true && str_starts_with($value, '@') === true);
	}//end isRef()

	/**
	 * Resolve a declared parameter: a reference is resolved, anything else is
	 * a literal and passes through.
	 *
	 * @param mixed $value The declared value.
	 * @param StepContext $ctx The run context.
	 *
	 * @return mixed
	 *
	 * @throws DslException When the reference is malformed or unresolvable.
	 */
	public function value(mixed $value, StepContext $ctx): mixed {
		if ($this->isRef($value) === false) {
			return $value;
		}

		return $this->resolve((string)$value, $ctx);
	}//end value()

	/**
	 * Resolve a reference string.
	 *
	 * @param string $ref The reference, e.g. `@table.loonheffing.Lv:cents`.
	 * @param StepContext $ctx The run context.
	 *
	 * @return mixed
	 *
	 * @throws DslException When the reference is malformed or unresolvable.
	 */
	public function resolve(string $ref, StepContext $ctx): mixed {
		$body = substr($ref, 1);
		$cents = str_ends_with($body, self::CENTS_SUFFIX);
		if ($cents === true) {
			$body = substr($body, 0, (0 - strlen(self::CENTS_SUFFIX)));
		}

		$segments = $this->segments($body, $ref);
		$namespace = array_shift($segments);

		if ($namespace === null || in_array($namespace, self::NAMESPACES, true) === false) {
			throw new DslException('Pack: onbekende verwijzings-namespace in "' . $ref . '" (toegestaan: @' . implode(', @', self::NAMESPACES) . ').');
		}

		if ($cents === true && $namespace !== 'table') {
			throw new DslException('Pack: het ":cents"-achtervoegsel geldt alleen voor @table-verwijzingen, niet voor "' . $ref . '".');
		}

		$parsed = new ParsedRef();
		$parsed->ref = $ref;
		$parsed->namespace = $namespace;
		$parsed->cents = $cents;
		$parsed->path = $this->pathKeys(segments: $segments, ctx: $ctx);

		return $this->inNamespace(parsed: $parsed, ctx: $ctx);
	}//end resolve()

	/**
	 * Turn reference segments into path keys.
	 *
	 * @param array<int, string|array<string, string>> $segments The segments after the namespace.
	 * @param StepContext        $ctx      The run context.
	 *
	 * @return array<int, mixed> The path keys.
	 */
	private function pathKeys(array $segments, StepContext $ctx): array {
		$path = [];
		foreach ($segments as $segment) {
			$path[] = $this->segmentKey($segment, $ctx);
		}

		return $path;
	}//end pathKeys()

	/**
	 * Dispatch a parsed reference to its namespace.
	 *
	 * @param ParsedRef   $parsed The reference, its namespace, path and cast.
	 * @param StepContext $ctx    The run context.
	 *
	 * @return mixed
	 *
	 * @throws DslException When the reference is unresolvable.
	 */
	private function inNamespace(ParsedRef $parsed, StepContext $ctx): mixed {
		if ($parsed->namespace === 'table') {
			return $this->table(parsed: $parsed, ctx: $ctx);
		}

		if (count($parsed->path) !== 1) {
			throw new DslException('Pack: verwijzing "' . $parsed->ref . '" moet precies één segment na @' . $parsed->namespace . ' hebben.');
		}

		$field = $parsed->path[0];

		return match ($parsed->namespace) {
			'input' => $ctx->input($field),
			'step' => $ctx->step($field),
			'binding' => $ctx->binding($field),
			'pack' => $ctx->meta($field),
			default => $this->period($field, $ctx, $parsed->ref),
		};

	}//end inNamespace()

	/**
	 * Resolve an `@table.*` reference, recording the leaf's provenance.
	 *
	 * @param ParsedRef   $parsed The reference, its path and cast.
	 * @param StepContext $ctx    The run context.
	 *
	 * @return mixed
	 *
	 * @throws DslException When the leaf does not exist.
	 */
	private function table(ParsedRef $parsed, StepContext $ctx): mixed {
		try {
			$leaf = $ctx->tables()->resolveLeaf($parsed->path, $parsed->cents);
		} catch (RuntimeException $e) {
			throw new DslException('Pack: onbekende tabelverwijzing "' . $parsed->ref . '" (' . $e->getMessage() . ').', 0, $e);
		}

		if ($leaf['provenance'] !== null) {
			$ctx->setProvenance($leaf['provenance']);
		}

		return $leaf['value'];
	}//end table()

	/**
	 * Resolve an `@period.*` reference. The period is a supplied string, never
	 * a clock read (REQ-JP-008). Every grain `PayPeriod` knows resolves: a
	 * month, a four-week period and a week.
	 *
	 * @param string $field The period field (`year`, `lastDay` or `tijdvak`).
	 * @param StepContext $ctx The run context.
	 * @param string $ref The original reference (for errors).
	 *
	 * @return mixed
	 *
	 * @throws DslException When the field is unknown or the period is unparseable.
	 *
	 * @spec openspec/specs/payroll-period-edge-cases/spec.md#REQ-PPE-001
	 *
	 * @SuppressWarnings(PHPMD.StaticAccess) PayPeriod::parse is the pure value-object factory every period reader uses.
	 */
	private function period(string $field, StepContext $ctx, string $ref): mixed {
		$id = $ctx->period();

		try {
			$period = PayPeriod::parse($id);
		} catch (Throwable $e) {
			throw new DslException('Pack: onleesbare periode "' . $id . '" bij verwijzing "' . $ref . '".', 0, $e);
		}

		return match ($field) {
			// The id's own year: the ISO year of a week or four-week period, whose first day may fall in December.
			'year' => (int)substr($period->id, 0, 4),
			'lastDay' => $period->lastDay->format('Y-m-d'),
			'tijdvak' => $period->tijdvak,
			default => throw new DslException('Pack: onbekend periodeveld "' . $ref . '" (toegestaan: @period.year, @period.lastDay, @period.tijdvak).'),
		};

	}//end period()

	/**
	 * Resolve one path segment to its key: a `[...]` index whose content is a
	 * reference resolves through the context, anything else is a literal key.
	 *
	 * @param string|array<string, string> $segment The parsed segment.
	 * @param StepContext $ctx The run context.
	 *
	 * @return string
	 */
	private function segmentKey(string|array $segment, StepContext $ctx): string {
		if (is_string($segment) === true) {
			return $segment;
		}

		$inner = $segment['index'];
		if ($this->isRef($inner) === false) {
			return $inner;
		}

		return $this->stringify($this->resolve($inner, $ctx));
	}//end segmentKey()

	/**
	 * Canonical string form of a resolved dynamic index.
	 *
	 * @param mixed $value The resolved index value.
	 *
	 * @return string
	 *
	 * @throws DslException When the value cannot address a path segment.
	 */
	private function stringify(mixed $value): string {
		if (is_bool($value) === true) {
			return $value === true ? 'true' : 'false';
		}

		if (is_string($value) === true || is_int($value) === true) {
			return (string)$value;
		}

		throw new DslException('Pack: een dynamische padverwijzing moet een string, int of bool opleveren.');
	}//end stringify()

	/**
	 * Split a reference body into segments, treating `[...]` groups as single
	 * (possibly dynamic) segments.
	 *
	 * @param string $body The reference body (without the leading `@` and any cast).
	 * @param string $ref The original reference (for errors).
	 *
	 * @return array<int, string|array<string, string>>
	 *
	 * @throws DslException When a bracket group is unbalanced.
	 */
	private function segments(string $body, string $ref): array {
		$state = ['segments' => [], 'buffer' => '', 'index' => 0];
		$length = strlen($body);

		while ($state['index'] < $length) {
			$state = $this->segmentStep(state: $state, source: ['body' => $body, 'ref' => $ref]);
		}

		return $this->flush($state['segments'], $state['buffer']);
	}//end segments()

	/**
	 * Consume the character (or the whole `[...]` group) at the scan position.
	 *
	 * @param array{segments: array<int, string|array<string, string>>, buffer: string, index: int} $state The scan so far.
	 * @param array{body: string, ref: string} $source The reference body and the original reference (for errors).
	 *
	 * @return array{segments: array<int, string|array<string, string>>, buffer: string, index: int} The scan after the step.
	 *
	 * @throws DslException When a bracket group is unbalanced.
	 */
	private function segmentStep(array $state, array $source): array {
		['body' => $body, 'ref' => $ref] = $source;
		$char = $body[$state['index']];

		if ($char === '[') {
			[$group, $index] = self::bracketSegment(body: $body, open: [$state['index'], $ref]);
			return ['segments' => [...$this->flush($state['segments'], $state['buffer']), $group], 'buffer' => '', 'index' => $index];
		}

		if ($char === '.') {
			return ['segments' => $this->flush($state['segments'], $state['buffer']), 'buffer' => '', 'index' => ($state['index'] + 1)];
		}

		$state['buffer'] .= $char;
		$state['index']++;

		return $state;
	}//end segmentStep()

	/**
	 * Read the `[...]` group opening at an index as one dynamic segment.
	 *
	 * @param string           $body The reference body.
	 * @param array{0: int, 1: string} $open The index of the opening bracket and the original reference.
	 *
	 * @return array{0: array<string, string>, 1: int} The segment and the index after its closing bracket.
	 *
	 * @throws DslException When the bracket group is unbalanced.
	 */
	private static function bracketSegment(string $body, array $open): array {
		$close = self::closingBracket(body: $body, open: $open);

		return [['index' => substr($body, ($open[0] + 1), ($close - $open[0] - 1))], ($close + 1)];

	}//end bracketSegment()

	/**
	 * Where the `[` group opened at an offset closes.
	 *
	 * @param string                  $body The reference body.
	 * @param array{0: int, 1: string} $open The offset of the `[` and the original reference (for errors).
	 *
	 * @return int
	 *
	 * @throws DslException When the group is not closed.
	 */
	private static function closingBracket(string $body, array $open): int {
		$close = strpos($body, ']', $open[0]);
		if ($close === false) {
			throw new DslException('Pack: ongebalanceerde "[" in verwijzing "' . $open[1] . '".');
		}

		return $close;
	}//end closingBracket()

	/**
	 * Append a non-empty literal buffer as a segment.
	 *
	 * @param array<int, string|array<string, string>> $segments The segments so far.
	 * @param string $buffer The pending literal.
	 *
	 * @return array<int, string|array<string, string>>
	 */
	private function flush(array $segments, string $buffer): array {
		if ($buffer !== '') {
			$segments[] = $buffer;
		}

		return $segments;
	}//end flush()

}//end class
