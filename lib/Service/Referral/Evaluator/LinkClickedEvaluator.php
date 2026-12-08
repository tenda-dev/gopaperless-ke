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
 * Qualifies on the visitor's confirmed click; a plain page view never reaches here.
 */
class LinkClickedEvaluator implements QualifyingActionEvaluator {
	#[\Override]
	public function action(): ReferralQualifyingAction {
		return ReferralQualifyingAction::LINK_CLICKED;
	}

	#[\Override]
	public function qualifies(QualificationContext $context): bool {
		return $context->trigger === ReferralTrigger::LINK_CONFIRMED && $context->interaction !== null;
	}
}
