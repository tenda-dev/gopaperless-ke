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
 * @template-extends QBMapper<ReferralInteraction>
 */
class ReferralInteractionMapper extends QBMapper {

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gopaperless_referral_interactions', ReferralInteraction::class);
	}

	/**
	 * @throws Exception
	 */
	public function findByInteractionId(string $interactionId): ?ReferralInteraction {
		$qb = $this->db->getQueryBuilder();
		$qb->select('i.*')
			->from($this->getTableName(), 'i')
			->where($qb->expr()->eq('i.interaction_id', $qb->createNamedParameter($interactionId, IQueryBuilder::PARAM_STR)))
			->setMaxResults(1);

		return $this->findOne($qb);
	}

	/**
	 * @throws Exception
	 */
	public function findByInvitationAndDedupKey(int $invitationId, string $dedupKey): ?ReferralInteraction {
		$qb = $this->db->getQueryBuilder();
		$qb->select('i.*')
			->from($this->getTableName(), 'i')
			->where($qb->expr()->eq('i.invitation_id', $qb->createNamedParameter($invitationId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('i.dedup_key', $qb->createNamedParameter($dedupKey, IQueryBuilder::PARAM_STR)))
			->setMaxResults(1);

		return $this->findOne($qb);
	}

	/**
	 * @throws Exception
	 */
	private function findOne(IQueryBuilder $qb): ?ReferralInteraction {
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			return null;
		}
	}
}
