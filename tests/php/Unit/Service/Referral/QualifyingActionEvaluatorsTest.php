<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Referral;

use OCA\Libresign\Db\ReferralInteraction;
use OCA\Libresign\Enum\Referral\ReferralQualifyingAction;
use OCA\Libresign\Enum\Referral\ReferralTrigger;
use OCA\Libresign\Service\Referral\Evaluator\FirstLoginEvaluator;
use OCA\Libresign\Service\Referral\Evaluator\FirstPaidPurchaseEvaluator;
use OCA\Libresign\Service\Referral\Evaluator\FirstSignatureEvaluator;
use OCA\Libresign\Service\Referral\Evaluator\LinkClickedEvaluator;
use OCA\Libresign\Service\Referral\Evaluator\QualifyingActionEvaluator;
use OCA\Libresign\Service\Referral\Evaluator\RegistrationCompletedEvaluator;
use OCA\Libresign\Service\Referral\QualificationContext;

final class QualifyingActionEvaluatorsTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private function context(ReferralTrigger $trigger, ?string $user = 'bob', bool $interaction = false): QualificationContext {
		return new QualificationContext($trigger, new \DateTimeImmutable(), $user, $interaction ? new ReferralInteraction() : null);
	}

	/**
	 * @return array<string, array{QualifyingActionEvaluator, ReferralQualifyingAction, list<ReferralTrigger>}>
	 */
	public static function evaluators(): array {
		return [
			'link' => [new LinkClickedEvaluator(), ReferralQualifyingAction::LINK_CLICKED, [ReferralTrigger::LINK_CONFIRMED]],
			'registration' => [new RegistrationCompletedEvaluator(), ReferralQualifyingAction::REGISTRATION_COMPLETED, [ReferralTrigger::ACCOUNT_CREATED, ReferralTrigger::FIRST_LOGIN]],
			'login' => [new FirstLoginEvaluator(), ReferralQualifyingAction::FIRST_LOGIN, [ReferralTrigger::FIRST_LOGIN]],
			'signature' => [new FirstSignatureEvaluator(), ReferralQualifyingAction::FIRST_SIGNATURE, [ReferralTrigger::DOCUMENT_SIGNED]],
			'purchase' => [new FirstPaidPurchaseEvaluator(), ReferralQualifyingAction::FIRST_PAID_PURCHASE, [ReferralTrigger::PAYMENT_COMPLETED]],
		];
	}

	/**
	 * @dataProvider evaluators
	 * @param list<ReferralTrigger> $accepted
	 */
	public function testEachEvaluatorAcceptsExactlyItsOwnTriggers(QualifyingActionEvaluator $evaluator, ReferralQualifyingAction $action, array $accepted): void {
		$this->assertSame($action, $evaluator->action());
		foreach (ReferralTrigger::cases() as $trigger) {
			$this->assertSame(
				in_array($trigger, $accepted, true),
				$evaluator->qualifies($this->context($trigger, 'bob', $trigger === ReferralTrigger::LINK_CONFIRMED)),
				$action->value . ' vs ' . $trigger->value,
			);
		}
	}

	/**
	 * @dataProvider evaluators
	 * @param list<ReferralTrigger> $accepted
	 */
	public function testAccountActionsNeverQualifyWithoutAnAccount(QualifyingActionEvaluator $evaluator, ReferralQualifyingAction $action, array $accepted): void {
		if ($action === ReferralQualifyingAction::LINK_CLICKED) {
			$this->assertFalse($evaluator->qualifies($this->context(ReferralTrigger::LINK_CONFIRMED, null, false)), 'a click without an interaction');
			return;
		}
		foreach ($accepted as $trigger) {
			$this->assertFalse($evaluator->qualifies($this->context($trigger, null)));
		}
	}
}
