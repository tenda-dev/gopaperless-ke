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
 * Qualifies once the invited account exists.
 */
class RegistrationCompletedEvaluator implements QualifyingActionEvaluator {
	#[\Override]
	public function action(): ReferralQualifyingAction {
		return ReferralQualifyingAction::REGISTRATION_COMPLETED;
	}

	#[\Override]
	public function qualifies(QualificationContext $context): bool {
		// Account creation is not reliably announced for accounts provisioned by
		// single sign-on, so the first login also proves the account now exists.
		return $context->userId !== null
			&& ($context->trigger === ReferralTrigger::ACCOUNT_CREATED || $context->trigger === ReferralTrigger::FIRST_LOGIN);
	}
}
