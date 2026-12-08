<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Pricing;

final class IssuedQuoteToken {
	public function __construct(
		public readonly string $token,
		public readonly int $expiresAt,
	) {
	}
}
