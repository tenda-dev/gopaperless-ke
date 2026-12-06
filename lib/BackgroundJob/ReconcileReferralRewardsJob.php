<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\BackgroundJob;

use OCA\Libresign\Db\CampaignRewardMapper;
use OCA\Libresign\Db\ReferralConversionMapper;
use OCA\Libresign\Service\Referral\ReferralPendingRecoveryService;
use OCA\Libresign\Service\Referral\ReferralQualificationService;
use OCA\Libresign\Service\Reward\RewardService;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\BackgroundJob\IJob;
use OCP\BackgroundJob\TimedJob;
use Psr\Log\LoggerInterface;

/**
 * Re-attempts rewards that were recorded as owed but never issued.
 *
 * Retries go through RewardService, so they carry the same exactly-once
 * guarantee as first issuance. Work per run is bounded, and rows older than
 * the retry horizon are left for an administrator rather than retried
 * forever. Qualified conversions whose reward never reached the ledger (for
 * instance after a crash between the two steps) are settled here too, whether
 * or not their Campaign has since been retired. Account-based conversions
 * left pending by a failed listener are recovered here as well, in bounded
 * pages (see ReferralPendingRecoveryService).
 */
class ReconcileReferralRewardsJob extends TimedJob {
	private const INTERVAL_SECONDS = 600;
	private const BATCH_SIZE = 50;
	/** A claim older than this was abandoned by a crashed attempt. */
	private const CLAIM_GRACE_SECONDS = 600;
	private const RETRY_HORIZON_SECONDS = 2592000;

	public function __construct(
		ITimeFactory $time,
		private CampaignRewardMapper $rewardMapper,
		private RewardService $rewardService,
		private ReferralConversionMapper $conversionMapper,
		private ReferralQualificationService $qualification,
		private ReferralPendingRecoveryService $pendingRecovery,
		private LoggerInterface $logger,
	) {
		parent::__construct($time);
		$this->setInterval(self::INTERVAL_SECONDS);
		$this->setTimeSensitivity(IJob::TIME_INSENSITIVE);
	}

	#[\Override]
	protected function run($argument): void {
		// Switching campaigns off must not strand rewards that are already owed.
		$now = new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
		try {
			$pending = $this->rewardMapper->findPendingReconciliation(
				$now->modify('-' . self::RETRY_HORIZON_SECONDS . ' seconds'),
				$now->modify('-' . self::CLAIM_GRACE_SECONDS . ' seconds'),
				self::BATCH_SIZE,
			);
			foreach ($pending as $reward) {
				$this->rewardService->retry($reward);
			}

			$unsettled = $this->conversionMapper->findQualifiedBefore(
				$now->modify('-' . self::CLAIM_GRACE_SECONDS . ' seconds'),
				self::BATCH_SIZE,
			);
			foreach ($unsettled as $conversion) {
				$this->qualification->settleReward($conversion);
			}
		} catch (\Throwable $e) {
			$this->logger->error('Referral reward reconciliation failed', ['exception' => $e]);
		}

		// Separate from reward reconciliation so neither can starve the other.
		try {
			$this->pendingRecovery->recoverBatch();
		} catch (\Throwable $e) {
			$this->logger->error('Referral pending conversion recovery failed', ['exception' => $e]);
		}
	}
}
