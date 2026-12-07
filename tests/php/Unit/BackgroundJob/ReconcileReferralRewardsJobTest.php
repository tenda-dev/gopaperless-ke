<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\BackgroundJob;

use OCA\Libresign\BackgroundJob\ReconcileReferralRewardsJob;
use OCA\Libresign\Db\CampaignReward;
use OCA\Libresign\Db\CampaignRewardMapper;
use OCA\Libresign\Db\ReferralConversion;
use OCA\Libresign\Db\ReferralConversionMapper;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCA\Libresign\Service\Referral\ReferralPendingRecoveryService;
use OCA\Libresign\Service\Referral\ReferralQualificationService;
use OCA\Libresign\Enum\Reward\RewardOutcome;
use OCA\Libresign\Service\Reward\RewardResult;
use OCA\Libresign\Service\Reward\RewardService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IAppConfig;
use OCP\IUserManager;
use OCP\Lock\ILockingProvider;
use Psr\Log\LoggerInterface;

final class ReconcileReferralRewardsJobTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private function runJob(CampaignRewardMapper $rewards, RewardService $service, ReferralConversionMapper $conversions, ReferralQualificationService $qualification, LoggerInterface $logger, ?ReferralPendingRecoveryService $recovery = null): void {
		$recovery ??= $this->createMock(ReferralPendingRecoveryService::class);
		$job = new ReconcileReferralRewardsJob($this->createMock(ITimeFactory::class), $rewards, $service, $conversions, $qualification, $recovery, $logger);
		$method = new \ReflectionMethod($job, 'run');
		$method->invoke($job, null);
	}

	public function testRetriesPendingRewardsAndSettlesStrandedConversions(): void {
		$reward = new CampaignReward();
		$conversion = new ReferralConversion();
		$rewards = $this->createMock(CampaignRewardMapper::class);
		$rewards->method('findPendingReconciliation')->willReturn([$reward]);
		$conversions = $this->createMock(ReferralConversionMapper::class);
		$conversions->method('findQualifiedBefore')->willReturn([$conversion]);
		$service = $this->createMock(RewardService::class);
		$service->expects($this->once())->method('retry')->with($reward)->willReturn(new RewardResult(RewardOutcome::ISSUED));
		$qualification = $this->createMock(ReferralQualificationService::class);
		$qualification->expects($this->once())->method('settleReward')->with($conversion);

		$this->runJob($rewards, $service, $conversions, $qualification, $this->createMock(LoggerInterface::class));
	}

	public function testAFailureIsLoggedAndNeverEscapesTheJob(): void {
		$rewards = $this->createMock(CampaignRewardMapper::class);
		$rewards->method('findPendingReconciliation')->willThrowException(new \RuntimeException('db'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$this->runJob($rewards, $this->createMock(RewardService::class), $this->createMock(ReferralConversionMapper::class), $this->createMock(ReferralQualificationService::class), $logger);
	}

	public function testPendingConversionRecoveryRunsEachPass(): void {
		$recovery = $this->createMock(ReferralPendingRecoveryService::class);
		$recovery->expects($this->once())->method('recoverBatch')->willReturn(0);

		$this->runJob($this->createMock(CampaignRewardMapper::class), $this->createMock(RewardService::class), $this->createMock(ReferralConversionMapper::class), $this->createMock(ReferralQualificationService::class), $this->createMock(LoggerInterface::class), $recovery);
	}

	public function testRecoveryStillRunsWhenRewardReconciliationFails(): void {
		$rewards = $this->createMock(CampaignRewardMapper::class);
		$rewards->method('findPendingReconciliation')->willThrowException(new \RuntimeException('db'));
		$recovery = $this->createMock(ReferralPendingRecoveryService::class);
		$recovery->expects($this->once())->method('recoverBatch')->willReturn(0);

		$this->runJob($rewards, $this->createMock(RewardService::class), $this->createMock(ReferralConversionMapper::class), $this->createMock(ReferralQualificationService::class), $this->createMock(LoggerInterface::class), $recovery);
	}

	public function testARecoveryFailureIsLoggedAndNeverEscapesTheJob(): void {
		$recovery = $this->createMock(ReferralPendingRecoveryService::class);
		$recovery->method('recoverBatch')->willThrowException(new \RuntimeException('db'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$this->runJob($this->createMock(CampaignRewardMapper::class), $this->createMock(RewardService::class), $this->createMock(ReferralConversionMapper::class), $this->createMock(ReferralQualificationService::class), $logger, $recovery);
	}

	public function testRewardsAlreadyEarnedAreStillSettledWhileCampaignsAreDisabled(): void {
		$access = $this->createMock(CampaignAccessService::class);
		$access->method('isEnabled')->willReturn(false);
		$locks = $this->createMock(ILockingProvider::class);
		$locks->expects($this->never())->method('acquireLock');
		$pendingConversions = $this->createMock(ReferralConversionMapper::class);
		$pendingConversions->expects($this->never())->method('findPendingAccountConversionsAfter');
		// The real recovery service, so the flag is enforced where it lives.
		$recovery = new ReferralPendingRecoveryService(
			$pendingConversions,
			$this->createMock(ReferralQualificationService::class),
			$this->createMock(IUserManager::class),
			$this->createMock(IAppConfig::class),
			$locks,
			$access,
			$this->createMock(LoggerInterface::class),
		);

		$reward = new CampaignReward();
		$conversion = new ReferralConversion();
		$rewards = $this->createMock(CampaignRewardMapper::class);
		$rewards->method('findPendingReconciliation')->willReturn([$reward]);
		$conversions = $this->createMock(ReferralConversionMapper::class);
		$conversions->method('findQualifiedBefore')->willReturn([$conversion]);
		$service = $this->createMock(RewardService::class);
		$service->expects($this->once())->method('retry')->with($reward)->willReturn(new RewardResult(RewardOutcome::ISSUED));
		$qualification = $this->createMock(ReferralQualificationService::class);
		$qualification->expects($this->once())->method('settleReward')->with($conversion);

		$this->runJob($rewards, $service, $conversions, $qualification, $this->createMock(LoggerInterface::class), $recovery);
	}

	public function testRunsRegardlessOfTheCampaignsFlagSoOwedRewardsAreNotStranded(): void {
		$constructor = new \ReflectionMethod(ReconcileReferralRewardsJob::class, '__construct');
		foreach ($constructor->getParameters() as $parameter) {
			$this->assertStringNotContainsString('CampaignAccessService', (string)$parameter->getType());
		}
	}
}
