<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Pricing;

use OCA\Libresign\Db\Offer;
use OCA\Libresign\Db\OfferVersion;
use OCA\Libresign\Enum\Offer\OfferStatus;
use OCA\Libresign\Enum\Offer\OfferType;

/**
 * A published, active Offer: PACK_50, 50 credits at KES 80 each, 10% off.
 */
trait OfferFixtures {
	protected function activeOffer(int $currentVersionId = 101): Offer {
		$offer = new Offer();
		$offer->setId(7);
		$offer->setCode('PACK_50');
		$offer->setProductCode('SIGN_CREDIT');
		$offer->setStatusEnum(OfferStatus::ACTIVE);
		$offer->setCurrentVersionId($currentVersionId);
		return $offer;
	}

	protected function fixedVersion(int $id = 101, int $version = 1, string $rule = '{"type":"percent","percentBps":1000}'): OfferVersion {
		$v = new OfferVersion();
		$v->setId($id);
		$v->setOfferId(7);
		$v->setVersion($version);
		$v->setQuantityModelEnum(OfferType::FIXED);
		$v->setMinQuantity(50);
		$v->setMaxQuantity(50);
		$v->setQuantityStep(1);
		$v->setUnitAmount(8000);
		$v->setCurrency('KES');
		$v->setPricingRule($rule);
		$v->setProductUsesPerUnit(3);
		$v->setBaseAmount(400000);
		$v->setDiscountAmount(40000);
		return $v;
	}

	protected function flexibleVersion(int $id = 102): OfferVersion {
		$v = $this->fixedVersion($id);
		$v->setQuantityModelEnum(OfferType::FLEXIBLE);
		$v->setMinQuantity(5);
		$v->setMaxQuantity(100);
		$v->setQuantityStep(5);
		$v->setPricingRule('{"type":"none"}');
		$v->setBaseAmount(null);
		$v->setDiscountAmount(null);
		return $v;
	}
}
