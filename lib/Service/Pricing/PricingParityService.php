<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Pricing;

use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Db\Product;
use OCA\Libresign\Service\Payment\DTO\PricingDTO;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;
use Throwable;

/**
 * Runs the pricing engine beside the legacy product calculation for a
 * productCode purchase and records any divergence.
 *
 * It is not a second pricing authority: unless the app config switch is
 * turned on, the caller keeps charging the legacy numbers and only borrows
 * the engine result for the commercial snapshot, and only when it agrees with
 * them exactly. Turning the switch on is a deliberate cutover, not a default.
 */
class PricingParityService {
	public const CONFIG_ENGINE_AUTHORITATIVE = 'pricing_engine_authoritative';

	public function __construct(
		private PricingEngine $engine,
		private ImplicitOfferResolver $implicitOffers,
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
	) {
	}

	public function isEngineAuthoritative(): bool {
		return $this->appConfig->getValueBool(Application::APP_ID, self::CONFIG_ENGINE_AUTHORITATIVE, false);
	}

	/**
	 * @return PricingDTO|null the engine result, or null when the legacy numbers
	 *                         must be used as they are (engine failed or disagreed
	 *                         while it is not authoritative)
	 * @throws Throwable only when the engine is authoritative: a charge must
	 *                   never silently fall back to a different calculation
	 */
	public function resolveLegacyPurchase(
		Product $product,
		int $quantity,
		int $legacyAmount,
		int $legacyUnitAmount,
		int $legacyUses,
		string $legacyCurrency,
	): ?PricingDTO {
		$authoritative = $this->isEngineAuthoritative();

		try {
			$pricing = $this->engine->resolveImplicit($this->implicitOffers->fromProduct($product), $quantity);
		} catch (Throwable $e) {
			if ($authoritative) {
				throw $e;
			}
			$this->logger->warning('[PricingParity] Engine could not price a purchase the legacy path accepted', [
				'product_code' => $product->getCode(),
				'quantity' => $quantity,
				'exception' => $e::class,
				'error' => $e->getMessage(),
			]);
			return null;
		}

		$diverged = $pricing->finalAmount !== $legacyAmount
			|| $pricing->baseAmount !== $legacyAmount
			|| $pricing->discountAmount !== 0
			|| $pricing->unitAmount !== $legacyUnitAmount
			|| $pricing->resolvedBenefitUses !== $legacyUses
			|| $pricing->currency !== $legacyCurrency;

		if (!$diverged) {
			return $pricing;
		}

		$this->logger->error('[PricingParity] Engine result differs from the legacy calculation', [
			'product_code' => $product->getCode(),
			'quantity' => $quantity,
			'engine_authoritative' => $authoritative,
			'legacy' => [
				'amount' => $legacyAmount,
				'unit_amount' => $legacyUnitAmount,
				'uses' => $legacyUses,
				'currency' => $legacyCurrency,
			],
			'engine' => [
				'final_amount' => $pricing->finalAmount,
				'base_amount' => $pricing->baseAmount,
				'discount_amount' => $pricing->discountAmount,
				'unit_amount' => $pricing->unitAmount,
				'uses' => $pricing->resolvedBenefitUses,
				'currency' => $pricing->currency,
			],
		]);

		return $authoritative ? $pricing : null;
	}
}
