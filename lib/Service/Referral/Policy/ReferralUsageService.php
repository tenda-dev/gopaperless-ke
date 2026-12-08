<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral\Policy;

use OCA\Libresign\Db\ReferralDailyUsageMapper;
use OCA\Libresign\Exception\Campaign\ReferralLimitExceededException;

/**
 * Applies the daily referral limits through atomic per-inviter counters.
 *
 * All three counters use the same UTC day boundary. Each reservation is one
 * conditional UPDATE, so concurrent requests cannot both take the last slot.
 *
 * Counter semantics:
 *  - attempts: reserved before an invitation is created or sent; never
 *    released, so failed attempts count.
 *  - handoffs: reserved before the send; released when the send fails. If the
 *    process dies between the reservation and the outcome the slot stays taken
 *    (the limit errs on the safe side).
 *  - rewardables: reserved by the qualification transaction itself, keyed by
 *    the day of the hand-off, so it commits or rolls back with the conversion.
 */
class ReferralUsageService {
	public function __construct(
		private ReferralDailyUsageMapper $usage,
		private ReferralPolicyService $policy,
	) {
	}

	/**
	 * @return string the UTC day the slot was taken on
	 * @throws ReferralLimitExceededException
	 */
	public function reserveAttempt(string $inviterUserId, \DateTimeInterface $now): string {
		$day = ReferralDailyUsageMapper::dayOf($now);
		$this->usage->ensureRow($inviterUserId, $day);
		if (!$this->usage->tryIncrement($inviterUserId, $day, ReferralDailyUsageMapper::ATTEMPTS, $this->policy->get()->dailyInvitationAttempts)) {
			throw new ReferralLimitExceededException(ReferralLimitExceededException::ATTEMPTS);
		}

		return $day;
	}

	/**
	 * @return string the UTC day the slot was taken on
	 * @throws ReferralLimitExceededException
	 */
	public function reserveHandoff(string $inviterUserId, \DateTimeInterface $now): string {
		$day = ReferralDailyUsageMapper::dayOf($now);
		$this->usage->ensureRow($inviterUserId, $day);
		if (!$this->usage->tryIncrement($inviterUserId, $day, ReferralDailyUsageMapper::HANDOFFS, $this->policy->get()->dailyHandoffs)) {
			throw new ReferralLimitExceededException(ReferralLimitExceededException::HANDOFFS);
		}

		return $day;
	}

	public function releaseHandoff(string $inviterUserId, string $day): void {
		$this->usage->release($inviterUserId, $day, ReferralDailyUsageMapper::HANDOFFS);
	}

	/**
	 * Creates the row outside the qualification transaction (see the mapper).
	 */
	public function prepareRewardable(string $inviterUserId, \DateTimeInterface $handoffAt): string {
		$day = ReferralDailyUsageMapper::dayOf($handoffAt);
		$this->usage->ensureRow($inviterUserId, $day);

		return $day;
	}

	/**
	 * To be called inside the qualification transaction, after prepareRewardable().
	 */
	public function tryReserveRewardable(string $inviterUserId, string $day): bool {
		return $this->usage->tryIncrement($inviterUserId, $day, ReferralDailyUsageMapper::REWARDABLES, $this->policy->get()->dailyRewardableInvitations);
	}
}
