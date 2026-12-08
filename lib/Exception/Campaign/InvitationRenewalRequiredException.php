<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Campaign;

use OCA\Libresign\Db\ReferralInvitation;

/**
 * The inviter's own invitation cannot be sent as it is: its link expired, or
 * the stored token can no longer be recovered. Renewing rotates the link.
 */
final class InvitationRenewalRequiredException extends \RuntimeException {
	public function __construct(
		public readonly ReferralInvitation $invitation,
	) {
		parent::__construct('This invitation must be renewed before it can be sent again');
	}
}
