<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral\Evaluator;

use OCA\Libresign\Enum\Referral\ReferralQualifyingAction;
use OCA\Libresign\Enum\Referral\ReferralTrigger;
use OCA\Libresign\Service\Referral\QualificationContext;

/**
 * Qualifies when a payment by the invited account completes.
 */
class FirstPaidPurchaseEvaluator implements QualifyingActionEvaluator {
	#[\Override]
	public function action(): ReferralQualifyingAction {
		return ReferralQualifyingAction::FIRST_PAID_PURCHASE;
	}

	#[\Override]
	public function qualifies(QualificationContext $context): bool {
		return $context->userId !== null && $context->trigger === ReferralTrigger::PAYMENT_COMPLETED;
	}
}
