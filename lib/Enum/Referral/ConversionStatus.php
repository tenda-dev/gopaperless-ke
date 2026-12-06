<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Enum\Referral;

/**
 * Lifecycle of a conversion. QUALIFIED conversions still await their reward;
 * REWARDED ones have received it; FAILED ones qualified but can never be
 * rewarded (reward cap reached, or the beneficiary is gone); EXPIRED ones
 * stopped being eligible before qualifying.
 */
enum ConversionStatus: string {
	case PENDING = 'pending';
	case QUALIFIED = 'qualified';
	case REWARDED = 'rewarded';
	case FAILED = 'failed';
	case EXPIRED = 'expired';
}
