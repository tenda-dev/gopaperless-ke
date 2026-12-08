<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Offer;

use OCA\Libresign\Enum\Offer\OfferType;

/**
 * Terms proposed for publication. The benefit snapshot and the FIXED base and
 * discount amounts are derived server-side and are deliberately not inputs.
 */
final class OfferVersionTerms {
	public function __construct(
		public readonly OfferType $quantityModel,
		public readonly int $minQuantity,
		public readonly int $maxQuantity,
		public readonly int $unitAmount,
		public readonly string $pricingRule,
		public readonly string $currency = 'KES',
		public readonly int $quantityStep = 1,
	) {
	}
}
