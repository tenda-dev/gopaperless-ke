<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCA\Libresign\Db\ReferralInvitationMapper;
use OCP\DB\Exception;

/**
 * Persists the first mail hand-off of an invitation.
 *
 * Only call this after the mail transport accepted the message. It does not
 * send mail, create a conversion or issue a reward: the caller
 * (InvitationEmailService) processes the hand-off only after this records it,
 * so no reward can precede a recorded hand-off.
 *
 * Failure window (accepted by design): email is at-least-once. If the process
 * dies after the transport accepted the message but before this call, a retry
 * sends the message again and then records the hand-off; the recipient may get
 * two emails. Once recorded, repeating the call is a harmless no-op.
 */
class InvitationMailHandoffService {
	public function __construct(
		private ReferralInvitationMapper $invitations,
	) {
	}

	/**
	 * @return bool true if this call recorded the first hand-off; false if it
	 *              was already recorded or the invitation is not active
	 * @throws Exception on a database failure, so the caller can retry
	 */
	public function recordHandoff(int $invitationId): bool {
		return $this->invitations->recordMailHandoff(
			$invitationId,
			new \DateTimeImmutable('now', new \DateTimeZone('UTC')),
		);
	}
}
