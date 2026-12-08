<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral\Evaluator;

use OCA\Libresign\Enum\Referral\ReferralQualifyingAction;
use OCA\Libresign\Service\Referral\QualificationContext;

/**
 * Decides whether an event satisfies one qualifying action. There is one
 * evaluator per action, by design: the set of actions is small and fixed, and
 * each rule stays readable in one place instead of being data-driven.
 */
interface QualifyingActionEvaluator {
	public function action(): ReferralQualifyingAction;

	public function qualifies(QualificationContext $context): bool;
}
