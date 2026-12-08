<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Payment;

use OCA\Libresign\Service\Payment\AmountResolver;
use PHPUnit\Framework\Attributes\DataProvider;

final class AmountResolverFormattingTest extends \OCA\Libresign\Tests\Unit\TestCase {

	#[DataProvider('examples')]
	public function testFormatWithCurrency(int $minor, string $currency, string $expected): void {
		$this->assertSame($expected, (new AmountResolver())->formatWithCurrency($minor, $currency));
	}

	public static function examples(): array {
		return [
			'kes' => [8000, 'KES', 'KES 80.00'],
			'kes grouped' => [450000, 'KES', 'KES 4,500.00'],
			'kes cents' => [5, 'KES', 'KES 0.05'],
			'kes zero' => [0, 'KES', 'KES 0.00'],
			'zero decimals' => [12000, 'UGX', 'UGX 12,000'],
			'usd' => [299, 'USD', 'USD 2.99'],
			'beyond int32' => [3000000000, 'KES', 'KES 30,000,000.00'],
			'negative' => [-150, 'KES', 'KES -1.50'],
			'unknown currency defaults to two decimals' => [150, 'XXX', 'XXX 1.50'],
		];
	}

	/**
	 * The prefixed form must be the existing format() output plus the code.
	 */
	public function testAgreesWithExistingFormatAcrossCurrenciesAndRanges(): void {
		$resolver = new AmountResolver();

		foreach (['KES', 'USD', 'UGX', 'TZS', 'XOF', 'GHS'] as $currency) {
			foreach ([0, 1, 9, 10, 99, 100, 101, 999, 1000, 8000, 99999, 100000, 123456789, 99999999999] as $minor) {
				$this->assertSame(
					$currency . ' ' . $resolver->format($minor, $currency),
					$resolver->formatWithCurrency($minor, $currency),
					"$currency $minor",
				);
			}
		}
	}

	public function testExistingFormatIsUnchangedAndPrefixFree(): void {
		$this->assertSame('80.00', (new AmountResolver())->format(8000, 'KES'));
		$this->assertSame('1,500', (new AmountResolver())->format(1500, 'TZS'));
	}
}
