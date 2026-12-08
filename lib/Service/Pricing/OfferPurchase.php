<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Pricing;

use OCA\Libresign\Service\Payment\DTO\PricingDTO;

/**
 * An Offer purchase that passed enforcement: the freshly resolved terms that
 * will be charged, and the token baseline the customer saw.
 */
final class OfferPurchase {
	public function __construct(
		public readonly PricingDTO $pricing,
		public readonly QuoteTokenPayload $quoted,
	) {
	}
}
