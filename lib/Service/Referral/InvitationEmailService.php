<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Db\ReferralInvitationMapper;
use OCA\Libresign\Enum\Campaign\CampaignPurpose;
use OCA\Libresign\Exception\Campaign\InvalidCampaignException;
use OCA\Libresign\Exception\Campaign\InvitationSendFailedException;
use OCA\Libresign\Exception\Campaign\ReferralLimitExceededException;
use OCA\Libresign\Service\Referral\Mail\InvitationMailer;
use OCA\Libresign\Service\Referral\Policy\ReferralUsageService;
use OCA\Libresign\Service\Referral\Mail\InvitationMessage;
use OCP\IUserManager;

/**
 * Creates an invitation and emails it to one explicit recipient.
 *
 * Sequence, each step gated on the one before:
 *   1. the recipient address is valid (before anything is created);
 *   2. a daily attempt slot is taken (failed attempts count; nothing is
 *      created when the limit is reached);
 *   3. the invitation is created, then reloaded and confirmed still usable;
 *   4. a daily hand-off slot is taken, before the send (released if it fails);
 *   5. the email is handed to the mail transport (throws on any failure);
 *   6. only then is the hand-off recorded, by an atomic compare-and-set;
 *   7. the call that wins that compare-and-set processes the handoff
 *      conversion immediately. If the process dies first, the recorded
 *      hand-off is picked up by ReferralHandoffRecoveryService; processing is
 *      idempotent (deterministic conversion key, idempotent reward issue).
 *
 * The recipient is not stored. Email is at-least-once: if the process dies
 * after the transport accepted the message but before step 4, the invitation
 * has no hand-off recorded and the inviter may send again, so the recipient can
 * receive two emails. Conversion and reward stay exactly-once through the
 * deterministic key. A crash between steps 6 and 7 leaves a recorded hand-off
 * without a conversion, which the recovery job completes.
 */
class InvitationEmailService {
	public function __construct(
		private InvitationService $invitations,
		private InvitationMailer $mailer,
		private InvitationMailHandoffService $handoff,
		private ReferralQualificationService $qualification,
		private ReferralInvitationMapper $invitationMapper,
		private CampaignMapper $campaignMapper,
		private IUserManager $users,
		private ReferralUsageService $usage,
	) {
	}

	/**
	 * @throws \InvalidArgumentException when the recipient address is not valid; nothing was created
	 * @throws InvalidCampaignException
	 * @throws ReferralLimitExceededException the daily attempt limit was reached; nothing was created
	 * @throws InvitationSendFailedException the invitation exists but nothing was handed off
	 *         (its previous exception is a ReferralLimitExceededException when the hand-off limit stopped the send)
	 */
	public function createAndSend(string $campaignUuid, string $inviterUserId, string $recipientEmail, string $recipientName = ''): InvitationSendResult {
		if (!$this->mailer->isValidAddress($recipientEmail)) {
			throw new \InvalidArgumentException('Invalid email address');
		}

		$this->usage->reserveAttempt($inviterUserId, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));

		$created = $this->invitations->create($campaignUuid, $inviterUserId);

		try {
			$handedOffFirst = $this->deliver($created, $inviterUserId, $recipientEmail, $recipientName);
		} catch (\Throwable $e) {
			throw new InvitationSendFailedException($created, $e);
		}

		return new InvitationSendResult($created, $handedOffFirst);
	}

	/**
	 * @return bool true when this call recorded the first hand-off
	 * @throws \Throwable
	 */
	private function deliver(CreatedInvitation $created, string $inviterUserId, string $recipientEmail, string $recipientName): bool {
		$id = $created->invitation->getId();
		$invitation = $this->invitationMapper->findById($id);
		$now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		if ($invitation === null || $invitation->getInviterUserId() !== $inviterUserId || !$invitation->isUsableAt($now)) {
			throw new InvalidCampaignException('This invitation can no longer be sent');
		}
		$campaign = $this->campaignMapper->findById($invitation->getCampaignId());
		if ($campaign === null || !$campaign->acceptsActivityAt($now) || $campaign->getPurpose() === CampaignPurpose::MERCHANDISING) {
			throw new InvalidCampaignException('This campaign is not accepting referrals');
		}

		// Taken before the send, so concurrent sends cannot overshoot the limit.
		$handoffDay = $this->usage->reserveHandoff($inviterUserId, $now);
		try {
			$this->mailer->send(new InvitationMessage(
				$recipientEmail,
				$recipientName,
				$this->users->getDisplayName($inviterUserId) ?? $inviterUserId,
				$campaign->getName(),
				$created->link,
			));
		} catch (\Throwable $e) {
			// Nothing was handed off, so the slot goes back.
			$this->usage->releaseHandoff($inviterUserId, $handoffDay);
			throw $e;
		}

		// Reached only when the transport accepted the message.
		if (!$this->handoff->recordHandoff($id)) {
			return false;
		}
		$this->qualification->onInvitationHandedOff($invitation);

		return true;
	}
}
