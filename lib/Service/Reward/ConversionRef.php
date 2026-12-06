<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Reward;

use OCA\Libresign\Enum\Referral\ReferralBeneficiary;

/**
 * Identifies the qualified conversion a reward is for. The conversion id is
 * the stable identity: anonymous (click-only) conversions have no invited
 * user, so the invited user is deliberately not part of the reference.
 */
final class ConversionRef {
	public function __construct(
		public readonly int $conversionId,
		public readonly int $campaignId,
		public readonly string $beneficiaryUserId,
		public readonly ReferralBeneficiary $beneficiary = ReferralBeneficiary::INVITER,
	) {
	}
}
