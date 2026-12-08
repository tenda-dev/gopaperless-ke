<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Campaign;

use OCA\Libresign\Db\Campaign;
use OCA\Libresign\Db\CampaignReferralConfig;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCP\DB\Exception;

/**
 * Fixtures shared by the Campaign, reward and referral tests.
 */
trait CampaignFixtures {
	protected function campaign(CampaignStatus $status = CampaignStatus::ACTIVE, int $id = 5): Campaign {
		$campaign = new Campaign();
		$campaign->setId($id);
		$campaign->setUuid('11111111-1111-4111-8111-111111111111');
		$campaign->setCode('LAUNCH');
		$campaign->setName('Launch');
		$campaign->setCreatedBy('admin');
		$campaign->setStatusEnum($status);

		return $campaign;
	}

	protected function referralConfig(
		string $action = 'FIRST_SIGNATURE',
		?int $maxPerInvitation = null,
		?int $maxPerCampaign = null,
		int $campaignId = 5,
	): CampaignReferralConfig {
		$config = new CampaignReferralConfig();
		$config->setCampaignId($campaignId);
		$config->setQualifyingAction($action);
		$config->setRewardProductCode('SIGN_DOCUMENT');
		$config->setRewardUses(3);
		$config->setReferralTokenTtl(2592000);
		$config->setAttributionWindow(2592000);
		$config->setMaxConversionsPerInvitation($maxPerInvitation);
		$config->setMaxRewardsPerCampaign($maxPerCampaign);

		return $config;
	}

	protected function uniqueConstraintViolation(): Exception {
		return new class('duplicate key') extends Exception {
			#[\Override]
			public function getReason(): ?int {
				return self::REASON_UNIQUE_CONSTRAINT_VIOLATION;
			}
		};
	}
}
