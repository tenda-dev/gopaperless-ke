<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<CampaignOffer>
 */
class CampaignOfferMapper extends QBMapper {

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gopaperless_campaign_offers', CampaignOffer::class);
	}

	/**
	 * @throws Exception
	 */
	public function findByCampaignAndOffer(int $campaignId, int $offerId): ?CampaignOffer {
		$qb = $this->db->getQueryBuilder();
		$qb->select('co.*')
			->from($this->getTableName(), 'co')
			->where($qb->expr()->eq('co.campaign_id', $qb->createNamedParameter($campaignId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('co.offer_id', $qb->createNamedParameter($offerId, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);

		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			return null;
		}
	}

	/**
	 * @return list<CampaignOffer>
	 * @throws Exception
	 */
	public function listByCampaign(int $campaignId, bool $activeOnly = true): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('co.*')
			->from($this->getTableName(), 'co')
			->where($qb->expr()->eq('co.campaign_id', $qb->createNamedParameter($campaignId, IQueryBuilder::PARAM_INT)))
			->orderBy('co.sort', 'ASC')
			->addOrderBy('co.id', 'ASC');
		if ($activeOnly) {
			$qb->andWhere($qb->expr()->eq('co.active', $qb->createNamedParameter(true, IQueryBuilder::PARAM_BOOL)));
		}

		return $this->findEntities($qb);
	}
}
