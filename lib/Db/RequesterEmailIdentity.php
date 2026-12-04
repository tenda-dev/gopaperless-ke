<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Db;

use OCP\AppFramework\Db\Entity;

/**
 * @method void setUserId(string $userId)
 * @method string getUserId()
 * @method void setEmail(string $email)
 * @method string getEmail()
 * @method void setNormalizedEmail(string $normalizedEmail)
 * @method string getNormalizedEmail()
 * @method void setIdentityType(string $identityType)
 * @method string getIdentityType()
 * @method void setSource(string $source)
 * @method string getSource()
 * @method void setLastVerifiedAt(?\DateTime $date)
 * @method ?\DateTime getLastVerifiedAt()
 * @method void setInvalidateAt(?\DateTime $date)
 * @method ?\DateTime getInvalidateAt()
 * @method void setCreatedAt(\DateTime $date)
 * @method \DateTime getCreatedAt()
 * @method void setUpdatedAt(\DateTime $date)
 * @method \DateTime getUpdatedAt()
 */
class RequesterEmailIdentity extends Entity {
	protected string $userId = '';
	protected string $email = '';
	protected string $normalizedEmail = '';
	protected string $identityType = 'ASSOCIATED';
	protected string $source = 'Securysign';
	protected ?\DateTime $lastVerifiedAt = null;
	protected ?\DateTime $invalidateAt = null;
	protected ?\DateTime $createdAt = null;
	protected ?\DateTime $updatedAt = null;

	public function __construct() {
		$this->addType('id', 'integer');
		$this->addType('userId', 'string');
		$this->addType('email', 'string');
		$this->addType('normalizedEmail', 'string');
		$this->addType('identityType', 'string');
		$this->addType('source', 'string');
		$this->addType('lastVerifiedAt', 'datetime');
		$this->addType('invalidateAt', 'datetime');
		$this->addType('createdAt', 'datetime');
		$this->addType('updatedAt', 'datetime');
	}

	public function isActive(): bool {
		return $this->getInvalidateAt() === null;
	}
}
