<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Pricing;

/**
 * Transient, never persisted terms for a legacy productCode purchase: list
 * price, no discount, no quantity constraints beyond a positive integer.
 */
final class ImplicitOffer {
	public function __construct(
		public readonly string $productCode,
		public readonly int $unitAmount,
		public readonly string $currency,
		public readonly int $usesPerUnit,
	) {
	}
}
