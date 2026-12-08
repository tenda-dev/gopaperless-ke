<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Referral;

use OCA\Libresign\Db\ReferralConversion;
use OCA\Libresign\Db\ReferralConversionMapper;
use OCA\Libresign\Db\ReferralInteraction;
use OCA\Libresign\Enum\Referral\ConversionStatus;
use OCA\Libresign\Enum\Referral\ReferralTrigger;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCA\Libresign\Service\Referral\ReferralConversionKey;
use OCA\Libresign\Service\Referral\ReferralPendingRecoveryService;
use OCA\Libresign\Service\Referral\ReferralQualificationService;
use OCP\IAppConfig;
use OCP\IUser;
use OCP\IUserManager;
use OCP\Lock\ILockingProvider;
use OCP\Lock\LockedException;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class ReferralPendingRecoveryServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private const INTERACTION_ID = '11111111-2222-4333-8444-555555555555';

	private ReferralConversionMapper&MockObject $conversions;
	private ReferralQualificationService&MockObject $qualification;
	private IUserManager&MockObject $users;
	private IAppConfig&MockObject $appConfig;
	private ILockingProvider&MockObject $locks;
	private CampaignAccessService&MockObject $access;
	private bool $campaignsEnabled = true;
	private LoggerInterface&MockObject $logger;
	private ReferralPendingRecoveryService $service;
	/** @var list<string> */
	private array $events = [];
	private int $storedCursor = 0;

	public function setUp(): void {
		parent::setUp();
		$this->conversions = $this->createMock(ReferralConversionMapper::class);
		$this->qualification = $this->createMock(ReferralQualificationService::class);
		$this->users = $this->createMock(IUserManager::class);
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->locks = $this->createMock(ILockingProvider::class);
		$this->access = $this->createMock(CampaignAccessService::class);
		$this->access->method('isEnabled')->willReturnCallback(fn () => $this->campaignsEnabled);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->service = new ReferralPendingRecoveryService(
			$this->conversions, $this->qualification, $this->users, $this->appConfig, $this->locks, $this->access, $this->logger,
		);

		$this->appConfig->method('getValueInt')->willReturnCallback(fn () => $this->storedCursor);
		$this->appConfig->method('setValueInt')->willReturnCallback(function (string $app, string $key, int $value) {
			$this->assertSame(ReferralPendingRecoveryService::CURSOR_KEY, $key);
			$this->events[] = 'cursor:' . $value;
			$this->storedCursor = $value;

			return true;
		});
		$this->locks->method('acquireLock')->willReturnCallback(function () {
			$this->events[] = 'lock';
		});
		$this->locks->method('releaseLock')->willReturnCallback(function () {
			$this->events[] = 'unlock';
		});
	}

	private function interaction(string $occurred = '-10 days', string $expires = '+10 days'): ReferralInteraction {
		$interaction = new ReferralInteraction();
		$interaction->setInteractionId(self::INTERACTION_ID);
		$interaction->setOccurredAt(new \DateTime($occurred, new \DateTimeZone('UTC')));
		$interaction->setAttributionExpiresAt(new \DateTime($expires, new \DateTimeZone('UTC')));

		return $interaction;
	}

	private function conversion(string $action, int $id = 42, string $createdAt = '-9 days'): ReferralConversion {
		$conversion = new ReferralConversion();
		$conversion->setId($id);
		$conversion->setCampaignId(5);
		$conversion->setInvitationId(3);
		$conversion->setInteractionId(self::INTERACTION_ID);
		$conversion->setInvitedUserId('bob');
		$conversion->setQualifyingAction($action);
		$conversion->setConversionKey(ReferralConversionKey::forUser(5, 'bob'));
		$conversion->setStatusEnum(ConversionStatus::PENDING);
		$conversion->setCreatedAt(new \DateTime($createdAt, new \DateTimeZone('UTC')));

		return $conversion;
	}

	private function userWithLastLogin(int $lastLogin): IUser&MockObject {
		$user = $this->createMock(IUser::class);
		$user->method('getLastLogin')->willReturn($lastLogin);
		$this->users->method('get')->with('bob')->willReturn($user);

		return $user;
	}

	private function openWindow(?ReferralInteraction $interaction = null): ReferralInteraction {
		$interaction ??= $this->interaction();
		$this->qualification->method('openPendingInteraction')->willReturn($interaction);

		return $interaction;
	}

	// --- REGISTRATION_COMPLETED evidence -------------------------------------

	public function testAnAccountBindingForAnExistingAccountIsRecoveredAsRegistration(): void {
		$this->openWindow();
		$this->userWithLastLogin(0);
		$conversion = $this->conversion('REGISTRATION_COMPLETED');
		$this->qualification->expects($this->once())->method('applyVerifiedEvent')->with($conversion, ReferralTrigger::ACCOUNT_CREATED);

		$this->service->recover($conversion);
	}

	public function testAPendingRowThatIsNotAnAccountBindingIsNotProofOfRegistration(): void {
		$this->openWindow();
		$this->userWithLastLogin(time());
		$conversion = $this->conversion('REGISTRATION_COMPLETED');
		// A click-shaped key, or the key of another user, is not what binding creates.
		$conversion->setConversionKey(ReferralConversionKey::forClick(3, self::INTERACTION_ID));
		$other = $this->conversion('REGISTRATION_COMPLETED', 43);
		$other->setConversionKey(ReferralConversionKey::forUser(5, 'mallory'));
		$this->qualification->expects($this->never())->method('applyVerifiedEvent');

		$this->service->recover($conversion);
		$this->service->recover($other);
	}

	public function testARowWithoutAnInvitedUserIsNeverRecovered(): void {
		$this->openWindow();
		$conversion = $this->conversion('REGISTRATION_COMPLETED');
		$conversion->setInvitedUserId(null);
		$this->users->expects($this->never())->method('get');
		$this->qualification->expects($this->never())->method('applyVerifiedEvent');

		$this->service->recover($conversion);
	}

	public function testADeletedAccountIsNotRecovered(): void {
		$this->openWindow();
		$this->users->method('get')->willReturn(null);
		$this->qualification->expects($this->never())->method('applyVerifiedEvent');

		$this->service->recover($this->conversion('REGISTRATION_COMPLETED'));
	}

	public function testABindingCreatedBeforeItsInteractionIsNotProof(): void {
		$this->openWindow($this->interaction('-5 days', '+10 days'));
		$this->userWithLastLogin(0);
		$this->qualification->expects($this->never())->method('applyVerifiedEvent');

		$this->service->recover($this->conversion('REGISTRATION_COMPLETED', 42, '-9 days'));
	}

	public function testABindingCreatedAfterItsWindowClosedIsNotProof(): void {
		$this->openWindow($this->interaction('-20 days', '-10 days'));
		$this->userWithLastLogin(0);
		$this->qualification->expects($this->never())->method('applyVerifiedEvent');

		$this->service->recover($this->conversion('REGISTRATION_COMPLETED', 42, '-9 days'));
	}

	// --- FIRST_LOGIN evidence -------------------------------------------------

	public function testALoginAfterTheInteractionAndInsideTheWindowIsRecovered(): void {
		$this->openWindow();
		$this->userWithLastLogin(time() - 86400);
		$conversion = $this->conversion('FIRST_LOGIN');
		$this->qualification->expects($this->once())->method('applyVerifiedEvent')->with($conversion, ReferralTrigger::FIRST_LOGIN);

		$this->service->recover($conversion);
	}

	public function testAHistoricalLoginThatPredatesTheInteractionDoesNotQualify(): void {
		$this->openWindow($this->interaction('-10 days'));
		$this->userWithLastLogin(time() - 30 * 86400);
		$this->qualification->expects($this->never())->method('applyVerifiedEvent');

		$this->service->recover($this->conversion('FIRST_LOGIN'));
	}

	public function testAnAccountThatNeverLoggedInDoesNotQualify(): void {
		$this->openWindow();
		$this->userWithLastLogin(0);
		$this->qualification->expects($this->never())->method('applyVerifiedEvent');

		$this->service->recover($this->conversion('FIRST_LOGIN'));
	}

	public function testALoginAtOrAfterTheWindowEndDoesNotQualify(): void {
		$interaction = $this->openWindow($this->interaction('-10 days', '+1 day'));
		$this->userWithLastLogin($interaction->getAttributionExpiresAt()->getTimestamp());
		$this->qualification->expects($this->never())->method('applyVerifiedEvent');

		$this->service->recover($this->conversion('FIRST_LOGIN'));
	}

	// --- no safe evidence -----------------------------------------------------

	/** @dataProvider actionsWithoutEvidence */
	public function testActionsWithoutProvableEvidenceAreLeftToTheirLiveEvents(string $action): void {
		$this->openWindow();
		$this->userWithLastLogin(time());
		$this->qualification->expects($this->never())->method('applyVerifiedEvent');

		$this->service->recover($this->conversion($action));
	}

	public static function actionsWithoutEvidence(): array {
		return [['FIRST_SIGNATURE'], ['FIRST_PAID_PURCHASE'], ['LINK_CLICKED']];
	}

	public function testAClosedOrUnassessableConversionIsNotEvaluated(): void {
		$this->qualification->method('openPendingInteraction')->willReturn(null);
		$this->users->expects($this->never())->method('get');
		$this->qualification->expects($this->never())->method('applyVerifiedEvent');

		$this->service->recover($this->conversion('FIRST_LOGIN'));
	}

	// --- batching, cursor, locking ---------------------------------------------

	/** @return list<ReferralConversion> */
	private function page(int $from, int $count): array {
		$page = [];
		for ($id = $from; $id < $from + $count; $id++) {
			$page[] = $this->conversion('FIRST_SIGNATURE', $id);
		}

		return $page;
	}

	public function testAFullPageAdvancesTheCursorToItsLastIdAfterProcessing(): void {
		$this->storedCursor = 100;
		$this->conversions->expects($this->once())->method('findPendingAccountConversionsAfter')
			->with(100, ReferralPendingRecoveryService::BATCH_SIZE)
			->willReturn($this->page(101, ReferralPendingRecoveryService::BATCH_SIZE));
		$this->qualification->method('openPendingInteraction')->willReturnCallback(function () {
			$this->events[] = 'process';

			return null;
		});

		$this->assertSame(ReferralPendingRecoveryService::BATCH_SIZE, $this->service->recoverBatch());

		$this->assertSame(150, $this->storedCursor);
		$this->assertSame(
			array_merge(['lock'], array_fill(0, ReferralPendingRecoveryService::BATCH_SIZE, 'process'), ['cursor:150', 'unlock']),
			$this->events,
			'every record is handled before the cursor is written, and the lock spans both',
		);
	}

	public function testAShortPageWrapsTheCursorSoEveryRowIsRevisited(): void {
		$this->storedCursor = 150;
		$this->conversions->method('findPendingAccountConversionsAfter')->willReturn($this->page(151, 3));
		$this->qualification->method('openPendingInteraction')->willReturn(null);

		$this->service->recoverBatch();

		$this->assertSame(0, $this->storedCursor);
	}

	public function testAnEmptyPageAlsoWraps(): void {
		$this->storedCursor = 999;
		$this->conversions->method('findPendingAccountConversionsAfter')->willReturn([]);

		$this->assertSame(0, $this->service->recoverBatch());
		$this->assertSame(0, $this->storedCursor);
	}

	public function testANegativeStoredCursorIsTreatedAsTheStart(): void {
		$this->storedCursor = -7;
		$this->conversions->expects($this->once())->method('findPendingAccountConversionsAfter')->with(0, $this->anything())->willReturn([]);

		$this->service->recoverBatch();
	}

	public function testAFailedPageQueryNeverMovesTheCursorAndStillReleasesTheLock(): void {
		$this->storedCursor = 100;
		$this->conversions->method('findPendingAccountConversionsAfter')->willThrowException(new \RuntimeException('db down'));

		try {
			$this->service->recoverBatch();
			$this->fail('The query failure must reach the job, which logs it');
		} catch (\RuntimeException $e) {
			$this->assertSame('db down', $e->getMessage());
		}

		$this->assertSame(100, $this->storedCursor);
		$this->assertNotContains('cursor:0', $this->events);
		$this->assertSame(['lock', 'unlock'], $this->events);
	}

	public function testOneRecordFailingIsIsolatedAndTheRestOfThePageStillRuns(): void {
		$rows = $this->page(1, 3);
		$this->conversions->method('findPendingAccountConversionsAfter')->willReturn($rows);
		$seen = [];
		$this->qualification->method('openPendingInteraction')->willReturnCallback(function (ReferralConversion $c) use (&$seen) {
			$seen[] = $c->getId();
			if ($c->getId() === 2) {
				throw new \RuntimeException('transient');
			}

			return null;
		});
		$this->logger->expects($this->once())->method('error')->with($this->anything(), $this->callback(
			fn (array $context) => $context['conversionId'] === 2,
		));

		$this->assertSame(3, $this->service->recoverBatch());

		$this->assertSame([1, 2, 3], $seen);
		$this->assertSame(0, $this->storedCursor);
	}

	public function testAFailedRecordIsRevisitedOnTheNextPass(): void {
		// Two passes over a short list: the cursor wraps, so the row that failed
		// the first time is attempted again, and a row that succeeded is no
		// longer pending and does not come back.
		$attempts = 0;
		$this->conversions->method('findPendingAccountConversionsAfter')->willReturnOnConsecutiveCalls(
			$this->page(1, 2),
			[$this->conversion('FIRST_SIGNATURE', 2)],
		);
		$this->qualification->method('openPendingInteraction')->willReturnCallback(function (ReferralConversion $c) use (&$attempts) {
			if ($c->getId() === 2 && ++$attempts === 1) {
				throw new \RuntimeException('transient');
			}

			return null;
		});

		$this->service->recoverBatch();
		$this->service->recoverBatch();

		$this->assertSame(2, $attempts, 'conversion 2 was attempted again after its first failure');
	}

	public function testAnExecutionHoldingTheLockExcludesAnotherOne(): void {
		$locks = $this->createMock(ILockingProvider::class);
		$locks->method('acquireLock')->willThrowException(new LockedException('libresign/referral_pending_recovery'));
		$locks->expects($this->never())->method('releaseLock');
		$this->conversions->expects($this->never())->method('findPendingAccountConversionsAfter');
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->expects($this->never())->method('setValueInt');
		$service = new ReferralPendingRecoveryService($this->conversions, $this->qualification, $this->users, $this->appConfig, $locks, $this->access, $this->logger);

		$this->assertSame(0, $service->recoverBatch());
	}

	public function testAFailureToReleaseTheLockIsLoggedNotThrown(): void {
		$locks = $this->createMock(ILockingProvider::class);
		$locks->method('releaseLock')->willThrowException(new \RuntimeException('gone'));
		$this->conversions->method('findPendingAccountConversionsAfter')->willReturn([]);
		$this->logger->expects($this->once())->method('warning');
		$service = new ReferralPendingRecoveryService($this->conversions, $this->qualification, $this->users, $this->appConfig, $locks, $this->access, $this->logger);

		$this->assertSame(0, $service->recoverBatch());
	}

	// --- campaigns_enabled -----------------------------------------------------

	public function testDisabledRecoveryDoesNothingAtAll(): void {
		$this->campaignsEnabled = false;
		$this->storedCursor = 100;
		$this->locks = $this->createMock(ILockingProvider::class);
		$this->locks->expects($this->never())->method('acquireLock');
		$this->locks->expects($this->never())->method('releaseLock');
		$this->appConfig = $this->createMock(IAppConfig::class);
		$this->appConfig->expects($this->never())->method('getValueInt');
		$this->appConfig->expects($this->never())->method('setValueInt');
		$this->conversions = $this->createMock(ReferralConversionMapper::class);
		$this->conversions->expects($this->never())->method('findPendingAccountConversionsAfter');
		$this->conversions->expects($this->never())->method('closePending');
		$this->conversions->expects($this->never())->method('update');
		$this->users = $this->createMock(IUserManager::class);
		$this->users->expects($this->never())->method('get');
		$this->qualification = $this->createMock(ReferralQualificationService::class);
		$this->qualification->expects($this->never())->method('openPendingInteraction');
		$this->qualification->expects($this->never())->method('applyVerifiedEvent');
		$service = new ReferralPendingRecoveryService($this->conversions, $this->qualification, $this->users, $this->appConfig, $this->locks, $this->access, $this->logger);

		$this->assertSame(0, $service->recoverBatch());
	}

	public function testEnabledRecoveryDiscoversEvaluatesAndQualifiesThroughTheExistingPath(): void {
		$this->campaignsEnabled = true;
		$this->userWithLastLogin(0);
		$conversion = $this->conversion('REGISTRATION_COMPLETED');
		$this->conversions->expects($this->once())->method('findPendingAccountConversionsAfter')->with(0, ReferralPendingRecoveryService::BATCH_SIZE)->willReturn([$conversion]);
		$this->openWindow();
		$this->qualification->expects($this->once())->method('applyVerifiedEvent')->with($conversion, ReferralTrigger::ACCOUNT_CREATED);

		$this->assertSame(1, $this->service->recoverBatch());

		$this->assertSame(['lock', 'cursor:0', 'unlock'], $this->events);
	}

	public function testPausingRecoveryKeepsPendingWorkAndReEnablingResumesIt(): void {
		$this->userWithLastLogin(0);
		$conversion = $this->conversion('REGISTRATION_COMPLETED');
		$this->storedCursor = 0;
		$queries = 0;
		$this->conversions->method('findPendingAccountConversionsAfter')->willReturnCallback(function () use ($conversion, &$queries) {
			$queries++;

			return $conversion->getStatusEnum() === ConversionStatus::PENDING ? [$conversion] : [];
		});
		$this->openWindow();
		$applied = 0;
		$this->qualification->method('applyVerifiedEvent')->willReturnCallback(function () use (&$applied) {
			$applied++;
		});

		// Disabled: the conversion is eligible but untouched, and nothing moves.
		$this->campaignsEnabled = false;
		$this->assertSame(0, $this->service->recoverBatch());
		$this->assertSame(0, $queries);
		$this->assertSame(0, $applied);
		$this->assertSame(ConversionStatus::PENDING, $conversion->getStatusEnum());
		$this->assertSame([], $this->events, 'no lock and no cursor write while disabled');
		$this->assertSame(0, $this->storedCursor);

		// Enabled again: the same conversion is picked up and qualified.
		$this->campaignsEnabled = true;
		$this->assertSame(1, $this->service->recoverBatch());
		$this->assertSame(1, $queries);
		$this->assertSame(1, $applied);
	}
}
