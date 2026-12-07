<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Offer;

use InvalidArgumentException;
use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferMapper;
use OCA\Libresign\Db\ProductMapper;
use OCA\Libresign\Enum\Offer\OfferClassification;
use OCA\Libresign\Enum\Offer\OfferStatus;
use OCA\Libresign\Enum\Offer\OfferType;
use OCA\Libresign\Enum\ProductCode;
use OCA\Libresign\Exception\Offer\InvalidOfferTermsException;
use OCA\Libresign\Exception\Offer\StaleOfferVersionException;
use OCA\Libresign\Exception\Quote\OfferUnavailableException;
use OCA\Libresign\Service\Pricing\CreditPurchaseOfferSettings;
use Psr\Log\LoggerInterface;

/**
 * Demand-driven provisioning of the two canonical signing Offers.
 *
 * ensure() makes ONE named canonical Offer exist and be sellable, at the moment
 * the application explicitly asks for it (a quote for that Offer code, or an
 * administrator selecting it). Nothing runs at install, upgrade or startup, and
 * a Product-only request never reaches this class. Asking for one canonical
 * Offer never creates the other.
 *
 * It is not a generic Offer factory: only the two canonical codes are accepted.
 * It goes through OfferService and OfferPublicationService, so the usual
 * validation and publication invariants apply, and it never touches an Offer
 * it did not create:
 *
 * - missing: created, then its initial version published (by this call only);
 * - has a published current version: returned unchanged;
 * - retired, or owned by another Product: refused, never reactivated or repaired;
 * - exists without a published version: it is not ours to publish, since it may
 *   be an administrator's draft with other intentions. The only legitimate
 *   case is another request that is publishing it right now, so the read is
 *   retried briefly and then it is refused with an explanation. An
 *   administrator finishes such an Offer in Offer Management.
 *
 * Concurrency: the unique `code` index decides who creates the row; the loser
 * re-reads it and waits for the winner's version. Only the creating call
 * publishes, and publication's own row lock and expected-version check make a
 * second initial version impossible.
 */
class CanonicalOfferProvisioner {
	/** How often an Offer that another request is publishing is re-read. */
	private const WAIT_ATTEMPTS = 5;

	public function __construct(
		private OfferMapper $offers,
		private OfferService $offerService,
		private OfferPublicationService $publication,
		private ProductMapper $products,
		private LoggerInterface $logger,
		private int $waitMicroseconds = 100000,
	) {
	}

	public static function isCanonical(string $code): bool {
		return CreditPurchaseOfferSettings::isCanonical($code);
	}

	/**
	 * @throws InvalidArgumentException not one of the two canonical codes
	 * @throws OfferUnavailableException the Offer cannot be provisioned or used safely
	 * @throws \Throwable whatever the Offer domain services reject
	 */
	public function ensure(string $code): Offer {
		$terms = $this->specs()[$code] ?? throw new InvalidArgumentException('Not a canonical Offer code');

		// Resolved through the mapper: ProductService would create a missing Product.
		$product = $this->products->findDefaultByCode(ProductCode::SIGN_DOCUMENT->value);
		if ($product === null || !$product->getActive() || $product->getUses() !== 1) {
			$this->logger->error('[Offers] The signing Product is not eligible for canonical Offers', ['code' => $code]);
			throw new OfferUnavailableException('The signing product is not available for this offer');
		}

		$offer = $this->offers->findByCode($code);
		$created = false;
		if ($offer === null) {
			try {
				$offer = $this->offerService->createDraft($code, OfferClassification::CREDIT_PACK, ProductCode::SIGN_DOCUMENT);
				$created = true;
			} catch (InvalidOfferTermsException $e) {
				// The code is unique: a concurrent request created it first.
				$offer = $this->offers->findByCode($code) ?? throw $e;
			}
		}

		$this->assertUsable($offer);

		if ($created) {
			try {
				$this->publication->publish($offer->getId(), null, $terms);
			} catch (StaleOfferVersionException) {
				// Another publisher moved the version pointer under us; fall
				// through and verify their result instead of our own.
			}

			// Re-validate after publication: an administrator could retire or
			// change the Offer between the commit and this read, so neither our
			// own publish nor a stale one is assumed usable. A present version
			// returns immediately, so there are no extra retries on the common path.
			$offer = $this->reload($offer);
			$this->assertUsable($offer);

			return $this->awaitPublishedVersion($offer);
		}

		return $this->awaitPublishedVersion($offer);
	}

	/**
	 * @throws OfferUnavailableException
	 */
	private function assertUsable(Offer $offer): void {
		if ($offer->getProductCode() !== ProductCode::SIGN_DOCUMENT->value) {
			$this->logger->error('[Offers] Canonical Offer belongs to another Product; not repaired', [
				'code' => $offer->getCode(),
				'product' => $offer->getProductCode(),
			]);
			throw new OfferUnavailableException('This offer is not associated with the signing product');
		}
		if ($offer->getClassification() !== OfferClassification::CREDIT_PACK->value) {
			$this->logger->error('[Offers] Canonical Offer has an unexpected classification; not repaired', [
				'code' => $offer->getCode(),
				'classification' => $offer->getClassification(),
			]);
			throw new OfferUnavailableException('This offer is not a credit pack offer');
		}
		if ($offer->getStatusEnum() === OfferStatus::RETIRED) {
			throw new OfferUnavailableException('This offer has been retired');
		}
	}

	/**
	 * @throws OfferUnavailableException
	 */
	private function awaitPublishedVersion(Offer $offer): Offer {
		for ($attempt = 1; ; $attempt++) {
			if ($offer->getCurrentVersionId() !== null) {
				return $offer;
			}
			if ($attempt >= self::WAIT_ATTEMPTS) {
				break;
			}
			if ($this->waitMicroseconds > 0) {
				usleep($this->waitMicroseconds);
			}
			$offer = $this->reload($offer);
			$this->assertUsable($offer);
		}

		$this->logger->error('[Offers] Canonical Offer exists without published terms; not published automatically', [
			'code' => $offer->getCode(),
			'status' => $offer->getStatusEnum()->value,
		]);
		throw new OfferUnavailableException('This offer has no published terms. Publish them in Offer Management.');
	}

	private function reload(Offer $offer): Offer {
		return $this->offers->findById($offer->getId()) ?? $offer;
	}

	/**
	 * The locked-in canonical terms (minor units; KES 1.00 = 100).
	 *
	 * @return array<string, OfferVersionTerms>
	 */
	private function specs(): array {
		return [
			CreditPurchaseOfferSettings::STANDARD_OFFER_CODE => new OfferVersionTerms(
				OfferType::FLEXIBLE,
				1,
				100,
				100,
				'{"type":"none"}',
			),
			CreditPurchaseOfferSettings::DISCOUNTED_OFFER_CODE => new OfferVersionTerms(
				OfferType::FLEXIBLE,
				1,
				100,
				100,
				json_encode([
					'type' => 'tiered',
					'strategy' => 'WHOLE_ORDER',
					'tiers' => [
						['minQty' => 1, 'maxQty' => 9, 'percentBps' => 0],
						['minQty' => 10, 'maxQty' => 19, 'percentBps' => 500],
						['minQty' => 20, 'maxQty' => 49, 'percentBps' => 1000],
						['minQty' => 50, 'maxQty' => 100, 'percentBps' => 1500],
					],
				], JSON_THROW_ON_ERROR),
			),
		];
	}
}
