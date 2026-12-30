<?php

/**
 * Payroll controller guard branches test
 *
 * The refusal and failure branches of calculate(), adjust(), wkrAssess() and
 * dgaStatus(): a blank id, a run or adjustment in the wrong state, a lookup
 * that throws or misses, an engine that reports failure, and a session with
 * no user.
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Controller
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
 * @spec openspec/specs/payroll-core-engine/spec.md#REQ-PCE-008
 * @spec openspec/specs/retro-adjustments/spec.md#REQ-RETRO-007
 * @spec openspec/specs/wkr-administration/spec.md#REQ-WKR-005
 */


declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Controller;

use OCA\Humaniq\Controller\PayrollController;
use OCA\Humaniq\Service\CallerContext;
use OCA\Humaniq\Service\HumaniqRoles;
use OCA\Humaniq\Service\PayrollMutationService;
use OCA\Humaniq\Service\PayrollRunService;
use OCA\Humaniq\Service\PayrollRunServices;
use OCA\Humaniq\Service\ProformaPayslipService;
use OCA\Humaniq\Service\RetroAdjustmentService;
use OCA\Humaniq\Service\WkrService;
use OCP\IUserSession;
use PHPUnit\Framework\Attributes\CoversClass;
use PHPUnit\Framework\Attributes\UsesClass;
use Psr\Container\ContainerInterface;
use Psr\Log\LoggerInterface;
use RuntimeException;

/**
 * Every refusal and failure branch answers with its own status and never reaches the engine.
 */
#[CoversClass(\OCA\Humaniq\Controller\PayrollController::class)]
#[UsesClass(\OCA\Humaniq\Service\CallerContext::class)]
#[UsesClass(\OCA\Humaniq\Service\HumaniqRoles::class)]
#[UsesClass(\OCA\Humaniq\Service\PayrollRunServices::class)]
class PayrollControllerGuardBranchesTest extends CallerIdentityTestCase {

	/**
	 * The controller for one session user.
	 *
	 * @param string $uid The session user.
	 * @param ContainerInterface $c The container.
	 * @param PayrollRunService|null $run The run service.
	 * @param RetroAdjustmentService|null $retro The retro adjustment service.
	 * @param WkrService|null $wkr The WKR service.
	 * @param LoggerInterface|null $logger The logger.
	 *
	 * @return PayrollController
	 */
	private function ctl(string $uid, ContainerInterface $c, ?PayrollRunService $run = null, ?RetroAdjustmentService $retro = null, ?WkrService $wkr = null, ?LoggerInterface $logger = null): PayrollController {
		$runs = new PayrollRunServices($run ?? $this->createMock(PayrollRunService::class), $this->createMock(PayrollMutationService::class), $this->createMock(ProformaPayslipService::class), $retro ?? $this->createMock(RetroAdjustmentService::class));
		$context = $this->context($uid, $c);
		if ($logger !== null) {
			$context = new CallerContext($context->userSession, $context->roles, $c, $logger);
		}

		return new PayrollController($this->request('boss'), $runs, $wkr ?? $this->createMock(WkrService::class), $this->settings(), $context);
	}//end ctl()

	/**
	 * A container whose ObjectService throws on every lookup.
	 *
	 * @return ContainerInterface
	 */
	private function failing(): ContainerInterface {
		$objects = new class {
			public function setRegister($r) {
				return $this;
			}
			public function setSchema($s) {
				return $this;
			}
			public function find(...$a) {
				throw new RuntimeException('register down');
			}
			public function findAll(...$a) {
				throw new RuntimeException('register down');
			}
		};
		$c = $this->createMock(ContainerInterface::class);
		$c->method('get')->willReturn($objects);
		return $c;
	}//end failing()

	/**
	 * A logger that expects exactly one warning naming the exception class.
	 *
	 * @param string $fragment A fragment of the expected message.
	 *
	 * @return LoggerInterface
	 */
	private function warnsOnce(string $fragment): LoggerInterface {
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('warning')->with($this->stringContains($fragment), ['exceptionClass' => RuntimeException::class]);
		return $logger;
	}//end warnsOnce()

