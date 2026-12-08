<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCP\Security\ICrypto;

/**
 * Keeps the raw token of an emailed invitation recoverable, only so the same
 * link can be sent again. The stored SHA-256 hash stays the authority: a
 * recovered token is accepted only if it hashes to it. Never logs a token or
 * ciphertext.
 */
class ReferralTokenVault {
	public function __construct(
		private ICrypto $crypto,
		private ReferralTokenService $tokens,
	) {
	}

	public function seal(string $rawToken): string {
		return $this->crypto->encrypt($rawToken);
	}

	/**
	 * @return ?string the raw token, or null when the ciphertext cannot be
	 *                 decrypted (for example the instance secret changed) or does not
	 *                 belong to $tokenHash
	 */
	public function open(?string $ciphertext, string $tokenHash): ?string {
		if ($ciphertext === null || $ciphertext === '') {
			return null;
		}
		try {
			$raw = $this->crypto->decrypt($ciphertext);
		} catch (\Throwable) {
			return null;
		}
		if (!$this->tokens->isWellFormed($raw) || !hash_equals($tokenHash, $this->tokens->hash($raw))) {
			return null;
		}

		return $raw;
	}
}
