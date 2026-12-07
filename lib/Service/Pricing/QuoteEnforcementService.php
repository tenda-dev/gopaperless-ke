<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Pricing;

use OCA\Libresign\Enum\PaymentPurpose;
use OCA\Libresign\Exception\Pricing\InvalidQuantityException;
use OCA\Libresign\Exception\Pricing\PricingIntegrityException;
use OCA\Libresign\Exception\Quote\InvalidPurchaseIntentException;
use OCA\Libresign\Exception\Quote\OfferNotFoundException;
use OCA\Libresign\Exception\Quote\OfferPurchasesDisabledException;
use OCA\Libresign\Exception\Quote\OfferUnavailableException;
use OCA\Libresign\Exception\Quote\QuoteChangedException;
use OCA\Libresign\Exception\Quote\QuoteExpiredException;
use OCA\Libresign\Service\Payment\DTO\FxEngineResultDTO;
use OCA\Libresign\Service\Payment\DTO\PricingDTO;
use OCA\Libresign\Service\Payment\DTO\StartPaymentDTO;
use Psr\Log\LoggerInterface;

/**
 * Initiation-time rules for an Offer purchase.
 *
 * A valid token only proves what the customer was shown. The terms to charge
 * are re-resolved from the Offer here, and any difference from the token stops
 * the purchase so the customer can review a fresh quote. Offer purchases are
 * limited to credit purchases for now.
 *
 * Offer-priced charging is only available while `pricing_engine_authoritative`
 * is on. This is the single place an explicit Offer identity becomes a charge,
 * so the switch is enforced here and an Offer identity never falls back to
 * legacy Product pricing.
 */
class QuoteEnforcementService {
	public function __construct(
		private OfferResolver $offers,
		private PricingEngine $engine,
		private QuoteTokenService $tokens,
		private PricingParityService $parity,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @throws OfferPurchasesDisabledException
	 * @throws InvalidPurchaseIntentException
	 * @throws QuoteExpiredException
	 * @throws QuoteChangedException
	 * @throws OfferNotFoundException
	 * @throws OfferUnavailableException
	 * @throws PricingIntegrityException
	 */
	public function authorise(StartPaymentDTO $dto): OfferPurchase {
		if (!$this->parity->isEngineAuthoritative()) {
			$this->logger->warning('[Quote] Offer purchase refused: pricing engine is not authoritative', [
				'user_id' => $dto->userId,
				'offer_id' => $dto->offerId,
				'offer_code' => $dto->offerCode,
			]);
			throw new OfferPurchasesDisabledException('Offer purchases are not enabled');
		}

		$intent = PurchaseIntent::forInitiation(
			$dto->offerId,
			$dto->offerCode,
			$dto->offerVersionId,
			$dto->productCode,
			$dto->quantity,
		);

		if ($dto->purpose !== PaymentPurpose::CREDIT_PURCHASE) {
			throw new InvalidPurchaseIntentException('Offers can only be used for credit purchases');
		}

		$quoted = $this->tokens->verify($dto->quoteToken);

		$resolved = $this->offers->resolve($intent);

		// The token must describe this very purchase. A different quantity or
		// version is a swapped parameter, not a change in terms.
		if ($quoted->quantity !== $dto->quantity
			|| ($dto->offerVersionId !== null && $dto->offerVersionId !== $quoted->offerVersionId)) {
			$this->logger->warning('[Quote] Token does not match the submitted purchase', [
				'user_id' => $dto->userId,
				'offer_id' => $resolved->offer->getId(),
			]);
			throw new QuoteExpiredException('Quote does not match this purchase');
		}

		try {
			$pricing = $this->engine->resolveOffer($resolved->offer, $resolved->version, $dto->quantity);
		} catch (InvalidQuantityException) {
			// The terms moved so this quantity is no longer sold.
			throw new QuoteChangedException('The offer terms have changed');
		}

		if ($this->differs($pricing, $quoted)) {
			$this->logger->info('[Quote] Terms changed since the quote was issued', [
				'user_id' => $dto->userId,
				'offer_id' => $resolved->offer->getId(),
				'quoted_version_id' => $quoted->offerVersionId,
				'current_version_id' => $pricing->offerVersionId,
			]);
			throw new QuoteChangedException('The offer terms have changed');
		}

		return new OfferPurchase($pricing, $quoted);
	}

	/**
	 * Called once FX is locked. If the customer was shown an amount in a
	 * payment currency, the locked one must match it exactly.
	 *
	 * @throws QuoteChangedException
	 */
	public function assertRouteUnchanged(OfferPurchase $purchase, FxEngineResultDTO $fx): void {
		$shownCurrency = $purchase->quoted->displayCurrency;
		$shownAmount = $purchase->quoted->displayAmount;
		if ($shownCurrency === null && $shownAmount === null) {
			return;
		}

		if ($fx->displayCurrency !== $shownCurrency || $fx->displayAmount !== $shownAmount) {
			$this->logger->info('[Quote] Payment amount changed since the quote was issued', [
				'shown_currency' => $shownCurrency,
				'locked_currency' => $fx->displayCurrency,
			]);
			throw new QuoteChangedException('The payment amount has changed');
		}
	}

	/**
	 * Material change: any difference in what the customer was shown. A
	 * benefit change always counts.
	 */
	private function differs(PricingDTO $pricing, QuoteTokenPayload $quoted): bool {
		return $pricing->offerVersionId !== $quoted->offerVersionId
			|| $pricing->finalAmount !== $quoted->finalAmount
			|| $pricing->discountAmount !== $quoted->discountAmount
			|| $pricing->baseAmount !== $quoted->baseAmount
			|| $pricing->currency !== $quoted->currency
			|| $pricing->resolvedBenefitUses !== $quoted->resolvedBenefitUses;
	}
}
