<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Db\ReferralInvitation;
use OCA\Libresign\Db\ReferralInvitationMapper;
use OCA\Libresign\Enum\Campaign\CampaignPurpose;
use OCA\Libresign\Enum\Referral\InvitationStatus;
use OCA\Libresign\Exception\Campaign\CampaignNotFoundException;
use OCA\Libresign\Exception\Campaign\InvalidCampaignException;
use OCA\Libresign\Exception\Campaign\InvitationRenewalRequiredException;
use OCA\Libresign\Exception\Campaign\InvitationSendBusyException;
use OCA\Libresign\Exception\Campaign\InvitationSendFailedException;
use OCA\Libresign\Exception\Campaign\RecipientUnavailableException;
use OCA\Libresign\Service\Referral\Mail\InvitationMailer;
use OCA\Libresign\Service\Referral\Mail\InvitationMessage;
use OCA\Libresign\Service\Referral\Policy\ReferralUsageService;
use OCP\DB\Exception;
use OCP\IUserManager;
use Psr\Log\LoggerInterface;

/**
 * Emails an invitation to one explicit recipient: the first send, a resend of
 * the same invitation, and the explicit renewal of an expired one.
 *
 * One recipient has one invitation per Campaign, whoever invites them
 * (unique recipient_email + campaign_id). The same inviter asking again reuses
 * that invitation and its link; anyone else, a registered address and a
 * revoked-after-hand-off invitation all get the same RecipientUnavailable
 * answer, so neither an account nor another inviter is disclosed.
 *
 * Sequence, each step gated on the one before:
 *   1. the recipient address is valid (before anything is created);
 *   2. a daily attempt slot is taken (every request counts, so probing
 *      addresses is bounded; nothing else happens when the limit is reached);
 *   3. the address must not belong to an existing account (disabled included);
 *   4. the invitation is found by (recipient, campaign) or created; a
 *      concurrent creator is resolved by the unique index;
 *   5. an own invitation that expired, or whose link can no longer be
 *      recovered, must be renewed first;
 *   6. the send claim is taken by one conditional UPDATE (in-flight lease, or
 *      the resend cooldown once handed off), so two requests cannot both send;
 *   7. a daily hand-off slot is taken, before the send;
 *   8. the email is handed to the mail transport (throws on any failure); on
 *      failure the slot is released and the claim is given back;
 *   9. only then is the hand-off recorded, by an atomic compare-and-set;
 *  10. only the call that wins that compare-and-set processes the hand-off
 *      conversion. A resend, a renewal, a duplicate or a recovery run finds it
 *      already recorded and rewards nothing. If the process dies between 9
 *      and 10, ReferralHandoffRecoveryService completes it (idempotent).
 *
 * Email is at-least-once: a crash after the transport accepted the message
 * but before step 9 leaves no hand-off recorded, so a later request sends
 * again (and then records it). Reward and conversion stay exactly-once through
 * the deterministic conversion key.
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
		private RegisteredAccountLookup $accounts,
		private ReferralTokenVault $vault,
		private ReferralLinkBuilder $links,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @throws \InvalidArgumentException when the recipient address is not valid; nothing was created
	 * @throws InvalidCampaignException
	 * @throws CampaignNotFoundException
	 * @throws \OCA\Libresign\Exception\Campaign\ReferralLimitExceededException the daily attempt limit was reached; nothing was created
	 * @throws RecipientUnavailableException registered account, or another inviter's / a terminated invitation; nothing was sent
	 * @throws InvitationRenewalRequiredException the inviter's own invitation must be renewed first; nothing was sent
	 * @throws InvitationSendBusyException another send holds the claim or the cooldown has not passed; nothing was sent
	 * @throws InvitationSendFailedException the invitation exists but nothing was handed off
	 *                                       (its previous exception is a ReferralLimitExceededException when the hand-off limit stopped the send)
	 */
	public function createAndSend(string $campaignUuid, string $inviterUserId, string $recipientEmail, string $recipientName = ''): InvitationSendResult {
		$recipientEmail = trim($recipientEmail);
		$normalized = RecipientEmail::normalize($recipientEmail);
		if (!$this->mailer->isValidAddress($recipientEmail) || mb_strlen($normalized) > RecipientEmail::MAX_LENGTH) {
			throw new \InvalidArgumentException('Invalid email address');
		}

		$now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		$this->usage->reserveAttempt($inviterUserId, $now);

		if ($this->accounts->exists($normalized)) {
			throw new RecipientUnavailableException();
		}

		$campaign = $this->campaignMapper->findByUuid($campaignUuid)
			?? throw new CampaignNotFoundException('Campaign not found');

		$existing = $this->invitationMapper->findByRecipientAndCampaign($normalized, $campaign->getId());
		if ($existing === null) {
			try {
				$created = $this->invitations->createForRecipient($campaignUuid, $inviterUserId, $normalized);
				$reused = false;
			} catch (Exception $e) {
				if ($e->getReason() !== Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
					throw $e;
				}
				// A concurrent request created it first; continue from its row.
				$existing = $this->invitationMapper->findByRecipientAndCampaign($normalized, $campaign->getId())
					?? throw $e;
			}
		}
		if ($existing !== null) {
			$created = $this->reuse($existing, $inviterUserId, $now);
			$reused = true;
		}

		return $this->deliverWrapped($created, $inviterUserId, $recipientEmail, $recipientName, $reused);
	}

	/**
	 * Renews the inviter's own expired (or unrecoverable) invitation and, when
	 * it has a recipient, sends the new link. The id and any recorded hand-off
	 * are preserved, so a previously handed-off invitation earns nothing more.
	 *
	 * @throws CampaignNotFoundException
	 * @throws InvalidCampaignException
	 * @throws \OCA\Libresign\Exception\Campaign\ReferralLimitExceededException
	 * @throws RecipientUnavailableException the recipient has registered since
	 * @throws InvitationSendBusyException
	 * @throws InvitationSendFailedException the link was renewed but nothing was handed off
	 */
	public function renewAndSend(int $invitationId, string $inviterUserId, string $recipientName = ''): InvitationSendResult {
		$invitation = $this->invitationMapper->findById($invitationId);
		if ($invitation === null || $invitation->getInviterUserId() !== $inviterUserId) {
			throw new CampaignNotFoundException('Invitation not found');
		}
		$now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		if ($invitation->getStatusEnum() !== InvitationStatus::ACTIVE) {
			throw new InvalidCampaignException('This invitation cannot be renewed');
		}
		$recipient = $invitation->getRecipientEmail();
		if ($invitation->isUsableAt($now) && ($recipient === null || $this->vault->open($invitation->getTokenCiphertext(), $invitation->getTokenHash()) !== null)) {
			throw new InvalidCampaignException('This invitation does not need renewing');
		}

		$this->usage->reserveAttempt($inviterUserId, $now);
		if ($recipient !== null && $this->accounts->exists($recipient)) {
			throw new RecipientUnavailableException();
		}

		$created = $this->invitations->renew($invitationId, $inviterUserId);
		if ($recipient === null) {
			// A link-only invitation has nobody to email: the new link is the result.
			return new InvitationSendResult($created, false, false);
		}

		return $this->deliverWrapped($created, $inviterUserId, $recipient, $recipientName, true);
	}

	/**
	 * @throws RecipientUnavailableException
	 * @throws InvitationRenewalRequiredException
	 */
	private function reuse(ReferralInvitation $existing, string $inviterUserId, \DateTimeImmutable $now): CreatedInvitation {
		// Not the inviter's, or terminated: indistinguishable from a registered address.
		if ($existing->getInviterUserId() !== $inviterUserId || $existing->getStatusEnum() !== InvitationStatus::ACTIVE) {
			throw new RecipientUnavailableException();
		}
		if (!$existing->isUsableAt($now)) {
			throw new InvitationRenewalRequiredException($existing);
		}
		$raw = $this->vault->open($existing->getTokenCiphertext(), $existing->getTokenHash());
		if ($raw === null) {
			// The token cannot be recovered (for example the instance secret
			// changed). Never send a link that is not verified against the hash.
			throw new InvitationRenewalRequiredException($existing);
		}

		return new CreatedInvitation($existing, $this->links->build($raw));
	}

	/**
	 * @throws InvitationSendBusyException
	 * @throws InvitationSendFailedException
	 */
	private function deliverWrapped(CreatedInvitation $created, string $inviterUserId, string $recipientEmail, string $recipientName, bool $reused): InvitationSendResult {
		try {
			$handedOffFirst = $this->deliver($created, $inviterUserId, $recipientEmail, $recipientName);
		} catch (InvitationSendBusyException $e) {
			throw $e;
		} catch (\Throwable $e) {
			throw new InvitationSendFailedException($created, $e);
		}

		return new InvitationSendResult($created, $handedOffFirst, $reused);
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

		// The claim goes first: it is the only thing that stops two requests
		// from sending the same invitation at once.
		$prior = $invitation->getMailSendClaimedAt();
		$claimedAt = \DateTime::createFromImmutable($now);
		if (!$this->invitationMapper->claimSend($id, $claimedAt, InvitationSendPolicy::SEND_LEASE_SECONDS, InvitationSendPolicy::RESEND_COOLDOWN_SECONDS)) {
			throw new InvitationSendBusyException();
		}

		// Taken before the send, so concurrent sends cannot overshoot the limit.
		try {
			$handoffDay = $this->usage->reserveHandoff($inviterUserId, $now);
		} catch (\Throwable $e) {
			$this->giveBackClaim($id, $claimedAt, $prior);
			throw $e;
		}
		try {
			$this->mailer->send(new InvitationMessage(
				$recipientEmail,
				$recipientName,
				$this->users->getDisplayName($inviterUserId) ?? $inviterUserId,
				$campaign->getName(),
				$created->link,
			));
		} catch (\Throwable $e) {
			// Nothing was handed off: the slot goes back and so does the claim,
			// so the inviter can try again at once.
			$this->usage->releaseHandoff($inviterUserId, $handoffDay);
			$this->giveBackClaim($id, $claimedAt, $prior);
			throw $e;
		}

		// Reached only when the transport accepted the message. The claim stays:
		// it is the start of the resend cooldown.
		if (!$this->handoff->recordHandoff($id)) {
			return false;
		}
		$this->qualification->onInvitationHandedOff($invitation);

		return true;
	}

	/**
	 * A failure to give the claim back is not fatal: it only means the inviter
	 * waits out the lease. Logs no token and no recipient.
	 */
	private function giveBackClaim(int $id, \DateTimeInterface $claimedAt, ?\DateTimeInterface $prior): void {
		try {
			$this->invitationMapper->restoreSendClaim($id, $claimedAt, $prior);
		} catch (\Throwable $e) {
			$this->logger->warning('Referral send claim could not be restored', ['exception' => $e, 'invitationId' => $id]);
		}
	}
}
