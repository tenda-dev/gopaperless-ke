<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Campaign;

use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Db\CampaignOffer;
use OCA\Libresign\Db\CampaignOfferMapper;
use OCA\Libresign\Db\OfferMapper;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Enum\Offer\OfferStatus;
use OCA\Libresign\Exception\Campaign\CampaignNotFoundException;
use OCA\Libresign\Exception\Campaign\InvalidCampaignException;
use OCP\DB\Exception;
use OCP\IDBConnection;

/**
 * Many-to-many link between Campaigns and the Offers they promote. The link
 * never alters an Offer or its pricing, and it is not a reward.
 */
class CampaignOfferService {
	public function __construct(
		private CampaignMapper $campaignMapper,
		private CampaignOfferMapper $campaignOfferMapper,
		private OfferMapper $offerMapper,
		private IDBConnection $db,
	) {
	}

	/**
	 * Idempotent: an existing active association is returned as is, and a
	 * deactivated one is switched back on.
	 *
	 * @throws InvalidCampaignException
	 * @throws CampaignNotFoundException
	 */
	public function associate(int $campaignId, int $offerId): CampaignOffer {
		$offer = $this->offerMapper->findById($offerId);
		if ($offer === null) {
			throw new InvalidCampaignException('Offer not found');
		}
		if ($offer->getStatusEnum() === OfferStatus::RETIRED) {
			throw new InvalidCampaignException('A retired offer cannot be promoted by a campaign');
		}

		return $this->underCampaignLock($campaignId, function () use ($campaignId, $offerId, $offer): CampaignOffer {
			$existing = $this->campaignOfferMapper->findByCampaignAndOffer($campaignId, $offerId);
			if ($existing !== null) {
				if (!$existing->getActive()) {
					$existing->setActive(true);
					$existing = $this->campaignOfferMapper->update($existing);
				}

				return $existing;
			}

			$link = new CampaignOffer();
			$link->setCampaignId($campaignId);
			$link->setOfferId($offerId);
			// Denormalised for display; the code is immutable once created.
			$link->setOfferCode($offer->getCode());

			try {
				return $this->campaignOfferMapper->insert($link);
			} catch (Exception $e) {
				// The unique index is the last line of defence against a racing duplicate.
				if ($e->getReason() === Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
					throw new InvalidCampaignException('This offer is already associated with the campaign', 0, $e);
				}
				throw $e;
			}
		});
	}

	/**
	 * Stops promoting the Offer but keeps the row as history. Removing an
	 * association that is not there is a no-op.
	 *
	 * @throws InvalidCampaignException
	 * @throws CampaignNotFoundException
	 */
	public function dissociate(int $campaignId, int $offerId): void {
		$this->underCampaignLock($campaignId, function () use ($campaignId, $offerId): null {
			$existing = $this->campaignOfferMapper->findByCampaignAndOffer($campaignId, $offerId);
			if ($existing !== null && $existing->getActive()) {
				$existing->setActive(false);
				$this->campaignOfferMapper->update($existing);
			}

			return null;
		});
	}

	/**
	 * @return list<CampaignOffer>
	 */
	public function listActive(int $campaignId): array {
		return $this->campaignOfferMapper->listByCampaign($campaignId);
	}

	/**
	 * A retired Campaign is a record: its associations are frozen.
	 *
	 * @template T
	 * @param callable(): T $work
	 * @return T
	 * @throws InvalidCampaignException
	 * @throws CampaignNotFoundException
	 */
	private function underCampaignLock(int $campaignId, callable $work): mixed {
		$this->db->beginTransaction();

		try {
			$campaign = $this->campaignMapper->findByIdForUpdate($campaignId);
			if ($campaign === null) {
				throw new CampaignNotFoundException('Campaign not found');
			}
			if ($campaign->getStatusEnum() === CampaignStatus::RETIRED) {
				throw new InvalidCampaignException('A retired campaign cannot be changed');
			}
			$result = $work();
			$this->db->commit();

			return $result;
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}
}
