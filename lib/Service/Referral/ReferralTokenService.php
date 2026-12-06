<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

/**
 * Referral link tokens: random bearer secrets that exist in clear only inside
 * the shared link. Everything stored or compared is the SHA-256 digest.
 */
class ReferralTokenService {
	/** 256 bits of randomness, hex encoded. */
	private const TOKEN_BYTES = 32;
	private const TOKEN_PATTERN = '/^[a-f0-9]{64}$/';

	public function generate(): string {
		return bin2hex(random_bytes(self::TOKEN_BYTES));
	}

	public function hash(string $rawToken): string {
		return hash('sha256', $rawToken);
	}

	/**
	 * Cheap shape check so malformed input never reaches the database.
	 */
	public function isWellFormed(string $rawToken): bool {
		return preg_match(self::TOKEN_PATTERN, $rawToken) === 1;
	}
}
