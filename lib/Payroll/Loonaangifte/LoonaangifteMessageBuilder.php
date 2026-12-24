<?php

/**
 * LoonaangifteMessageBuilder
 *
 * Assembles the wage tax return from its income relationships: the message
 * header (GS p30-35), the declaration period (GS p35-37) and the collective
 * part (GS p38-55), each collective amount the sum of the unrounded
 * employee amounts cut to whole euros in the employer's favour (GS p38,
 * 0318), TotTeBet per condition 2315 and TotGen equal to it (0011). Pure:
 * the service supplies the data and stores the result.
 *
 * @category Payroll
 * @package  OCA\Humaniq\Payroll\Loonaangifte
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @link https://conduction.nl
 *
 * @spec openspec/specs/loonaangifte-message/spec.md#REQ-LAM-001
 */

declare(strict_types=1);

namespace OCA\Humaniq\Payroll\Loonaangifte;

/**
 * The wage tax return's header, period and collective part.
 *
 * @SuppressWarnings(PHPMD.StaticAccess) PersonPart::elfproef is a pure check.
 *
 * @spec openspec/specs/loonaangifte-message/spec.md#REQ-LAM-001
 */
final class LoonaangifteMessageBuilder {

	/**
	 * Each collective amount and the employee amount it sums, in the XSD's
	 * order (CollectieveAangifteType). The optional final levies and
	 * reductions are not sent: humaniq calculates none of them.
	 *
	 * @var array<string, string>
	 */
	public const COLLECTIVE = [
		'TotLnLbPh' => 'LnLbPh',
		'TotLnSV' => 'LnSV',
		'TotPrlnAofAnwLg' => 'PrlnAofAnwLg',
		'TotPrlnAofAnwHg' => 'PrlnAofAnwHg',
		'TotPrlnAofAnwUit' => 'PrlnAofAnwUit',
		'TotPrlnWhkAnw' => 'PrlnWhkAnw',
		'TotPrlnAwfAnwLg' => 'PrlnAwfAnwLg',
		'TotPrlnAwfAnwHg' => 'PrlnAwfAnwHg',
		'TotPrlnAwfAnwHz' => 'PrlnAwfAnwHz',
		'TotPrlnAwfAnwUit' => 'PrlnAwfAnwUit',
		'PrLnUFO' => 'PrLnUfo',
		'IngLbPh' => 'IngLbPh',
		'TotPrAofLg' => 'PrAofLg',
		'TotPrAofHg' => 'PrAofHg',
		'TotPrAofUit' => 'PrAofUit',
		'TotOpslWko' => 'OpslWko',
		'TotPrGediffWhk' => 'PrGediffWhk',
		'TotPrAwfLg' => 'PrAwfLg',
		'TotPrAwfHg' => 'PrAwfHg',
		'TotPrAwfHz' => 'PrAwfHz',
		'TotPrAwfUit' => 'PrAwfUit',
		'PrUFO' => 'PrUFO',
		'IngBijdrZvw' => 'BijdrZvw',
		'TotWghZvw' => 'WghZvw',
	];

	/**
	 * The amounts condition 2315 adds up to TotTeBet (GS p55).
	 *
	 * @var list<string>
	 */
	public const PAYABLE = [
		'IngLbPh', 'TotWghZvw', 'IngBijdrZvw', 'TotPrAofLg', 'TotPrAofHg', 'TotPrAofUit', 'TotOpslWko', 'TotPrGediffWhk',
		'TotPrAwfLg', 'TotPrAwfHg', 'TotPrAwfHz', 'TotPrAwfUit', 'PrUFO',
	];

