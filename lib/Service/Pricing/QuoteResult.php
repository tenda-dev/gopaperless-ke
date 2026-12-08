<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Pricing;

use OCA\Libresign\Service\Payment\DTO\PaymentQuoteDTO;
use OCA\Libresign\Service\Payment\DTO\PricingDTO;

/**
 * What the quote endpoint returns. `offer` carries the purchasing constraints
 * (quantity bounds and step) the client needs to drive its selector; it is
 * null for a legacy product quote.
 */
final class QuoteResult {
	public function __construct(
		public readonly PricingDTO $pricing,
		public readonly ?PaymentQuoteDTO $quote,
		public readonly ?IssuedQuoteToken $token,
		public readonly ?ResolvedOffer $offer,
	) {
	}

	public function toArray(): array {
		return [
			'pricing' => $this->pricing->toArray(),
			'quote' => $this->quote?->toArray(),
			'quoteToken' => $this->token?->token,
			'quoteExpiresAt' => $this->token?->expiresAt,
			'offer' => $this->offer === null ? null : [
				'id' => $this->offer->offer->getId(),
				'code' => $this->offer->offer->getCode(),
				'quantityModel' => $this->offer->version->getQuantityModelEnum()->value,
				'minQuantity' => $this->offer->version->getMinQuantity(),
				'maxQuantity' => $this->offer->version->getMaxQuantity(),
				'quantityStep' => $this->offer->version->getQuantityStep(),
			],
		];
	}
}
