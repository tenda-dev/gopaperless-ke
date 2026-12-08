<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Listener;

use OCA\Libresign\BackgroundJob\UserDeleted;
use OCA\Libresign\Db\ReferralAttributionMapper;
use OCA\Libresign\Listener\UserDeletedListener;
use OCP\BackgroundJob\IJobList;
use OCP\IUser;
use OCP\User\Events\UserDeletedEvent;
use Psr\Log\LoggerInterface;

final class UserDeletedListenerReferralTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private function event(string $uid): UserDeletedEvent {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn($uid);
		$user->method('getDisplayName')->willReturn('Bob');

		return new UserDeletedEvent($user);
	}

	public function testTheDeletedUsersAttributionRowsAreRemovedAndTheDeletionJobStillQueued(): void {
		$attributions = $this->createMock(ReferralAttributionMapper::class);
		$attributions->expects($this->once())->method('deleteByUser')->with('bob');
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects($this->once())->method('add')->with(UserDeleted::class, ['user_id' => 'bob', 'display_name' => 'Bob']);

		(new UserDeletedListener($jobs, $attributions, $this->createMock(LoggerInterface::class)))->handle($this->event('bob'));
	}

	public function testACleanupFailureNeverStopsTheDeletionJob(): void {
		$attributions = $this->createMock(ReferralAttributionMapper::class);
		$attributions->method('deleteByUser')->willThrowException(new \RuntimeException('down'));
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects($this->once())->method('add');
		$logger = $this->createMock(LoggerInterface::class);
		$logger->expects($this->once())->method('error');

		(new UserDeletedListener($jobs, $attributions, $logger))->handle($this->event('bob'));
	}

	public function testAnEmptyUidTouchesNothing(): void {
		$attributions = $this->createMock(ReferralAttributionMapper::class);
		$attributions->expects($this->never())->method('deleteByUser');
		$jobs = $this->createMock(IJobList::class);
		$jobs->expects($this->never())->method('add');

		(new UserDeletedListener($jobs, $attributions, $this->createMock(LoggerInterface::class)))->handle($this->event(''));
	}
}
