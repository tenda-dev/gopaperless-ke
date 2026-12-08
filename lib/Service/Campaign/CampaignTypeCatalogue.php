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
use OCA\Libresign\Exception\Campaign\CampaignRuleException;

/**
 * The canonical Campaign types an administrator can create, with the state of
 * each. The frontend renders this list; it holds no copy of these rules.
 *
 * Per type, `state` is:
 * - none:          no Campaign has ever carried the code
 * - draft/active:  a Campaign that is not retired holds it; no other can be created
 * - retired_only:  only retired history exists, so a replacement can be created
 */
class CampaignTypeCatalogue {
	public const STATE_NONE = 'none';
	public const STATE_DRAFT = 'draft';
	public const STATE_ACTIVE = 'active';
	public const STATE_RETIRED_ONLY = 'retired_only';

	public const EXISTS_DRAFT = 'EXISTS_DRAFT';
	public const EXISTS_ACTIVE = 'EXISTS_ACTIVE';
	public const REFERRAL_DISABLED = 'REFERRAL_DISABLED';

	public function __construct(
		private CampaignMapper $campaignMapper,
		private CampaignAccessService $access,
	) {
	}

	/**
	 * @return list<array{
	 *     code: string,
	 *     label: string,
	 *     defaultName: string,
	 *     purpose: string,
	 *     state: string,
	 *     current: array{id: int, uuid: string, status: string}|null,
	 *     retiredCount: int,
	 *     available: bool,
	 *     unavailableReason: string|null,
	 * }>
	 */
	public function types(): array {
		$types = [];
		foreach (CanonicalCampaign::cases() as $type) {
			$types[] = $this->describe($type);
		}

		return $types;
	}

	/**
	 * Refuses a canonical type whose functionality is switched off. Whether a
	 * non-retired Campaign already holds the code is decided at creation, by the
	 * database, not here.
	 *
	 * @throws CampaignRuleException
	 */
	public function assertFunctionalityAvailable(string $code): void {
		$type = CanonicalCampaign::fromCode($code);
		if ($type !== null && !$this->functionalityAvailable($type)) {
			throw CampaignRuleException::typeUnavailable('This campaign type is not available because its feature is switched off');
		}
	}

	private function functionalityAvailable(CanonicalCampaign $type): bool {
		// Referral invitations share the campaigns flag; there is no separate one.
		return $type->purpose() !== CampaignPurpose::REFERRAL || $this->access->isEnabled();
	}

	/**
	 * @return array{code: string, label: string, defaultName: string, purpose: string, state: string, current: array{id: int, uuid: string, status: string}|null, retiredCount: int, available: bool, unavailableReason: string|null}
	 */
	private function describe(CanonicalCampaign $type): array {
		$current = null;
		$retired = 0;
		foreach ($this->campaignMapper->listByCode($type->value) as $campaign) {
			if ($campaign->getStatusEnum() === CampaignStatus::RETIRED) {
				$retired++;
			} elseif ($current === null) {
				$current = $campaign;
			}
		}

		$state = match (true) {
			$current?->getStatusEnum() === CampaignStatus::ACTIVE => self::STATE_ACTIVE,
			$current !== null => self::STATE_DRAFT,
			$retired > 0 => self::STATE_RETIRED_ONLY,
			default => self::STATE_NONE,
		};

		$reason = match (true) {
			!$this->functionalityAvailable($type) => self::REFERRAL_DISABLED,
			$state === self::STATE_ACTIVE => self::EXISTS_ACTIVE,
			$state === self::STATE_DRAFT => self::EXISTS_DRAFT,
			default => null,
		};

		return [
			'code' => $type->value,
			'label' => $type->defaultName(),
			'defaultName' => $type->defaultName(),
			'purpose' => $type->purpose()->value,
			'state' => $state,
			'current' => $current === null ? null : $this->summary($current),
			'retiredCount' => $retired,
			'available' => $reason === null,
			'unavailableReason' => $reason,
		];
	}

	/**
	 * @return array{id: int, uuid: string, status: string}
	 */
	private function summary(Campaign $campaign): array {
		return [
			'id' => $campaign->getId(),
			'uuid' => $campaign->getUuid(),
			'status' => $campaign->getStatusEnum()->value,
		];
	}
}
