<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCA\Libresign\Enum\Offer\OfferType;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Immutable published commercial terms (gopaperless_offer_versions). Setters
 * exist to build a row before insert; OfferVersionMapper refuses later writes.
 *
 * There is deliberately no activation state here: Offer::currentVersionId
 * identifies the current version.
 *
 * The `offer_type` column is exposed as `quantityModel` so it cannot be
 * confused with Offer's classification. Money is in integer minor units.
 *
 * @method void setOfferId(int $offerId)
 * @method int getOfferId()
 *
 * @method void setVersion(int $version)
 * @method int getVersion()
 *
 * @method void setQuantityModel(string $quantityModel)
 * @method string getQuantityModel()
 *
 * @method void setMinQuantity(int $minQuantity)
 * @method int getMinQuantity()
 *
 * @method void setMaxQuantity(int $maxQuantity)
 * @method int getMaxQuantity()
 *
 * @method void setQuantityStep(int $quantityStep)
 * @method int getQuantityStep()
 *
 * @method void setUnitAmount(int $unitAmount)
 * @method int getUnitAmount()
 *
 * @method void setCurrency(string $currency)
 * @method string getCurrency()
 *
 * @method void setPricingRule(string $pricingRule)
 * @method string getPricingRule()
 *
 * @method void setProductUsesPerUnit(int $productUsesPerUnit)
 * @method int getProductUsesPerUnit()
 *
 * @method void setBaseAmount(?int $baseAmount)
 * @method ?int getBaseAmount()
 *
 * @method void setDiscountAmount(?int $discountAmount)
 * @method ?int getDiscountAmount()
 *
 * @method void setPublishedAt(\DateTime|string $publishedAt)
 * @method \DateTime getPublishedAt()
 */
class OfferVersion extends Entity {
	protected int $offerId = 0;
	protected int $version = 0;
	protected string $quantityModel = '';
	protected int $minQuantity = 0;
	protected int $maxQuantity = 0;
	protected int $quantityStep = 1;
	protected int $unitAmount = 0;
	protected string $currency = '';
	protected string $pricingRule = '';
	protected int $productUsesPerUnit = 0;
	protected ?int $baseAmount = null;
	protected ?int $discountAmount = null;
	protected ?\DateTime $publishedAt = null;

	public function __construct() {
		$this->addType('offerId', Types::INTEGER);
		$this->addType('version', Types::INTEGER);
		$this->addType('quantityModel', Types::STRING);
		$this->addType('minQuantity', Types::INTEGER);
		$this->addType('maxQuantity', Types::INTEGER);
		$this->addType('quantityStep', Types::INTEGER);
		// bigint columns hydrate as int, matching gopaperless_payments money.
		$this->addType('unitAmount', Types::INTEGER);
		$this->addType('currency', Types::STRING);
		$this->addType('pricingRule', Types::STRING);
		$this->addType('productUsesPerUnit', Types::INTEGER);
		$this->addType('baseAmount', Types::INTEGER);
		$this->addType('discountAmount', Types::INTEGER);
		$this->addType('publishedAt', Types::DATETIME);

		$this->setPublishedAt(new \DateTime('now', new \DateTimeZone('UTC')));
	}

	#[\Override]
	public function columnToProperty(string $columnName) {
		return $columnName === 'offer_type' ? 'quantityModel' : parent::columnToProperty($columnName);
	}

	#[\Override]
	public function propertyToColumn(string $property): string {
		return $property === 'quantityModel' ? 'offer_type' : parent::propertyToColumn($property);
	}

	public function getQuantityModelEnum(): OfferType {
		return OfferType::from($this->quantityModel);
	}

	public function setQuantityModelEnum(OfferType $quantityModel): void {
		$this->setQuantityModel($quantityModel->value);
	}

	/**
	 * Structural validation only; mappers do not call this. Rules that depend on
	 * the quantity model or the pricing rule are publication concerns.
	 */
	public function validate(): void {
		if ($this->offerId <= 0) {
			throw new \InvalidArgumentException('OfferVersion offerId is required');
		}
		if ($this->version <= 0) {
			throw new \InvalidArgumentException('OfferVersion version must be positive');
		}
		if (OfferType::tryFrom($this->quantityModel) === null) {
			throw new \InvalidArgumentException('OfferVersion quantity model is invalid');
		}
		if ($this->minQuantity <= 0 || $this->maxQuantity < $this->minQuantity) {
			throw new \InvalidArgumentException('OfferVersion quantity bounds are invalid');
		}
		if ($this->quantityStep <= 0) {
			throw new \InvalidArgumentException('OfferVersion quantityStep must be positive');
		}
		if ($this->unitAmount <= 0) {
			throw new \InvalidArgumentException('OfferVersion unitAmount must be positive');
		}
		if (strlen($this->currency) !== 3) {
			throw new \InvalidArgumentException('OfferVersion currency must be a 3-letter code');
		}
		if ($this->pricingRule === '') {
			throw new \InvalidArgumentException('OfferVersion pricingRule is required');
		}
		if ($this->productUsesPerUnit <= 0) {
			throw new \InvalidArgumentException('OfferVersion productUsesPerUnit must be positive');
		}
		if (($this->baseAmount !== null && $this->baseAmount < 0)
			|| ($this->discountAmount !== null && $this->discountAmount < 0)) {
			throw new \InvalidArgumentException('OfferVersion amounts cannot be negative');
		}
	}
}
