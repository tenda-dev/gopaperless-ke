<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Enum\Referral;

/**
 * Who receives the reward of a qualified referral. Only the inviter is
 * supported.
 */
enum ReferralBeneficiary: string {
	case INVITER = 'INVITER';
}
