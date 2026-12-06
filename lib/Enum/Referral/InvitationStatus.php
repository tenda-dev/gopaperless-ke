<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Enum\Referral;

/**
 * Lifecycle of a referral link. An ACTIVE invitation is still only usable
 * until its token expiry; EXPIRED and REVOKED never start new interactions.
 */
enum InvitationStatus: string {
	case ACTIVE = 'active';
	case EXPIRED = 'expired';
	case REVOKED = 'revoked';
}
