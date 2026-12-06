<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Offer;

use OCA\Libresign\Enum\Offer\OfferType;
use OCA\Libresign\Exception\Offer\InvalidOfferTermsException;

/**
 * Decides whether proposed terms may become an immutable OfferVersion.
 */
class OfferVersionValidator {
	// The payment FX path treats every source amount as KES.
	private const SOURCE_CURRENCY = 'KES';
	// Quantity and benefit columns are signed 32-bit integers.
	private const MAX_COLUMN_INT = 2147483647;

	/**
	 * @return PricingRule the parsed rule, with any default made explicit
	 * @throws InvalidOfferTermsException
	 */
	public function validate(OfferVersionTerms $terms, int $productUsesPerUnit): PricingRule {
		$this->assertQuantities($terms);

		if ($terms->currency !== self::SOURCE_CURRENCY) {
			throw new InvalidOfferTermsException('Offer currency must be KES');
		}
		if ($terms->unitAmount < 1) {
			throw new InvalidOfferTermsException('unitAmount must be positive');
		}
		// Bounds unit x quantity x 10000, the largest intermediate in discount arithmetic.
		if ($terms->unitAmount > intdiv(intdiv(PHP_INT_MAX, 10000), $terms->maxQuantity)) {
			throw new InvalidOfferTermsException('unitAmount is too large for the maximum quantity');
		}
		if ($productUsesPerUnit < 1) {
			throw new InvalidOfferTermsException('Product benefit per unit must be positive');
		}
		if ($productUsesPerUnit > intdiv(self::MAX_COLUMN_INT, $terms->maxQuantity)) {
			throw new InvalidOfferTermsException('Resolved benefit is too large for the maximum quantity');
		}

		$rule = PricingRule::fromInput($terms->pricingRule);
		$this->assertAlwaysPayable($terms, $rule);

		return $rule;
	}

	private function assertQuantities(OfferVersionTerms $terms): void {
		if ($terms->minQuantity < 1) {
			throw new InvalidOfferTermsException('minQuantity must be at least 1');
		}
		if ($terms->maxQuantity < $terms->minQuantity || $terms->maxQuantity > self::MAX_COLUMN_INT) {
			throw new InvalidOfferTermsException('maxQuantity must be between minQuantity and 2147483647');
		}
		if ($terms->quantityModel === OfferType::FIXED) {
			if ($terms->minQuantity !== $terms->maxQuantity) {
				throw new InvalidOfferTermsException('A FIXED offer needs minQuantity equal to maxQuantity');
			}
			return;
		}
		if ($terms->quantityStep < 1 || $terms->quantityStep > self::MAX_COLUMN_INT) {
			throw new InvalidOfferTermsException('quantityStep must be at least 1');
		}
	}

	/**
	 * Payments reject a zero amount, so a version that could resolve to nothing
	 * payable would be publishable but never purchasable.
	 */
	private function assertAlwaysPayable(OfferVersionTerms $terms, PricingRule $rule): void {
		$step = $terms->quantityModel === OfferType::FIXED ? 1 : $terms->quantityStep;

		foreach ($rule->criticalQuantities($terms->minQuantity, $terms->maxQuantity, $step) as $quantity) {
			if ($rule->discountFor($quantity, $terms->unitAmount) >= $terms->unitAmount * $quantity) {
				throw new InvalidOfferTermsException(sprintf(
					'Discount leaves nothing payable at quantity %d; the final amount must be greater than zero',
					$quantity,
				));
			}
		}
	}
}
