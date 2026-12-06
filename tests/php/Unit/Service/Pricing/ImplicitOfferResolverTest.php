<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Pricing;

use OCA\Libresign\Db\Product;
use OCA\Libresign\Service\Pricing\ImplicitOfferResolver;
use OCA\Libresign\Service\Product\ProductService;

final class ImplicitOfferResolverTest extends \OCA\Libresign\Tests\Unit\TestCase {

	public function testCopiesTheDefaultProductTerms(): void {
		$products = $this->createMock(ProductService::class);
		$products->expects($this->once())->method('getDefaultByCode')->with('SIGN_DOCUMENT')
			->willReturn($this->product(8000, 'KES', 2));

		$offer = (new ImplicitOfferResolver($products))->resolve('SIGN_DOCUMENT');

		$this->assertSame(['SIGN_DOCUMENT', 8000, 'KES', 2], [$offer->productCode, $offer->unitAmount, $offer->currency, $offer->usesPerUnit]);
	}

	public function testKeepsTheExistingInvalidConfigurationFailure(): void {
		$products = $this->createMock(ProductService::class);
		$products->method('getDefaultByCode')->willReturn($this->product(8000, 'KES', 0));

		$this->expectException(\RuntimeException::class);
		$this->expectExceptionMessage('Invalid product configuration');
		(new ImplicitOfferResolver($products))->resolve('SIGN_DOCUMENT');
	}

	private function product(int $amount, string $currency, int $uses): Product {
		$product = new Product();
		$product->setCode('SIGN_DOCUMENT');
		$product->setAmount($amount);
		$product->setCurrency($currency);
		$product->setUses($uses);
		return $product;
	}
}
