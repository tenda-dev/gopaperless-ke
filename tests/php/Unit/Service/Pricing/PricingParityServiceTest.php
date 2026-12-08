<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Pricing;

use OCA\Libresign\Db\Product;
use OCA\Libresign\Service\Payment\AmountResolver;
use OCA\Libresign\Service\Pricing\ImplicitOfferResolver;
use OCA\Libresign\Service\Pricing\PricingEngine;
use OCA\Libresign\Service\Pricing\PricingParityService;
use OCA\Libresign\Service\Product\ProductService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class PricingParityServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private IAppConfig&MockObject $appConfig;
	private LoggerInterface&MockObject $logger;

	public function setUp(): void {
		parent::setUp();
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->logger = $this->createMock(LoggerInterface::class);
	}

	public function testAuthorityDefaultsToLegacy(): void {
		$this->appConfig->expects($this->once())->method('getValueBool')
			->with('libresign', 'pricing_engine_authoritative', false)->willReturn(false);

		$this->assertFalse($this->service()->isEngineAuthoritative());
	}

	public function testMatchingResultIsReturnedWithoutLogging(): void {
		$this->authoritative(false);
		$this->logger->expects($this->never())->method('error');
		$this->logger->expects($this->never())->method('warning');

		$pricing = $this->service()->resolveLegacyPurchase($this->product(8000, 2), 3, 24000, 8000, 6, 'KES');

		$this->assertSame(24000, $pricing?->finalAmount);
		$this->assertSame(24000, $pricing->baseAmount);
		$this->assertSame(0, $pricing->discountAmount);
		$this->assertNull($pricing->offerVersionId);
	}

	/**
	 * The parity matrix: legacy is amount x quantity and uses x quantity.
	 */
	public function testParityHoldsAcrossTheMatrix(): void {
		$this->authoritative(false);
		$this->logger->expects($this->never())->method('error');
		$service = $this->service();

		foreach ([100, 8000, 12345] as $unit) {
			foreach ([1, 3, 50] as $uses) {
				foreach ([1, 2, 7, 100, 100000] as $quantity) {
					foreach (['KES', 'UGX'] as $currency) {
						$pricing = $service->resolveLegacyPurchase(
							$this->product($unit, $uses, $currency),
							$quantity,
							$unit * $quantity,
							$unit,
							$uses * $quantity,
							$currency,
						);
						$this->assertNotNull($pricing);
						$this->assertSame($unit * $quantity, $pricing->finalAmount);
					}
				}
			}
		}
	}

	public function testDivergenceIsLoggedAndLegacyStaysInChargeWhenNotAuthoritative(): void {
		$this->authoritative(false);
		$this->logger->expects($this->once())->method('error')
			->with($this->stringContains('differs from the legacy'), $this->callback(
				static fn (array $c) => $c['legacy']['amount'] === 24001
					&& $c['engine']['final_amount'] === 24000
					&& $c['engine_authoritative'] === false,
			));

		$this->assertNull($this->service()->resolveLegacyPurchase($this->product(8000, 2), 3, 24001, 8000, 6, 'KES'));
	}

	/**
	 * Each compared field must be able to trip the check on its own.
	 */
	public function testEveryComparedFieldIsChecked(): void {
		$this->authoritative(false);
		$this->logger->expects($this->exactly(3))->method('error');
		$service = $this->service();

		$this->assertNull($service->resolveLegacyPurchase($this->product(8000, 2), 3, 24000, 7999, 6, 'KES'));
		$this->assertNull($service->resolveLegacyPurchase($this->product(8000, 2), 3, 24000, 8000, 5, 'KES'));
		$this->assertNull($service->resolveLegacyPurchase($this->product(8000, 2), 3, 24000, 8000, 6, 'USD'));
	}

	public function testEngineFailureWhileLegacyIsAuthoritativeFallsBackQuietlyToLegacy(): void {
		$this->authoritative(false);
		$this->logger->expects($this->once())->method('warning');
		$this->logger->expects($this->never())->method('error');

		// A zero quantity is something the engine rejects.
		$this->assertNull($this->service()->resolveLegacyPurchase($this->product(8000, 2), 0, 0, 8000, 0, 'KES'));
	}

	public function testAuthoritativeEngineReturnsItsOwnResultOnDivergence(): void {
		$this->authoritative(true);
		$this->logger->expects($this->once())->method('error');

		$pricing = $this->service()->resolveLegacyPurchase($this->product(8000, 2), 3, 24001, 8000, 6, 'KES');

		$this->assertSame(24000, $pricing?->finalAmount);
	}

	public function testAuthoritativeEngineFailureStopsThePurchase(): void {
		$this->authoritative(true);

		$this->expectException(\OCA\Libresign\Exception\Pricing\InvalidQuantityException::class);
		$this->service()->resolveLegacyPurchase($this->product(8000, 2), 0, 0, 8000, 0, 'KES');
	}

	private function authoritative(bool $value): void {
		$this->appConfig->method('getValueBool')->willReturn($value);
	}

	private function service(): PricingParityService {
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime('2026-12-06 10:00:00', new \DateTimeZone('UTC')));

		return new PricingParityService(
			new PricingEngine(new AmountResolver(), $time),
			new ImplicitOfferResolver($this->createMock(ProductService::class)),
			$this->appConfig,
			$this->logger,
		);
	}

	private function product(int $amount, int $uses, string $currency = 'KES'): Product {
		$product = new Product();
		$product->setCode('SIGN_DOCUMENT');
		$product->setAmount($amount);
		$product->setCurrency($currency);
		$product->setUses($uses);
		return $product;
	}
}
