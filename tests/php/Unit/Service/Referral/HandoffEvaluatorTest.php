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
use OCA\Libresign\Service\Referral\Evaluator\HandoffEvaluator;
use OCA\Libresign\Service\Referral\QualificationContext;

final class HandoffEvaluatorTest extends \OCA\Libresign\Tests\Unit\TestCase {
	public function testItQualifiesOnlyOnTheHandoffTrigger(): void {
		$evaluator = new HandoffEvaluator();
		$this->assertSame(ReferralQualifyingAction::INVITATION_SENT, $evaluator->action());

		foreach (ReferralTrigger::cases() as $trigger) {
			$this->assertSame(
				$trigger === ReferralTrigger::INVITATION_HANDED_OFF,
				$evaluator->qualifies(new QualificationContext($trigger, new \DateTimeImmutable())),
				$trigger->value,
			);
		}
	}

	public function testItNeedsNeitherAnAccountNorAnInteraction(): void {
		$this->assertTrue((new HandoffEvaluator())->qualifies(new QualificationContext(ReferralTrigger::INVITATION_HANDED_OFF, new \DateTimeImmutable(), null, null)));
	}

	public function testNoInviteeSideEvaluatorAcceptsTheHandoffTrigger(): void {
		$context = new QualificationContext(ReferralTrigger::INVITATION_HANDED_OFF, new \DateTimeImmutable(), 'bob', new ReferralInteraction());
		foreach ([
			new \OCA\Libresign\Service\Referral\Evaluator\LinkClickedEvaluator(),
			new \OCA\Libresign\Service\Referral\Evaluator\RegistrationCompletedEvaluator(),
			new \OCA\Libresign\Service\Referral\Evaluator\FirstLoginEvaluator(),
			new \OCA\Libresign\Service\Referral\Evaluator\FirstSignatureEvaluator(),
			new \OCA\Libresign\Service\Referral\Evaluator\FirstPaidPurchaseEvaluator(),
		] as $evaluator) {
			$this->assertFalse($evaluator->qualifies($context), $evaluator::class);
		}
	}
}
