<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Payment\DTO;

use OCA\Libresign\Enum\Offer\OfferType;

/**
 * Route-independent commercial terms in the source currency. Raw amounts are
 * integer minor units and the only values to calculate with; the *Formatted
 * strings are presentation only. offerType is the quantity model, and the
 * offer* fields are null for a legacy product purchase.
 */
final class PricingDTO {
	public function __construct(
		public readonly ?int $offerId,
		public readonly ?int $offerVersionId,
		public readonly ?string $offerCode,
		public readonly ?int $offerVersion,
		public readonly ?OfferType $offerType,
		public readonly string $productCode,
		public readonly int $quantity,
		public readonly int $unitAmount,
		public readonly int $baseAmount,
		public readonly int $discountAmount,
		public readonly int $finalAmount,
		public readonly string $currency,
		public readonly string $unitAmountFormatted,
		public readonly string $baseAmountFormatted,
		public readonly string $discountAmountFormatted,
		public readonly string $finalAmountFormatted,
		public readonly int $savingsAmount,
		public readonly string $savingsFormatted,
		public readonly int $resolvedBenefitUses,
		public readonly \DateTimeImmutable $resolvedAt,
	) {
	}

	public function toArray(): array {
		return [
			'offerId' => $this->offerId,
			'offerVersionId' => $this->offerVersionId,
			'offerCode' => $this->offerCode,
			'offerVersion' => $this->offerVersion,
			'offerType' => $this->offerType?->value,
			'productCode' => $this->productCode,
			'quantity' => $this->quantity,
			'unitAmount' => $this->unitAmount,
			'baseAmount' => $this->baseAmount,
			'discountAmount' => $this->discountAmount,
			'finalAmount' => $this->finalAmount,
			'currency' => $this->currency,
			'unitAmountFormatted' => $this->unitAmountFormatted,
			'baseAmountFormatted' => $this->baseAmountFormatted,
			'discountAmountFormatted' => $this->discountAmountFormatted,
			'finalAmountFormatted' => $this->finalAmountFormatted,
			'savingsAmount' => $this->savingsAmount,
			'savingsFormatted' => $this->savingsFormatted,
			'resolvedBenefitUses' => $this->resolvedBenefitUses,
			'resolvedAt' => $this->resolvedAt->format(DATE_ATOM),
		];
	}
}
