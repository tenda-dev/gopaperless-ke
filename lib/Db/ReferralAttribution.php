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
 * Which invitation an account arrived through, in a Campaign that rewards the
 * inviter's own hand-off (gopaperless_referral_attributions). Independent of
 * reward conversions on purpose: a conversion row for the invitation would be
 * read by hand-off recovery as "hand-off processed". Immutable; first wins per
 * (campaign, account).
 *
 * `interactionId` is set when the cookie path attributed the account and NULL
 * when the invited email did.
 *
 * @method void setCampaignId(int $campaignId)
 * @method int getCampaignId()
 *
 * @method void setInvitationId(int $invitationId)
 * @method int getInvitationId()
 *
 * @method void setInvitedUserId(string $invitedUserId)
 * @method string getInvitedUserId()
 *
 * @method void setInteractionId(?string $interactionId)
 * @method ?string getInteractionId()
 *
 * @method void setCreatedAt(\DateTime|string $createdAt)
 * @method \DateTime getCreatedAt()
 */
class ReferralAttribution extends Entity {
	protected int $campaignId = 0;
	protected int $invitationId = 0;
	protected string $invitedUserId = '';
	protected ?string $interactionId = null;
	protected ?\DateTime $createdAt = null;

	public function __construct() {
		$this->addType('campaignId', Types::INTEGER);
		$this->addType('invitationId', Types::INTEGER);
		$this->addType('invitedUserId', Types::STRING);
		$this->addType('interactionId', Types::STRING);
		$this->addType('createdAt', Types::DATETIME);
		$this->setCreatedAt(new \DateTime('now', new \DateTimeZone('UTC')));
	}
}
