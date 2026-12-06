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
 * An Offer promoted by a Campaign (gopaperless_campaign_offers). The
 * association says "promoted by", never "granted as a reward". It is
 * deactivated rather than deleted so the history of what a Campaign promoted
 * is kept; `offerCode` is a denormalised copy for display.
 *
 * @method void setCampaignId(int $campaignId)
 * @method int getCampaignId()
 *
 * @method void setOfferId(int $offerId)
 * @method int getOfferId()
 *
 * @method void setOfferCode(string $offerCode)
 * @method string getOfferCode()
 *
 * @method void setActive(bool $active)
 * @method bool getActive()
 *
 * @method void setSort(int $sort)
 * @method int getSort()
 *
 * @method void setCreatedAt(\DateTime|string $createdAt)
 * @method \DateTime getCreatedAt()
 */
class CampaignOffer extends Entity {
	protected int $campaignId = 0;
	protected int $offerId = 0;
	protected string $offerCode = '';
	protected bool $active = true;
	protected int $sort = 0;
	protected ?\DateTime $createdAt = null;

	public function __construct() {
		$this->addType('campaignId', Types::INTEGER);
		$this->addType('offerId', Types::INTEGER);
		$this->addType('offerCode', Types::STRING);
		$this->addType('active', Types::BOOLEAN);
		$this->addType('sort', Types::INTEGER);
		$this->addType('createdAt', Types::DATETIME);

		$this->setActive(true);
		$this->setSort(0);
		$this->setCreatedAt(new \DateTime('now', new \DateTimeZone('UTC')));
	}
}
