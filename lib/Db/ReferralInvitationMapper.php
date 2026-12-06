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
 * Uncached on purpose: status and expiry decide whether a link still works.
 *
 * @template-extends QBMapper<ReferralInvitation>
 */
class ReferralInvitationMapper extends QBMapper {

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gopaperless_referral_invitations', ReferralInvitation::class);
	}

	/**
	 * @throws Exception
	 */
	public function findById(int $id): ?ReferralInvitation {
		return $this->findOne($this->selectBy('id', $id, IQueryBuilder::PARAM_INT));
	}

	/**
	 * @throws Exception
	 */
	public function findByTokenHash(string $tokenHash): ?ReferralInvitation {
		return $this->findOne($this->selectBy('token_hash', $tokenHash, IQueryBuilder::PARAM_STR));
	}

	/**
	 * @return list<ReferralInvitation> newest first
	 * @throws Exception
	 */
	public function listByCampaignAndInviter(int $campaignId, string $inviterUserId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('i.*')
			->from($this->getTableName(), 'i')
			->where($qb->expr()->eq('i.campaign_id', $qb->createNamedParameter($campaignId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('i.inviter_user_id', $qb->createNamedParameter($inviterUserId, IQueryBuilder::PARAM_STR)))
			->orderBy('i.id', 'DESC');

		return $this->findEntities($qb);
	}

	private function selectBy(string $column, int|string $value, int $type): IQueryBuilder {
		$qb = $this->db->getQueryBuilder();
		$qb->select('i.*')
			->from($this->getTableName(), 'i')
			->where($qb->expr()->eq('i.' . $column, $qb->createNamedParameter($value, $type)))
			->setMaxResults(1);

		return $qb;
	}

	/**
	 * @throws Exception
	 */
	private function findOne(IQueryBuilder $qb): ?ReferralInvitation {
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			return null;
		}
	}
}
