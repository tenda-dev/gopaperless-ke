<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Pricing;

use OCA\Libresign\Enum\PaymentCapability;
use OCA\Libresign\Enum\PaymentMethod;
use OCA\Libresign\Enum\PaymentProvider;
use OCA\Libresign\Exception\Pricing\InvalidQuantityException;
use OCA\Libresign\Exception\Quote\QuoteException;
use OCA\Libresign\Service\Offer\CanonicalOfferProvisioner;
use OCA\Libresign\Service\Payment\AmountResolver;
use OCA\Libresign\Service\Payment\DTO\FxEngineResultDTO;
use OCA\Libresign\Service\Payment\DTO\MnoRoutingResultDTO;
use OCA\Libresign\Service\Payment\DTO\PaymentQuoteDTO;
use OCA\Libresign\Service\Payment\DTO\PricingDTO;
use OCA\Libresign\Service\Payment\FxEngineService;
use OCA\Libresign\Service\Payment\PaymentRoutingService;
use OCA\Libresign\Service\Payment\ProviderAmountNormaliser;
use Psr\Log\LoggerInterface;

/**
 * Prices a purchase intent for display. Creates no Payment and reserves
 * nothing: it resolves terms, optionally previews the payment route, and
 * signs a token for Offer purchases.
 */
class QuoteService {
	public function __construct(
		private OfferResolver $offers,
		private CanonicalOfferProvisioner $canonicalOffers,
		private ImplicitOfferResolver $implicitOffers,
		private PricingEngine $engine,
		private QuoteTokenService $tokens,
		private PaymentRoutingService $routing,
		private FxEngineService $fx,
		private ProviderAmountNormaliser $normaliser,
		private AmountResolver $amounts,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @throws QuoteException
	 * @throws InvalidQuantityException
	 */
	public function quote(
		PurchaseIntent $intent,
		?PaymentMethod $method,
		?string $phoneNumber,
		?PaymentProvider $providerHint,
	): QuoteResult {
		$resolved = null;

		if ($intent->hasOfferIdentity()) {
			// An explicit request for a canonical Offer provisions that one Offer if it
			// is missing. Any other identity, and every Product-only quote, skips this.
			if ($intent->offerCode !== null && CanonicalOfferProvisioner::isCanonical($intent->offerCode)) {
				$this->canonicalOffers->ensure($intent->offerCode);
			}
			$resolved = $this->offers->resolve($intent);
			$pricing = $this->engine->resolveOffer(
				$resolved->offer,
				$resolved->version,
				$intent->quantity ?? $resolved->version->getMinQuantity(),
			);
		} else {
			$pricing = $this->engine->resolveImplicit(
				$this->implicitOffers->resolve((string)$intent->productCode),
				$intent->quantity ?? 1,
			);
		}

		$quote = $method === null ? null : $this->previewRoute($pricing, $method, $phoneNumber, $providerHint);

		$token = $resolved === null
			? null
			: $this->tokens->issue($pricing, $quote?->displayCurrency, $quote?->displayAmount);

		return new QuoteResult($pricing, $quote, $token, $resolved);
	}

	/**
	 * A route that cannot be resolved yet (no phone number, unsupported
	 * number or currency) simply yields no quote; the commercial terms are
	 * still returned and no rate is invented.
	 */
	private function previewRoute(
		PricingDTO $pricing,
		PaymentMethod $method,
		?string $phoneNumber,
		?PaymentProvider $providerHint,
	): ?PaymentQuoteDTO {
		try {
			if ($method === PaymentMethod::CARD) {
				$route = $this->routing->resolveCard();
				$countryCurrency = null;
			} else {
				if ($phoneNumber === null || trim($phoneNumber) === '') {
					return null;
				}
				$routing = $this->routing->resolveMobileMoney($phoneNumber, false, $providerHint);
				$route = $routing->route;
				$countryCurrency = $routing->countryContext->currency;
			}

			$fx = $this->lockedAmount($pricing->finalAmount, $route, $countryCurrency);

			return new PaymentQuoteDTO(
				pricing: $pricing,
				provider: $route->preferredProvider,
				capability: $route->capability,
				displayCurrency: $fx->displayCurrency,
				displayAmount: $fx->displayAmount,
				displayAmountFormatted: $this->amounts->formatWithCurrency($fx->displayAmount, $fx->displayCurrency),
				fxRate: (string)$fx->fxRate,
				fxRateSource: $fx->fxRateSource,
				fxRateLockedAt: $fx->fxRateLockedAt,
				providerNormalisedAmount: $this->normaliser->normalise($fx->displayAmount, $fx->displayCurrency, $route->preferredProvider),
			);
		} catch (\Throwable $e) {
			$this->logger->warning('[Quote] Payment route could not be previewed', [
				'method' => $method->value,
				'exception' => $e::class,
				'error' => $e->getMessage(),
			]);
			return null;
		}
	}

	/**
	 * Mirrors the currency choice in PaymentInitiationService so the previewed
	 * amount is the one initiation will lock: Daraja charges KES, card charges
	 * the source currency, anything else the country's currency.
	 */
	private function lockedAmount(int $kesAmount, MnoRoutingResultDTO $route, ?string $countryCurrency): FxEngineResultDTO {
		$target = match (true) {
			$route->preferredProvider === PaymentProvider::DARAJA => 'KES',
			$route->capability === PaymentCapability::CARD => null,
			default => $countryCurrency,
		};

		return $target === null
			? $this->fx->identityResult($kesAmount)
			: $this->fx->convert($kesAmount, $target);
	}
}
