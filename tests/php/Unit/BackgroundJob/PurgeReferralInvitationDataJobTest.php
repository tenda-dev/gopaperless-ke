<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\BackgroundJob;

use OCA\Libresign\BackgroundJob\PurgeReferralInvitationDataJob;
use OCA\Libresign\Service\Referral\ReferralInvitationRetentionService;
use OCP\AppFramework\Utility\ITimeFactory;
use Psr\Log\LoggerInterface;

final class PurgeReferralInvitationDataJobTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private function invoke(PurgeReferralInvitationDataJob $job): void {
		$method = new \ReflectionMethod($job, 'run');
		$method->invoke($job, null);
	}

	public function testTheJobPurgesInBatches(): void {
		$retention = $this->createMock(ReferralInvitationRetentionService::class);
		$retention->expects($this->once())->method('purgeBatch')->willReturn(['ciphertexts' => 0, 'recipients' => 0]);

		$this->invoke(new PurgeReferralInvitationDataJob($this->createMock(ITimeFactory::class), $retention, $this->createMock(LoggerInterface::class)));
	}

	public function testAFailureIsLoggedAndNeverBreaksTheJobRunner(): void {
		$retention = $this->createMock(ReferralInvitationRetentionService::class);
		$retention->method('purgeBatch')->willThrowException(new \RuntimeException('down'));
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		$this->invoke(new PurgeReferralInvitationDataJob($this->createMock(ITimeFactory::class), $retention, $logger));
	}

	public function testTheJobIsRegisteredInTheAppInfo(): void {
		$info = (string)file_get_contents(dirname(__DIR__, 4) . '/appinfo/info.xml');

		$this->assertStringContainsString('<job>OCA\Libresign\BackgroundJob\PurgeReferralInvitationDataJob</job>', $info);
	}
}
