<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCA\Libresign\Enum\Reward\RewardStatus;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Ledger of promotional rewards (gopaperless_campaign_rewards): one row per
 * (conversion, beneficiary), which is the idempotency anchor of issuance.
 * `productCode` and `uses` snapshot the Campaign configuration when the reward
 * is claimed, so later configuration changes never alter an existing reward.
 * This is not a payment ledger; no Payment is ever created for a reward.
 *
 * @method void setCampaignId(int $campaignId)
 * @method int getCampaignId()
 *
 * @method void setConversionId(int $conversionId)
 * @method int getConversionId()
 *
 * @method void setBeneficiary(string $beneficiary)
 * @method string getBeneficiary()
 *
 * @method void setBeneficiaryUserId(string $userId)
 * @method string getBeneficiaryUserId()
 *
 * @method void setProductCode(string $productCode)
 * @method string getProductCode()
 *
 * @method void setUses(int $uses)
 * @method int getUses()
 *
 * @method void setEntitlementId(?int $entitlementId)
 * @method ?int getEntitlementId()
 *
 * @method void setStatus(string $status)
 * @method string getStatus()
 *
 * @method void setGrantedAt(\DateTime|string|null $grantedAt)
 * @method ?\DateTime getGrantedAt()
 *
 * @method void setReason(?string $reason)
 * @method ?string getReason()
 *
 * @method void setReference(?string $reference)
 * @method ?string getReference()
 *
 * @method void setCreatedAt(\DateTime|string $createdAt)
 * @method \DateTime getCreatedAt()
 */
class CampaignReward extends Entity {
	protected int $campaignId = 0;
	protected int $conversionId = 0;
	protected string $beneficiary = '';
	protected string $beneficiaryUserId = '';
	protected string $productCode = '';
	protected int $uses = 0;
	protected ?int $entitlementId = null;
	protected string $status = RewardStatus::CLAIMED->value;
	protected ?\DateTime $grantedAt = null;
	protected ?string $reason = null;
	protected ?string $reference = null;
	protected ?\DateTime $createdAt = null;

	public function __construct() {
		$this->addType('campaignId', Types::INTEGER);
		$this->addType('conversionId', Types::INTEGER);
		$this->addType('beneficiary', Types::STRING);
		$this->addType('beneficiaryUserId', Types::STRING);
		$this->addType('productCode', Types::STRING);
		$this->addType('uses', Types::INTEGER);
		$this->addType('entitlementId', Types::INTEGER);
		$this->addType('status', Types::STRING);
		$this->addType('grantedAt', Types::DATETIME);
		$this->addType('reason', Types::STRING);
		$this->addType('reference', Types::STRING);
		$this->addType('createdAt', Types::DATETIME);

		$this->setStatus(RewardStatus::CLAIMED->value);
		$this->setCreatedAt(new \DateTime('now', new \DateTimeZone('UTC')));
	}

	public function getStatusEnum(): RewardStatus {
		return RewardStatus::from($this->status);
	}

	public function setStatusEnum(RewardStatus $status): void {
		$this->setStatus($status->value);
	}
}
