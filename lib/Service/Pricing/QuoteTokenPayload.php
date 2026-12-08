<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Pricing;

/**
 * The values a quote token vouches for. A comparison baseline only: the
 * charged amount is always re-resolved, never taken from here.
 */
final class QuoteTokenPayload {
	public function __construct(
		public readonly int $offerVersionId,
		public readonly int $quantity,
		public readonly int $baseAmount,
		public readonly int $discountAmount,
		public readonly int $finalAmount,
		public readonly string $currency,
		public readonly ?string $displayCurrency,
		public readonly ?int $displayAmount,
		public readonly int $resolvedBenefitUses,
		public readonly string $resolvedAt,
		public readonly int $expiresAt,
	) {
	}

	public function toArray(): array {
		return [
			'v' => QuoteTokenService::VERSION,
			'offerVersionId' => $this->offerVersionId,
			'quantity' => $this->quantity,
			'baseAmount' => $this->baseAmount,
			'discountAmount' => $this->discountAmount,
			'finalAmount' => $this->finalAmount,
			'currency' => $this->currency,
			'displayCurrency' => $this->displayCurrency,
			'displayAmount' => $this->displayAmount,
			'resolvedBenefitUses' => $this->resolvedBenefitUses,
			'resolvedAt' => $this->resolvedAt,
			'exp' => $this->expiresAt,
		];
	}

	/**
	 * Strict: any missing or wrongly typed field makes the token unreadable.
	 */
	public static function fromArray(array $data): ?self {
		$ints = ['offerVersionId', 'quantity', 'baseAmount', 'discountAmount', 'finalAmount', 'resolvedBenefitUses', 'exp'];
		foreach ($ints as $key) {
			if (!isset($data[$key]) || !is_int($data[$key])) {
				return null;
			}
		}
		if (!isset($data['currency'], $data['resolvedAt']) || !is_string($data['currency']) || !is_string($data['resolvedAt'])) {
			return null;
		}
		$displayCurrency = $data['displayCurrency'] ?? null;
		$displayAmount = $data['displayAmount'] ?? null;
		if (($displayCurrency !== null && !is_string($displayCurrency)) || ($displayAmount !== null && !is_int($displayAmount))) {
			return null;
		}

		return new self(
			$data['offerVersionId'],
			$data['quantity'],
			$data['baseAmount'],
			$data['discountAmount'],
			$data['finalAmount'],
			$data['currency'],
			$displayCurrency,
			$displayAmount,
			$data['resolvedBenefitUses'],
			$data['resolvedAt'],
			$data['exp'],
		);
	}
}
