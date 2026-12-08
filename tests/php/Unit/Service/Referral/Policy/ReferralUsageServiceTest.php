<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Referral\Policy;

use OCA\Libresign\Db\ReferralDailyUsageMapper;
use OCA\Libresign\Exception\Campaign\ReferralLimitExceededException;
use OCA\Libresign\Service\Referral\Policy\ReferralPolicy;
use OCA\Libresign\Service\Referral\Policy\ReferralPolicyService;
use OCA\Libresign\Service\Referral\Policy\ReferralUsageService;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * The mapper is an in-memory stand-in whose tryIncrement mimics the
 * conditional UPDATE (`col < limit`). It proves the service's use of the
 * counters and the day boundary, not the real database's atomicity.
 */
final class ReferralUsageServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	/** @var array<string, array<string, int>> keyed "user|day" */
	private array $rows = [];
	private ReferralPolicy $policy;
	private ReferralUsageService $service;

	public function setUp(): void {
		parent::setUp();
		$this->rows = [];
		$this->policy = new ReferralPolicy();
		$mapper = $this->createMock(ReferralDailyUsageMapper::class);
		$mapper->method('ensureRow')->willReturnCallback(function (string $user, string $day): void {
			$this->rows["$user|$day"] ??= ['attempts' => 0, 'handoffs' => 0, 'rewardables' => 0];
		});
		$mapper->method('tryIncrement')->willReturnCallback(function (string $user, string $day, string $col, ?int $limit): bool {
			if ($limit !== null && $this->rows["$user|$day"][$col] >= $limit) {
				return false;
			}
			$this->rows["$user|$day"][$col]++;

			return true;
		});
		$mapper->method('release')->willReturnCallback(function (string $user, string $day, string $col): void {
			if ($this->rows["$user|$day"][$col] > 0) {
				$this->rows["$user|$day"][$col]--;
			}
		});
		$policies = $this->createMock(ReferralPolicyService::class);
		$policies->method('get')->willReturnCallback(fn (): ReferralPolicy => $this->policy);
		$this->service = new ReferralUsageService($mapper, $policies);
	}

	private function at(string $when): \DateTimeImmutable {
		return new \DateTimeImmutable($when, new \DateTimeZone('UTC'));
	}

	public function testTheDayBoundaryIsUtc(): void {
		// 23:30 in Nairobi (UTC+3) on the 8th is still the 8th, 20:30 UTC; 01:00 Nairobi on the 9th is 22:00 UTC on the 8th.
		$this->assertSame('2026-12-08', ReferralDailyUsageMapper::dayOf(new \DateTimeImmutable('2026-12-09 01:00:00', new \DateTimeZone('Africa/Nairobi'))));
		$this->assertSame('2026-12-09', ReferralDailyUsageMapper::dayOf($this->at('2026-12-09 00:00:00')));
	}

	public function testUnlimitedNeverRefusesButStillCounts(): void {
		for ($i = 0; $i < 25; $i++) {
			$this->service->reserveAttempt('alice', $this->at('2026-12-08 10:00:00'));
		}
		$this->assertSame(25, $this->rows['alice|2026-12-08']['attempts']);
	}

	public function testTheAttemptLimitAdmitsExactlyLimitAndThenRefuses(): void {
		$this->policy = new ReferralPolicy(dailyInvitationAttempts: 3);
		$admitted = 0;
		for ($i = 0; $i < 10; $i++) {
			try {
				$this->service->reserveAttempt('alice', $this->at('2026-12-08 10:00:00'));
				$admitted++;
			} catch (ReferralLimitExceededException $e) {
				$this->assertSame(ReferralLimitExceededException::ATTEMPTS, $e->limit);
			}
		}
		$this->assertSame(3, $admitted);
	}

	public function testZeroAdmitsNothing(): void {
		$this->policy = new ReferralPolicy(dailyHandoffs: 0);
		$this->expectException(ReferralLimitExceededException::class);
		$this->service->reserveHandoff('alice', $this->at('2026-12-08 10:00:00'));
	}

	public function testLimitsArePerInviterAndPerDay(): void {
		$this->policy = new ReferralPolicy(dailyInvitationAttempts: 1);
		$this->service->reserveAttempt('alice', $this->at('2026-12-08 23:59:59'));
		$this->service->reserveAttempt('bob', $this->at('2026-12-08 23:59:59'));
		$this->service->reserveAttempt('alice', $this->at('2026-12-09 00:00:00'));

		$this->expectException(ReferralLimitExceededException::class);
		$this->service->reserveAttempt('alice', $this->at('2026-12-08 12:00:00'));
	}

	public function testTheCountersAreIndependent(): void {
		$this->policy = new ReferralPolicy(dailyInvitationAttempts: 1, dailyHandoffs: 1, dailyRewardableInvitations: 1);
		$now = $this->at('2026-12-08 10:00:00');
		$this->service->reserveAttempt('alice', $now);
		$this->service->reserveHandoff('alice', $now);
		$day = $this->service->prepareRewardable('alice', $now);

		$this->assertTrue($this->service->tryReserveRewardable('alice', $day));
		$this->assertFalse($this->service->tryReserveRewardable('alice', $day));
		$this->assertSame(['attempts' => 1, 'handoffs' => 1, 'rewardables' => 1], $this->rows['alice|2026-12-08']);
	}

	public function testAReleasedHandoffSlotCanBeTakenAgainButNeverGoesNegative(): void {
		$this->policy = new ReferralPolicy(dailyHandoffs: 1);
		$day = $this->service->reserveHandoff('alice', $this->at('2026-12-08 10:00:00'));
		$this->service->releaseHandoff('alice', $day);
		$this->service->releaseHandoff('alice', $day);

		$this->assertSame(0, $this->rows['alice|2026-12-08']['handoffs']);
		$this->service->reserveHandoff('alice', $this->at('2026-12-08 10:05:00'));
		$this->assertSame(1, $this->rows['alice|2026-12-08']['handoffs']);
	}

	public function testTheRewardableSlotFollowsTheHandoffDayNotTheCurrentDay(): void {
		$this->policy = new ReferralPolicy(dailyRewardableInvitations: 1);
		$day = $this->service->prepareRewardable('alice', $this->at('2026-12-01 23:59:00'));
		$this->assertSame('2026-12-01', $day);
		$this->assertTrue($this->service->tryReserveRewardable('alice', $day));
		// A retry days later still hits the same day's counter.
		$retryDay = $this->service->prepareRewardable('alice', $this->at('2026-12-01 23:59:00'));
		$this->assertFalse($this->service->tryReserveRewardable('alice', $retryDay));
	}
}
