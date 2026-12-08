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
 * Qualifies when an invitation was handed to the mail transport. This is an
 * inviter-side event: it has no invited account and no interaction, so it
 * qualifies on the trigger alone.
 *
 * Registered in ReferralQualificationService's built-in set. It only ever sees
 * the INVITATION_HANDED_OFF trigger, which InvitationEmailService and
 * ReferralHandoffRecoveryService raise after the mail transport accepted the
 * message.
 */
class HandoffEvaluator implements QualifyingActionEvaluator {
	#[\Override]
	public function action(): ReferralQualifyingAction {
		return ReferralQualifyingAction::INVITATION_SENT;
	}

	#[\Override]
	public function qualifies(QualificationContext $context): bool {
		return $context->trigger === ReferralTrigger::INVITATION_HANDED_OFF;
	}
}
