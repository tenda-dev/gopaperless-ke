<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

/**
 * The one normalization of an invited address, shared by storage, lookup and
 * attribution. Same rule as requester_email_identities.normalized_email.
 */
final class RecipientEmail {
	/** Length of the recipient_email column. */
	public const MAX_LENGTH = 255;

	private function __construct() {
	}

	public static function normalize(string $email): string {
		return mb_strtolower(trim($email), 'UTF-8');
	}
}
