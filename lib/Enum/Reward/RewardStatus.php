<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Enum\Reward;

/**
 * Where a reward stands in issuance. CLAIMED exists only inside the issuing
 * transaction and is committed only as ISSUED; FAILED rows are retried by
 * reconciliation.
 */
enum RewardStatus: string {
	case CLAIMED = 'claimed';
	case ISSUED = 'issued';
	case FAILED = 'failed';
}
