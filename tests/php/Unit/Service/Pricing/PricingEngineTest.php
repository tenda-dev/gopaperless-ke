<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Pricing;

use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferVersion;
use OCA\Libresign\Enum\Offer\OfferType;
use OCA\Libresign\Exception\Pricing\InvalidQuantityException;
use OCA\Libresign\Exception\Pricing\PricingIntegrityException;
use OCA\Libresign\Service\Offer\PricingRule;
use OCA\Libresign\Service\Payment\AmountResolver;
use OCA\Libresign\Service\Pricing\ImplicitOffer;
use OCA\Libresign\Service\Pricing\PricingEngine;
use OCP\AppFramework\Utility\ITimeFactory;
use PHPUnit\Framework\Attributes\DataProvider;

final class PricingEngineTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private const TIERS = '[{"minQty":20,"maxQty":49,"percentBps":1000},{"minQty":50,"maxQty":null,"percentBps":1500}]';

	private PricingEngine $engine;

	public function setUp(): void {
		parent::setUp();
		$time = $this->createMock(ITimeFactory::class);
		$time->method('getDateTime')->willReturn(new \DateTime('2026-12-06 10:00:00', new \DateTimeZone('UTC')));
		$this->engine = new PricingEngine(new AmountResolver(), $time);
	}

	public function testFixedOfferCarriesIdentityAmountsAndBenefit(): void {
		$dto = $this->engine->resolveOffer(
			$this->offer(),
			$this->fixed(50, '{"type":"percent","percentBps":1000}'),
			50,
		);

		$this->assertSame(7, $dto->offerId);
		$this->assertSame(101, $dto->offerVersionId);
		$this->assertSame('PACK_50', $dto->offerCode);
		$this->assertSame(2, $dto->offerVersion);
		$this->assertSame(OfferType::FIXED, $dto->offerType);
		$this->assertSame('SIGN_DOCUMENT', $dto->productCode);
		$this->assertSame([400000, 40000, 360000], [$dto->baseAmount, $dto->discountAmount, $dto->finalAmount]);
		$this->assertSame(40000, $dto->savingsAmount);
		$this->assertSame(150, $dto->resolvedBenefitUses);
		$this->assertSame('KES 3,600.00', $dto->finalAmountFormatted);
		$this->assertSame('KES 400.00', $dto->discountAmountFormatted);
		$this->assertSame('KES 80.00', $dto->unitAmountFormatted);
		$this->assertSame('2026-12-06T10:00:00+00:00', $dto->resolvedAt->format(DATE_ATOM));
	}

	/**
	 * Both strategies at the tier thresholds, KES 80 per unit.
	 */
	#[DataProvider('thresholds')]
	public function testTierThresholdsPerStrategy(string $strategy, int $quantity, int $expectedFinal): void {
		$rule = '{"type":"tiered","strategy":"' . $strategy . '","tiers":' . self::TIERS . '}';

		$dto = $this->engine->resolveOffer($this->offer(), $this->flexible(1, 100, 1, $rule), $quantity);

		$this->assertSame($expectedFinal, $dto->finalAmount);
		$this->assertSame($dto->baseAmount - $dto->discountAmount, $dto->finalAmount);
	}

	public static function thresholds(): array {
		return [
			'graduated 19' => ['GRADUATED', 19, 152000],
			'graduated 20' => ['GRADUATED', 20, 159200],
			'graduated 49' => ['GRADUATED', 49, 368000],
			'graduated 50' => ['GRADUATED', 50, 374800],
			'whole order 19' => ['WHOLE_ORDER', 19, 152000],
			'whole order 20' => ['WHOLE_ORDER', 20, 144000],
			'whole order 49' => ['WHOLE_ORDER', 49, 352800],
			'whole order 50' => ['WHOLE_ORDER', 50, 340000],
		];
	}

	public function testDiscountTypesAndRounding(): void {
		$flexible = fn (string $rule, int $quantity) => $this->engine
			->resolveOffer($this->offer(), $this->flexible(1, 10, 1, $rule), $quantity);

		$this->assertSame(0, $flexible('{"type":"none"}', 4)->discountAmount);
		$this->assertSame(500, $flexible('{"type":"flat","flatAmount":500}', 4)->discountAmount);
		// 24000 x 3.33% = 799.2, floored
		$this->assertSame(799, $flexible('{"type":"percent","percentBps":333}', 3)->discountAmount);
	}

	public function testFlexibleQuantityRulesAreEnforcedByTheBackend(): void {
		$version = $this->flexible(5, 100, 5, '{"type":"none"}');

		$this->assertSame(35, $this->engine->resolveOffer($this->offer(), $version, 35)->quantity);

		foreach ([4, 6, 36, 105, 0, -5] as $bad) {
			try {
				$this->engine->resolveOffer($this->offer(), $version, $bad);
				$this->fail("quantity $bad should be rejected");
			} catch (InvalidQuantityException) {
				$this->addToAssertionCount(1);
			}
		}
	}

	public function testFixedOfferRejectsAnyOtherQuantity(): void {
		$this->expectException(InvalidQuantityException::class);

		$this->engine->resolveOffer($this->offer(), $this->fixed(50, '{"type":"none"}'), 49);
	}

	public function testRejectsAVersionOfAnotherOffer(): void {
		$version = $this->fixed(50, '{"type":"none"}');
		$version->setOfferId(8);

		$this->expectException(PricingIntegrityException::class);
		$this->engine->resolveOffer($this->offer(), $version, 50);
	}

	#[DataProvider('corruptVersions')]
	public function testCorruptStoredTermsStopThePurchase(callable $corrupt): void {
		$version = $this->fixed(50, '{"type":"percent","percentBps":1000}');
		$corrupt($version);

		$this->expectException(PricingIntegrityException::class);
		$this->engine->resolveOffer($this->offer(), $version, 50);
	}

	public static function corruptVersions(): array {
		return [
			'snapshot discount edited' => [static fn (OfferVersion $v) => $v->setDiscountAmount(1)],
			'snapshot base edited' => [static fn (OfferVersion $v) => $v->setBaseAmount(1)],
			'rule unreadable' => [static fn (OfferVersion $v) => $v->setPricingRule('{"type":"tiered","tiers":[]}')],
			'rule without strategy' => [static fn (OfferVersion $v) => $v->setPricingRule('{"type":"tiered","tiers":' . self::TIERS . '}')],
			'rule would zero the order' => [static fn (OfferVersion $v) => $v->setPricingRule('{"type":"percent","percentBps":10000}')],
			'zero unit amount' => [static fn (OfferVersion $v) => $v->setUnitAmount(0)],
		];
	}

	public function testOverflowingQuantityIsRejectedNotWrappedToFloat(): void {
		$this->expectException(InvalidQuantityException::class);

		$this->engine->resolveImplicit(new ImplicitOffer('SIGN_DOCUMENT', 8000, 'KES', 1), PHP_INT_MAX);
	}

	public function testImplicitOfferIsUndiscountedListPrice(): void {
		$dto = $this->engine->resolveImplicit(new ImplicitOffer('SIGN_DOCUMENT', 8000, 'KES', 1), 3);

		$this->assertNull($dto->offerId);
		$this->assertNull($dto->offerVersionId);
		$this->assertNull($dto->offerCode);
		$this->assertNull($dto->offerVersion);
		$this->assertNull($dto->offerType);
		$this->assertSame([24000, 0, 24000, 3], [$dto->baseAmount, $dto->discountAmount, $dto->finalAmount, $dto->resolvedBenefitUses]);
		$this->assertSame('KES 0.00', $dto->savingsFormatted);
	}

	public function testZeroDecimalCurrencyFormatting(): void {
		$dto = $this->engine->resolveImplicit(new ImplicitOffer('SIGN_DOCUMENT', 12000, 'UGX', 1), 2);

		$this->assertSame(24000, $dto->finalAmount);
		$this->assertSame('UGX 24,000', $dto->finalAmountFormatted);
	}

	/**
	 * Legacy parity: the numbers the inline calculation produces today are
	 * unitAmount x quantity and uses x quantity.
	 */
	public function testLegacyParityAcrossAGrid(): void {
		foreach ([100, 8000, 30000, 12345] as $unit) {
			foreach ([1, 2, 3, 7, 50, 1000] as $uses) {
				foreach ([1, 2, 5, 10, 99, 100000] as $quantity) {
					foreach (['KES', 'UGX', 'USD'] as $currency) {
						$dto = $this->engine->resolveImplicit(new ImplicitOffer('SIGN_DOCUMENT', $unit, $currency, $uses), $quantity);

						$this->assertSame($unit * $quantity, $dto->finalAmount);
						$this->assertSame($dto->finalAmount, $dto->baseAmount);
						$this->assertSame(0, $dto->discountAmount);
						$this->assertSame($uses * $quantity, $dto->resolvedBenefitUses);
						$this->assertSame($unit, $dto->unitAmount);
					}
				}
			}
		}
	}

	public function testImplicitOfferRejectsNonPositiveQuantityAndBadProducts(): void {
		foreach ([0, -1] as $quantity) {
			try {
				$this->engine->resolveImplicit(new ImplicitOffer('SIGN_DOCUMENT', 8000, 'KES', 1), $quantity);
				$this->fail('quantity should be rejected');
			} catch (InvalidQuantityException) {
				$this->addToAssertionCount(1);
			}
		}

		$this->expectException(PricingIntegrityException::class);
		$this->engine->resolveImplicit(new ImplicitOffer('SIGN_DOCUMENT', 0, 'KES', 1), 1);
	}

	/**
	 * The engine must agree with PricingRule, the single implementation of the
	 * arithmetic, for every permitted quantity.
	 */
	public function testEngineMatchesPricingRuleForEveryPermittedQuantity(): void {
		$rule = '{"type":"tiered","strategy":"GRADUATED","tiers":' . self::TIERS . '}';
		$version = $this->flexible(1, 120, 1, $rule);
		$parsed = PricingRule::fromPublished($rule);

		for ($quantity = 1; $quantity <= 120; $quantity++) {
			$dto = $this->engine->resolveOffer($this->offer(), $version, $quantity);

			$this->assertSame($parsed->discountFor($quantity, 8000), $dto->discountAmount);
			$this->assertSame(8000 * $quantity - $dto->discountAmount, $dto->finalAmount);
		}
	}

	private function offer(): Offer {
		$offer = new Offer();
		$offer->setId(7);
		$offer->setCode('PACK_50');
		$offer->setProductCode('SIGN_DOCUMENT');
		return $offer;
	}

	private function fixed(int $quantity, string $rule): OfferVersion {
		$version = $this->version(OfferType::FIXED, $quantity, $quantity, 1, $rule);
		$parsed = PricingRule::fromPublished($rule);
		$version->setBaseAmount(8000 * $quantity);
		$version->setDiscountAmount($parsed->discountFor($quantity, 8000));
		return $version;
	}

	private function flexible(int $min, int $max, int $step, string $rule): OfferVersion {
		return $this->version(OfferType::FLEXIBLE, $min, $max, $step, $rule);
	}

	private function version(OfferType $model, int $min, int $max, int $step, string $rule): OfferVersion {
		$version = new OfferVersion();
		$version->setId(101);
		$version->setOfferId(7);
		$version->setVersion(2);
		$version->setQuantityModelEnum($model);
		$version->setMinQuantity($min);
		$version->setMaxQuantity($max);
		$version->setQuantityStep($step);
		$version->setUnitAmount(8000);
		$version->setCurrency('KES');
		$version->setPricingRule($rule);
		$version->setProductUsesPerUnit(3);
		return $version;
	}
}
