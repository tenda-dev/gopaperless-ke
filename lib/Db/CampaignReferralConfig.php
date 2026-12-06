<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCA\Libresign\Enum\ProductCode;
use OCA\Libresign\Enum\Referral\ReferralBeneficiary;
use OCA\Libresign\Enum\Referral\ReferralQualifyingAction;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Referral behaviour of one Campaign (gopaperless_campaign_referral_config),
 * kept apart from the Campaign so that Campaigns without referrals carry no
 * referral state. The row is 1:1 with its Campaign and editable only while
 * the Campaign is a draft; invitations, interactions and rewards snapshot
 * what they need from it when they are created.
 *
 * `referralTokenTtl` (how long a link can start new interactions) and
 * `attributionWindow` (how long an established interaction stays eligible)
 * are independent clocks, both in seconds.
 *
 * @method void setCampaignId(int $campaignId)
 * @method int getCampaignId()
 *
 * @method void setQualifyingAction(string $qualifyingAction)
 * @method string getQualifyingAction()
 *
 * @method void setMatchMode(string $matchMode)
 * @method string getMatchMode()
 *
 * @method void setActionParams(?string $actionParams)
 * @method ?string getActionParams()
 *
 * @method void setBeneficiary(string $beneficiary)
 * @method string getBeneficiary()
 *
 * @method void setRewardProductCode(string $rewardProductCode)
 * @method string getRewardProductCode()
 *
 * @method void setRewardUses(int $rewardUses)
 * @method int getRewardUses()
 *
 * @method void setReferralTokenTtl(int $referralTokenTtl)
 * @method int getReferralTokenTtl()
 *
 * @method void setAttributionWindow(int $attributionWindow)
 * @method int getAttributionWindow()
 *
 * @method void setMaxConversionsPerInvitation(?int $max)
 * @method ?int getMaxConversionsPerInvitation()
 *
 * @method void setMaxRewardsPerCampaign(?int $max)
 * @method ?int getMaxRewardsPerCampaign()
 *
 * @method void setCreatedAt(\DateTime|string $createdAt)
 * @method \DateTime getCreatedAt()
 *
 * @method void setUpdatedAt(\DateTime|string $updatedAt)
 * @method \DateTime getUpdatedAt()
 */
class CampaignReferralConfig extends Entity {
	/** Any one qualifying action is enough; the only supported mode. */
	public const MATCH_MODE_ANY = 'ANY';

	public const DEFAULT_WINDOW_SECONDS = 2592000;

	protected int $campaignId = 0;
	protected string $qualifyingAction = '';
	protected string $matchMode = self::MATCH_MODE_ANY;
	protected ?string $actionParams = null;
	protected string $beneficiary = ReferralBeneficiary::INVITER->value;
	protected string $rewardProductCode = '';
	protected int $rewardUses = 0;
	protected int $referralTokenTtl = self::DEFAULT_WINDOW_SECONDS;
	protected int $attributionWindow = self::DEFAULT_WINDOW_SECONDS;
	protected ?int $maxConversionsPerInvitation = null;
	protected ?int $maxRewardsPerCampaign = null;
	protected ?\DateTime $createdAt = null;
	protected ?\DateTime $updatedAt = null;

	public function __construct() {
		$this->addType('campaignId', Types::INTEGER);
		$this->addType('qualifyingAction', Types::STRING);
		$this->addType('matchMode', Types::STRING);
		$this->addType('actionParams', Types::STRING);
		$this->addType('beneficiary', Types::STRING);
		$this->addType('rewardProductCode', Types::STRING);
		$this->addType('rewardUses', Types::INTEGER);
		$this->addType('referralTokenTtl', Types::INTEGER);
		$this->addType('attributionWindow', Types::INTEGER);
		$this->addType('maxConversionsPerInvitation', Types::INTEGER);
		$this->addType('maxRewardsPerCampaign', Types::INTEGER);
		$this->addType('createdAt', Types::DATETIME);
		$this->addType('updatedAt', Types::DATETIME);

		// Setters mark the fields as updated; the NOT NULL columns with a
		// database default are inserted explicitly so reads never depend on it.
		$now = new \DateTime('now', new \DateTimeZone('UTC'));
		$this->setMatchMode(self::MATCH_MODE_ANY);
		$this->setBeneficiary(ReferralBeneficiary::INVITER->value);
		$this->setReferralTokenTtl(self::DEFAULT_WINDOW_SECONDS);
		$this->setAttributionWindow(self::DEFAULT_WINDOW_SECONDS);
		$this->setCreatedAt($now);
		$this->setUpdatedAt(clone $now);
	}

	public function getQualifyingActionEnum(): ReferralQualifyingAction {
		return ReferralQualifyingAction::from($this->qualifyingAction);
	}

	public function getRewardProductCodeEnum(): ProductCode {
		return ProductCode::from($this->rewardProductCode);
	}
}
