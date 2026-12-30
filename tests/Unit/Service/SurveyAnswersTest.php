<?php

/**
 * SurveyAnswers unit tests
 *
 * @category Test
 * @package  OCA\Humaniq\Tests\Unit\Service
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
 * @spec openspec/specs/engagement-surveys/spec.md#REQ-SRV-002
 */

declare(strict_types=1);

namespace OCA\Humaniq\Tests\Unit\Service;

use OCA\Humaniq\Service\SurveyAnswers;
use PHPUnit\Framework\TestCase;

/**
 * Survey answers are kept only when they fit their question; required gaps are listed.
 */
class SurveyAnswersTest extends TestCase {

	/**
	 * The subject.
	 *
	 * @var SurveyAnswers
	 */
	private SurveyAnswers $answers;

	/**
	 * Build the subject.
	 *
	 * @return void
	 */
	protected function setUp(): void {
		$this->answers = new SurveyAnswers();
	}//end setUp()

	/**
	 * Valid answers of every type are kept; text is trimmed.
	 *
	 * @return void
	 */
	public function testValidAnswersAreKept(): void {
		$questions = [
			['key' => 'mood', 'type' => 'scale', 'options' => ['min' => 1, 'max' => 7]],
			['key' => 'nps', 'type' => 'recommend'],
			['key' => 'team', 'type' => 'enum', 'options' => ['choices' => ['A', 'B']]],
			['key' => 'note', 'type' => 'textarea'],
			['key' => 'free'],
		];

		$result = $this->answers->clean(
			$questions,
			['mood' => '7', 'nps' => 0, 'team' => 'B', 'note' => '  fine  ', 'free' => 'yes', 'extra' => 'ignored']
		);

		$this->assertSame(['mood' => 7, 'nps' => 0, 'team' => 'B', 'note' => 'fine', 'free' => 'yes'], $result['answers']);
		$this->assertSame([], $result['missing']);
	}//end testValidAnswersAreKept()

	/**
	 * Out-of-range, non-integer, unknown-choice and blank answers are dropped.
	 *
	 * @return void
	 */
	public function testInvalidAnswersAreDropped(): void {
		$questions = [
			['key' => 'mood', 'type' => 'scale'],
			['key' => 'low', 'type' => 'scale'],
			['key' => 'nps', 'type' => 'recommend'],
			['key' => 'half', 'type' => 'scale'],
			['key' => 'team', 'type' => 'enum', 'options' => ['A', 'B']],
			['key' => 'note', 'type' => 'text'],
			['key' => 'list', 'type' => 'text'],
		];

		$result = $this->answers->clean(
			$questions,
			['mood' => 6, 'low' => 0, 'nps' => 11, 'half' => '2.5', 'team' => 'C', 'note' => '   ', 'list' => ['x']]
		);

		$this->assertSame([], $result['answers']);
		$this->assertSame([], $result['missing']);
	}//end testInvalidAnswersAreDropped()

	/**
	 * A required question without a valid answer is listed as missing.
	 *
	 * @return void
	 */
	public function testRequiredGapsAreMissing(): void {
		$questions = [
			['key' => 'mood', 'type' => 'scale', 'required' => true],
			['key' => 'note', 'required' => true],
			['key' => 'optional'],
			['key' => 'answered', 'required' => true],
		];

		$result = $this->answers->clean($questions, ['mood' => 9, 'answered' => 'ok']);

		$this->assertSame(['answered' => 'ok'], $result['answers']);
		$this->assertSame(['mood', 'note'], $result['missing']);
	}//end testRequiredGapsAreMissing()

	/**
	 * Questions without a key are skipped.
	 *
	 * @return void
	 */
	public function testQuestionsWithoutKeyAreSkipped(): void {
		$result = $this->answers->clean(['not a question', ['key' => '  ', 'required' => true], ['type' => 'scale']], ['' => 'x']);

		$this->assertSame(['answers' => [], 'missing' => []], $result);
	}//end testQuestionsWithoutKeyAreSkipped()

	/**
	 * Long text is cut at 2000 characters, counted as characters, not bytes.
	 *
	 * @return void
	 */
	public function testLongTextIsCut(): void {
		$result = $this->answers->clean([['key' => 'note']], ['note' => str_repeat('é', 2500)]);

		$this->assertSame(2000, mb_strlen($result['answers']['note']));
	}//end testLongTextIsCut()

	/**
	 * A scale defaults to one to five, a recommend question is always zero to ten.
	 *
	 * @return void
	 */
	public function testRange(): void {
		$this->assertSame([1, 5], $this->answers->range(['type' => 'scale']));
		$this->assertSame([2, 9], $this->answers->range(['type' => 'scale', 'options' => ['min' => '2', 'max' => 9]]));
		$this->assertSame([0, 10], $this->answers->range(['type' => 'recommend', 'options' => ['min' => 1, 'max' => 5]]));
	}//end testRange()
}//end class
