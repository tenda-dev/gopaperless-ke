<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Db\CampaignReferralConfigMapper;
use OCA\Libresign\Db\ReferralAttribution;
use OCA\Libresign\Db\ReferralAttributionMapper;
use OCA\Libresign\Db\ReferralInvitation;
use OCA\Libresign\Db\ReferralInvitationMapper;
use OCA\Libresign\Enum\Referral\ReferralQualifyingAction;
use OCP\DB\Exception;
use OCP\IUser;
use Psr\Log\LoggerInterface;

/**
 * Ties a newly seen account to the invitation it arrived through, in
 * Campaigns that reward the inviter's own hand-off (INVITATION_SENT).
 *
 * Attribution only: no conversion, qualification or reward is touched, so it
 * cannot interfere with hand-off recovery, and Strategy B campaigns are never
 * given an attribution row. Two paths, the cookie first:
 *   - cookie: the interaction the visitor established by opening the link,
 *     valid until its own deadline (the token lifetime from the click);
 *   - email: when no cookie attributed the account, an invitation sent to one
 *     of the account's addresses, if it was handed off, is active and has not
 *     expired. Lowest invitation id wins; first attribution per
 *     (campaign, account) wins, enforced by the unique index.
 *
 * Failures are the caller's to swallow; this class lets them propagate so
 * they can be logged once.
 */
class ReferralAccountAttributionService {
	public function __construct(
		private ReferralAttributionService $interactions,
		private ReferralInvitationMapper $invitationMapper,
		private CampaignMapper $campaignMapper,
		private CampaignReferralConfigMapper $configMapper,
		private ReferralAttributionMapper $attributions,
		private RegisteredAccountLookup $accounts,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @throws \Throwable
	 */
	public function attribute(IUser $user, ?string $attributionCookie, ?\DateTimeImmutable $now = null): void {
		$uid = $user->getUID();
		if ($uid === '') {
			return;
		}
		$now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));

		if ($this->attributeByCookie($uid, $attributionCookie, $now)) {
			return;
		}
		$this->attributeByEmail($user, $now);
	}

	private function attributeByCookie(string $uid, ?string $cookie, \DateTimeImmutable $now): bool {
		$interaction = $this->interactions->resolve($cookie, $now);
		if ($interaction === null) {
			return false;
		}
		$invitation = $this->invitationMapper->findById($interaction->getInvitationId());
		if ($invitation === null || !$this->rewardsHandoff($invitation->getCampaignId(), $now)) {
			// Not a hand-off campaign: Strategy B handles this cookie.
			return false;
		}
		if ($invitation->getInviterUserId() === $uid) {
			return false;
		}
		$this->record($invitation, $uid, $interaction->getInteractionId());

		return true;
	}

	private function attributeByEmail(IUser $user, \DateTimeImmutable $now): void {
		$uid = $user->getUID();
		$emails = $this->accounts->candidateEmails($user);
		if ($emails === []) {
			return;
		}
		foreach ($this->invitationMapper->findEligibleForEmailAttribution($emails, $now) as $invitation) {
			if ($invitation->getInviterUserId() === $uid || !$this->rewardsHandoff($invitation->getCampaignId(), $now)) {
				continue;
			}
			$this->record($invitation, $uid, null);
		}
	}

	/**
	 * Whether the Campaign still takes activity and rewards a hand-off.
	 */
	private function rewardsHandoff(int $campaignId, \DateTimeImmutable $now): bool {
		$campaign = $this->campaignMapper->findById($campaignId);
		$config = $this->configMapper->findByCampaignId($campaignId);

		return $campaign !== null
			&& $config !== null
			&& $config->getQualifyingActionEnum() === ReferralQualifyingAction::INVITATION_SENT
			&& $campaign->acceptsActivityAt($now);
	}

	/**
	 * First wins: an existing attribution for this account in this Campaign
	 * is kept, and a concurrent insert loses on the unique index.
	 */
	private function record(ReferralInvitation $invitation, string $uid, ?string $interactionId): void {
		if ($this->attributions->findByCampaignAndUser($invitation->getCampaignId(), $uid) !== null) {
			return;
		}
		$attribution = new ReferralAttribution();
		$attribution->setCampaignId($invitation->getCampaignId());
		$attribution->setInvitationId($invitation->getId());
		$attribution->setInvitedUserId($uid);
		$attribution->setInteractionId($interactionId);
		try {
			$this->attributions->insert($attribution);
		} catch (Exception $e) {
			if ($e->getReason() !== Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
			$this->logger->debug('Referral attribution already recorded', ['invitationId' => $invitation->getId()]);
		}
	}
}