	/**
	 * Build the message tree.
	 *
	 * @param array<string, mixed>                                                                                                                            $administration The hrAdministration.
	 * @param array<string, string>                                                                                                                           $header         idBer, createdAt, relNr, software.
	 * @param array{period: array{0: string, 1: string}, lines: list<array<string, mixed>>, corrections?: list<array{tree: array<string, mixed>, saldo: int}>} $return         The declaration period's first and last day; the income relationships (IncomeRelationshipLine::make: tree, cents, findings); and the corrections of earlier periods of the year that travel with this return (GS 2.4.1).
	 *
	 * @return array{tree: array<string, mixed>, collective: array<string, int>, findings: list<array<string, string>>}
	 *
	 * @spec openspec/specs/loonaangifte-message/spec.md#REQ-LAM-001
	 * @spec openspec/specs/loonaangifte-correction/spec.md#REQ-LHC-002
	 */
	public static function build(array $administration, array $header, array $return): array {
		['period' => $period, 'lines' => $lines] = $return;
		$corrections = ($return['corrections'] ?? []);
		$findings = self::allFindings(administration: $administration, header: $header, lines: $lines);

		[$collective, $collectivePart] = self::withCorrections(collective: self::collective($lines), corrections: $corrections);

		$tree = [
			'Bericht' => self::bericht($administration, $header),
			'AdministratieveEenheid' => [
				'LhNr' => (string)($administration['loonheffingennummer'] ?? ''),
				'NmIP' => mb_substr(trim((string)($administration['name'] ?? '')), 0, 200),
				'TijdvakAangifte' => [
					'DatAanvTv' => $period[0],
					'DatEindTv' => $period[1],
					'VolledigeAangifte' => [
						'CollectieveAangifte' => $collectivePart,
						'InkomstenverhoudingInitieel' => array_map(static fn (array $line): array => (array)($line['tree'] ?? []), $lines),
					],
				],
				'TijdvakCorrectie' => array_map(static fn (array $correction): array => $correction['tree'], $corrections),
			],
		];

		return ['tree' => $tree, 'collective' => $collective, 'findings' => $findings];
	}//end build()

	/**
	 * The header findings followed by every income relationship line's findings.
	 *
	 * @param array<string, mixed>       $administration The hrAdministration.
	 * @param array<string, string>      $header         idBer, createdAt, relNr, software.
	 * @param list<array<string, mixed>> $lines          The income relationship lines.
	 *
	 * @return list<array<string, string>>
	 *
	 * @spec openspec/specs/loonaangifte-message/spec.md#REQ-LAM-001
	 */
	private static function allFindings(array $administration, array $header, array $lines): array {
		$findings = self::headerFindings($administration, $header);
		foreach ($lines as $line) {
			$findings = array_merge($findings, array_values((array)($line['findings'] ?? [])));
		}

		return $findings;

	}//end allFindings()

	/**
	 * Add the corrections' saldi to the collective totals: one saldo per
	 * corrected period (GS p56), and TotGen is TotTeBet plus the saldi (GS p55, 0011).
	 *
	 * @param array<string, int>                                       $collective  The collective totals in euro.
	 * @param list<array{tree: array<string, mixed>, saldo: int}> $corrections The corrections of earlier periods.
	 *
	 * @return array{0: array<string, int>, 1: array<string, mixed>} The totals with TotGen corrected, and the collective part of the message.
	 */
	private static function withCorrections(array $collective, array $corrections): array {
		$saldi = [];
		foreach ($corrections as $correction) {
			$saldi[] = ['DatAanvTv' => (string)$correction['tree']['DatAanvTv'], 'DatEindTv' => (string)$correction['tree']['DatEindTv'], 'Saldo' => (string)$correction['saldo']];
			$collective['TotGen'] += (int)$correction['saldo'];
		}

		$part = array_map(static fn (int $euros): string => (string)$euros, $collective);
		unset($part['TotGen']);
		$part['SaldoCorrectiesVoorgaandTijdvak'] = $saldi;
		$part['TotGen'] = (string)$collective['TotGen'];

		return [$collective, $part];
	}//end withCorrections()

	/**
	 * A correction message on its own (losse correctie, GS 2.4.2-2.4.3): the
	 * header and one TijdvakCorrectie per corrected period, no return.
	 *
	 * @param array<string, mixed>       $administration The hrAdministration.
	 * @param array<string, string>      $header         idBer, createdAt, relNr, software.
	 * @param list<array<string, mixed>> $corrections    The TijdvakCorrectie trees.
	 *
	 * @return array{tree: array<string, mixed>, findings: list<array<string, string>>}
	 *
	 * @spec openspec/specs/loonaangifte-correction/spec.md#REQ-LHC-002
	 */
	public static function correctionMessage(array $administration, array $header, array $corrections): array {
		return [
			'tree' => [
				'Bericht' => self::bericht($administration, $header),
				'AdministratieveEenheid' => [
					'LhNr' => (string)($administration['loonheffingennummer'] ?? ''),
					'NmIP' => mb_substr(trim((string)($administration['name'] ?? '')), 0, 200),
					'TijdvakCorrectie' => $corrections,
				],
			],
			'findings' => self::headerFindings($administration, $header),
		];
	}//end correctionMessage()

