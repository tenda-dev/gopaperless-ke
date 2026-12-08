<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<ReferralAttribution>
 */
class ReferralAttributionMapper extends QBMapper {
	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gopaperless_referral_attributions', ReferralAttribution::class);
	}

	/**
	 * @throws Exception
	 */
	public function findByCampaignAndUser(int $campaignId, string $invitedUserId): ?ReferralAttribution {
		$qb = $this->db->getQueryBuilder();
		$qb->select('*')
			->from($this->getTableName())
			->where($qb->expr()->eq('campaign_id', $qb->createNamedParameter($campaignId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('invited_user_id', $qb->createNamedParameter($invitedUserId, IQueryBuilder::PARAM_STR)))
			->setMaxResults(1);
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException) {
			return null;
		}
	}

	/**
	 * Removes every attribution of a deleted account. A uid can be registered
	 * again later, and must not inherit the old account's invitation.
	 *
	 * @return int rows removed
	 * @throws Exception
	 */
	public function deleteByUser(string $invitedUserId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->delete($this->getTableName())
			->where($qb->expr()->eq('invited_user_id', $qb->createNamedParameter($invitedUserId, IQueryBuilder::PARAM_STR)));

		return $qb->executeStatement();
	}
}
