<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2025 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */


namespace OCA\Libresign\Service\Payment;

final class AmountResolver {
	/**
	 * Convert minor → major units (currency-aware)
	 *
	 * 8000 (KES) → 80.00
	 * 1500 (TZS) → 1500
	 */
	public function toMajorUnits(int $amountMinor, string $currency): float {
		$decimals = CurrencyConfig::decimals($currency);

		if ($decimals === 0) {
			return (float)$amountMinor;
		}

		return round($amountMinor / (10 ** $decimals), $decimals);
	}

	/**
	 * Convert major → minor units (currency-aware)
	 *
	 * 80.00 (KES) → 8000
	 * 1500 (TZS) → 1500
	 */
	public function toMinorUnits(float $amountMajor, string $currency): int {
		$decimals = CurrencyConfig::decimals($currency);

		if ($decimals === 0) {
			return (int)round($amountMajor, 0);
		}

		return (int)round($amountMajor * (10 ** $decimals), 0);
	}

	/**
	 * Format for display (currency-aware)
	 *
	 * 8000 (KES) → "80.00"
	 * 1500 (TZS) → "1500"
	 */
	public function format(int $amountMinor, string $currency): string {
		$decimals = CurrencyConfig::decimals($currency);

		if ($decimals === 0) {
			return number_format($amountMinor, 0);
		}

		return number_format(
			$this->toMajorUnits($amountMinor, $currency),
			$decimals
		);
	}

	/**
	 * Format for display with the ISO code prefix (fixed presentation locale).
	 *
	 * 8000 (KES) → "KES 80.00"
	 * 1200000 (UGX) → "UGX 1,200,000"
	 *
	 * Integer arithmetic only, so large amounts never pass through a float.
	 * Presentation only: never parse the result back into an amount.
	 * format() is deliberately left prefix-free; its callers already render the
	 * currency separately.
	 */
	public function formatWithCurrency(int $amountMinor, string $currency): string {
		$decimals = CurrencyConfig::decimals($currency);
		$sign = $amountMinor < 0 ? '-' : '';
		$magnitude = abs($amountMinor);

		if ($decimals === 0) {
			return sprintf('%s %s%s', $currency, $sign, number_format($magnitude, 0));
		}

		$scale = 10 ** $decimals;

		return sprintf(
			'%s %s%s.%s',
			$currency,
			$sign,
			number_format(intdiv($magnitude, $scale), 0),
			str_pad((string)($magnitude % $scale), $decimals, '0', STR_PAD_LEFT),
		);
	}
}
