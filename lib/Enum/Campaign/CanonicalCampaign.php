<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Enum\Campaign;

/**
 * The Campaign identities the product itself defines. A canonical Campaign is
 * recognised by its exact code; the code never changes, so the purpose derived
 * from it never changes either.
 *
 * Many retired Campaigns may share a canonical code, but at most one that is
 * not retired (enforced by the code_unique_key column, see CampaignService).
 *
 * The case name equals the code on purpose; src/constants/campaign.ts mirrors
 * these codes and a test keeps the two in step.
 */
enum CanonicalCampaign: string {
	case INVITE_USER_CAMPAIGN = 'INVITE_USER_CAMPAIGN';
	case FEATURED_OFFERS_CAMPAIGN = 'FEATURED_OFFERS_CAMPAIGN';

	public function purpose(): CampaignPurpose {
		return match ($this) {
			self::INVITE_USER_CAMPAIGN => CampaignPurpose::REFERRAL,
			self::FEATURED_OFFERS_CAMPAIGN => CampaignPurpose::MERCHANDISING,
		};
	}

	/**
	 * Name offered when creating this Campaign; the administrator may change it.
	 */
	public function defaultName(): string {
		return match ($this) {
			self::INVITE_USER_CAMPAIGN => 'Invite people',
			self::FEATURED_OFFERS_CAMPAIGN => 'Featured Offers',
		};
	}

	/**
	 * Exact match only: a code that merely resembles a canonical one is a
	 * custom code (and is refused, see imitates()).
	 */
	public static function fromCode(string $code): ?self {
		return self::tryFrom($code);
	}

	/**
	 * Whether $code is not canonical but would be taken for it when compared
	 * without regard to letter case. Custom Campaigns may not use such codes.
	 */
	public static function imitates(string $code): bool {
		if (self::tryFrom($code) !== null) {
			return false;
		}
		foreach (self::cases() as $case) {
			if (strcasecmp($case->value, $code) === 0) {
				return true;
			}
		}

		return false;
	}

	/**
	 * @return list<string>
	 */
	public static function codes(): array {
		return array_map(static fn (self $case): string => $case->value, self::cases());
	}

	public static function purposeOf(string $code): CampaignPurpose {
		return self::tryFrom($code)?->purpose() ?? CampaignPurpose::CUSTOM;
	}
}
