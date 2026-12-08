<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\BackgroundJob;

use OCA\Libresign\BackgroundJob\RecoverReferralHandoffsJob;
use OCA\Libresign\Service\Referral\ReferralHandoffRecoveryService;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;

final class RecoverReferralHandoffsJobTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private function run(ReferralHandoffRecoveryService $recovery, LoggerInterface $logger): RecoverReferralHandoffsJob {
		$job = new RecoverReferralHandoffsJob($this->createMock(ITimeFactory::class), $recovery, $logger);
		(new \ReflectionMethod($job, 'run'))->invoke($job, null);

		return $job;
	}

	public function testEachPassRecoversOneBatch(): void {
		$recovery = $this->createMock(ReferralHandoffRecoveryService::class);
		$recovery->expects($this->once())->method('recoverBatch');

		$this->run($recovery, $this->createMock(LoggerInterface::class));
	}

	public function testAFailureIsLoggedAndNeverEscapesTheJob(): void {
		$recovery = $this->createMock(ReferralHandoffRecoveryService::class);
		$recovery->method('recoverBatch')->willThrowException(new \RuntimeException('db'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$this->run($recovery, $logger);
	}

	public function testItIsRegisteredAndRunsOnABoundedInterval(): void {
		$info = file_get_contents(__DIR__ . '/../../../../appinfo/info.xml');
		$this->assertStringContainsString('<job>OCA\Libresign\BackgroundJob\RecoverReferralHandoffsJob</job>', $info);
		$job = new RecoverReferralHandoffsJob($this->createMock(ITimeFactory::class), $this->createMock(ReferralHandoffRecoveryService::class), $this->createMock(LoggerInterface::class));
		$this->assertSame(600, $job->getInterval());
	}
}
