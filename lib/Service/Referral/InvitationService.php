<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCA\Libresign\Db\Campaign;
use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Db\CampaignReferralConfig;
use OCA\Libresign\Db\CampaignReferralConfigMapper;
use OCA\Libresign\Db\ReferralInvitation;
use OCA\Libresign\Db\ReferralInvitationMapper;
use OCA\Libresign\Enum\Campaign\CampaignPurpose;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Enum\Referral\InvitationStatus;
use OCA\Libresign\Exception\Campaign\CampaignNotFoundException;
use OCA\Libresign\Exception\Campaign\InvalidCampaignException;

/**
 * Issues and manages referral links for the authenticated user who shares
 * them. Creating a link records no interaction and qualifies nothing.
 */
class InvitationService {
	public function __construct(
		private CampaignMapper $campaignMapper,
		private CampaignReferralConfigMapper $configMapper,
		private ReferralInvitationMapper $invitationMapper,
		private ReferralTokenService $tokens,
		private ReferralLinkBuilder $links,
		private ReferralTokenVault $vault,
	) {
	}

	/**
	 * Active Campaigns that currently accept referrals, with their settings.
	 *
	 * @return list<array{campaign: Campaign, config: CampaignReferralConfig}>
	 */
	public function availableCampaigns(): array {
		$now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		$available = [];
		foreach ($this->campaignMapper->listByStatus(CampaignStatus::ACTIVE) as $campaign) {
			// A merchandising campaign has no referral programme and is never offered as one.
			if ($campaign->getPurpose() === CampaignPurpose::MERCHANDISING) {
				continue;
			}
			$config = $this->configMapper->findByCampaignId($campaign->getId());
			if ($config !== null && $campaign->acceptsActivityAt($now)) {
				$available[] = ['campaign' => $campaign, 'config' => $config];
			}
		}

		return $available;
	}

	/**
	 * The link's expiry is fixed here from the Campaign's configuration, so a
	 * later configuration or Campaign change never shortens or extends a link
	 * that was already handed out.
	 *
	 * @throws CampaignNotFoundException
	 * @throws InvalidCampaignException
	 */
	public function create(string $campaignUuid, string $inviterUserId): CreatedInvitation {
		return $this->issue($campaignUuid, $inviterUserId, null);
	}

	/**
	 * An invitation for one email recipient. The raw token is also kept sealed
	 * (ICrypto) so the same link can be sent again. The caller has normalized
	 * the address; the unique (recipient, campaign) index makes a concurrent
	 * duplicate fail with a unique-constraint violation, which the caller reads
	 * as "someone else created it".
	 *
	 * @param string $normalizedRecipient see RecipientEmail::normalize()
	 * @throws CampaignNotFoundException
	 * @throws InvalidCampaignException
	 * @throws \OCP\DB\Exception
	 */
	public function createForRecipient(string $campaignUuid, string $inviterUserId, string $normalizedRecipient): CreatedInvitation {
		return $this->issue($campaignUuid, $inviterUserId, $normalizedRecipient);
	}

