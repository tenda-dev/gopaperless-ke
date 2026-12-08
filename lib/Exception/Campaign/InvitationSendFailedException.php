<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Campaign;

use OCA\Libresign\Service\Referral\CreatedInvitation;

/**
 * The invitation exists but its email was not handed off. Carries the created
 * invitation so the inviter can still use the link; the cause is the previous
 * exception. No handoff, conversion or reward was recorded.
 */
final class InvitationSendFailedException extends \RuntimeException {
	public function __construct(
		public readonly CreatedInvitation $created,
		\Throwable $previous,
	) {
		parent::__construct('The invitation email could not be sent', 0, $previous);
	}
}
