<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Db\CampaignReferralConfigMapper;
use OCA\Libresign\Db\ReferralInteraction;
use OCA\Libresign\Db\ReferralInteractionMapper;
use OCA\Libresign\Db\ReferralInvitationMapper;
use OCA\Libresign\Enum\Referral\InvitationStatus;
use OCA\Libresign\Enum\Referral\ReferralQualifyingAction;
use OCP\DB\Exception;
use Ramsey\Uuid\Uuid;

/**
 * Records the visitor's deliberate confirmation of a referral link.
 *
 * Opening a link qualifies nothing: this runs only for the confirmation the
 * visitor's browser sends after the landing page, because mail scanners and
 * link previews fetch links but do not act on pages.
 */
class InteractionService {
	private const SECONDS_PER_DAY = 86400;

	public function __construct(
		private ReferralTokenService $tokens,
		private ReferralInvitationMapper $invitationMapper,
		private CampaignMapper $campaignMapper,
		private CampaignReferralConfigMapper $configMapper,
		private ReferralInteractionMapper $interactionMapper,
	) {
	}

	/**
	 * Side-effect free: whether the link would currently be accepted. Lets the
	 * landing page tell a visitor about a dead link without recording anything.
	 */
	public function isLinkUsable(string $rawToken): bool {
		if (!$this->tokens->isWellFormed($rawToken)) {
			return false;
		}
		$now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		$invitation = $this->invitationMapper->findByTokenHash($this->tokens->hash($rawToken));
		if ($invitation === null || !$invitation->isUsableAt($now)) {
			return false;
		}
		$campaign = $this->campaignMapper->findById($invitation->getCampaignId());

		return $campaign !== null && $campaign->acceptsActivityAt($now);
	}

	/**
	 * @param string|null $visitorUserId signed-in visitor, when there is one
	 */
	public function confirm(string $rawToken, string $fingerprint, ?string $visitorUserId = null): InteractionResult {
		if (!$this->tokens->isWellFormed($rawToken)) {
			return new InteractionResult(InteractionOutcome::INVALID);
		}
		$tokenHash = $this->tokens->hash($rawToken);
		$invitation = $this->invitationMapper->findByTokenHash($tokenHash);
		if ($invitation === null) {
			return new InteractionResult(InteractionOutcome::INVALID);
		}

		$now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		if (!$invitation->isUsableAt($now)) {
			// A revoked link is indistinguishable from an unknown one; only a
			// plain expiry is reported as such.
			return new InteractionResult($invitation->getStatusEnum() === InvitationStatus::ACTIVE ? InteractionOutcome::EXPIRED : InteractionOutcome::INVALID);
		}

		// Self-referral can only be detected when the visitor is signed in.
		if ($visitorUserId !== null && $visitorUserId === $invitation->getInviterUserId()) {
			return new InteractionResult(InteractionOutcome::OWN_LINK);
		}

		$campaign = $this->campaignMapper->findById($invitation->getCampaignId());
		$config = $this->configMapper->findByCampaignId($invitation->getCampaignId());
		if ($campaign === null || $config === null || !$campaign->acceptsActivityAt($now)) {
			return new InteractionResult(InteractionOutcome::INACTIVE);
		}

		// Same visitor, same link, same day: one interaction, however many
		// retries, double clicks or replays arrive.
		$dedupKey = hash('sha256', ReferralInteraction::KIND_LINK_CLICK . '|' . $tokenHash . '|' . $fingerprint . '|' . intdiv($now->getTimestamp(), self::SECONDS_PER_DAY));
		$existing = $this->interactionMapper->findByInvitationAndDedupKey($invitation->getId(), $dedupKey);
		if ($existing !== null) {
			return new InteractionResult(InteractionOutcome::ALREADY_RECORDED, $existing);
		}

		$interaction = new ReferralInteraction();
		$interaction->setInvitationId($invitation->getId());
		$interaction->setCampaignId($invitation->getCampaignId());
		$interaction->setInteractionId(Uuid::uuid4()->toString());
		$interaction->setFingerprintHash($fingerprint);
		$interaction->setDedupKey($dedupKey);
		// Fixed now, from the configuration of this moment, and independent of
		// the token's own expiry. A hand-off campaign rewards the inviter, not
		// the visitor, so its attribution window is not the activity window
		// (which does not apply to it): the visitor gets one more token lifetime
		// from the click to finish registering.
		$seconds = $config->getQualifyingActionEnum() === ReferralQualifyingAction::INVITATION_SENT
			? $config->getReferralTokenTtl()
			: $config->getAttributionWindow();
		$interaction->setAttributionExpiresAt(\DateTime::createFromImmutable($now->modify('+' . $seconds . ' seconds')));

		try {
			return new InteractionResult(InteractionOutcome::RECORDED, $this->interactionMapper->insert($interaction));
		} catch (Exception $e) {
			if ($e->getReason() !== Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw $e;
			}
			// A concurrent confirmation from the same visitor won the insert.
			$winner = $this->interactionMapper->findByInvitationAndDedupKey($invitation->getId(), $dedupKey);

			return new InteractionResult($winner === null ? InteractionOutcome::INVALID : InteractionOutcome::ALREADY_RECORDED, $winner);
		}
	}
}
