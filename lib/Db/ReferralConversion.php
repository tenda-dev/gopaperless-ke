<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCA\Libresign\Enum\Referral\ConversionStatus;
use OCA\Libresign\Enum\Referral\ReferralQualifyingAction;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Record that a referral satisfied its Campaign's qualifying action
 * (gopaperless_referral_conversions). Anonymous (click) conversions carry an
 * interaction and no invited user; account-based ones carry the invited user.
 *
 * `conversionKey` is the conversion's deterministic identity and the
 * deduplication anchor; see ReferralConversionKey for how it is derived.
 *
 * @method void setCampaignId(int $campaignId)
 * @method int getCampaignId()
 *
 * @method void setInvitationId(int $invitationId)
 * @method int getInvitationId()
 *
 * @method void setInteractionId(?string $interactionId)
 * @method ?string getInteractionId()
 *
 * @method void setInvitedUserId(?string $invitedUserId)
 * @method ?string getInvitedUserId()
 *
 * @method void setQualifyingAction(string $qualifyingAction)
 * @method string getQualifyingAction()
 *
 * @method void setConversionKey(string $conversionKey)
 * @method string getConversionKey()
 *
 * @method void setStatus(string $status)
 * @method string getStatus()
 *
 * @method void setQualifiedAt(\DateTime|string|null $qualifiedAt)
 * @method ?\DateTime getQualifiedAt()
 *
 * @method void setCreatedAt(\DateTime|string $createdAt)
 * @method \DateTime getCreatedAt()
 */
class ReferralConversion extends Entity {
	protected int $campaignId = 0;
	protected int $invitationId = 0;
	protected ?string $interactionId = null;
	protected ?string $invitedUserId = null;
	protected string $qualifyingAction = '';
	protected string $conversionKey = '';
	protected string $status = ConversionStatus::PENDING->value;
	protected ?\DateTime $qualifiedAt = null;
	protected ?\DateTime $createdAt = null;

	public function __construct() {
		$this->addType('campaignId', Types::INTEGER);
		$this->addType('invitationId', Types::INTEGER);
		$this->addType('interactionId', Types::STRING);
		$this->addType('invitedUserId', Types::STRING);
		$this->addType('qualifyingAction', Types::STRING);
		$this->addType('conversionKey', Types::STRING);
		$this->addType('status', Types::STRING);
		$this->addType('qualifiedAt', Types::DATETIME);
		$this->addType('createdAt', Types::DATETIME);

		$this->setStatus(ConversionStatus::PENDING->value);
		$this->setCreatedAt(new \DateTime('now', new \DateTimeZone('UTC')));
	}

	public function getStatusEnum(): ConversionStatus {
		return ConversionStatus::from($this->status);
	}

	public function setStatusEnum(ConversionStatus $status): void {
		$this->setStatus($status->value);
	}

	public function getQualifyingActionEnum(): ReferralQualifyingAction {
		return ReferralQualifyingAction::from($this->qualifyingAction);
	}
}
