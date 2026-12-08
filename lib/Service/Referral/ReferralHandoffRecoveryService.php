<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Db\ReferralInvitationMapper;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCP\IAppConfig;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * Completes hand-offs that were recorded but never turned into a conversion.
 *
 * The send sequence records the hand-off (compare-and-set) and then processes
 * the conversion in a separate step. A crash between the two leaves a recorded
 * hand-off with nothing processing it: every later call sees the compare-and-set
 * already taken. The recorded hand-off is itself the durable evidence, so this
 * is a bounded, idempotent reconciliation rather than new state:
 *
 *  - find invitations with a hand-off in a recent window and no hand-off
 *    conversion (window: older than a grace period, so an in-flight request is
 *    not raced, and younger than a horizon, so the scan stays bounded);
 *  - run each through ReferralQualificationService::onInvitationHandedOff, the
 *    same path as the live call, so campaign eligibility, active-invitation
 *    check, daily rewardable limit, per-invitation cap, the deterministic
 *    conversion key and reward idempotency all apply unchanged.
 *
 * Reprocessing is harmless: an existing conversion (any status) is never
 * duplicated or overwritten, and a hand-off that is ineligible stays
 * unrewarded. Past the horizon an unprocessed hand-off is left for an
 * administrator. Paused while campaigns are switched off.
 *
 * Work is a keyset page by invitation id. The cursor is saved after the page,
 * under a cluster-wide lock, and wraps to the start at the end.
 */
class ReferralHandoffRecoveryService {
	public const BATCH_SIZE = 50;
	public const GRACE_SECONDS = 600;
	public const HORIZON_SECONDS = 604800;
	public const CURSOR_KEY = 'referral_handoff_recovery_cursor';
	public const LOCK_KEY = 'libresign/referral_handoff_recovery';

	public function __construct(
		private ReferralInvitationMapper $invitations,
		private ReferralQualificationService $qualification,
		private IAppConfig $appConfig,
		private ILockingProvider $lockingProvider,
		private CampaignAccessService $access,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * @return int how many invitations were examined
	 * @throws \Throwable when the page cannot be read; the cursor then stays put
	 */
	public function recoverBatch(?\DateTimeImmutable $now = null): int {
		if (!$this->access->isEnabled()) {
			return 0;
		}
		try {
			$this->lockingProvider->acquireLock(self::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE);
		} catch (LockedException) {
			return 0;
		}

		try {
			$now ??= new \DateTimeImmutable('now', new \DateTimeZone('UTC'));
			$cursor = max(0, $this->appConfig->getValueInt(Application::APP_ID, self::CURSOR_KEY, 0));
			$batch = $this->invitations->findHandedOffWithoutConversionAfter(
				$cursor,
				$now->modify('-' . self::GRACE_SECONDS . ' seconds'),
				$now->modify('-' . self::HORIZON_SECONDS . ' seconds'),
				self::BATCH_SIZE,
			);

			foreach ($batch as $invitation) {
				try {
					$this->qualification->onInvitationHandedOff($invitation);
				} catch (\Throwable $e) {
					$this->logger->error('Referral hand-off recovery failed for an invitation', [
						'exception' => $e,
						'invitationId' => $invitation->getId(),
					]);
				}
			}

			$next = count($batch) < self::BATCH_SIZE ? 0 : (int)end($batch)->getId();
			$this->appConfig->setValueInt(Application::APP_ID, self::CURSOR_KEY, $next);
			if ($batch !== []) {
				$this->logger->info('Referral hand-off recovery examined invitations', ['count' => count($batch)]);
			}

			return count($batch);
		} finally {
			try {
				$this->lockingProvider->releaseLock(self::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE);
			} catch (\Throwable $e) {
				$this->logger->warning('Could not release the referral hand-off recovery lock', ['exception' => $e]);
			}
		}
	}
}
