<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2024-2024 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Listener;

use OCA\Libresign\BackgroundJob\UserDeleted;
use OCA\Libresign\Db\ReferralAttributionMapper;
use OCP\BackgroundJob\IJobList;
use OCP\EventDispatcher\Event;
use OCP\EventDispatcher\IEventListener;
use OCP\User\Events\UserDeletedEvent;
use Psr\Log\LoggerInterface;

/** @template-implements IEventListener<UserDeletedEvent> */
class UserDeletedListener implements IEventListener {
	public function __construct(
		private IJobList $jobList,
		private ReferralAttributionMapper $referralAttributions,
		private LoggerInterface $logger,
	) {
	}

	#[\Override]
	public function handle(Event $event): void {
		if (!($event instanceof UserDeletedEvent)) {
			return;
		}
		if (!$event->getUser()->getUID()) {
			return;
		}

		// A uid can be registered again; it must not inherit this account's
		// invitation attribution. Never allowed to stop the deletion.
		try {
			$this->referralAttributions->deleteByUser($event->getUser()->getUID());
		} catch (\Throwable $e) {
			$this->logger->error('Referral attribution cleanup failed', ['exception' => $e]);
		}

		$this->jobList->add(UserDeleted::class, [
			'user_id' => $event->getUser()->getUID(),
			'display_name' => $event->getUser()->getDisplayName(),
		]);
	}
}
