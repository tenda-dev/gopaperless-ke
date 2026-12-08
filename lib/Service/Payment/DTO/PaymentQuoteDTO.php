<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Payment\DTO;

use OCA\Libresign\Enum\PaymentCapability;
use OCA\Libresign\Enum\PaymentProvider;

/**
 * A PricingDTO plus everything that depends on the payment route. All route
 * fields are null until a route is resolved. displayAmount is integer minor
 * units of displayCurrency; providerNormalisedAmount is the provider-boundary
 * value in major units and is never a pricing or validation input.
 */
final class PaymentQuoteDTO {
	public function __construct(
		public readonly PricingDTO $pricing,
		public readonly ?PaymentProvider $provider = null,
		public readonly ?PaymentCapability $capability = null,
		public readonly ?string $displayCurrency = null,
		public readonly ?int $displayAmount = null,
		public readonly ?string $displayAmountFormatted = null,
		public readonly ?string $fxRate = null,
		public readonly ?string $fxRateSource = null,
		public readonly ?\DateTimeImmutable $fxRateLockedAt = null,
		public readonly int|float|null $providerNormalisedAmount = null,
	) {
	}

	public function toArray(): array {
		return [
			'pricing' => $this->pricing->toArray(),
			'provider' => $this->provider?->value,
			'capability' => $this->capability?->value,
			'displayCurrency' => $this->displayCurrency,
			'displayAmount' => $this->displayAmount,
			'displayAmountFormatted' => $this->displayAmountFormatted,
			'fxRate' => $this->fxRate,
			'fxRateSource' => $this->fxRateSource,
			'fxRateLockedAt' => $this->fxRateLockedAt?->format(DATE_ATOM),
			'providerNormalisedAmount' => $this->providerNormalisedAmount,
		];
	}
}
