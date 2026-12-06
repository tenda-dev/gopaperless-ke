<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCA\Libresign\Db\ReferralInvitation;

/**
 * A new invitation with its shareable link. The link embeds the raw token,
 * which is not stored anywhere: it is returned once and cannot be recovered.
 */
final class CreatedInvitation {
	public function __construct(
		public readonly ReferralInvitation $invitation,
		public readonly string $link,
	) {
	}
}
