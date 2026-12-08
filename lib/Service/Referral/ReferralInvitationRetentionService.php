<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCA\Libresign\Db\ReferralInvitationMapper;

/**
 * Data minimisation for emailed invitations.
 *
 *  - The sealed token is useless once the token has expired (renewal writes a
 *    new one), so it is cleared as soon as it expires.
 *  - The recipient address is kept while its Campaign can still issue
 *    rewards, because it is what stops the same person being invited twice to
 *    farm a reward. It is cleared RECIPIENT_RETENTION_DAYS after the Campaign
 *    ended or was retired.
 *
 * Bounded per run; the next run continues where this one stopped.
 */
class ReferralInvitationRetentionService {
	private const BATCH = 500;

	public function __construct(
		private ReferralInvitationMapper $invitations,
	) {
	}

	/**
	 * @return array{ciphertexts: int, recipients: int}
	 * @throws \OCP\DB\Exception
	 */
	public function purgeBatch(?\DateTimeImmutable $now = null): array {
		$now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

		return [
			'ciphertexts' => $this->invitations->clearExpiredCiphertexts($now, self::BATCH),
			'recipients' => $this->invitations->clearRecipientsOfEndedCampaigns(
				$now->modify('-' . InvitationSendPolicy::RECIPIENT_RETENTION_DAYS . ' days'),
				self::BATCH,
			),
		];
	}
}
