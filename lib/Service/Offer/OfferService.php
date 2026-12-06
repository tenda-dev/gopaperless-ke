<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Offer;

use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferMapper;
use OCA\Libresign\Enum\Offer\OfferClassification;
use OCA\Libresign\Enum\Offer\OfferStatus;
use OCA\Libresign\Enum\ProductCode;
use OCA\Libresign\Exception\Offer\InvalidOfferTermsException;
use OCA\Libresign\Exception\Offer\OfferNotPublishableException;
use OCP\DB\Exception;
use OCP\IDBConnection;

/**
 * Offer identity lifecycle. Publication of terms is OfferPublicationService's.
 */
class OfferService {
	public function __construct(
		private OfferMapper $offerMapper,
		private IDBConnection $db,
	) {
	}

	/**
	 * @throws InvalidOfferTermsException
	 * @throws Exception
	 */
	public function createDraft(
		string $code,
		OfferClassification $classification,
		ProductCode $productCode,
		?\DateTimeInterface $startsAt = null,
		?\DateTimeInterface $endsAt = null,
	): Offer {
		$offer = new Offer();
		$offer->setCode($code);
		$offer->setClassificationEnum($classification);
		$offer->setProductCode($productCode->value);
		if ($startsAt !== null) {
			$offer->setStartsAt($this->toUtc($startsAt));
		}
		if ($endsAt !== null) {
			$offer->setEndsAt($this->toUtc($endsAt));
		}

		try {
			$offer->validate();
		} catch (\InvalidArgumentException $e) {
			throw new InvalidOfferTermsException($e->getMessage(), 0, $e);
		}

		try {
			return $this->offerMapper->insert($offer);
		} catch (Exception $e) {
			if ($e->getReason() === Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw new InvalidOfferTermsException('An offer with this code already exists', 0, $e);
			}
			throw $e;
		}
	}

	/**
	 * Final: a retired Offer is never reactivated. Versions and the current
	 * version pointer are left as they were. Retiring twice is a no-op.
	 *
	 * Takes the same row lock as publication, so the two cannot interleave.
	 *
	 * @throws OfferNotPublishableException
	 */
	public function retire(int $offerId): Offer {
		$this->db->beginTransaction();

		try {
			$offer = $this->offerMapper->findByIdForUpdate($offerId);
			if ($offer === null) {
				throw new OfferNotPublishableException('Offer not found');
			}
			if ($offer->getStatusEnum() !== OfferStatus::RETIRED) {
				$offer->setStatusEnum(OfferStatus::RETIRED);
				$offer->setUpdatedAt(new \DateTime('now', new \DateTimeZone('UTC')));
				$offer = $this->offerMapper->update($offer);
			}
			$this->db->commit();

			return $offer;
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	// Datetime columns carry no zone, so values are normalised before storage.
	private function toUtc(\DateTimeInterface $value): \DateTime {
		return \DateTime::createFromInterface($value)->setTimezone(new \DateTimeZone('UTC'));
	}
}
