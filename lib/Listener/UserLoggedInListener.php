<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Libresign\Listener;

use OCA\Libresign\Service\AccountService;
use OCA\Libresign\Service\RequesterIdentityService;
use OCA\Libresign\Service\SecurySignService;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserLoggedInEvent;
use Psr\Log\LoggerInterface;

/** @template-implements IEventListener<UserLoggedInEvent> */
class UserLoggedInListener implements IEventListener {
	public function __construct(
		private AccountService $accountService,
		private RequesterIdentityService $requesterIdentityService,
		private SecurySignService $securySignService,
		private LoggerInterface $logger,
	) {
	}
	#[\Override]
	public function handle(Event $event): void {
		if (!($event instanceof UserLoggedInEvent)) {
			return;
		}
		$user = $event->getUser();
		try {
			$this->accountService->recoverMissingEmailFromUid($user);
		} catch (\Throwable $e) {
			$this->logger->error('[UserLoggedInListener] account email recovery failed', ['exception' => $e]);
		}
		try {
			if (!$this->securySignService->applies()) {
				return;
			}
			$this->requesterIdentityService->synchronizeForUser($user->getUID());
		} catch (\Throwable $e) {
			// Identity sync is best-effort: login must never be interrupted.
			$this->logger->warning('[UserLoggedInListener] requester identity synchronization failed', ['exception' => $e]);
		}
	}
}
