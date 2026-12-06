<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCA\Libresign\Enum\Referral\ConversionStatus;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<ReferralConversion>
 */
class ReferralConversionMapper extends QBMapper {

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gopaperless_referral_conversions', ReferralConversion::class);
	}

	/**
	 * @throws Exception
	 */
	public function findById(int $id): ?ReferralConversion {
		$qb = $this->db->getQueryBuilder();
		$qb->select('c.*')
			->from($this->getTableName(), 'c')
			->where($qb->expr()->eq('c.id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);

		return $this->findOne($qb);
	}

	/**
	 * @throws Exception
	 */
	public function findByKey(string $conversionKey): ?ReferralConversion {
		$qb = $this->db->getQueryBuilder();
		$qb->select('c.*')
			->from($this->getTableName(), 'c')
			->where($qb->expr()->eq('c.conversion_key', $qb->createNamedParameter($conversionKey, IQueryBuilder::PARAM_STR)))
			->setMaxResults(1);

		return $this->findOne($qb);
	}

	/**
	 * Conversions of an invited user still waiting for their action.
	 *
	 * @return list<ReferralConversion>
	 * @throws Exception
	 */
	public function findPendingByInvitedUser(string $invitedUserId): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('c.*')
			->from($this->getTableName(), 'c')
			->where($qb->expr()->eq('c.invited_user_id', $qb->createNamedParameter($invitedUserId, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->eq('c.status', $qb->createNamedParameter(ConversionStatus::PENDING->value, IQueryBuilder::PARAM_STR)));

		return $this->findEntities($qb);
	}

	/**
	 * Conversions of one invitation that have qualified, whatever became of
	 * their reward: these are what the per-invitation cap limits. Uses the
	 * invitation index.
	 *
	 * @throws Exception
	 */
	public function countQualifiedByInvitation(int $invitationId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'cnt'))
			->from($this->getTableName(), 'c')
			->where($qb->expr()->eq('c.invitation_id', $qb->createNamedParameter($invitationId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->in('c.status', $qb->createNamedParameter([
				ConversionStatus::QUALIFIED->value,
				ConversionStatus::REWARDED->value,
				ConversionStatus::FAILED->value,
			], IQueryBuilder::PARAM_STR_ARRAY)));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();

		return $count;
	}

	/**
	 * Qualified conversions whose reward was never settled, oldest first.
	 * Reconciliation recovers these, including after a Campaign is retired.
	 *
	 * @return list<ReferralConversion>
	 * @throws Exception
	 */
	public function findQualifiedBefore(\DateTimeInterface $cutoff, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('c.*')
			->from($this->getTableName(), 'c')
			->where($qb->expr()->eq('c.status', $qb->createNamedParameter(ConversionStatus::QUALIFIED->value, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->lt('c.qualified_at', $qb->createNamedParameter($cutoff, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->orderBy('c.id', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities($qb);
	}

	/**
	 * A page of account-based conversions still pending, in ascending id order,
	 * strictly after $afterId. Keyset pagination over the (status, id) index, so
	 * the cost of a page does not grow with how far the cursor has advanced.
	 *
	 * @return list<ReferralConversion>
	 * @throws Exception
	 */
	public function findPendingAccountConversionsAfter(int $afterId, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('c.*')
			->from($this->getTableName(), 'c')
			->where($qb->expr()->eq('c.status', $qb->createNamedParameter(ConversionStatus::PENDING->value, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->gt('c.id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNotNull('c.invited_user_id'))
			->orderBy('c.id', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities($qb);
	}

	/**
	 * Closes a conversion only while it is still pending.
	 *
	 * @return bool whether this call closed it
	 * @throws Exception
	 */
	public function closePending(int $id, ConversionStatus $status): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('status', $qb->createNamedParameter($status->value, IQueryBuilder::PARAM_STR))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter(ConversionStatus::PENDING->value, IQueryBuilder::PARAM_STR)));

		return $qb->executeStatement() > 0;
	}

	/**
	 * @throws Exception
	 */
	private function findOne(IQueryBuilder $qb): ?ReferralConversion {
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			return null;
		}
	}
}