	/**
	 * Rotates the link of the inviter's own invitation: new token, ciphertext
	 * (emailed invitations only), hash and expiry. The id and the recorded
	 * hand-off are untouched, so renewing can never earn a second reward. Only
	 * an active invitation can be renewed; a revoked one is terminal.
	 *
	 * @throws CampaignNotFoundException another user's invitation, or none
	 * @throws InvalidCampaignException revoked, Campaign closed, or it changed meanwhile
	 */
	public function renew(int $invitationId, string $inviterUserId): CreatedInvitation {
		$invitation = $this->invitationMapper->findById($invitationId);
		if ($invitation === null || $invitation->getInviterUserId() !== $inviterUserId) {
			throw new CampaignNotFoundException('Invitation not found');
		}
		if ($invitation->getStatusEnum() !== InvitationStatus::ACTIVE) {
			throw new InvalidCampaignException('This invitation cannot be renewed');
		}
		$now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		$campaign = $this->campaignMapper->findById($invitation->getCampaignId());
		$config = $this->configMapper->findByCampaignId($invitation->getCampaignId());
		if ($campaign === null || $config === null || !$campaign->acceptsActivityAt($now) || $campaign->getPurpose() === CampaignPurpose::MERCHANDISING) {
			throw new InvalidCampaignException('This campaign is not accepting referrals');
		}

		$rawToken = $this->tokens->generate();
		$renewed = $this->invitationMapper->renew(
			$invitation->getId(),
			$inviterUserId,
			$invitation->getTokenExpiresAt(),
			$this->tokens->hash($rawToken),
			$invitation->getRecipientEmail() === null ? null : $this->vault->seal($rawToken),
			\DateTime::createFromImmutable($now->modify('+' . $config->getReferralTokenTtl() . ' seconds')),
		);
		if (!$renewed) {
			throw new InvalidCampaignException('This invitation changed; reload and try again');
		}
		$fresh = $this->invitationMapper->findById($invitationId)
			?? throw new CampaignNotFoundException('Invitation not found');

		return new CreatedInvitation($fresh, $this->links->build($rawToken));
	}

	/**
	 * @throws CampaignNotFoundException
	 * @throws InvalidCampaignException
	 */
	private function issue(string $campaignUuid, string $inviterUserId, ?string $normalizedRecipient): CreatedInvitation {
		$campaign = $this->campaignMapper->findByUuid($campaignUuid)
			?? throw new CampaignNotFoundException('Campaign not found');
		$now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		if (!$campaign->acceptsActivityAt($now)) {
			throw new InvalidCampaignException('This campaign is not accepting referrals');
		}
		$config = $this->configMapper->findByCampaignId($campaign->getId())
			?? throw new InvalidCampaignException('This campaign has no referral programme');

		$rawToken = $this->tokens->generate();
		$invitation = new ReferralInvitation();
		$invitation->setCampaignId($campaign->getId());
		$invitation->setInviterUserId($inviterUserId);
		$invitation->setTokenHash($this->tokens->hash($rawToken));
		$invitation->setTokenExpiresAt(\DateTime::createFromImmutable($now->modify('+' . $config->getReferralTokenTtl() . ' seconds')));
		if ($normalizedRecipient !== null) {
			$invitation->setRecipientEmail($normalizedRecipient);
			$invitation->setTokenCiphertext($this->vault->seal($rawToken));
		}
		$invitation = $this->invitationMapper->insert($invitation);

		return new CreatedInvitation($invitation, $this->links->build($rawToken));
	}

	/**
	 * @return list<ReferralInvitation>
	 * @throws CampaignNotFoundException
	 */
	public function listForInviter(string $campaignUuid, string $inviterUserId): array {
		$campaign = $this->campaignMapper->findByUuid($campaignUuid)
			?? throw new CampaignNotFoundException('Campaign not found');

		return $this->invitationMapper->listByCampaignAndInviter($campaign->getId(), $inviterUserId);
	}

	/**
	 * Only the inviter can revoke their link. Revoking is terminal and stops new
	 * interactions; interactions already established keep their attribution. Another user's
	 * invitation is reported as not found so ids cannot be probed.
	 *
	 * @throws CampaignNotFoundException
	 */
	public function revoke(int $invitationId, string $inviterUserId): ReferralInvitation {
		$invitation = $this->invitationMapper->findById($invitationId);
		if ($invitation === null || $invitation->getInviterUserId() !== $inviterUserId) {
			throw new CampaignNotFoundException('Invitation not found');
		}
		if ($invitation->getStatusEnum() !== InvitationStatus::REVOKED) {
			// One conditional write: status, the sealed token, and (only when
			// nothing was ever handed off) the recipient slot, together.
			$this->invitationMapper->revokeForInviter($invitationId, $inviterUserId);
			$invitation = $this->invitationMapper->findById($invitationId) ?? $invitation;
		}

		return $invitation;
	}
}
