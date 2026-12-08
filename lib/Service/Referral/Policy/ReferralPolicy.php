<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral\Policy;

/**
 * Referral abuse controls. Every value is nullable: null means "no limit",
 * a number is a ceiling, and 0 is a real ceiling that admits nothing.
 *
 * Used both for the global policy and, later, for a campaign's own overrides,
 * where null means "inherit the global value".
 */
final class ReferralPolicy {
	public function __construct(
		public readonly ?int $dailyInvitationAttempts = null,
		public readonly ?int $dailyHandoffs = null,
		public readonly ?int $dailyRewardableInvitations = null,
		public readonly ?int $campaignRewardBudget = null,
	) {
	}

	/**
	 * @return array{dailyInvitationAttempts: ?int, dailyHandoffs: ?int, dailyRewardableInvitations: ?int, campaignRewardBudget: ?int}
	 */
	public function toArray(): array {
		return [
			'dailyInvitationAttempts' => $this->dailyInvitationAttempts,
			'dailyHandoffs' => $this->dailyHandoffs,
			'dailyRewardableInvitations' => $this->dailyRewardableInvitations,
			'campaignRewardBudget' => $this->campaignRewardBudget,
		];
	}
}
