<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCA\Libresign\Enum\Referral\InvitationStatus;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * A referral link issued by an authenticated user for one Campaign
 * (gopaperless_referral_invitations). Only the SHA-256 digest of the token is
 * stored, so reading the database cannot reconstruct a working link.
 *
 * An emailed invitation also carries `recipientEmail` (normalized; unique per
 * Campaign, so one recipient has one invitation whoever invites them),
 * `tokenCiphertext` (the raw token encrypted with ICrypto, only so the same
 * link can be sent again; the hash stays authoritative) and
 * `mailSendClaimedAt` (the send lease/cooldown claim, see the mapper). A
 * link-only invitation leaves all three NULL.
 *
 * `tokenExpiresAt` is fixed from the Campaign configuration when the
 * invitation is created. It decides only whether the link can start new
 * interactions; an interaction already established is governed by its own
 * attribution deadline.
 *
 * @method void setCampaignId(int $campaignId)
 * @method int getCampaignId()
 *
 * @method void setInviterUserId(string $inviterUserId)
 * @method string getInviterUserId()
 *
 * @method void setTokenHash(string $tokenHash)
 * @method string getTokenHash()
 *
 * @method void setTokenExpiresAt(\DateTime|string $tokenExpiresAt)
 * @method \DateTime getTokenExpiresAt()
 *
 * @method void setStatus(string $status)
 * @method string getStatus()
 *
 * @method void setMailHandoffAt(\DateTime|string|null $mailHandoffAt)
 * @method ?\DateTime getMailHandoffAt()
 *
 * @method void setRecipientEmail(?string $recipientEmail)
 * @method ?string getRecipientEmail()
 *
 * @method void setMailSendClaimedAt(\DateTime|string|null $mailSendClaimedAt)
 * @method ?\DateTime getMailSendClaimedAt()
 *
 * @method void setTokenCiphertext(?string $tokenCiphertext)
 * @method ?string getTokenCiphertext()
 *
 * @method void setCreatedAt(\DateTime|string $createdAt)
 * @method \DateTime getCreatedAt()
 */
class ReferralInvitation extends Entity {
	protected int $campaignId = 0;
	protected string $inviterUserId = '';
	protected string $tokenHash = '';
	protected ?\DateTime $tokenExpiresAt = null;
	protected string $status = InvitationStatus::ACTIVE->value;
	protected ?\DateTime $mailHandoffAt = null;
	protected ?string $recipientEmail = null;
	protected ?\DateTime $mailSendClaimedAt = null;
	protected ?string $tokenCiphertext = null;
	protected ?\DateTime $createdAt = null;

	public function __construct() {
		$this->addType('campaignId', Types::INTEGER);
		$this->addType('inviterUserId', Types::STRING);
		$this->addType('tokenHash', Types::STRING);
		$this->addType('tokenExpiresAt', Types::DATETIME);
		$this->addType('status', Types::STRING);
		$this->addType('mailHandoffAt', Types::DATETIME);
		$this->addType('recipientEmail', Types::STRING);
		$this->addType('mailSendClaimedAt', Types::DATETIME);
		$this->addType('tokenCiphertext', Types::STRING);
		$this->addType('createdAt', Types::DATETIME);

		$this->setStatus(InvitationStatus::ACTIVE->value);
		$this->setCreatedAt(new \DateTime('now', new \DateTimeZone('UTC')));
	}

	public function getStatusEnum(): InvitationStatus {
		return InvitationStatus::from($this->status);
	}

	public function setStatusEnum(InvitationStatus $status): void {
		$this->setStatus($status->value);
	}

	/**
	 * Whether the link may start a new interaction at $at.
	 */
	public function isUsableAt(\DateTimeInterface $at): bool {
		return $this->getStatusEnum() === InvitationStatus::ACTIVE
			&& $this->tokenExpiresAt !== null
			&& $at < $this->tokenExpiresAt;
	}
}
