<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\BackgroundJob;

use OCA\Libresign\Service\Referral\ReferralHandoffRecoveryService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Completes recorded invitation hand-offs that never became a conversion.
 * A separate job from reward reconciliation so neither can starve the other.
 */
class RecoverReferralHandoffsJob extends TimedJob {
	private const INTERVAL_SECONDS = 600;

	public function __construct(
		ITimeFactory $time,
		private ReferralHandoffRecoveryService $recovery,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(self::INTERVAL_SECONDS);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	#[\Override]
	protected function run($argument): void {
		try {
			$this->recovery->recoverBatch();
		} catch (\Throwable $e) {
			$this->logger->error('Referral hand-off recovery failed', ['exception' => $e]);
		}
	}
}
