<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral\Mail;

/**
 * Everything one invitation email needs. The link carries the raw referral
 * token, which exists only while the invitation is being created, so a message
 * can only be built at creation time.
 */
final class InvitationMessage {
	public function __construct(
		public readonly string $recipientEmail,
		public readonly string $recipientName,
		public readonly string $inviterName,
		public readonly string $campaignName,
		public readonly string $link,
	) {
	}
}
