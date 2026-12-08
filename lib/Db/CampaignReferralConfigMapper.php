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
 * Uncached: the snapshot taken from this row when invitations, interactions
 * and rewards are created must reflect the current configuration.
 *
 * @template-extends QBMapper<CampaignReferralConfig>
 */
class CampaignReferralConfigMapper extends QBMapper {

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gopaperless_campaign_referral_config', CampaignReferralConfig::class);
	}

	/**
	 * @throws Exception
	 */
	public function findByCampaignId(int $campaignId): ?CampaignReferralConfig {
		return $this->findOne($this->selectByCampaign($campaignId));
	}

	/**
	 * Locks the configuration row. Conversion and reward caps are counted and
	 * enforced while holding this lock, so concurrent qualifications of one
	 * Campaign cannot both pass the same cap check. The caller must own the
	 * transaction.
	 *
	 * @throws Exception
	 */
	public function findByCampaignIdForUpdate(int $campaignId): ?CampaignReferralConfig {
		return $this->findOne($this->selectByCampaign($campaignId)->forUpdate());
	}

	private function selectByCampaign(int $campaignId): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('c.*')
			->from($this->getTableName(), 'c')
			->where($qb->expr()->eq('c.campaign_id', $qb->createNamedParameter($campaignId, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);

		return $qb;
	}

	/**
	 * @throws Exception
	 */
	private function findOne(IQueryBuilder $qb): ?CampaignReferralConfig {
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			return null;
		}
	}
}
