<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Pricing;

use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferMapper;
use OCA\Libresign\Db\OfferVersionMapper;
use OCA\Libresign\Enum\Offer\OfferStatus;
use OCA\Libresign\Exception\Quote\InvalidPurchaseIntentException;
use OCA\Libresign\Exception\Quote\OfferNotFoundException;
use OCA\Libresign\Exception\Quote\OfferUnavailableException;
use OCP\AppFramework\Utility\ITimeFactory;

/**
 * Finds the Offer an intent points at and decides whether it can be sold now.
 *
 * Availability (status, sales window, a published current version) is decided
 * here, not by the Pricing Engine, which prices any published version.
 * Whatever identifier the customer used, the version that applies is always
 * the Offer's current one.
 */
class OfferResolver {
	public function __construct(
		private OfferMapper $offers,
		private OfferVersionMapper $versions,
		private ITimeFactory $time,
	) {
	}

	/**
	 * @throws InvalidPurchaseIntentException identifiers that point at different Offers, or a conflicting productCode
	 * @throws OfferNotFoundException
	 * @throws OfferUnavailableException
	 */
	public function resolve(PurchaseIntent $intent): ResolvedOffer {
		$offer = $this->findOffer($intent);

		if ($intent->productCode !== null && $intent->productCode !== $offer->getProductCode()) {
			throw new InvalidPurchaseIntentException('productCode does not belong to this offer');
		}

		if ($offer->getStatusEnum() !== OfferStatus::ACTIVE) {
			throw new OfferUnavailableException('This offer is not available');
		}

		$now = $this->time->getTime();
		$starts = $offer->getStartsAt();
		$ends = $offer->getEndsAt();
		if (($starts !== null && $starts->getTimestamp() > $now) || ($ends !== null && $ends->getTimestamp() <= $now)) {
			throw new OfferUnavailableException('This offer is not available right now');
		}

		$versionId = $offer->getCurrentVersionId();
		$version = $versionId === null ? null : $this->versions->findById($versionId);
		if ($version === null || $version->getOfferId() !== $offer->getId()) {
			throw new OfferUnavailableException('This offer has no published terms');
		}

		return new ResolvedOffer($offer, $version);
	}

	private function findOffer(PurchaseIntent $intent): Offer {
		$found = [];

		if ($intent->offerVersionId !== null) {
			$version = $this->versions->findById($intent->offerVersionId);
			$offer = $version === null ? null : $this->offers->findById($version->getOfferId());
			$found[] = $offer ?? throw new OfferNotFoundException('Offer not found');
		}
		if ($intent->offerId !== null) {
			$found[] = $this->offers->findById($intent->offerId) ?? throw new OfferNotFoundException('Offer not found');
		}
		if ($intent->offerCode !== null) {
			$found[] = $this->offers->findByCode($intent->offerCode) ?? throw new OfferNotFoundException('Offer not found');
		}

		if ($found === []) {
			throw new InvalidPurchaseIntentException('An offer identity is required');
		}

		foreach ($found as $candidate) {
			if ($candidate->getId() !== $found[0]->getId()) {
				throw new InvalidPurchaseIntentException('Offer identifiers refer to different offers');
			}
		}

		return $found[0];
	}
}
