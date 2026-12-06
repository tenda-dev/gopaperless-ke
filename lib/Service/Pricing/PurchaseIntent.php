<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Pricing;

use OCA\Libresign\Exception\Quote\InvalidPurchaseIntentException;

/**
 * What the customer is trying to buy, before anything is resolved.
 *
 * The flow is decided by whether an Offer identity is present, never by a
 * client-supplied flag: an Offer identity means the Offer flow, and only a
 * productCode means the legacy flow.
 */
final class PurchaseIntent {
	private function __construct(
		public readonly ?int $offerId,
		public readonly ?string $offerCode,
		public readonly ?int $offerVersionId,
		public readonly ?string $productCode,
		public readonly ?int $quantity,
	) {
	}

	/**
	 * Quote endpoint: exactly one of an Offer identity or a productCode.
	 *
	 * @throws InvalidPurchaseIntentException
	 */
	public static function forQuote(?int $offerId, ?string $offerCode, ?string $productCode, ?int $quantity): self {
		$intent = self::build($offerId, $offerCode, null, $productCode, $quantity);

		if ($intent->hasOfferIdentity() && $intent->productCode !== null) {
			throw new InvalidPurchaseIntentException('Send either an offer or a productCode, not both');
		}
		if (!$intent->hasOfferIdentity() && $intent->productCode === null) {
			throw new InvalidPurchaseIntentException('An offer or a productCode is required');
		}

		return $intent;
	}

	/**
	 * Initiation: an Offer identity may be accompanied by the productCode
	 * existing clients always send, but it must then match the Offer, which
	 * the resolver checks.
	 *
	 * @throws InvalidPurchaseIntentException
	 */
	public static function forInitiation(
		?int $offerId,
		?string $offerCode,
		?int $offerVersionId,
		?string $productCode,
		?int $quantity,
	): self {
		return self::build($offerId, $offerCode, $offerVersionId, $productCode, $quantity);
	}

	public function hasOfferIdentity(): bool {
		return $this->offerId !== null || $this->offerCode !== null || $this->offerVersionId !== null;
	}

	/**
	 * @throws InvalidPurchaseIntentException
	 */
	private static function build(
		?int $offerId,
		?string $offerCode,
		?int $offerVersionId,
		?string $productCode,
		?int $quantity,
	): self {
		if ($quantity !== null && $quantity < 1) {
			throw new InvalidPurchaseIntentException('Quantity must be at least 1');
		}

		return new self(
			$offerId,
			self::blankToNull($offerCode),
			$offerVersionId,
			self::blankToNull($productCode),
			$quantity,
		);
	}

	private static function blankToNull(?string $value): ?string {
		$value = $value === null ? null : trim($value);
		return $value === '' ? null : $value;
	}
}
