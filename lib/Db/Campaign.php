<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCA\Libresign\Enum\Campaign\CampaignPurpose;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Enum\Campaign\CanonicalCampaign;
use OCP\AppFramework\Db\Entity;
use OCP\DB\Types;

/**
 * Commercial grouping that is activated, and eventually retired, as one unit
 * (gopaperless_campaigns). It carries no pricing: Offers keep their own terms
 * and are linked through the campaign-offer association.
 *
 * `uuid` is the stable public handle; `code` the stable administrator-facing
 * identity.
 *
 * @method void setUuid(string $uuid)
 * @method string getUuid()
 *
 * @method void setCode(string $code)
 * @method string getCode()
 *
 * @method void setCodeUniqueKey(?string $codeUniqueKey)
 * @method ?string getCodeUniqueKey()
 *
 * @method void setName(string $name)
 * @method string getName()
 *
 * @method void setStatus(string $status)
 * @method string getStatus()
 *
 * @method void setStartsAt(\DateTime|string|null $startsAt)
 * @method ?\DateTime getStartsAt()
 *
 * @method void setEndsAt(\DateTime|string|null $endsAt)
 * @method ?\DateTime getEndsAt()
 *
 * @method void setCreatedBy(string $createdBy)
 * @method string getCreatedBy()
 *
 * @method void setCreatedAt(\DateTime|string $createdAt)
 * @method \DateTime getCreatedAt()
 *
 * @method void setUpdatedAt(\DateTime|string $updatedAt)
 * @method \DateTime getUpdatedAt()
 */
class Campaign extends Entity {
	protected string $uuid = '';
	protected string $code = '';
	protected ?string $codeUniqueKey = null;
	protected string $name = '';
	protected string $status = CampaignStatus::DRAFT->value;
	protected ?\DateTime $startsAt = null;
	protected ?\DateTime $endsAt = null;
	protected string $createdBy = '';
	protected ?\DateTime $createdAt = null;
	protected ?\DateTime $updatedAt = null;

	public function __construct() {
		$this->addType('uuid', Types::STRING);
		$this->addType('code', Types::STRING);
		$this->addType('codeUniqueKey', Types::STRING);
		$this->addType('name', Types::STRING);
		$this->addType('status', Types::STRING);
		$this->addType('startsAt', Types::DATETIME);
		$this->addType('endsAt', Types::DATETIME);
		$this->addType('createdBy', Types::STRING);
		$this->addType('createdAt', Types::DATETIME);
		$this->addType('updatedAt', Types::DATETIME);

		// Assigned through setters: only fields marked as updated are inserted,
		// and both columns are NOT NULL without a database default.
		$now = new \DateTime('now', new \DateTimeZone('UTC'));
		$this->setCreatedAt($now);
		$this->setUpdatedAt(clone $now);
	}

	public function getCanonical(): ?CanonicalCampaign {
		return CanonicalCampaign::fromCode($this->code);
	}

	/**
	 * Derived from the immutable code; never stored.
	 */
	public function getPurpose(): CampaignPurpose {
		return CanonicalCampaign::purposeOf($this->code);
	}

	/**
	 * The value the database keeps unique (gp_campaign_code_unique_key). While a
	 * Campaign is draft or active it is the code, so two such Campaigns cannot
	 * share one. A retired canonical Campaign releases it (NULL) so a
	 * replacement can be created; a retired custom Campaign keeps it, so custom
	 * codes stay unique for good.
	 */
	public function syncCodeUniqueKey(): void {
		$releases = $this->getStatusEnum() === CampaignStatus::RETIRED && $this->getCanonical() !== null;
		$this->setCodeUniqueKey($releases ? null : $this->code);
	}

	public function getStatusEnum(): CampaignStatus {
		return CampaignStatus::from($this->status);
	}

	public function setStatusEnum(CampaignStatus $status): void {
		$this->setStatus($status->value);
	}

	/**
	 * Whether new activity may be attributed to the Campaign at $at: it must be
	 * active and inside its optional window.
	 */
	public function acceptsActivityAt(\DateTimeInterface $at): bool {
		if ($this->getStatusEnum() !== CampaignStatus::ACTIVE) {
			return false;
		}
		if ($this->startsAt !== null && $at < $this->startsAt) {
			return false;
		}

		return $this->endsAt === null || $at < $this->endsAt;
	}

	/**
	 * Structural validation only; mappers do not call this.
	 */
	public function validate(): void {
		if (!preg_match('/^[A-Za-z0-9][A-Za-z0-9_-]{0,63}$/', $this->code)) {
			throw new \InvalidArgumentException('Campaign code must be 1 to 64 letters, digits, underscores or hyphens');
		}
		$name = trim($this->name);
		if ($name === '' || mb_strlen($name) > 255) {
			throw new \InvalidArgumentException('Campaign name must be 1 to 255 characters');
		}
		if ($this->uuid === '') {
			throw new \InvalidArgumentException('Campaign uuid is required');
		}
		if ($this->createdBy === '' || strlen($this->createdBy) > 64) {
			throw new \InvalidArgumentException('Campaign creator is required');
		}
		if (CampaignStatus::tryFrom($this->status) === null) {
			throw new \InvalidArgumentException('Campaign status is invalid');
		}
		if ($this->startsAt !== null && $this->endsAt !== null && $this->endsAt <= $this->startsAt) {
			throw new \InvalidArgumentException('Campaign endsAt must be after startsAt');
		}
	}
}
