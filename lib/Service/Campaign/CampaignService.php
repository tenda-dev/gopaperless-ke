<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Campaign;

use OCA\Libresign\Db\Campaign;
use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Exception\Campaign\CampaignNotFoundException;
use OCA\Libresign\Exception\Campaign\InvalidCampaignException;
use OCP\DB\Exception;
use OCP\IDBConnection;
use Ramsey\Uuid\Uuid;

/**
 * Campaign identity and lifecycle (draft, active, retired). Offers,
 * referral configuration and rewards are managed by their own services.
 *
 * Every transition runs under a lock on the Campaign row, so concurrent
 * lifecycle changes and the writers that depend on the status serialise.
 */
class CampaignService {
	public function __construct(
		private CampaignMapper $campaignMapper,
		private CampaignReferralConfigService $referralConfig,
		private IDBConnection $db,
	) {
	}

	/**
	 * @throws InvalidCampaignException
	 * @throws Exception
	 */
	public function createDraft(
		string $code,
		string $name,
		string $createdBy,
		?\DateTimeInterface $startsAt = null,
		?\DateTimeInterface $endsAt = null,
	): Campaign {
		$campaign = new Campaign();
		$campaign->setUuid(Uuid::uuid4()->toString());
		$campaign->setCode(trim($code));
		$campaign->setName(trim($name));
		$campaign->setCreatedBy($createdBy);
		if ($startsAt !== null) {
			$campaign->setStartsAt($this->toUtc($startsAt));
		}
		if ($endsAt !== null) {
			$campaign->setEndsAt($this->toUtc($endsAt));
		}
		$this->validate($campaign);

		try {
			return $this->campaignMapper->insert($campaign);
		} catch (Exception $e) {
			if ($e->getReason() === Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				throw new InvalidCampaignException('A campaign with this code already exists', 0, $e);
			}
			throw $e;
		}
	}

	/**
	 * A draft is fully editable apart from its code. Once active, only the
	 * name and the end of the window may change: the start has already been
	 * relied on by activity attributed to the Campaign. A retired Campaign is
	 * a record and cannot be edited.
	 *
	 * @throws InvalidCampaignException
	 * @throws CampaignNotFoundException
	 */
	public function update(
		int $campaignId,
		string $name,
		?\DateTimeInterface $startsAt,
		?\DateTimeInterface $endsAt,
	): Campaign {
		return $this->underLock($campaignId, function (Campaign $campaign) use ($name, $startsAt, $endsAt): Campaign {
			$status = $campaign->getStatusEnum();
			if ($status === CampaignStatus::RETIRED) {
				throw new InvalidCampaignException('A retired campaign cannot be edited');
			}

			$newStart = $startsAt === null ? null : $this->toUtc($startsAt);
			if ($status === CampaignStatus::ACTIVE && $newStart != $campaign->getStartsAt()) {
				throw new InvalidCampaignException('The start of an active campaign cannot be changed');
			}

			$campaign->setName(trim($name));
			$campaign->setStartsAt($newStart);
			$campaign->setEndsAt($endsAt === null ? null : $this->toUtc($endsAt));
			$this->validate($campaign);

			return $this->touchAndSave($campaign);
		});
	}

	/**
	 * Draft to active. Activating an already active Campaign is a no-op; a
	 * retired one can never be activated.
	 *
	 * @throws InvalidCampaignException
	 * @throws CampaignNotFoundException
	 */
	public function activate(int $campaignId): Campaign {
		return $this->underLock($campaignId, function (Campaign $campaign): Campaign {
			$status = $campaign->getStatusEnum();
			if ($status === CampaignStatus::ACTIVE) {
				return $campaign;
			}
			if ($status === CampaignStatus::RETIRED) {
				throw new InvalidCampaignException('A retired campaign cannot be activated');
			}

			$this->validate($campaign);
			$this->assertReadyToActivate($campaign);

			$campaign->setStatusEnum(CampaignStatus::ACTIVE);

			return $this->touchAndSave($campaign);
		});
	}

	/**
	 * Final. Retiring twice is a no-op. Activity already qualified before the
	 * retirement stays honourable; that is decided where it is processed.
	 *
	 * @throws CampaignNotFoundException
	 */
	public function retire(int $campaignId): Campaign {
		return $this->underLock($campaignId, function (Campaign $campaign): Campaign {
			if ($campaign->getStatusEnum() === CampaignStatus::RETIRED) {
				return $campaign;
			}
			$campaign->setStatusEnum(CampaignStatus::RETIRED);

			return $this->touchAndSave($campaign);
		});
	}

	/**
	 * Conditions a draft must meet before it can go live. A window that has
	 * already closed could never accept activity, and any referral
	 * configuration must be valid.
	 */
	private function assertReadyToActivate(Campaign $campaign): void {
		$endsAt = $campaign->getEndsAt();
		if ($endsAt !== null && $endsAt <= new \DateTime('now', new \DateTimeZone('UTC'))) {
			throw new InvalidCampaignException('The campaign window has already ended');
		}
		$this->referralConfig->assertActivatable($campaign->getId());
	}

	/**
	 * @template T
	 * @param callable(Campaign): T $work
	 * @return T
	 * @throws CampaignNotFoundException
	 */
	private function underLock(int $campaignId, callable $work): mixed {
		$this->db->beginTransaction();

		try {
			$campaign = $this->campaignMapper->findByIdForUpdate($campaignId);
			if ($campaign === null) {
				throw new CampaignNotFoundException('Campaign not found');
			}
			$result = $work($campaign);
			$this->db->commit();

			return $result;
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}

	private function touchAndSave(Campaign $campaign): Campaign {
		$campaign->setUpdatedAt(new \DateTime('now', new \DateTimeZone('UTC')));

		return $this->campaignMapper->update($campaign);
	}

	private function validate(Campaign $campaign): void {
		try {
			$campaign->validate();
		} catch (\InvalidArgumentException $e) {
			throw new InvalidCampaignException($e->getMessage(), 0, $e);
		}
	}

	// Datetime columns carry no zone, so values are normalised before storage.
	private function toUtc(\DateTimeInterface $value): \DateTime {
		return \DateTime::createFromInterface($value)->setTimezone(new \DateTimeZone('UTC'));
	}
}
