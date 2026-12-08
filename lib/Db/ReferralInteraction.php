<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * A deliberate, browser-confirmed action taken through a referral link
 * (gopaperless_referral_interactions). The visitor may be anonymous.
 *
 * `attributionExpiresAt` is fixed from the Campaign configuration when the
 * interaction is created, so it stays valid for its full window even after the
 * link's token has expired. The visitor fingerprint is a keyed digest; the raw
 * address and user agent are never stored.
 *
 * @method void setInvitationId(int $invitationId)
 * @method int getInvitationId()
 *
 * @method void setCampaignId(int $campaignId)
 * @method int getCampaignId()
 *
 * @method void setInteractionId(string $interactionId)
 * @method string getInteractionId()
 *
 * @method void setKind(string $kind)
 * @method string getKind()
 *
 * @method void setFingerprintHash(?string $fingerprintHash)
 * @method ?string getFingerprintHash()
 *
 * @method void setDedupKey(string $dedupKey)
 * @method string getDedupKey()
 *
 * @method void setAttributionExpiresAt(\DateTime|string $attributionExpiresAt)
 * @method \DateTime getAttributionExpiresAt()
 *
 * @method void setOccurredAt(\DateTime|string $occurredAt)
 * @method \DateTime getOccurredAt()
 *
 * @method void setCreatedAt(\DateTime|string $createdAt)
 * @method \DateTime getCreatedAt()
 */
class ReferralInteraction extends Entity {
	public const KIND_LINK_CLICK = 'link_click';

	protected int $invitationId = 0;
	protected int $campaignId = 0;
	protected string $interactionId = '';
	protected string $kind = self::KIND_LINK_CLICK;
	protected ?string $fingerprintHash = null;
	protected string $dedupKey = '';
	protected ?\DateTime $attributionExpiresAt = null;
	protected ?\DateTime $occurredAt = null;
	protected ?\DateTime $createdAt = null;

	public function __construct() {
		$this->addType('invitationId', Types::INTEGER);
		$this->addType('campaignId', Types::INTEGER);
		$this->addType('interactionId', Types::STRING);
		$this->addType('kind', Types::STRING);
		$this->addType('fingerprintHash', Types::STRING);
		$this->addType('dedupKey', Types::STRING);
		$this->addType('attributionExpiresAt', Types::DATETIME);
		$this->addType('occurredAt', Types::DATETIME);
		$this->addType('createdAt', Types::DATETIME);

		$now = new \DateTime('now', new \DateTimeZone('UTC'));
		$this->setKind(self::KIND_LINK_CLICK);
		$this->setOccurredAt($now);
		$this->setCreatedAt(clone $now);
	}

	public function isAttributableAt(\DateTimeInterface $at): bool {
		return $this->attributionExpiresAt !== null && $at < $this->attributionExpiresAt;
	}
}
