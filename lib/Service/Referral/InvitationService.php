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
	 * Only the inviter can revoke their link. Revoking stops new interactions;
	 * interactions already established keep their attribution. Another user's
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
			$invitation->setStatusEnum(InvitationStatus::REVOKED);
			$invitation = $this->invitationMapper->update($invitation);
		}

		return $invitation;
	}
}
