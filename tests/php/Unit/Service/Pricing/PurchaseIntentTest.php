<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Pricing;

use OCA\Libresign\Exception\Quote\InvalidPurchaseIntentException;
use OCA\Libresign\Service\Pricing\PurchaseIntent;

final class PurchaseIntentTest extends \OCA\Libresign\Tests\Unit\TestCase {

	public function testQuoteAcceptsAnOfferOrAProductButNeverBothOrNeither(): void {
		$this->assertTrue(PurchaseIntent::forQuote(7, null, null, null)->hasOfferIdentity());
		$this->assertTrue(PurchaseIntent::forQuote(null, 'PACK_50', null, 2)->hasOfferIdentity());
		$this->assertFalse(PurchaseIntent::forQuote(null, null, 'SIGN_CREDIT', 2)->hasOfferIdentity());

		foreach ([[7, null, 'SIGN_CREDIT'], [null, 'PACK_50', 'SIGN_CREDIT'], [null, null, null], [null, '  ', ' ']] as [$id, $code, $product]) {
			try {
				PurchaseIntent::forQuote($id, $code, $product, null);
				$this->fail('should be rejected');
			} catch (InvalidPurchaseIntentException) {
				$this->addToAssertionCount(1);
			}
		}
	}

	public function testBlankStringsAreNotIdentities(): void {
		$this->assertFalse(PurchaseIntent::forInitiation(null, '', null, 'SIGN_CREDIT', 1)->hasOfferIdentity());
		$this->assertNull(PurchaseIntent::forInitiation(null, '  ', null, null, null)->offerCode);
	}

	public function testInitiationAllowsAProductCodeAlongsideAnOffer(): void {
		$intent = PurchaseIntent::forInitiation(null, null, 101, 'SIGN_CREDIT', 50);

		$this->assertTrue($intent->hasOfferIdentity());
		$this->assertSame('SIGN_CREDIT', $intent->productCode);
	}

	public function testQuantityMustBePositiveWhenGiven(): void {
		$this->expectException(InvalidPurchaseIntentException::class);

		PurchaseIntent::forQuote(7, null, null, 0);
	}
}
