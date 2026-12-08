<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\BackgroundJob;

use OCA\Libresign\Service\Referral\ReferralInvitationRetentionService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Clears expired invitation ciphertexts and the recipient addresses of
 * Campaigns that ended long enough ago. Touches no reward, conversion or
 * budget row.
 */
class PurgeReferralInvitationDataJob extends TimedJob {
	private const INTERVAL_SECONDS = 3600;

	public function __construct(
		ITimeFactory $time,
		private ReferralInvitationRetentionService $retention,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(self::INTERVAL_SECONDS);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	#[\Override]
	protected function run($argument): void {
		try {
			$this->retention->purgeBatch();
		} catch (\Throwable $e) {
			$this->logger->error('Referral invitation data purge failed', ['exception' => $e]);
		}
	}
}
