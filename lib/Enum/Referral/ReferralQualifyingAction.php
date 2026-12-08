<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Enum\Referral;

/**
 * The single action a visitor must complete for a referral to qualify.
 * Evaluation is one explicit evaluator per case, not a rules engine.
 */
enum ReferralQualifyingAction: string {
	case LINK_CLICKED = 'LINK_CLICKED';
	case REGISTRATION_COMPLETED = 'REGISTRATION_COMPLETED';
	case FIRST_LOGIN = 'FIRST_LOGIN';
	case FIRST_SIGNATURE = 'FIRST_SIGNATURE';
	case FIRST_PAID_PURCHASE = 'FIRST_PAID_PURCHASE';
	/** Inviter-side: the invitation email was handed to the mail transport. */
	case INVITATION_SENT = 'INVITATION_SENT';
}
