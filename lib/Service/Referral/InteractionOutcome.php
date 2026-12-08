<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

/**
 * What InteractionService::confirm() concluded about one confirmation.
 */
enum InteractionOutcome: string {
	/** A new interaction was recorded. */
	case RECORDED = 'recorded';
	/** The same visitor had already confirmed within the deduplication window. */
	case ALREADY_RECORDED = 'already_recorded';
	/** The token is unknown, malformed or revoked. */
	case INVALID = 'invalid';
	/** The link's token has expired; it can no longer start interactions. */
	case EXPIRED = 'expired';
	/** The Campaign is not accepting activity. */
	case INACTIVE = 'inactive';
	/** The visitor is the inviter; own links never count. */
	case OWN_LINK = 'own_link';
}
