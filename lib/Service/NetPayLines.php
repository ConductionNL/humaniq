<?php
/**
 * Humaniq NetPayLines.
 *
 * The SEPA payment line of one payslip in a net-pay batch: its positive net
 * pay, the employee who receives it and that employee's IBAN. A payslip with
 * zero net pay gives no line and no error; a missing or negative amount, an
 * unknown employee or a missing IBAN gives an error that names the payslip.
 *
 * @category Service
 * @package  OCA\Humaniq\Service
 *
 * @author    Conduction Development Team <info@conduction.nl>
 * @copyright 2026 Conduction B.V.
 * @license   EUPL-1.2 https://joinup.ec.europa.eu/collection/eupl/eupl-text-eupl-12
 *
 * @link https://conduction.nl
 *
 * SPDX-FileCopyrightText: 2026 Conduction B.V. <info@conduction.nl>
 * SPDX-License-Identifier: EUPL-1.2
 *
 * @spec openspec/specs/payroll-sepa-netpay-shillinq/spec.md
 */

declare(strict_types=1);

namespace OCA\Humaniq\Service;

/**
 * Builds the payment line of one payslip of a net-pay batch.
 *
 * @spec openspec/specs/payroll-sepa-netpay-shillinq/spec.md
 */
final class NetPayLines {

	/**
	 * The payment line of one payslip, an error message, or neither when the
	 * payslip has nothing to pay.
	 *
	 * @param array<string, mixed> $payslip The Payslip.
	 * @param array<string, mixed> $context The wage `period` and the employee lookup `index`: by id, by slug, by number.
	 *
	 * @return array{0: array<string, mixed>|null, 1: string|null} The line and the error.
	 *
	 * @spec openspec/specs/payroll-sepa-netpay-shillinq/spec.md
	 */
	public function forPayslip(array $payslip, array $context): array {
		$payslipId = self::idOf($payslip);
		[$amount, $error] = $this->netAmount(payslip: $payslip, payslipId: $payslipId);
		if ($amount === null) {
			// A zero nettoPay is excluded without an error (design.md D2).
			return [null, $error];
		}

		[$employee, $error] = $this->payee(payslip: $payslip, context: $context + ['payslipId' => $payslipId]);
		if ($employee === null) {
			return [null, $error];
		}

		return [$this->sepaLine(employee: $employee, payment: ['amount' => $amount, 'period' => $context['period'], 'payslipId' => $payslipId]), null];
	}//end forPayslip()

	/**
	 * The SEPA line paying the employee.
	 *
	 * @param array<string, mixed> $employee The Employee, with an IBAN.
	 * @param array<string, mixed> $payment  The net `amount` in euros, the wage `period` and the `payslipId`.
	 *
	 * @return array<string, mixed>
	 */
	private function sepaLine(array $employee, array $payment): array {
		return [
			'payeeId' => self::idOf($employee),
			'payeeName' => (new PayeeNames())->payeeName($employee),
			'creditorIban' => trim((string)$employee['iban']),
			'amount' => round(((int)round($payment['amount'] * 100) / 100), 2),
			'remittanceInfo' => 'Salaris ' . $payment['period'],
			'apTransactionRef' => $payment['payslipId'],
		];
	}//end sepaLine()

	/**
	 * The payslip's positive net pay; null with the error when it is missing,
	 * not numeric or negative, null without an error when it is zero.
	 *
	 * @param array<string, mixed> $payslip   The Payslip.
	 * @param string               $payslipId The payslip id.
	 *
	 * @return array{0: float|null, 1: string|null}
	 */
	private function netAmount(array $payslip, string $payslipId): array {
		$nettoPay = ($payslip['nettoPay'] ?? null);
		if (is_numeric($nettoPay) === false) {
			return [null, sprintf('Loonstrook %s: nettoPay ontbreekt of is niet numeriek.', (new PayeeNames())->label($payslipId))];
		}

		if ((float)$nettoPay < 0.0) {
			return [null, sprintf('Loonstrook %s: nettoPay is negatief.', (new PayeeNames())->label($payslipId))];
		}

		return [((float)$nettoPay === 0.0 ? null : (float)$nettoPay), null];
	}//end netAmount()

	/**
	 * The payslip's employee with an IBAN; null with the error when the
	 * employee is not found or has no IBAN.
	 *
	 * @param array<string, mixed> $payslip The Payslip.
	 * @param array<string, mixed> $context The employee `index` (by id, slug and number) and the `payslipId`.
	 *
	 * @return array{0: array<string, mixed>|null, 1: string|null}
	 */
	private function payee(array $payslip, array $context): array {
		$employeeKey = trim((string)($payslip['employeeId'] ?? ''));
		$employee = (new PayeeNames())->resolveEmployee($employeeKey, ...$context['index']);
		if ($employee === null) {
			return [null, sprintf('Loonstrook %s: werknemer "%s" niet gevonden.', (new PayeeNames())->label($context['payslipId']), $employeeKey)];
		}

		if (trim((string)($employee['iban'] ?? '')) === '') {
			return [null, sprintf('Loonstrook %s: werknemer %s heeft geen IBAN.', (new PayeeNames())->label($context['payslipId']), (new PayeeNames())->employeeLabel($employee))];
		}

		return [$employee, null];
	}//end payee()

	/**
	 * The object id of a row, falling back to `@self.id`.
	 *
	 * @param array<string, mixed> $row The row.
	 *
	 * @return string
	 */
	private static function idOf(array $row): string {
		return (string)($row['id'] ?? $row['@self']['id'] ?? '');
	}//end idOf()
}//end class
