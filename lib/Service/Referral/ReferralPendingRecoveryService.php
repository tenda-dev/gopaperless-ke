<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Db\ReferralConversion;
use OCA\Libresign\Db\ReferralConversionMapper;
use OCA\Libresign\Db\ReferralInteraction;
use OCA\Libresign\Enum\Referral\ReferralQualifyingAction;
use OCA\Libresign\Enum\Referral\ReferralTrigger;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use Psr\Log\LoggerInterface;

/**
 * Recovers account-based conversions stranded in PENDING.
 *
 * The listeners that qualify them are deliberately non-fatal, so a transient
 * failure while handling an event that fires once (a first login, an account
 * creation) leaves a valid conversion pending with nobody left to retry it.
 * This service re-evaluates such conversions, but only for a trigger it can
 * prove from existing data happened:
 *
 *  - REGISTRATION_COMPLETED: the conversion is a genuine account binding (its
 *    key is the deterministic key of that Campaign and user, and it was created
 *    while its interaction was attributable) and the account still exists.
 *  - FIRST_LOGIN: the account exists and its last login falls strictly after
 *    the referral interaction and before its attribution window closes. A login
 *    that predates the interaction proves nothing.
 *  - FIRST_SIGNATURE and FIRST_PAID_PURCHASE: no equivalent evidence exists in
 *    the data model, so they are left to their live events.
 *
 * Qualification itself goes through ReferralQualificationService and the
 * Campaign's evaluator, so every Campaign and invitation rule, the per-invitation
 * cap and the exactly-once reward guarantee apply unchanged. Conversions whose
 * attribution window closed, or whose Campaign was retired, are closed as expired.
 *
 * Work is a bounded keyset page over pending conversions, ordered by id. The
 * position is persisted only after the page has been processed, and wraps to the
 * start when the end is reached, so every pending conversion is revisited
 * regardless of how many are waiting. A record that fails is logged and passed
 * over; it is revisited on the next pass.
 */
class ReferralPendingRecoveryService {
	public const BATCH_SIZE = 50;
	public const CURSOR_KEY = 'referral_pending_recovery_cursor';
	public const LOCK_KEY = 'libresign/referral_pending_recovery';

	public function __construct(
		private ReferralConversionMapper $conversionMapper,
		private ReferralQualificationService $qualification,
		private IUserManager $userManager,
		private IAppConfig $appConfig,
		private ILockingProvider $lockingProvider,
		private CampaignAccessService $access,
		private LoggerInterface $logger,
	) {
	}

	/**
	 * Processes one page. Returns how many conversions were examined; zero also
	 * when campaigns are disabled or another execution holds the lock.
	 *
	 * @throws \Throwable when the page cannot be read or the cursor cannot be
	 *                    saved; the cursor is then left where it was
	 */
	public function recoverBatch(): int {
		// `campaigns_enabled` pauses new qualification. While it is off nothing
		// here runs: no lock, no cursor, no query, no evidence check, and no
		// expiry, so pending conversions wait unchanged until it is switched on
		// again. Rewards of conversions that already qualified are settled by the
		// reconcile job independently of this flag.
		if (!$this->access->isEnabled()) {
			return 0;
		}

		try {
			// A cluster-wide exclusive lock, so two executions can neither process
			// the same page nor overwrite each other's cursor. The TimedJob
			// reservation should already prevent overlap; this does not rely on it.
			$this->lockingProvider->acquireLock(self::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE);
		} catch (LockedException) {
			$this->logger->debug('Referral pending recovery already running; skipping');

			return 0;
		}

		try {
			$cursor = max(0, $this->appConfig->getValueInt(Application::APP_ID, self::CURSOR_KEY, 0));
			$batch = $this->conversionMapper->findPendingAccountConversionsAfter($cursor, self::BATCH_SIZE);

			foreach ($batch as $conversion) {
				try {
					$this->recover($conversion);
				} catch (\Throwable $e) {
					$this->logger->error('Referral pending recovery failed for a conversion', [
						'exception' => $e,
						'conversionId' => $conversion->getId(),
					]);
				}
			}

			// A short page means the end was reached: start over next time.
			$next = count($batch) < self::BATCH_SIZE ? 0 : (int)end($batch)->getId();
			$this->appConfig->setValueInt(Application::APP_ID, self::CURSOR_KEY, $next);

			return count($batch);
		} finally {
			try {
				$this->lockingProvider->releaseLock(self::LOCK_KEY, ILockingProvider::LOCK_EXCLUSIVE);
			} catch (\Throwable $e) {
				$this->logger->warning('Could not release the referral recovery lock', ['exception' => $e]);
			}
		}
	}

	/**
	 * @throws \Throwable
	 */
	public function recover(ReferralConversion $conversion): void {
		$interaction = $this->qualification->openPendingInteraction($conversion);
		if ($interaction === null) {
			return;
		}

		$trigger = $this->verifiedTrigger($conversion, $interaction);
		if ($trigger === null) {
			return;
		}

		$this->qualification->applyVerifiedEvent($conversion, $trigger);
	}

	/**
	 * The trigger that provably happened for this conversion, or null.
	 */
	private function verifiedTrigger(ReferralConversion $conversion, ReferralInteraction $interaction): ?ReferralTrigger {
		$userId = $conversion->getInvitedUserId();
		if ($userId === null || $userId === '' || !$this->isAccountBinding($conversion, $userId, $interaction)) {
			return null;
		}
		$user = $this->userManager->get($userId);
		if ($user === null) {
			return null;
		}

		return match ($conversion->getQualifyingActionEnum()) {
			ReferralQualifyingAction::REGISTRATION_COMPLETED => ReferralTrigger::ACCOUNT_CREATED,
			ReferralQualifyingAction::FIRST_LOGIN => $this->loggedInDuringAttribution($user, $interaction) ? ReferralTrigger::FIRST_LOGIN : null,
			default => null,
		};
	}

	/**
	 * Whether the row is what bindNewAccount creates: keyed by Campaign and user,
	 * and created while its interaction was attributable. A pending row that only
	 * claims an invited user is not proof of anything.
	 */
	private function isAccountBinding(ReferralConversion $conversion, string $userId, ReferralInteraction $interaction): bool {
		$boundAt = $conversion->getCreatedAt();

		return $conversion->getConversionKey() === ReferralConversionKey::forUser($conversion->getCampaignId(), $userId)
			&& $conversion->getInteractionId() === $interaction->getInteractionId()
			&& $boundAt >= $interaction->getOccurredAt()
			&& $interaction->isAttributableAt($boundAt);
	}

	private function loggedInDuringAttribution(IUser $user, ReferralInteraction $interaction): bool {
		$lastLogin = $user->getLastLogin();

		return $lastLogin > $interaction->getOccurredAt()->getTimestamp()
			&& $lastLogin < $interaction->getAttributionExpiresAt()->getTimestamp();
	}
}
