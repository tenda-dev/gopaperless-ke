<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Offer;

use OCA\Libresign\Enum\Offer\OfferType;
use OCA\Libresign\Exception\Offer\InvalidOfferTermsException;
use OCA\Libresign\Service\Offer\OfferVersionTerms;
use OCA\Libresign\Service\Offer\OfferVersionValidator;
use PHPUnit\Framework\Attributes\DataProvider;

final class OfferVersionValidatorTest extends \OCA\Libresign\Tests\Unit\TestCase {

	#[DataProvider('acceptedTerms')]
	public function testAccepts(OfferVersionTerms $terms): void {
		$this->expectNotToPerformAssertions();

		(new OfferVersionValidator())->validate($terms, 1);
	}

	public static function acceptedTerms(): array {
		return [
			'fixed' => [self::terms(OfferType::FIXED, 50, 50)],
			'flexible' => [self::terms(OfferType::FLEXIBLE, 1, 100)],
			'fixed ignores step' => [self::terms(OfferType::FIXED, 5, 5, step: 0)],
			'one minor unit short of free' => [self::terms(OfferType::FIXED, 1, 1, '{"type":"flat","flatAmount":7999}')],
			'100% tier no permitted quantity reaches' => [self::terms(OfferType::FLEXIBLE, 10, 20, self::wholeOrder('{"minQty":11,"maxQty":14,"percentBps":10000}'), step: 5)],
			'graduated 100% after a paid unit' => [self::terms(OfferType::FLEXIBLE, 1, 10, '{"type":"tiered","strategy":"GRADUATED","tiers":[{"minQty":2,"maxQty":null,"percentBps":10000}]}')],
		];
	}

	#[DataProvider('rejectedTerms')]
	public function testRejects(OfferVersionTerms $terms, int $usesPerUnit = 1): void {
		$this->expectException(InvalidOfferTermsException::class);

		(new OfferVersionValidator())->validate($terms, $usesPerUnit);
	}

	public static function rejectedTerms(): array {
		return [
			'zero minimum' => [self::terms(OfferType::FLEXIBLE, 0, 5)],
			'max below min' => [self::terms(OfferType::FLEXIBLE, 5, 4)],
			'fixed with a range' => [self::terms(OfferType::FIXED, 1, 2)],
			'flexible zero step' => [self::terms(OfferType::FLEXIBLE, 1, 5, step: 0)],
			'non-KES' => [new OfferVersionTerms(OfferType::FIXED, 1, 1, 8000, '{"type":"none"}', 'USD')],
			'zero unit amount' => [self::terms(OfferType::FIXED, 1, 1, unit: 0)],
			'overflowing unit amount' => [self::terms(OfferType::FIXED, 1000, 1000, unit: PHP_INT_MAX)],
			'no benefit' => [self::terms(OfferType::FIXED, 1, 1), 0],
			'overflowing benefit' => [self::terms(OfferType::FLEXIBLE, 1, 2000000000), 2],
			'100 percent' => [self::terms(OfferType::FLEXIBLE, 1, 5, '{"type":"percent","percentBps":10000}')],
			'flat equal to base' => [self::terms(OfferType::FIXED, 1, 1, '{"type":"flat","flatAmount":8000}')],
			'flat above base at minimum only' => [self::terms(OfferType::FLEXIBLE, 1, 50, '{"type":"flat","flatAmount":9000}')],
			'100% tier reached mid range' => [self::terms(OfferType::FLEXIBLE, 1, 100, self::wholeOrder('{"minQty":40,"maxQty":60,"percentBps":10000}'))],
			'flat tier above base at its first quantity' => [self::terms(OfferType::FLEXIBLE, 1, 100, self::wholeOrder('{"minQty":10,"maxQty":null,"flatAmount":80000}'))],
			'graduated free at minimum' => [self::terms(OfferType::FLEXIBLE, 1, 10, '{"type":"tiered","strategy":"GRADUATED","tiers":[{"minQty":1,"maxQty":3,"percentBps":10000}]}')],
		];
	}

	private static function wholeOrder(string $tier): string {
		return '{"type":"tiered","strategy":"WHOLE_ORDER","tiers":[' . $tier . ']}';
	}

	private static function terms(
		OfferType $model,
		int $min,
		int $max,
		string $rule = '{"type":"none"}',
		int $step = 1,
		int $unit = 8000,
	): OfferVersionTerms {
		return new OfferVersionTerms($model, $min, $max, $unit, $rule, 'KES', $step);
	}
}
