<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Campaign;

use OCA\Libresign\Db\Campaign;
use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Enum\Campaign\CampaignPurpose;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Enum\Campaign\CanonicalCampaign;
use OCA\Libresign\Exception\Campaign\CampaignExistsException;
use OCA\Libresign\Exception\Campaign\CampaignNotFoundException;
use OCA\Libresign\Exception\Campaign\CampaignRuleException;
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
 *
 * Code uniqueness is owned by the database through `code_unique_key`: it holds
 * the code while a Campaign is draft or active, is released (NULL) when a
 * canonical Campaign is retired, and is kept when a custom one is retired. Many
 * retired instances of a canonical code can therefore coexist, while two
 * non-retired ones cannot, however concurrent the requests.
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
	 * @throws CampaignExistsException a canonical Campaign that is not retired already holds the code
	 * @throws Exception
	 */
	public function createDraft(
		string $code,
		string $name,
		string $createdBy,
		?\DateTimeInterface $startsAt = null,
		?\DateTimeInterface $endsAt = null,
	): Campaign {
		$code = trim($code);
		if (CanonicalCampaign::imitates($code)) {
			throw CampaignRuleException::useCanonicalType($code);
		}

		$campaign = new Campaign();
		$campaign->setUuid(Uuid::uuid4()->toString());
		$campaign->setCode($code);
		$campaign->setName(trim($name));
		$campaign->setCreatedBy($createdBy);
		if ($startsAt !== null) {
			$campaign->setStartsAt($this->toUtc($startsAt));
		}
		if ($endsAt !== null) {
			$campaign->setEndsAt($this->toUtc($endsAt));
		}
		$this->validate($campaign);
		$campaign->syncCodeUniqueKey();

		$canonical = $campaign->getCanonical() !== null;
		if ($canonical) {
			// Friendly answer for the common case. Not the guarantee: two requests
			// can both get here, and the unique key below decides between them.
			$existing = $this->campaignMapper->findNonRetiredByCode($code);
			if ($existing !== null) {
				throw new CampaignExistsException($existing);
			}
		}

		try {
			return $this->campaignMapper->insert($campaign);
		} catch (Exception $e) {
			if ($e->getReason() === Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION) {
				if ($canonical) {
					throw new CampaignExistsException($this->campaignMapper->findNonRetiredByCode($code), $e);
				}
				throw new InvalidCampaignException('A campaign with this code already exists', 0, $e);
			}
			throw $e;
		}
	}

	/**
	 * Only a draft can change its window (and its name through here). An active
	 * Campaign has already had activity attributed to its window, so the window
	 * is fixed: to operate differently, retire it and create a replacement. An
	 * active Campaign can still be renamed (rename()); a retired one is a record
	 * and cannot change at all.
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
			$this->assertDraft($campaign, 'edited');

			$campaign->setName(trim($name));
			$campaign->setStartsAt($startsAt === null ? null : $this->toUtc($startsAt));
			$campaign->setEndsAt($endsAt === null ? null : $this->toUtc($endsAt));
			$this->validate($campaign);

			return $this->touchAndSave($campaign);
		});
	}

	/**
	 * The display name is presentation: it can change while the Campaign is a
	 * draft or active without touching its code, purpose, window, configuration
	 * or Offers. A retired Campaign cannot be renamed.
	 *
	 * @throws InvalidCampaignException
	 * @throws CampaignNotFoundException
	 */
	public function rename(int $campaignId, string $name): Campaign {
		return $this->underLock($campaignId, function (Campaign $campaign) use ($name): Campaign {
			if ($campaign->getStatusEnum() === CampaignStatus::RETIRED) {
				throw CampaignRuleException::retired('A retired campaign cannot be renamed');
			}

			$campaign->setName(trim($name));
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
			$blockers = $this->activationBlockers($campaign);
			if ($blockers !== []) {
				throw CampaignRuleException::activationBlocked($blockers);
			}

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
			// Same row, same transaction: a canonical Campaign releases its code in
			// the instant it stops being current; a custom one keeps it.
			$campaign->syncCodeUniqueKey();

			return $this->touchAndSave($campaign);
		});
	}

	/**
	 * What stops a Campaign from going live, by purpose. The single source for
	 * both activate() and the management API, so the interface can explain why
	 * Activate is unavailable without restating the rules.
	 *
	 * - Every Campaign: its window must not already have closed.
	 * - Referral: a valid referral configuration must exist.
	 * - Merchandising: nothing further. It may go live with no Offers; whether it
	 *   has anything sellable is readiness, a separate, derived matter.
	 * - Custom: unchanged. No configuration is required, but one that exists
	 *   must be valid.
	 *
	 * Only a draft can be activated, so any other status has no blockers to report.
	 *
	 * @return list<array{code: string, message: string}>
	 */
	public function activationBlockers(Campaign $campaign): array {
		if ($campaign->getStatusEnum() !== CampaignStatus::DRAFT) {
			return [];
		}

		$blockers = [];
		$endsAt = $campaign->getEndsAt();
		if ($endsAt !== null && $endsAt <= new \DateTime('now', new \DateTimeZone('UTC'))) {
			$blockers[] = ['code' => 'WINDOW_ENDED', 'message' => 'The campaign window has already ended'];
		}

		$purpose = $campaign->getPurpose();
		if ($purpose === CampaignPurpose::MERCHANDISING) {
			return $blockers;
		}

		$campaignId = $campaign->getId();
		if ($purpose === CampaignPurpose::REFERRAL && $this->referralConfig->get($campaignId) === null) {
			$blockers[] = ['code' => 'REFERRAL_CONFIG_REQUIRED', 'message' => 'A referral campaign needs a valid referral configuration before it can go live'];

			return $blockers;
		}

		try {
			$this->referralConfig->assertActivatable($campaignId);
		} catch (InvalidCampaignException $e) {
			$blockers[] = ['code' => 'REFERRAL_CONFIG_INVALID', 'message' => $e->getMessage()];
		}

		return $blockers;
	}

	private function assertDraft(Campaign $campaign, string $verb): void {
		$status = $campaign->getStatusEnum();
		if ($status === CampaignStatus::RETIRED) {
			throw CampaignRuleException::retired('A retired campaign cannot be ' . $verb);
		}
		if ($status === CampaignStatus::ACTIVE) {
			throw CampaignRuleException::notDraft('An active campaign can only be renamed; its dates cannot be changed');
		}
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
