<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Offer;

use OCA\Libresign\Exception\Offer\InvalidOfferTermsException;
use OCA\Libresign\Service\Offer\PricingRule;
use PHPUnit\Framework\Attributes\DataProvider;

final class PricingRuleTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private const UNIT = 8000;
	private const TIERS = '[{"minQty":20,"maxQty":49,"percentBps":1000},{"minQty":50,"maxQty":null,"percentBps":1500}]';

	#[DataProvider('thresholds')]
	public function testStrategiesAtTierThresholds(int $quantity, int $graduatedTotal, int $wholeOrderTotal): void {
		$base = self::UNIT * $quantity;

		$this->assertSame($graduatedTotal, $base - $this->tiered('GRADUATED')->discountFor($quantity, self::UNIT));
		$this->assertSame($wholeOrderTotal, $base - $this->tiered('WHOLE_ORDER')->discountFor($quantity, self::UNIT));
	}

	public static function thresholds(): array {
		return [
			'below first tier' => [19, 152000, 152000],
			'first discounted unit' => [20, 159200, 144000],
			'end of first tier' => [49, 368000, 352800],
			'second tier' => [50, 374800, 340000],
		];
	}

	public function testPercentIsRoundedDownToTheMinorUnit(): void {
		// 24000 x 3.33% = 799.2
		$this->assertSame(799, PricingRule::fromInput('{"type":"percent","percentBps":333}')->discountFor(3, self::UNIT));
	}

	public function testGraduatedFloorsOnceOnTheTotal(): void {
		// Each tier contributes 0.5; flooring per tier would give 0.
		$rule = PricingRule::fromInput('{"type":"tiered","strategy":"GRADUATED","tiers":[{"minQty":1,"maxQty":1,"percentBps":5000},{"minQty":2,"maxQty":2,"percentBps":5000}]}');

		$this->assertSame(1, $rule->discountFor(2, 1));
	}

	public function testGapBetweenTiersGetsNoDiscount(): void {
		$json = '{"type":"tiered","strategy":"WHOLE_ORDER","tiers":[{"minQty":1,"maxQty":2,"flatAmount":100},{"minQty":5,"maxQty":6,"flatAmount":300}]}';
		$rule = PricingRule::fromInput($json);

		$this->assertSame(100, $rule->discountFor(2, self::UNIT));
		$this->assertSame(0, $rule->discountFor(3, self::UNIT));
		$this->assertSame(300, $rule->discountFor(5, self::UNIT));
	}

	public function testNoneAndFlat(): void {
		$this->assertSame(0, PricingRule::fromInput('{"type":"none"}')->discountFor(4, self::UNIT));
		$this->assertSame(500, PricingRule::fromInput('{"type":"flat","flatAmount":500}')->discountFor(4, self::UNIT));
	}

	#[DataProvider('explicitStrategies')]
	public function testAnExplicitStrategyIsWrittenOutAndSurvivesPublication(string $strategy): void {
		$json = PricingRule::fromInput('{"type":"tiered","strategy":"' . $strategy . '","tiers":' . self::TIERS . '}')->toJson();

		$this->assertSame('{"type":"tiered","strategy":"' . $strategy . '","tiers":' . self::TIERS . '}', $json);
		$this->assertSame($json, PricingRule::fromPublished($json)->toJson());
	}

	public static function explicitStrategies(): array {
		return ['graduated' => ['GRADUATED'], 'whole order' => ['WHOLE_ORDER']];
	}

	public function testANewTieredRuleWithoutAStrategyIsRefusedNotDefaulted(): void {
		$this->expectException(InvalidOfferTermsException::class);
		$this->expectExceptionMessage('explicit strategy');

		PricingRule::fromInput('{"type":"tiered","tiers":' . self::TIERS . '}');
	}

	public function testPublishedRuleWithoutStrategyIsStillRejected(): void {
		// Reading is unchanged: publication always writes the strategy, so a
		// published rule that lacks one is corrupt, never silently priced.
		$this->expectException(InvalidOfferTermsException::class);

		PricingRule::fromPublished('{"type":"tiered","tiers":' . self::TIERS . '}');
	}

	#[DataProvider('explicitStrategies')]
	public function testPublishedRulesPriceExactlyAsBefore(string $strategy): void {
		$json = '{"type":"tiered","strategy":"' . $strategy . '","tiers":' . self::TIERS . '}';

		foreach ([1, 7, 20, 49, 50] as $quantity) {
			$this->assertSame(
				PricingRule::fromInput($json)->discountFor($quantity, self::UNIT),
				PricingRule::fromPublished($json)->discountFor($quantity, self::UNIT),
			);
		}
	}

	#[DataProvider('invalidRules')]
	public function testRejects(string $json): void {
		$this->expectException(InvalidOfferTermsException::class);

		PricingRule::fromInput($json);
	}

	public static function invalidRules(): array {
		$tiered = static fn (string $tiers, string $extra = ''): array
			=> ['{"type":"tiered",' . $extra . '"tiers":' . $tiers . '}'];
		$tier = '{"minQty":1,"maxQty":5,"percentBps":100}';

		return [
			'not json' => ['{'],
			'array root' => ['[]'],
			'unknown type' => ['{"type":"bogus"}'],
			'extra key on none' => ['{"type":"none","flatAmount":1}'],
			'strategy on percent' => ['{"type":"percent","percentBps":1,"strategy":"GRADUATED"}'],
			'float bps' => ['{"type":"percent","percentBps":5.0}'],
			'string bps' => ['{"type":"percent","percentBps":"500"}'],
			'bps over 10000' => ['{"type":"percent","percentBps":10001}'],
			'zero flat' => ['{"type":"flat","flatAmount":0}'],
			'misspelt strategy key' => $tiered('[' . $tier . ']', '"stratergy":"WHOLE_ORDER",'),
			'unknown strategy' => $tiered('[' . $tier . ']', '"strategy":"MARGINAL",'),
			'null strategy' => $tiered('[' . $tier . ']', '"strategy":null,'),
			'no tiers' => $tiered('[]'),
			'tiers not a list' => $tiered('{"a":' . $tier . '}'),
			'tiers without any strategy' => $tiered('[' . $tier . ']'),
			'flat tier, explicit graduated' => $tiered('[{"minQty":1,"maxQty":5,"flatAmount":100}]', '"strategy":"GRADUATED",'),
			'both discount keys' => $tiered('[{"minQty":1,"maxQty":5,"percentBps":1,"flatAmount":1}]'),
			'neither discount key' => $tiered('[{"minQty":1,"maxQty":5}]'),
			'missing maxQty' => $tiered('[{"minQty":1,"percentBps":1}]'),
			'max below min' => $tiered('[{"minQty":5,"maxQty":4,"percentBps":1}]'),
			'overlap' => $tiered('[' . $tier . ',{"minQty":5,"maxQty":9,"percentBps":200}]'),
			'descending' => $tiered('[{"minQty":10,"maxQty":19,"percentBps":1},' . $tier . ']'),
			'open tier not last' => $tiered('[{"minQty":1,"maxQty":null,"percentBps":1},{"minQty":9,"maxQty":10,"percentBps":2}]'),
		];
	}

	private function tiered(string $strategy): PricingRule {
		return PricingRule::fromInput('{"type":"tiered","strategy":"' . $strategy . '","tiers":' . self::TIERS . '}');
	}
}
