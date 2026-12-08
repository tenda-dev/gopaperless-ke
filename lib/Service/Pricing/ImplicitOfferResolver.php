<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Pricing;

use OCA\Libresign\Db\Product;
use OCA\Libresign\Service\Product\ProductService;
use RuntimeException;

/**
 * Adapts the legacy Product purchase into the same pricing path as Offers, so
 * there is one pricing implementation.
 */
class ImplicitOfferResolver {
	public function __construct(
		private ProductService $productService,
	) {
	}

	public function resolve(string $productCode): ImplicitOffer {
		return $this->fromProduct($this->productService->getDefaultByCode($productCode));
	}

	/**
	 * For callers that already hold the Product, so it is not loaded twice.
	 */
	public function fromProduct(Product $product): ImplicitOffer {
		// Same guard and message as the inline calculation this replaces.
		if ($product->getUses() <= 0) {
			throw new RuntimeException('Invalid product configuration');
		}

		return new ImplicitOffer(
			$product->getCode(),
			$product->getAmount(),
			$product->getCurrency(),
			$product->getUses(),
		);
	}
}
