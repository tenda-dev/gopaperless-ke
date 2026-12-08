<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCA\Libresign\Enum\Reward\RewardStatus;
use OCP\AppFramework\Db\DoesNotExistException;
use OCP\AppFramework\Db\MultipleObjectsReturnedException;
use OCP\AppFramework\Db\QBMapper;
use OCP\DB\Exception;
use OCP\DB\QueryBuilder\IQueryBuilder;
use OCP\IDBConnection;

/**
 * @template-extends QBMapper<CampaignReward>
 */
class CampaignRewardMapper extends QBMapper {
	/**
	 * Audit reason of a reward that can never be issued because the account is
	 * gone. Such rows stay as history, are not retried, and do not consume the
	 * Campaign's reward cap.
	 */
	public const REASON_BENEFICIARY_MISSING = 'beneficiary_missing';

	public function __construct(IDBConnection $db) {
		parent::__construct($db, 'gopaperless_campaign_rewards', CampaignReward::class);
	}

	/**
	 * @throws Exception
	 */
	public function findByConversionAndBeneficiary(int $conversionId, string $beneficiary): ?CampaignReward {
		$qb = $this->db->getQueryBuilder();
		$qb->select('r.*')
			->from($this->getTableName(), 'r')
			->where($qb->expr()->eq('r.conversion_id', $qb->createNamedParameter($conversionId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('r.beneficiary', $qb->createNamedParameter($beneficiary, IQueryBuilder::PARAM_STR)))
			->setMaxResults(1);

		return $this->findOne($qb);
	}

	/**
	 * Locks the ledger row while an issuance retry decides what to do with it.
	 * The caller must own the transaction.
	 *
	 * @throws Exception
	 */
	public function findByIdForUpdate(int $id): ?CampaignReward {
		$qb = $this->db->getQueryBuilder();
		$qb->select('r.*')
			->from($this->getTableName(), 'r')
			->where($qb->expr()->eq('r.id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1)
			->forUpdate();

		return $this->findOne($qb);
	}

	/**
	 * Rewards counted against the Campaign's cap: every reward that exists or
	 * is owed, except those that can never be issued.
	 *
	 * @throws Exception
	 */
	public function countAgainstCap(int $campaignId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'cnt'))
			->from($this->getTableName(), 'r')
			->where($qb->expr()->eq('r.campaign_id', $qb->createNamedParameter($campaignId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->isNull('r.reason'),
				$qb->expr()->neq('r.reason', $qb->createNamedParameter(self::REASON_BENEFICIARY_MISSING, IQueryBuilder::PARAM_STR)),
			));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();

		return $count;
	}

	/**
	 * Rewards actually issued for a Campaign.
	 *
	 * @throws Exception
	 */
	public function countIssued(int $campaignId): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select($qb->func()->count('*', 'cnt'))
			->from($this->getTableName(), 'r')
			->where($qb->expr()->eq('r.campaign_id', $qb->createNamedParameter($campaignId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('r.status', $qb->createNamedParameter(RewardStatus::ISSUED->value, IQueryBuilder::PARAM_STR)));
		$result = $qb->executeQuery();
		$count = (int)$result->fetchOne();
		$result->closeCursor();

		return $count;
	}

	/**
	 * Rewards that still owe an entitlement: failed ones, and claims that
	 * outlived the transaction that made them. Oldest first, bounded.
	 *
	 * @return list<CampaignReward>
	 * @throws Exception
	 */
	public function findPendingReconciliation(\DateTimeInterface $newerThan, \DateTimeInterface $claimedBefore, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('r.*')
			->from($this->getTableName(), 'r')
			->where($qb->expr()->gte('r.created_at', $qb->createNamedParameter($newerThan, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->andX(
					$qb->expr()->eq('r.status', $qb->createNamedParameter(RewardStatus::FAILED->value, IQueryBuilder::PARAM_STR)),
					$qb->expr()->orX(
						$qb->expr()->isNull('r.reason'),
						$qb->expr()->neq('r.reason', $qb->createNamedParameter(self::REASON_BENEFICIARY_MISSING, IQueryBuilder::PARAM_STR)),
					),
				),
				$qb->expr()->andX(
					$qb->expr()->eq('r.status', $qb->createNamedParameter(RewardStatus::CLAIMED->value, IQueryBuilder::PARAM_STR)),
					$qb->expr()->lt('r.created_at', $qb->createNamedParameter($claimedBefore, IQueryBuilder::PARAM_DATETIME_MUTABLE)),
				),
			))
			->orderBy('r.id', 'ASC')
			->setMaxResults($limit);

		return $this->findEntities($qb);
	}

	/**
	 * @throws Exception
	 */
	private function findOne(IQueryBuilder $qb): ?CampaignReward {
		try {
			return $this->findEntity($qb);
		} catch (DoesNotExistException|MultipleObjectsReturnedException) {
			return null;
		}
	}
}