	/**
	 * A session without a user: refused for calculate, and dgaStatus answers "no DGA".
	 *
	 * @return void
	 */
	public function testNoSessionUserIsRefusedAndHasNoDgaStatus(): void {
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn(null);
		$context = new CallerContext($session, new HumaniqRoles($this->groupManager()), $this->untouchable(), new \Psr\Log\NullLogger());
		$run = $this->createMock(PayrollRunService::class);
		$run->expects($this->never())->method($this->anything());
		$runs = new PayrollRunServices($run, $this->createMock(PayrollMutationService::class), $this->createMock(ProformaPayslipService::class), $this->createMock(RetroAdjustmentService::class));
		$ctl = new PayrollController($this->request('boss'), $runs, $this->createMock(WkrService::class), $this->settings(), $context);

		$this->assertSame(403, $ctl->calculate('run-7')->getStatus());
		$dga = $ctl->dgaStatus();
		$this->assertSame(200, $dga->getStatus());
		$this->assertSame(['isDga' => false, 'met' => null], $dga->getData());
	}//end testNoSessionUserIsRefusedAndHasNoDgaStatus()

	/**
	 * Calculate refuses a blank runId with 400 before any lookup.
	 *
	 * @return void
	 */
	public function testCalculateRefusesBlankRunId(): void {
		$run = $this->createMock(PayrollRunService::class);
		$run->expects($this->never())->method($this->anything());
		$res = $this->ctl('pay-only', $this->untouchable(), $run)->calculate('   ');
		$this->assertSame(400, $res->getStatus());
		$this->assertSame(['error' => 'runId is verplicht.'], $res->getData());
	}//end testCalculateRefusesBlankRunId()

	/**
	 * Calculate refuses a run that is not a draft, naming its status.
	 *
	 * @return void
	 */
	public function testCalculateRefusesNonDraftRun(): void {
		$run = $this->createMock(PayrollRunService::class);
		$run->expects($this->never())->method('recalculateRun');
		$res = $this->ctl('pay-only', $this->serving(['run-7' => ['id' => 'run-7', 'status' => 'approved']]), $run)->calculate('run-7');
		$this->assertSame(400, $res->getStatus());
		$this->assertSame(['error' => 'Loonrun heeft status "approved" — alleen concept-runs kunnen herberekend worden.'], $res->getData());
	}//end testCalculateRefusesNonDraftRun()

	/**
	 * A failed recalculation is answered with 500 and the engine's result.
	 *
	 * @return void
	 */
	public function testCalculateFailureIs500(): void {
		$run = $this->createMock(PayrollRunService::class);
		$run->expects($this->once())->method('recalculateRun')->with('run-7')->willReturn(['status' => 'failed', 'error' => 'boom']);
		$res = $this->ctl('boss', $this->serving(['run-7' => ['id' => 'run-7', 'status' => 'draft']]), $run)->calculate('run-7');
		$this->assertSame(500, $res->getStatus());
		$this->assertSame(['status' => 'failed', 'error' => 'boom'], $res->getData());
	}//end testCalculateFailureIs500()

	/**
	 * A run lookup that throws is logged and answered as 404.
	 *
	 * @return void
	 */
	public function testCalculateLookupFailureIs404(): void {
		$run = $this->createMock(PayrollRunService::class);
		$run->expects($this->never())->method('recalculateRun');
		$res = $this->ctl('boss', $this->failing(), $run, null, null, $this->warnsOnce('payroll run lookup failed'))->calculate('run-7');
		$this->assertSame(404, $res->getStatus());
	}//end testCalculateLookupFailureIs404()

	/**
	 * The own-employee lookup throwing is logged and answered as "no DGA".
	 *
	 * @return void
	 */
	public function testDgaStatusLookupFailureIsNoDga(): void {
		$res = $this->ctl('boss', $this->failing(), null, null, null, $this->warnsOnce('own employee lookup failed'))->dgaStatus();
		$this->assertSame(['isDga' => false, 'met' => null], $res->getData());
	}//end testDgaStatusLookupFailureIsNoDga()

