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

	/**
	 * The one invitation a recipient can have in a Campaign, whoever issued it.
	 * $normalizedEmail is the lower-cased, trimmed form stored in recipient_email.
	 *
	 * @throws Exception
	 */
	public function findByRecipientAndCampaign(string $normalizedEmail, int $campaignId): ?ReferralInvitation {
		$qb = $this->db->getQueryBuilder();
		$qb->select('i.*')
			->from($this->getTableName(), 'i')
			->where($qb->expr()->eq('i.recipient_email', $qb->createNamedParameter($normalizedEmail, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->eq('i.campaign_id', $qb->createNamedParameter($campaignId, IQueryBuilder::PARAM_INT)))
			->setMaxResults(1);

		return $this->findOne($qb);
	}

	/**
	 * Invitations a newly seen account can be tied to by email: the recipient
	 * is one of $normalizedEmails, the Campaign rewards a hand-off, the
	 * hand-off happened, and the link is still active and unexpired. Ordered by
	 * id so the choice is deterministic (lowest wins).
	 *
	 * @param list<string> $normalizedEmails
	 * @return list<ReferralInvitation>
	 * @throws Exception
	 */
	public function findEligibleForEmailAttribution(array $normalizedEmails, \DateTimeInterface $now): array {
		if ($normalizedEmails === []) {
			return [];
		}
		$qb = $this->db->getQueryBuilder();
		$qb->select('i.*')
			->from($this->getTableName(), 'i')
			->innerJoin('i', 'gopaperless_campaign_referral_config', 'cfg', $qb->expr()->andX(
				$qb->expr()->eq('cfg.campaign_id', 'i.campaign_id'),
				$qb->expr()->eq('cfg.qualifying_action', $qb->createNamedParameter(ReferralQualifyingAction::INVITATION_SENT->value, IQueryBuilder::PARAM_STR)),
			))
			->where($qb->expr()->in('i.recipient_email', $qb->createNamedParameter($normalizedEmails, IQueryBuilder::PARAM_STR_ARRAY)))
			->andWhere($qb->expr()->isNotNull('i.mail_handoff_at'))
			->andWhere($qb->expr()->eq('i.status', $qb->createNamedParameter(InvitationStatus::ACTIVE->value, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->gt('i.token_expires_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->orderBy('i.id', 'ASC');

		return $this->findEntities($qb);
	}

	/**
	 * Takes the send claim, once. One conditional UPDATE, so the database
	 * decides the winner. The window the previous claim must have aged out of
	 * depends on whether the invitation was ever handed off: before that, a
	 * claim is only an in-flight lease; after it, the resend cooldown. Claims
	 * only an active, unexpired invitation.
	 *
	 * @return bool true when this call now holds the claim
	 * @throws Exception
	 */
	public function claimSend(int $id, \DateTimeInterface $now, int $leaseSeconds, int $cooldownSeconds): bool {
		$at = \DateTimeImmutable::createFromInterface($now);
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('mail_send_claimed_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_DATETIME_MUTABLE))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter(InvitationStatus::ACTIVE->value, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->gt('token_expires_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->andWhere($qb->expr()->orX(
				$qb->expr()->isNull('mail_send_claimed_at'),
				$qb->expr()->andX(
					$qb->expr()->isNull('mail_handoff_at'),
					$qb->expr()->lt('mail_send_claimed_at', $qb->createNamedParameter(\DateTime::createFromImmutable($at->modify('-' . $leaseSeconds . ' seconds')), IQueryBuilder::PARAM_DATETIME_MUTABLE)),
				),
				$qb->expr()->andX(
					$qb->expr()->isNotNull('mail_handoff_at'),
					$qb->expr()->lt('mail_send_claimed_at', $qb->createNamedParameter(\DateTime::createFromImmutable($at->modify('-' . $cooldownSeconds . ' seconds')), IQueryBuilder::PARAM_DATETIME_MUTABLE)),
				),
			));

		return $qb->executeStatement() === 1;
	}

	/**
	 * Gives the claim back after nothing was sent. Compare-and-set on the value
	 * this caller wrote: if another caller has since taken the claim, the value
	 * differs and nothing changes, so a late restore can never clobber it.
	 *
	 * @throws Exception
	 */
	public function restoreSendClaim(int $id, \DateTimeInterface $claimedAt, ?\DateTimeInterface $prior): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('mail_send_claimed_at', $prior === null
				? $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL)
				: $qb->createNamedParameter($prior, IQueryBuilder::PARAM_DATETIME_MUTABLE))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('mail_send_claimed_at', $qb->createNamedParameter($claimedAt, IQueryBuilder::PARAM_DATETIME_MUTABLE)));

		return $qb->executeStatement() === 1;
	}

	/**
	 * Revokes an invitation for its inviter. The ciphertext goes in the same
	 * statement, so a revoked link can never be sent again. The recipient slot
	 * is released only when no hand-off was ever recorded: nothing was
	 * rewarded for it, so a deliberate new invitation cannot double-reward. A
	 * handed-off invitation keeps its recipient for good.
	 *
	 * @return bool false when the invitation is not the inviter's or was already revoked
	 * @throws Exception
	 */
	public function revokeForInviter(int $id, string $inviterUserId): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('status', $qb->createNamedParameter(InvitationStatus::REVOKED->value, IQueryBuilder::PARAM_STR))
			->set('token_ciphertext', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('inviter_user_id', $qb->createNamedParameter($inviterUserId, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->neq('status', $qb->createNamedParameter(InvitationStatus::REVOKED->value, IQueryBuilder::PARAM_STR)));
		if ($qb->executeStatement() !== 1) {
			return false;
		}

		$release = $this->db->getQueryBuilder();
		$release->update($this->getTableName())
			->set('recipient_email', $release->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
			->where($release->expr()->eq('id', $release->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($release->expr()->eq('status', $release->createNamedParameter(InvitationStatus::REVOKED->value, IQueryBuilder::PARAM_STR)))
			->andWhere($release->expr()->isNull('mail_handoff_at'));
		$release->executeStatement();

		return true;
	}

	/**
	 * Rotates the token of an active invitation, once. Compare-and-set on the
	 * expiry the caller observed, so two renewals cannot both win. The id and
	 * mail_handoff_at are untouched (the reward key stays the same), and the
	 * send claim is cleared: the old cooldown was for a link that no longer
	 * works. A revoked invitation is never matched.
	 *
	 * @throws Exception
	 */
	public function renew(int $id, string $inviterUserId, \DateTimeInterface $observedExpiry, string $tokenHash, ?string $tokenCiphertext, \DateTimeInterface $newExpiry): bool {
		$qb = $this->db->getQueryBuilder();
		$qb->update($this->getTableName())
			->set('token_hash', $qb->createNamedParameter($tokenHash, IQueryBuilder::PARAM_STR))
			->set('token_ciphertext', $tokenCiphertext === null
				? $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL)
				: $qb->createNamedParameter($tokenCiphertext, IQueryBuilder::PARAM_STR))
			->set('token_expires_at', $qb->createNamedParameter($newExpiry, IQueryBuilder::PARAM_DATETIME_MUTABLE))
			->set('mail_send_claimed_at', $qb->createNamedParameter(null, IQueryBuilder::PARAM_NULL))
			->where($qb->expr()->eq('id', $qb->createNamedParameter($id, IQueryBuilder::PARAM_INT)))
			->andWhere($qb->expr()->eq('inviter_user_id', $qb->createNamedParameter($inviterUserId, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->eq('status', $qb->createNamedParameter(InvitationStatus::ACTIVE->value, IQueryBuilder::PARAM_STR)))
			->andWhere($qb->expr()->eq('token_expires_at', $qb->createNamedParameter($observedExpiry, IQueryBuilder::PARAM_DATETIME_MUTABLE)));

		return $qb->executeStatement() === 1;
	}

	/**
	 * Clears the ciphertext of invitations whose token has expired: it can no
	 * longer be sent (renewal writes a new one) so keeping it has no purpose.
	 *
	 * @return int rows cleared
	 * @throws Exception
	 */
	public function clearExpiredCiphertexts(\DateTimeInterface $now, int $limit): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select('id')
			->from($this->getTableName())
			->where($qb->expr()->isNotNull('token_ciphertext'))
			->andWhere($qb->expr()->lt('token_expires_at', $qb->createNamedParameter($now, IQueryBuilder::PARAM_DATETIME_MUTABLE)))
			->orderBy('id', 'ASC')
			->setMaxResults($limit);

		return $this->nullColumnOf($this->fetchIds($qb), ['token_ciphertext']);
	}

	/**
	 * Clears recipient email (and any ciphertext) once the Campaign has been
	 * over for the retention period: no reward can be issued for it any more,
	 * so the deduplication the address served has ended. The end is the
	 * Campaign's end date, or the time it was retired.
	 *
	 * @return int rows cleared
	 * @throws Exception
	 */
	public function clearRecipientsOfEndedCampaigns(\DateTimeInterface $endedBefore, int $limit): int {
		$qb = $this->db->getQueryBuilder();
		$qb->select('i.id')
			->from($this->getTableName(), 'i')
			->innerJoin('i', 'gopaperless_campaigns', 'c', $qb->expr()->eq('c.id', 'i.campaign_id'))
			->where($qb->expr()->isNotNull('i.recipient_email'))
			->andWhere($qb->expr()->orX(
				$qb->expr()->andX(
					$qb->expr()->isNotNull('c.ends_at'),
					$qb->expr()->lt('c.ends_at', $qb->createNamedParameter($endedBefore, IQueryBuilder::PARAM_DATETIME_MUTABLE)),
				),
				$qb->expr()->andX(
					$qb->expr()->eq('c.status', $qb->createNamedParameter('retired', IQueryBuilder::PARAM_STR)),
					$qb->expr()->lt('c.updated_at', $qb->createNamedParameter($endedBefore, IQueryBuilder::PARAM_DATETIME_MUTABLE)),
				),
			))
			->orderBy('i.id', 'ASC')
			->setMaxResults($limit);

		return $this->nullColumnOf($this->fetchIds($qb), ['recipient_email', 'token_ciphertext']);
	}

	/**
	 * @return list<int>
	 * @throws Exception
	 */
	private function fetchIds(IQueryBuilder $qb): array {
		$result = $qb->executeQuery();
		$ids = [];
		while (($id = $result->fetchOne()) !== false) {
			$ids[] = (int)$id;
		}
		$result->closeCursor();

		return $ids;
	}

	/**
	 * @param list<int> $ids
	 * @param list<string> $columns
	 * @throws Exception
	 */
	private function nullColumnOf(array $ids, array $columns): int {
		if ($ids === []) {
			return 0;
		}
		$update = $this->db->getQueryBuilder();
		$update->update($this->getTableName());
		foreach ($columns as $column) {
			$update->set($column, $update->createNamedParameter(null, IQueryBuilder::PARAM_NULL));
		}
		$update->where($update->expr()->in('id', $update->createNamedParameter($ids, IQueryBuilder::PARAM_INT_ARRAY)));

		return $update->executeStatement();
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
