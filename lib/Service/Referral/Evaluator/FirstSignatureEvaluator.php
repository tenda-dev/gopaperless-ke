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
 * Qualifies when the invited account signs a document. The conversion is bound
 * at registration, so the first signature seen afterwards is its first.
 */
class FirstSignatureEvaluator implements QualifyingActionEvaluator {
	#[\Override]
	public function action(): ReferralQualifyingAction {
		return ReferralQualifyingAction::FIRST_SIGNATURE;
	}

	#[\Override]
	public function qualifies(QualificationContext $context): bool {
		return $context->userId !== null && $context->trigger === ReferralTrigger::DOCUMENT_SIGNED;
	}
}
