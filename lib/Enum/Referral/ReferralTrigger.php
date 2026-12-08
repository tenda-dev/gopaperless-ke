<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Enum\Referral;

/**
 * Observable events that may satisfy a Campaign's qualifying action. Each
 * Campaign's evaluator decides which triggers count for it.
 */
enum ReferralTrigger: string {
	case LINK_CONFIRMED = 'link_confirmed';
	case ACCOUNT_CREATED = 'account_created';
	case FIRST_LOGIN = 'first_login';
	case DOCUMENT_SIGNED = 'document_signed';
	case PAYMENT_COMPLETED = 'payment_completed';
	/** The mail transport accepted an invitation message. Nothing emits this yet. */
	case INVITATION_HANDED_OFF = 'invitation_handed_off';
}
