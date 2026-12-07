<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Campaign;

use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Db\CampaignReferralConfig;
use OCA\Libresign\Db\CampaignReferralConfigMapper;
use OCA\Libresign\Enum\Campaign\CampaignPurpose;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Exception\Campaign\CampaignNotFoundException;
use OCA\Libresign\Exception\Campaign\CampaignRuleException;
use OCA\Libresign\Exception\Campaign\InvalidCampaignException;
use OCP\IDBConnection;

/**
 * Referral configuration of a Campaign: validated, and editable only while the
 * Campaign is a draft, so that what invitations, interactions and rewards
 * snapshot never changes underneath live activity.
 */
class CampaignReferralConfigService {
	public function __construct(
		private CampaignMapper $campaignMapper,
		private CampaignReferralConfigMapper $configMapper,
		private IDBConnection $db,
	) {
	}

	public function get(int $campaignId): ?CampaignReferralConfig {
		return $this->configMapper->findByCampaignId($campaignId);
	}

	/**
	 * Creates or replaces the configuration. Refused for a merchandising
	 * Campaign, which has no referral behaviour (and so can never surface in
	 * invitation discovery).
	 *
	 * @throws InvalidCampaignException
	 * @throws CampaignNotFoundException
	 */
	public function save(int $campaignId, ReferralConfigInput $input): CampaignReferralConfig {
		$input->validate();

		$this->db->beginTransaction();

		try {
			$campaign = $this->campaignMapper->findByIdForUpdate($campaignId);
			if ($campaign === null) {
				throw new CampaignNotFoundException('Campaign not found');
			}
			if ($campaign->getPurpose() === CampaignPurpose::MERCHANDISING) {
				throw CampaignRuleException::purposeMismatch('A merchandising campaign does not take referral configuration');
			}
			if ($campaign->getStatusEnum() !== CampaignStatus::DRAFT) {
				throw new InvalidCampaignException('Referral configuration can only be changed while the campaign is a draft');
			}

			$config = $this->configMapper->findByCampaignId($campaignId);
			$isNew = $config === null;
			$config ??= new CampaignReferralConfig();
			$config->setCampaignId($campaignId);
			$config->setQualifyingAction($input->qualifyingAction);
			$config->setRewardProductCode($input->rewardProductCode);
			$config->setRewardUses($input->rewardUses);
			$config->setReferralTokenTtl($input->referralTokenTtl);
			$config->setAttributionWindow($input->attributionWindow);
			$config->setMaxConversionsPerInvitation($input->maxConversionsPerInvitation);
			$config->setMaxRewardsPerCampaign($input->maxRewardsPerCampaign);
			$config->setUpdatedAt(new \DateTime('now', new \DateTimeZone('UTC')));

			$saved = $isNew ? $this->configMapper->insert($config) : $this->configMapper->update($config);
			$this->db->commit();

			return $saved;
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	/**
	 * A Campaign without referral configuration simply has no referral
	 * behaviour. One that has it must still be valid at the moment it goes live.
	 *
	 * @throws InvalidCampaignException
	 */
	public function assertActivatable(int $campaignId): void {
		$config = $this->configMapper->findByCampaignId($campaignId);
		if ($config !== null) {
			ReferralConfigInput::fromEntity($config)->validate();
		}
	}
}