	/**
	 * The Bericht group (GS p30-33).
	 *
	 * @param array<string, mixed>  $administration The hrAdministration.
	 * @param array<string, string> $header         The header values.
	 *
	 * @return array<string, string>
	 */
	private static function bericht(array $administration, array $header): array {
		return [
			'IdBer' => $header['idBer'],
			'DatTdAanm' => $header['createdAt'],
			'ContPers' => mb_substr(trim((string)($administration['aangifteContactName'] ?? '')), 0, 35),
			'TelNr' => mb_substr(trim((string)($administration['aangifteContactPhone'] ?? '')), 0, 25),
			'RelNr' => $header['relNr'],
			'GebrSwPakket' => mb_substr($header['software'], 0, 27),
		];
	}//end bericht()

	/**
	 * The collective amounts in whole euros, cut towards zero (GS p38).
	 *
	 * @param list<array<string, mixed>> $lines The income relationships, each with its `cents`.
	 *
	 * @return array<string, int>
	 *
	 * @spec openspec/specs/loonaangifte-message/spec.md#REQ-LAM-001
	 */
	public static function collective(array $lines): array {
		$totals = [];
		foreach (self::COLLECTIVE as $total => $element) {
			$cents = 0;
			foreach ($lines as $line) {
				$cents += (int)(((array)($line['cents'] ?? []))[$element] ?? 0);
			}

			$totals[$total] = intdiv($cents, 100);
		}

		$totals['TotTeBet'] = array_sum(array_map(static fn (string $part): int => $totals[$part], self::PAYABLE));
		$totals['TotGen'] = $totals['TotTeBet'];

		return $totals;
	}//end collective()

	/**
	 * What the header needs and the administration lacks (GS p32-35).
	 *
	 * @param array<string, mixed>  $administration The hrAdministration.
	 * @param array<string, string> $header         The header values.
	 *
	 * @return list<array<string, string>>
	 */
	private static function headerFindings(array $administration, array $header): array {
		$findings = [];
		if (self::taxNumberValid((string)($administration['loonheffingennummer'] ?? '')) === false) {
			$findings[] = self::finding('administration-tax-number-invalid', 'LhNr', 'Het loonheffingennummer van de administratie moet bestaan uit negen cijfers die aan de elfproef voldoen, de letter L en een subnummer van 01 tot en met 99.');
		}

		$required = [
			'NmIP' => ['name', 'De administratie heeft geen naam.'],
			'ContPers' => ['aangifteContactName', 'De administratie heeft geen contactpersoon voor de aangifte.'],
			'TelNr' => ['aangifteContactPhone', 'De administratie heeft geen telefoonnummer van de contactpersoon voor de aangifte.'],
		];
		foreach ($required as $element => [$field, $problem]) {
			if (trim((string)($administration[$field] ?? '')) === '') {
				$findings[] = self::finding('administration-without-' . strtolower($element), $element, $problem);
			}
		}

		if (mb_strlen($header['relNr']) !== 8) {
			$findings[] = self::finding('software-relation-number-missing', 'RelNr', 'Het relatienummer van de softwareleverancier bij de Belastingdienst (acht tekens) is niet ingesteld.');
		}

		return $findings;
	}//end headerFindings()

	/**
	 * Whether a loonheffingennummer is nine digits passing the elfproef, an L and a subnumber 01-99.
	 *
	 * @param string $taxNumber The loonheffingennummer.
	 *
	 * @return bool True when it is valid.
	 */
	private static function taxNumberValid(string $taxNumber): bool {
		if (preg_match('/^(\d{9})L(\d{2})$/', $taxNumber, $match) !== 1 || $match[2] === '00') {
			return false;
		}

		return PersonPart::elfproef($match[1]) !== false;
	}//end taxNumberValid()

	/**
	 * A blocking finding about the administration or the software.
	 *
	 * @param string $kind    The kind.
	 * @param string $element The element.
	 * @param string $problem What is wrong.
	 *
	 * @return array<string, string>
	 */
	private static function finding(string $kind, string $element, string $problem): array {
		return ['kind' => $kind, 'severity' => 'blocking', 'employeeId' => '', 'element' => $element, 'problem' => $problem];
	}//end finding()

}//end class
