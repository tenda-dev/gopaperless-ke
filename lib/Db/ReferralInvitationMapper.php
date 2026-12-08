<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCA\Libresign\Enum\Referral\InvitationStatus;
use OCA\Libresign\Enum\Referral\ReferralQualifyingAction;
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

	/**
	 * Stamps the first mail hand-off, once. A single conditional UPDATE: the
	 * database decides the winner, so concurrent callers cannot both succeed
	 * and an existing timestamp is never overwritten.
	 *
	 * @return bool true when this call recorded the hand-off; false when it was
	 *              already recorded, or the invitation is not active or not found
	 * @throws Exception
	 */
	public function recordMailHandoff(int $id, \DateTimeInterface $at): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('mail_handoff_at', $qb->createNamedParameter($at, IQueryBuilder::PARAM_DATETIME_MUTABLE))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('mail_handoff_at'))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter(InvitationStatus::ACTIVE->value, IQueryBuilder::PARAM_STR)));

		return $qb->executeStatement() === 1;
	}

	/**
	 * Invitations whose hand-off was recorded inside a recent window but that
	 * have no hand-off conversion. Keyset page ordered by id: the cost of a page
	 * does not depend on how far the cursor has advanced, and the window bounds
	 * the rows considered (index on mail_handoff_at). A conversion of any status
	 * counts as processed. Limited to invitations of campaigns whose qualifying
	 * action is INVITATION_SENT.
	 *
	 * @return list<ReferralInvitation>
	 * @throws Exception
	 */
	public function findHandedOffWithoutConversionAfter(int $afterId, \DateTimeInterface $handedOffBefore, \DateTimeInterface $handedOffAfter, int $limit): array {
		$qb = $this->db->getQueryBuilder();
		$qb->select('i.*')
			->from($this->getTableName(), 'i')
			->leftJoin('i', 'gopaperless_referral_conversions', 'c', $qb->expr()->andX(
				$qb->expr()->eq('c.invitation_id', 'i.id'),
				$qb->expr()->eq('c.qualifying_action', $qb->createNamedParameter(ReferralQualifyingAction::INVITATION_SENT->value, IQueryBuilder::PARAM_STR)),
			))
			// Only campaigns that reward a hand-off can have one stranded; every
			// other handed-off invitation would otherwise sit in this scan, with
			// no conversion ever coming, until it leaves the window.
			->innerJoin('i', 'gopaperless_campaign_referral_config', 'cfg', $qb->expr()->andX(
				$qb->expr()->eq('cfg.campaign_id', 'i.campaign_id'),
				$qb->expr()->eq('cfg.qualifying_action', $qb->createNamedParameter(ReferralQualifyingAction::INVITATION_SENT->value, IQueryBuilder::PARAM_STR)),
			))
			->where($qb->expr()->isNotNull('i.mail_handoff_at'))
			->andWhere($qb->expr()->lt('i.mail_handoff_at', $qb->createNamedParameter($handedOffBefore, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->andWhere($qb->expr()->gt('i.mail_handoff_at', $qb->createNamedParameter($handedOffAfter, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->andWhere($qb->expr()->gt('i.id', $qb->createNamedParameter($afterId, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->isNull('c.id'))
			->orderBy('i.id', 'ASC')
			->setMaxResults($limit);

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
