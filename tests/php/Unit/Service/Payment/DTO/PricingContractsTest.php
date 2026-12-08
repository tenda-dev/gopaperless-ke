<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Payment\DTO;

use OCA\Libresign\Enum\Offer\OfferType;
use OCA\Libresign\Enum\PaymentCapability;
use OCA\Libresign\Enum\PaymentProvider;
use OCA\Libresign\Service\Payment\DTO\PaymentQuoteDTO;
use OCA\Libresign\Service\Payment\DTO\PricingDTO;

final class PricingContractsTest extends \OCA\Libresign\Tests\Unit\TestCase {

	public function testPricingArrayShape(): void {
		$array = $this->pricing()->toArray();

		$this->assertSame([
			'offerId', 'offerVersionId', 'offerCode', 'offerVersion', 'offerType', 'productCode', 'quantity',
			'unitAmount', 'baseAmount', 'discountAmount', 'finalAmount', 'currency',
			'unitAmountFormatted', 'baseAmountFormatted', 'discountAmountFormatted', 'finalAmountFormatted',
			'savingsAmount', 'savingsFormatted', 'resolvedBenefitUses', 'resolvedAt',
		], array_keys($array));
		$this->assertSame('FIXED', $array['offerType']);
		$this->assertSame(360000, $array['finalAmount']);
		$this->assertSame($array['discountAmount'], $array['savingsAmount']);
	}

	public function testQuoteRouteFieldsAreNullUntilARouteIsResolved(): void {
		$array = (new PaymentQuoteDTO($this->pricing()))->toArray();

		$this->assertSame(360000, $array['pricing']['finalAmount']);
		foreach (['provider', 'capability', 'displayCurrency', 'displayAmount', 'displayAmountFormatted', 'fxRate', 'fxRateSource', 'fxRateLockedAt', 'providerNormalisedAmount'] as $key) {
			$this->assertNull($array[$key], $key);
		}
	}

	public function testQuoteWithARouteReferencesPricingWithoutDuplicatingIt(): void {
		$quote = new PaymentQuoteDTO(
			$this->pricing(),
			PaymentProvider::DARAJA,
			PaymentCapability::MOBILE_MONEY,
			'KES',
			360000,
			'KES 3,600.00',
			'1.000000',
			'identity',
			new \DateTimeImmutable('2026-12-06T10:00:00+00:00'),
			3600,
		);
		$array = $quote->toArray();

		$this->assertSame('daraja', $array['provider']);
		$this->assertSame('mobile_money', $array['capability']);
		$this->assertSame(360000, $array['displayAmount']);
		$this->assertSame('1.000000', $array['fxRate']);
		$this->assertSame(3600, $array['providerNormalisedAmount']);
		$this->assertArrayNotHasKey('finalAmount', $array);
	}

	private function pricing(): PricingDTO {
		return new PricingDTO(
			7, 101, 'PACK_50', 2, OfferType::FIXED, 'SIGN_DOCUMENT', 50,
			8000, 400000, 40000, 360000, 'KES',
			'KES 80.00', 'KES 4,000.00', 'KES 400.00', 'KES 3,600.00',
			40000, 'KES 400.00', 150, new \DateTimeImmutable('2026-12-06T10:00:00+00:00'),
		);
	}
}
