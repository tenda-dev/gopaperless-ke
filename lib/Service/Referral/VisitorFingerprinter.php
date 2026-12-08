<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCP\IConfig;

/**
 * Keyed digest of what identifies a visitor well enough to collapse repeat
 * confirmations. The raw address and user agent are never stored; keying with
 * the instance secret stops a leaked digest from being brute-forced offline
 * across the small address space.
 */
class VisitorFingerprinter {
	public function __construct(
		private IConfig $config,
	) {
	}

	public function fingerprint(string $remoteAddress, string $userAgent): string {
		return hash_hmac('sha256', $remoteAddress . '|' . $userAgent, $this->config->getSystemValueString('secret'));
	}
}
