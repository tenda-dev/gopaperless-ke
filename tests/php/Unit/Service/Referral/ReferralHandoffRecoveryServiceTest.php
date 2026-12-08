<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Referral;

use OCA\Libresign\Db\ReferralInvitation;
use OCA\Libresign\Db\ReferralInvitationMapper;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCA\Libresign\Service\Referral\ReferralHandoffRecoveryService;
use OCA\Libresign\Service\Referral\ReferralQualificationService;
use OCP\IAppConfig;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class ReferralHandoffRecoveryServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private ReferralInvitationMapper&MockObject $invitations;
	private ReferralQualificationService&MockObject $qualification;
	private IAppConfig&MockObject $config;
	private ILockingProvider&MockObject $locks;
	private CampaignAccessService&MockObject $access;
	private LoggerInterface&MockObject $logger;
	private ReferralHandoffRecoveryService $service;
	private int $cursor = 0;

	public function setUp(): void {
		parent::setUp();
		$this->invitations = $this->createMock(ReferralInvitationMapper::class);
		$this->qualification = $this->createMock(ReferralQualificationService::class);
		$this->config = $this->createMock(IAppConfig::class);
		$this->config->method('getValueInt')->willReturnCallback(fn () => $this->cursor);
		$this->config->method('setValueInt')->willReturnCallback(function (string $app, string $key, int $value): bool {
			$this->cursor = $value;

			return true;
		});
		$this->locks = $this->createMock(ILockingProvider::class);
		$this->access = $this->createMock(CampaignAccessService::class);
		$this->access->method('isEnabled')->willReturn(true);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->service = new ReferralHandoffRecoveryService($this->invitations, $this->qualification, $this->config, $this->locks, $this->access, $this->logger);
	}

	private function invitation(int $id): ReferralInvitation {
		$invitation = new ReferralInvitation();
		$invitation->setId($id);

		return $invitation;
	}

	public function testItProcessesEachStrandedHandoffThroughTheLiveQualificationPath(): void {
		$this->invitations->method('findHandedOffWithoutConversionAfter')->willReturn([$this->invitation(4), $this->invitation(9)]);
		$seen = [];
		$this->qualification->expects($this->exactly(2))->method('onInvitationHandedOff')->willReturnCallback(function (ReferralInvitation $i) use (&$seen): void {
			$seen[] = $i->getId();
		});

		$this->assertSame(2, $this->service->recoverBatch());
		$this->assertSame([4, 9], $seen);
	}

	public function testTheWindowSkipsInFlightHandoffsAndStopsAtTheHorizon(): void {
		$now = new \DateTimeImmutable('2026-12-08 12:00:00', new \DateTimeZone('UTC'));
		$this->invitations->expects($this->once())->method('findHandedOffWithoutConversionAfter')->with(
			0,
			$this->callback(fn (\DateTimeInterface $d) => $d->format('c') === '2026-12-08T11:50:00+00:00'),
			$this->callback(fn (\DateTimeInterface $d) => $d->format('c') === '2026-12-01T12:00:00+00:00'),
			ReferralHandoffRecoveryService::BATCH_SIZE,
		)->willReturn([]);

		$this->service->recoverBatch($now);
	}

	public function testAFullPageAdvancesTheCursorAndAShortPageWrapsIt(): void {
		$full = array_map(fn (int $i) => $this->invitation($i), range(1, ReferralHandoffRecoveryService::BATCH_SIZE));
		$this->invitations->method('findHandedOffWithoutConversionAfter')->willReturnOnConsecutiveCalls($full, [$this->invitation(80)]);

		$this->service->recoverBatch();
		$this->assertSame(ReferralHandoffRecoveryService::BATCH_SIZE, $this->cursor);
		$this->service->recoverBatch();
		$this->assertSame(0, $this->cursor, 'wrapped to the start');
	}

	public function testOneFailingInvitationIsLoggedAndDoesNotStopThePage(): void {
		$this->invitations->method('findHandedOffWithoutConversionAfter')->willReturn([$this->invitation(1), $this->invitation(2)]);
		$calls = 0;
		$this->qualification->method('onInvitationHandedOff')->willReturnCallback(function () use (&$calls): void {
			if (++$calls === 1) {
				throw new \RuntimeException('boom');
			}
		});
		$this->logger->expects($this->once())->method('error');

		$this->assertSame(2, $this->service->recoverBatch());
		$this->assertSame(2, $calls);
	}

	public function testNothingRunsWhileCampaignsAreOff(): void {
		$access = $this->createMock(CampaignAccessService::class);
		$access->method('isEnabled')->willReturn(false);
		$service = new ReferralHandoffRecoveryService($this->invitations, $this->qualification, $this->config, $this->locks, $access, $this->logger);
		$this->locks->expects($this->never())->method('acquireLock');
		$this->invitations->expects($this->never())->method('findHandedOffWithoutConversionAfter');

		$this->assertSame(0, $service->recoverBatch());
	}

	public function testAnotherRunHoldingTheLockMeansNothingIsDone(): void {
		$this->locks->method('acquireLock')->willThrowException(new LockedException('x'));
		$this->invitations->expects($this->never())->method('findHandedOffWithoutConversionAfter');

		$this->assertSame(0, $this->service->recoverBatch());
	}

	public function testTheLockIsReleasedEvenWhenTheReadFails(): void {
		$this->invitations->method('findHandedOffWithoutConversionAfter')->willThrowException(new \RuntimeException('db'));
		$this->locks->expects($this->once())->method('releaseLock');

		try {
			$this->service->recoverBatch();
			$this->fail('The failure must surface so the job can log it');
		} catch (\RuntimeException) {
			$this->assertSame(0, $this->cursor, 'the cursor stays where it was');
		}
	}
}
