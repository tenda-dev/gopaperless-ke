<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCA\Libresign\Enum\Offer\OfferClassification;
use OCA\Libresign\Enum\Offer\OfferStatus;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Stable identity and availability of a purchasable proposition
 * (gopaperless_offers). Commercial terms live on OfferVersion;
 * currentVersionId is the only expression of which version is on offer.
 *
 * The `type` column is exposed as `classification` so it cannot be confused
 * with OfferVersion's quantity model.
 *
 * @method void setCode(string $code)
 * @method string getCode()
 *
 * @method void setClassification(string $classification)
 * @method string getClassification()
 *
 * @method void setProductCode(string $productCode)
 * @method string getProductCode()
 *
 * @method void setStatus(string $status)
 * @method string getStatus()
 *
 * @method void setCurrentVersionId(?int $currentVersionId)
 * @method ?int getCurrentVersionId()
 *
 * @method void setStartsAt(\DateTime|string|null $startsAt)
 * @method ?\DateTime getStartsAt()
 *
 * @method void setEndsAt(\DateTime|string|null $endsAt)
 * @method ?\DateTime getEndsAt()
 *
 * @method void setCreatedAt(\DateTime|string $createdAt)
 * @method \DateTime getCreatedAt()
 *
 * @method void setUpdatedAt(\DateTime|string $updatedAt)
 * @method \DateTime getUpdatedAt()
 */
class Offer extends Entity {
	protected string $code = '';
	protected string $classification = '';
	protected string $productCode = '';
	protected string $status = OfferStatus::DRAFT->value;
	protected ?int $currentVersionId = null;
	protected ?\DateTime $startsAt = null;
	protected ?\DateTime $endsAt = null;
	protected ?\DateTime $createdAt = null;
	protected ?\DateTime $updatedAt = null;

	public function __construct() {
		$this->addType('code', Types::STRING);
		$this->addType('classification', Types::STRING);
		$this->addType('productCode', Types::STRING);
		$this->addType('status', Types::STRING);
		$this->addType('currentVersionId', Types::INTEGER);
		$this->addType('startsAt', Types::DATETIME);
		$this->addType('endsAt', Types::DATETIME);
		$this->addType('createdAt', Types::DATETIME);
		$this->addType('updatedAt', Types::DATETIME);

		// Assigned through setters: only fields marked as updated are inserted,
		// and both columns are NOT NULL without a database default.
		$now = new \DateTime('now', new \DateTimeZone('UTC'));
		$this->setCreatedAt($now);
		$this->setUpdatedAt(clone $now);
	}

	#[\Override]
	public function columnToProperty(string $columnName) {
		return $columnName === 'type' ? 'classification' : parent::columnToProperty($columnName);
	}

	#[\Override]
	public function propertyToColumn(string $property): string {
		return $property === 'classification' ? 'type' : parent::propertyToColumn($property);
	}

	public function getClassificationEnum(): OfferClassification {
		return OfferClassification::from($this->classification);
	}

	public function setClassificationEnum(OfferClassification $classification): void {
		$this->setClassification($classification->value);
	}

	public function getStatusEnum(): OfferStatus {
		return OfferStatus::from($this->status);
	}

	public function setStatusEnum(OfferStatus $status): void {
		$this->setStatus($status->value);
	}

	/**
	 * Structural validation only; mappers do not call this.
	 */
	public function validate(): void {
		if ($this->code === '' || strlen($this->code) > 64) {
			throw new \InvalidArgumentException('Offer code must be 1 to 64 characters');
		}
		if (OfferClassification::tryFrom($this->classification) === null) {
			throw new \InvalidArgumentException('Offer classification is invalid');
		}
		if ($this->productCode === '') {
			throw new \InvalidArgumentException('Offer productCode is required');
		}
		if (OfferStatus::tryFrom($this->status) === null) {
			throw new \InvalidArgumentException('Offer status is invalid');
		}
		if ($this->startsAt !== null && $this->endsAt !== null && $this->endsAt <= $this->startsAt) {
			throw new \InvalidArgumentException('Offer endsAt must be after startsAt');
		}
	}
}
