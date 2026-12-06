<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Pricing;

use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferVersion;
use OCA\Libresign\Enum\Offer\OfferType;
use OCA\Libresign\Exception\Offer\InvalidOfferTermsException;
use OCA\Libresign\Exception\Pricing\InvalidQuantityException;
use OCA\Libresign\Exception\Pricing\PricingIntegrityException;
use OCA\Libresign\Service\Offer\PricingRule;
use OCA\Libresign\Service\Payment\AmountResolver;
use OCA\Libresign\Service\Payment\DTO\PricingDTO;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * The sole authority for source-currency commercial terms.
 *
 * Route independent by design: no FX, no provider rules, no payment state.
 * Integer minor units throughout. Whether an Offer may be sold right now
 * (status, window, which version is current) is decided by the caller; this
 * resolves any published version, so past purchases stay reconstructable.
 */
class PricingEngine {
	public function __construct(
		private AmountResolver $amounts,
		private ITimeFactory $time,
	) {
	}

	/**
	 * @throws InvalidQuantityException
	 * @throws PricingIntegrityException
	 */
	public function resolveOffer(Offer $offer, OfferVersion $version, int $quantity): PricingDTO {
		if ($version->getOfferId() !== $offer->getId()) {
			throw new PricingIntegrityException('Offer version does not belong to the offer');
		}
		$this->assertQuantityPermitted($version, $quantity);
		$this->assertAmountsRepresentable($version->getUnitAmount(), $quantity);

		try {
			$rule = PricingRule::fromPublished($version->getPricingRule());
		} catch (InvalidOfferTermsException $e) {
			throw new PricingIntegrityException('Published pricing rule is unreadable: ' . $e->getMessage(), 0, $e);
		}

		$base = $version->getUnitAmount() * $quantity;
		$discount = $rule->discountFor($quantity, $version->getUnitAmount());
		if ($discount < 0 || $discount >= $base) {
			throw new PricingIntegrityException('Published terms leave no payable amount');
		}
		$this->assertMatchesFixedSnapshot($version, $base, $discount);

		return $this->build(
			offerId: $offer->getId(),
			offerVersionId: $version->getId(),
			offerCode: $offer->getCode(),
			offerVersion: $version->getVersion(),
			offerType: $version->getQuantityModelEnum(),
			productCode: $offer->getProductCode(),
			quantity: $quantity,
			unitAmount: $version->getUnitAmount(),
			baseAmount: $base,
			discountAmount: $discount,
			currency: $version->getCurrency(),
			benefitUses: $version->getProductUsesPerUnit() * $quantity,
		);
	}

	/**
	 * @throws InvalidQuantityException
	 * @throws PricingIntegrityException
	 */
	public function resolveImplicit(ImplicitOffer $offer, int $quantity): PricingDTO {
		if ($quantity < 1) {
			throw new InvalidQuantityException('Quantity must be at least 1');
		}
		if ($offer->unitAmount < 1 || $offer->usesPerUnit < 1) {
			throw new PricingIntegrityException('Product has no usable price or benefit');
		}
		$this->assertAmountsRepresentable($offer->unitAmount, $quantity);

		$base = $offer->unitAmount * $quantity;

		return $this->build(
			offerId: null,
			offerVersionId: null,
			offerCode: null,
			offerVersion: null,
			offerType: null,
			productCode: $offer->productCode,
			quantity: $quantity,
			unitAmount: $offer->unitAmount,
			baseAmount: $base,
			discountAmount: 0,
			currency: $offer->currency,
			benefitUses: $offer->usesPerUnit * $quantity,
		);
	}

	private function assertQuantityPermitted(OfferVersion $version, int $quantity): void {
		$min = $version->getMinQuantity();
		if ($version->getQuantityModelEnum() === OfferType::FIXED) {
			if ($quantity !== $min) {
				throw new InvalidQuantityException(sprintf('This offer is sold only as %d', $min));
			}
			return;
		}

		if ($quantity < $min || $quantity > $version->getMaxQuantity()) {
			throw new InvalidQuantityException(sprintf(
				'Quantity must be between %d and %d',
				$min,
				$version->getMaxQuantity(),
			));
		}
		if (($quantity - $min) % $version->getQuantityStep() !== 0) {
			throw new InvalidQuantityException(sprintf(
				'Quantity must increase in steps of %d from %d',
				$version->getQuantityStep(),
				$min,
			));
		}
	}

	/**
	 * PHP silently turns an overflowing product into a float. Bounded by the
	 * x10000 headroom discount arithmetic needs, matching publication.
	 */
	private function assertAmountsRepresentable(int $unitAmount, int $quantity): void {
		if ($unitAmount < 1) {
			throw new PricingIntegrityException('Unit amount must be positive');
		}
		if ($quantity > intdiv(intdiv(PHP_INT_MAX, 10000), $unitAmount)) {
			throw new InvalidQuantityException('Quantity is too large');
		}
	}

	private function assertMatchesFixedSnapshot(OfferVersion $version, int $base, int $discount): void {
		if ($version->getQuantityModelEnum() !== OfferType::FIXED) {
			return;
		}
		if ($version->getBaseAmount() !== $base || $version->getDiscountAmount() !== $discount) {
			throw new PricingIntegrityException('FIXED version snapshot disagrees with its terms');
		}
	}

	private function build(
		?int $offerId,
		?int $offerVersionId,
		?string $offerCode,
		?int $offerVersion,
		?OfferType $offerType,
		string $productCode,
		int $quantity,
		int $unitAmount,
		int $baseAmount,
		int $discountAmount,
		string $currency,
		int $benefitUses,
	): PricingDTO {
		$format = fn (int $minor): string => $this->amounts->formatWithCurrency($minor, $currency);
		$final = $baseAmount - $discountAmount;

		return new PricingDTO(
			offerId: $offerId,
			offerVersionId: $offerVersionId,
			offerCode: $offerCode,
			offerVersion: $offerVersion,
			offerType: $offerType,
			productCode: $productCode,
			quantity: $quantity,
			unitAmount: $unitAmount,
			baseAmount: $baseAmount,
			discountAmount: $discountAmount,
			finalAmount: $final,
			currency: $currency,
			unitAmountFormatted: $format($unitAmount),
			baseAmountFormatted: $format($baseAmount),
			discountAmountFormatted: $format($discountAmount),
			finalAmountFormatted: $format($final),
			savingsAmount: $discountAmount,
			savingsFormatted: $format($discountAmount),
			resolvedBenefitUses: $benefitUses,
			resolvedAt: \DateTimeImmutable::createFromMutable($this->time->getDateTime('now', new \DateTimeZone('UTC'))),
		);
	}
}
