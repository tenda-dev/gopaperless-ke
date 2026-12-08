<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCA\Libresign\Db\ReferralInteraction;
use OCA\Libresign\Enum\Referral\ReferralTrigger;

/**
 * The event being evaluated against a Campaign's qualifying action.
 */
final class QualificationContext {
	public function __construct(
		public readonly ReferralTrigger $trigger,
		public readonly \DateTimeInterface $now,
		public readonly ?string $userId = null,
		public readonly ?ReferralInteraction $interaction = null,
	) {
	}
}
