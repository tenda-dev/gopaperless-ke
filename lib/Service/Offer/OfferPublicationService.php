<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Offer;

use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferMapper;
use OCA\Libresign\Db\OfferVersion;
use OCA\Libresign\Db\OfferVersionMapper;
use OCA\Libresign\Db\ProductMapper;
use OCA\Libresign\Enum\Offer\OfferStatus;
use OCA\Libresign\Enum\Offer\OfferType;
use OCA\Libresign\Exception\Offer\InvalidOfferTermsException;
use OCA\Libresign\Exception\Offer\OfferNotPublishableException;
use OCA\Libresign\Exception\Offer\StaleOfferVersionException;
use OCP\IDBConnection;

/**
 * The only writer of OfferVersions and of Offer::currentVersionId.
 */
class OfferPublicationService {
	public function __construct(
		private OfferMapper $offerMapper,
		private OfferVersionMapper $versionMapper,
		private ProductMapper $productMapper,
		private OfferVersionValidator $validator,
		private IDBConnection $db,
	) {
	}

	/**
	 * Publish new terms and make them current, atomically.
	 *
	 * Owns its transaction. The locked Offer read must stay the first read in
	 * it: under repeatable-read isolation an earlier read would fix a snapshot
	 * that can miss a version committed while waiting for the lock.
	 *
	 * @param ?int $expectedCurrentVersionId the current version the publisher
	 *                                       worked from; null if never published
	 * @throws OfferNotPublishableException
	 * @throws StaleOfferVersionException
	 * @throws InvalidOfferTermsException
	 */
	public function publish(int $offerId, ?int $expectedCurrentVersionId, OfferVersionTerms $terms): OfferVersion {
		$this->db->beginTransaction();

		try {
			$offer = $this->offerMapper->findByIdForUpdate($offerId);
			$this->assertPublishable($offer, $expectedCurrentVersionId);

			$version = $this->versionMapper->insert($this->buildVersion($offer, $terms));

			$offer->setCurrentVersionId($version->getId());
			$offer->setStatusEnum(OfferStatus::ACTIVE);
			$offer->setUpdatedAt(new \DateTime('now', new \DateTimeZone('UTC')));
			$this->offerMapper->update($offer);

			$this->db->commit();

			return $version;
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/**
	 * @psalm-assert Offer $offer
	 */
	private function assertPublishable(?Offer $offer, ?int $expectedCurrentVersionId): void {
		if ($offer === null) {
			throw new OfferNotPublishableException('Offer not found');
		}
		if ($offer->getStatusEnum() === OfferStatus::RETIRED) {
			throw new OfferNotPublishableException('A retired offer cannot be published');
		}
		// Compared under the row lock, so the pointer cannot move before commit.
		if ($offer->getCurrentVersionId() !== $expectedCurrentVersionId) {
			throw new StaleOfferVersionException($expectedCurrentVersionId, $offer->getCurrentVersionId());
		}
	}

	private function buildVersion(Offer $offer, OfferVersionTerms $terms): OfferVersion {
		// Read directly from the mapper: ProductService would create a missing
		// product, and publication must not invent one.
		$product = $this->productMapper->findDefaultByCode($offer->getProductCode());
		if ($product === null) {
			throw new InvalidOfferTermsException('The offer\'s product has no active default configuration');
		}
		$rule = $this->validator->validate($terms, $product->getUses());
		$isFixed = $terms->quantityModel === OfferType::FIXED;

		$version = new OfferVersion();
		$version->setOfferId($offer->getId());
		$version->setVersion($this->versionMapper->maxVersionForOffer($offer->getId()) + 1);
		$version->setQuantityModelEnum($terms->quantityModel);
		$version->setMinQuantity($terms->minQuantity);
		$version->setMaxQuantity($terms->maxQuantity);
		$version->setQuantityStep($isFixed ? 1 : $terms->quantityStep);
		$version->setUnitAmount($terms->unitAmount);
		$version->setCurrency($terms->currency);
		$version->setPricingRule($rule->toJson());
		$version->setProductUsesPerUnit($product->getUses());
		if ($isFixed) {
			$version->setBaseAmount($terms->unitAmount * $terms->minQuantity);
			$version->setDiscountAmount($rule->discountFor($terms->minQuantity, $terms->unitAmount));
		}
		$version->validate();

		return $version;
	}
}