	/**
	 * Adjust answers 404 for an unknown adjustment and for a lookup that throws.
	 *
	 * @return void
	 */
	public function testAdjustUnknownOrFailingLookupIs404(): void {
		$retro = $this->createMock(RetroAdjustmentService::class);
		$retro->expects($this->never())->method($this->anything());
		$res = $this->ctl('clerk', $this->serving([]), null, $retro)->adjust('adj-1');
		$this->assertSame(404, $res->getStatus());
		$this->assertSame(['error' => 'Correctie niet gevonden.'], $res->getData());

		$res = $this->ctl('clerk', $this->failing(), null, $retro, null, $this->warnsOnce('payroll adjustment lookup failed'))->adjust('adj-1');
		$this->assertSame(404, $res->getStatus());
	}//end testAdjustUnknownOrFailingLookupIs404()

	/**
	 * An already-applied adjustment is sealed: 400, no recompute.
	 *
	 * @return void
	 */
	public function testAdjustRefusesAppliedAdjustment(): void {
		$retro = $this->createMock(RetroAdjustmentService::class);
		$retro->expects($this->never())->method('recomputeAdjustment');
		$res = $this->ctl('clerk', $this->serving(['adj-1' => ['id' => 'adj-1', 'status' => 'applied']]), null, $retro)->adjust('adj-1');
		$this->assertSame(400, $res->getStatus());
		$this->assertSame(['error' => 'Correctie is al toegepast — herrekenen is niet meer mogelijk.'], $res->getData());
	}//end testAdjustRefusesAppliedAdjustment()

	/**
	 * A failed recompute is answered with 500 and the service's result.
	 *
	 * @return void
	 */
	public function testAdjustFailureIs500(): void {
		$retro = $this->createMock(RetroAdjustmentService::class);
		$retro->expects($this->once())->method('recomputeAdjustment')->with('adj-1')->willReturn(['status' => 'failed']);
		$res = $this->ctl('clerk', $this->serving(['adj-1' => ['id' => 'adj-1', 'status' => 'pending']]), null, $retro)->adjust('adj-1');
		$this->assertSame(500, $res->getStatus());
		$this->assertSame(['status' => 'failed'], $res->getData());
	}//end testAdjustFailureIs500()

	/**
	 * WKR assess delegates the assessment's administration and year, and answers its result.
	 *
	 * @return void
	 */
	public function testWkrAssessDelegatesAdministrationAndYear(): void {
		$wkr = $this->createMock(WkrService::class);
		$wkr->expects($this->once())->method('assess')->with('adm-1', 2026)->willReturn(['status' => 'assessed', 'id' => 'wkr-1']);
		$res = $this->ctl('pay-only', $this->serving(['wkr-1' => ['id' => 'wkr-1', 'administrationId' => 'adm-1', 'year' => '2026']]), null, null, $wkr)->wkrAssess('wkr-1');
		$this->assertSame(200, $res->getStatus());
		$this->assertSame(['status' => 'assessed', 'id' => 'wkr-1'], $res->getData());
	}//end testWkrAssessDelegatesAdministrationAndYear()

	/**
	 * A failed WKR assessment is answered with 500.
	 *
	 * @return void
	 */
	public function testWkrAssessFailureIs500(): void {
		$wkr = $this->createMock(WkrService::class);
		$wkr->expects($this->once())->method('assess')->with('', 0)->willReturn(['status' => 'failed']);
		$res = $this->ctl('boss', $this->serving(['wkr-1' => ['id' => 'wkr-1']]), null, null, $wkr)->wkrAssess('wkr-1');
		$this->assertSame(500, $res->getStatus());
	}//end testWkrAssessFailureIs500()

	/**
	 * WKR assess answers 404 for an unknown assessment and for a lookup that throws, and 400 for a blank id.
	 *
	 * @return void
	 */
	public function testWkrAssessUnknownBlankOrFailing(): void {
		$wkr = $this->createMock(WkrService::class);
		$wkr->expects($this->never())->method($this->anything());
		$res = $this->ctl('boss', $this->serving([]), null, null, $wkr)->wkrAssess('wkr-9');
		$this->assertSame(404, $res->getStatus());
		$this->assertSame(['error' => 'WKR-beoordeling niet gevonden.'], $res->getData());

		$this->assertSame(400, $this->ctl('boss', $this->untouchable(), null, null, $wkr)->wkrAssess(' ')->getStatus());

		$res = $this->ctl('boss', $this->failing(), null, null, $wkr, $this->warnsOnce('WKR assessment lookup failed'))->wkrAssess('wkr-9');
		$this->assertSame(404, $res->getStatus());
	}//end testWkrAssessUnknownBlankOrFailing()
}//end class
