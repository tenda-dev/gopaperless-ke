<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Referral;

use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Db\CampaignReferralConfigMapper;
use OCA\Libresign\Db\ReferralConversion;
use OCA\Libresign\Db\ReferralConversionMapper;
use OCA\Libresign\Db\ReferralDailyUsageMapper;
use OCA\Libresign\Db\ReferralInteractionMapper;
use OCA\Libresign\Db\ReferralInvitation;
use OCA\Libresign\Db\ReferralInvitationMapper;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Enum\Referral\ConversionStatus;
use OCA\Libresign\Enum\Referral\InvitationStatus;
use OCA\Libresign\Enum\Reward\RewardOutcome;
use OCA\Libresign\Exception\Campaign\InvitationSendFailedException;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCA\Libresign\Service\Referral\CreatedInvitation;
use OCA\Libresign\Service\Referral\InvitationEmailService;
use OCA\Libresign\Service\Referral\InvitationMailHandoffService;
use OCA\Libresign\Service\Referral\InvitationService;
use OCA\Libresign\Service\Referral\Policy\ReferralPolicy;
use OCA\Libresign\Service\Referral\Policy\ReferralPolicyService;
use OCA\Libresign\Service\Referral\Policy\ReferralUsageService;
use OCA\Libresign\Service\Referral\ReferralAttributionService;
use OCA\Libresign\Service\Referral\ReferralHandoffRecoveryService;
use OCA\Libresign\Service\Referral\ReferralQualificationService;
use OCA\Libresign\Service\Reward\RewardResult;
use OCA\Libresign\Service\Reward\RewardService;
use OCA\Libresign\Tests\Unit\Service\Campaign\CampaignFixtures;
use OCA\Libresign\Tests\Unit\Service\Referral\Mail\FakeInvitationMailer;
use OCP\DB\Exception;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IUserManager;
use OCP\Lock\ILockingProvider;
use Psr\Log\LoggerInterface;

/**
 * The real send sequence, qualification service, usage counters and recovery
 * service wired together over in-memory stand-ins for the mappers, the reward
 * service and the database. It exercises the crash windows and invariants of
 * the handoff lifecycle. It does NOT prove real transactions, row locks, the
 * unique index or SQL: those are runtime checks (see the runtime checklist).
 */
final class ReferralHandoffRecoveryScenarioTest extends \OCA\Libresign\Tests\Unit\TestCase {
	use CampaignFixtures;

	/** @var array<int, ReferralInvitation> */
	private array $invitations = [];
	/** @var array<string, ReferralConversion> keyed by conversion key */
	private array $conversions = [];
	/** @var array<int, int> rewards issued per conversion id */
	private array $rewards = [];
	/** @var array<string, array<string, int>> */
	private array $usage = [];
	private int $nextConversionId = 100;
	private int $cursor = 0;
	private CampaignStatus $campaignStatus = CampaignStatus::ACTIVE;
	private ReferralPolicy $policy;
	private ?int $failInsertTimes = 0;
	private int $commits = 0;
	private int $rollbacks = 0;
	private FakeInvitationMailer $mailer;
	private ReferralQualificationService $qualification;
	private InvitationEmailService $emails;
	private ReferralHandoffRecoveryService $recovery;
	private bool $crashAfterRecord = false;

	public function setUp(): void {
		parent::setUp();
		$this->policy = new ReferralPolicy();
		$this->mailer = new FakeInvitationMailer();

		$invitationMapper = $this->createMock(ReferralInvitationMapper::class);
		$invitationMapper->method('findById')->willReturnCallback(fn (int $id) => $this->invitations[$id] ?? null);
		$invitationMapper->method('recordMailHandoff')->willReturnCallback(function (int $id, \DateTimeInterface $at): bool {
			$i = $this->invitations[$id] ?? null;
			if ($i === null || $i->getMailHandoffAt() !== null || $i->getStatusEnum() !== InvitationStatus::ACTIVE) {
				return false;
			}
			$i->setMailHandoffAt(\DateTime::createFromInterface($at));

			return true;
		});
		$invitationMapper->method('findHandedOffWithoutConversionAfter')->willReturnCallback(function (int $after, \DateTimeInterface $before, \DateTimeInterface $since, int $limit): array {
			$processed = array_map(fn (ReferralConversion $c) => $c->getInvitationId(), $this->conversions);
			$found = array_values(array_filter($this->invitations, fn (ReferralInvitation $i) => $i->getId() > $after
				&& $i->getMailHandoffAt() !== null
				&& $i->getMailHandoffAt() < $before
				&& $i->getMailHandoffAt() > $since
				&& !in_array($i->getId(), $processed, true)));
			usort($found, fn ($a, $b) => $a->getId() <=> $b->getId());

			return array_slice($found, 0, $limit);
		});

		$conversionMapper = $this->createMock(ReferralConversionMapper::class);
		$conversionMapper->method('findByKey')->willReturnCallback(fn (string $key) => $this->conversions[$key] ?? null);
		$conversionMapper->method('insert')->willReturnCallback(function (ReferralConversion $c): ReferralConversion {
			if ($this->failInsertTimes > 0) {
				$this->failInsertTimes--;
				throw new \RuntimeException('simulated crash while writing the conversion');
			}
			if (isset($this->conversions[$c->getConversionKey()])) {
				throw new Exception('dup', Exception::REASON_UNIQUE_CONSTRAINT_VIOLATION);
			}
			$c->setId($this->nextConversionId++);
			$this->conversions[$c->getConversionKey()] = $c;

			return $c;
		});
		$conversionMapper->method('update')->willReturnArgument(0);
		$conversionMapper->method('countQualifiedByInvitation')->willReturnCallback(fn (int $id): int => count(array_filter(
			$this->conversions,
			fn (ReferralConversion $c) => $c->getInvitationId() === $id && in_array($c->getStatusEnum(), [ConversionStatus::QUALIFIED, ConversionStatus::REWARDED], true),
		)));

		$campaigns = $this->createMock(CampaignMapper::class);
		$campaigns->method('findById')->willReturnCallback(fn () => $this->campaign($this->campaignStatus));
		$configs = $this->createMock(CampaignReferralConfigMapper::class);
		$configs->method('findByCampaignId')->willReturnCallback(fn () => $this->referralConfig('INVITATION_SENT', 1));
		$configs->method('findByCampaignIdForUpdate')->willReturnCallback(fn () => $this->referralConfig('INVITATION_SENT', 1));

		$rewardService = $this->createMock(RewardService::class);
		$rewardService->method('issue')->willReturnCallback(function ($ref): RewardResult {
			$first = !isset($this->rewards[$ref->conversionId]);
			$this->rewards[$ref->conversionId] = ($this->rewards[$ref->conversionId] ?? 0) + ($first ? 1 : 0);

			return new RewardResult($first ? RewardOutcome::ISSUED : RewardOutcome::ALREADY_ISSUED);
		});

		$db = $this->createMock(IDBConnection::class);
		$db->method('commit')->willReturnCallback(function (): void {
			$this->commits++;
		});
		$db->method('rollBack')->willReturnCallback(function (): void {
			$this->rollbacks++;
		});

		$usageMapper = $this->createMock(ReferralDailyUsageMapper::class);
		$usageMapper->method('ensureRow')->willReturnCallback(function (string $u, string $d): void {
			$this->usage["$u|$d"] ??= ['attempts' => 0, 'handoffs' => 0, 'rewardables' => 0];
		});
		$usageMapper->method('tryIncrement')->willReturnCallback(function (string $u, string $d, string $col, ?int $limit): bool {
			if ($limit !== null && $this->usage["$u|$d"][$col] >= $limit) {
				return false;
			}
			$this->usage["$u|$d"][$col]++;

			return true;
		});
		$usageMapper->method('release')->willReturnCallback(function (string $u, string $d, string $col): void {
			$this->usage["$u|$d"][$col] = max(0, $this->usage["$u|$d"][$col] - 1);
		});
		$policies = $this->createMock(ReferralPolicyService::class);
		$policies->method('get')->willReturnCallback(fn () => $this->policy);
		$usage = new ReferralUsageService($usageMapper, $policies);

		$this->qualification = new ReferralQualificationService(
			$campaigns, $configs, $invitationMapper, $this->createMock(ReferralInteractionMapper::class),
			$conversionMapper, $this->createMock(ReferralAttributionService::class), $rewardService, $db,
			$this->createMock(LoggerInterface::class), $usage,
		);

		$invitationService = $this->createMock(InvitationService::class);
		$invitationService->method('create')->willReturnCallback(function (string $uuid, string $inviter): CreatedInvitation {
			$i = new ReferralInvitation();
			$i->setId(count($this->invitations) + 1);
			$i->setCampaignId(5);
			$i->setInviterUserId($inviter);
			$i->setStatusEnum(InvitationStatus::ACTIVE);
			$i->setTokenExpiresAt(new \DateTime('+1 day', new \DateTimeZone('UTC')));
			$this->invitations[$i->getId()] = $i;

			return new CreatedInvitation($i, 'https://example.test/p/ref/RAW');
		});
		$users = $this->createMock(IUserManager::class);
		$users->method('getDisplayName')->willReturn('Alice');

		$handoff = new class($invitationMapper, $this) extends InvitationMailHandoffService {
			public function __construct(private ReferralInvitationMapper $mapper, private ReferralHandoffRecoveryScenarioTest $test) {
			}

			public function recordHandoff(int $invitationId): bool {
				return $this->mapper->recordMailHandoff($invitationId, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
			}
		};
		$qualificationForSend = new class($this) extends ReferralQualificationService {
			public function __construct(private ReferralHandoffRecoveryScenarioTest $test) {
			}

			public function onInvitationHandedOff(ReferralInvitation $invitation): void {
				$this->test->afterRecord($invitation);
			}
		};
		$this->emails = new InvitationEmailService($invitationService, $this->mailer, $handoff, $qualificationForSend, $invitationMapper, $campaigns, $users, $usage);

		$access = $this->createMock(CampaignAccessService::class);
		$access->method('isEnabled')->willReturn(true);
		$config = $this->createMock(IAppConfig::class);
		$config->method('getValueInt')->willReturnCallback(fn () => $this->cursor);
		$config->method('setValueInt')->willReturnCallback(function (string $a, string $k, int $v): bool {
			$this->cursor = $v;

			return true;
		});
		$this->recovery = new ReferralHandoffRecoveryService($invitationMapper, $this->qualification, $config, $this->createMock(ILockingProvider::class), $access, $this->createMock(LoggerInterface::class));
	}

	/** Called by the send path in place of the real qualification, so a crash can be simulated. */
	public function afterRecord(ReferralInvitation $invitation): void {
		if ($this->crashAfterRecord) {
			throw new \Error('process died between recording the handoff and processing it');
		}
		$this->qualification->onInvitationHandedOff($invitation);
	}

	private function sendAndAgeTheHandoff(string $inviter = 'alice'): ReferralInvitation {
		try {
			$this->emails->createAndSend('uuid', $inviter, 'bob@example.test');
		} catch (InvitationSendFailedException) {
			// the caller sees a failure; the state is what matters
		}
		$invitation = end($this->invitations);
		if ($invitation->getMailHandoffAt() !== null) {
			// Old enough for the recovery grace period.
			$invitation->setMailHandoffAt(new \DateTime('-20 minutes', new \DateTimeZone('UTC')));
		}

		return $invitation;
	}

	private function totalRewards(): int {
		return array_sum($this->rewards);
	}

	public function testNormalSuccessMakesOneConversionAndOneRewardAndRecoveryHasNothingToDo(): void {
		$invitation = $this->sendAndAgeTheHandoff();

		$this->assertNotNull($invitation->getMailHandoffAt());
		$this->assertCount(1, $this->conversions);
		$this->assertSame(1, $this->totalRewards());
		$this->assertSame(0, $this->recovery->recoverBatch());
	}

	public function testACrashAfterTheHandoffIsRecordedStrandsItAndRecoveryCompletesItOnce(): void {
		$this->crashAfterRecord = true;
		$invitation = $this->sendAndAgeTheHandoff();
		$stamp = $invitation->getMailHandoffAt()?->format('c');

		$this->assertNotNull($invitation->getMailHandoffAt(), 'the handoff was persisted');
		$this->assertCount(0, $this->conversions, 'but nothing processed it');
		$this->assertSame(0, $this->totalRewards());

		$this->assertSame(1, $this->recovery->recoverBatch());

		$this->assertCount(1, $this->conversions);
		$this->assertSame(1, $this->totalRewards());
		$conversion = array_values($this->conversions)[0];
		$this->assertSame(\OCA\Libresign\Service\Referral\ReferralConversionKey::forHandoff($invitation->getId()), $conversion->getConversionKey());
		$this->assertSame($stamp, $invitation->getMailHandoffAt()->format('c'), 'the stored handoff time is untouched');
	}

	public function testRepeatedRecoveryNeverDuplicatesAnything(): void {
		$this->crashAfterRecord = true;
		$invitation = $this->sendAndAgeTheHandoff();
		$stamp = $invitation->getMailHandoffAt()->format('c');

		$this->recovery->recoverBatch();
		$this->recovery->recoverBatch();
		$this->recovery->recoverBatch();
		$this->qualification->onInvitationHandedOff($invitation);

		$this->assertCount(1, $this->conversions);
		$this->assertSame(1, $this->totalRewards());
		$this->assertSame($stamp, $invitation->getMailHandoffAt()->format('c'));
	}

	public function testACrashDuringQualificationLeavesNoConversionAndTheNextRecoveryCompletesIt(): void {
		$invitation = $this->sendAndAgeTheHandoff();
		// Undo the successful first pass to model "the conversion write itself crashed".
		$this->conversions = [];
		$this->rewards = [];
		$this->usage = [];
		$this->failInsertTimes = 1;
		$rollbacksBefore = $this->rollbacks;

		$this->recovery->recoverBatch();
		$this->assertCount(0, $this->conversions, 'the crashed attempt left nothing behind');
		$this->assertGreaterThan($rollbacksBefore, $this->rollbacks, 'the transaction was rolled back');

		$this->recovery->recoverBatch();
		$this->assertCount(1, $this->conversions);
		$this->assertSame(1, $this->totalRewards());
		$this->assertNotNull($invitation->getMailHandoffAt());
	}

	public function testAConversionThatExistsWithoutAnIssuedRewardIsLeftToRewardReconciliationNotDuplicated(): void {
		$this->sendAndAgeTheHandoff();
		$this->rewards = [];

		$this->assertSame(0, $this->recovery->recoverBatch(), 'a conversion exists, so this recovery has no work');
		$this->assertCount(1, $this->conversions, 'no second conversion');
		$this->assertSame(0, $this->totalRewards(), 'reward settlement belongs to the existing reward reconcile job');
	}

	public function testConcurrentAttemptsToProcessTheSameHandoffMakeOneConversionAndOneReward(): void {
		$this->crashAfterRecord = true;
		$invitation = $this->sendAndAgeTheHandoff();

		// Two workers both loaded the stranded handoff before either wrote.
		$this->qualification->onInvitationHandedOff($invitation);
		$this->qualification->onInvitationHandedOff($invitation);

		$this->assertCount(1, $this->conversions);
		$this->assertSame(1, $this->totalRewards());
	}

	public function testAFailedSendNeverProducesAHandoffConversionOrReward(): void {
		$this->mailer = new FakeInvitationMailer(failure: new \RuntimeException('rejected'));
		$this->rebuildWithMailer();

		$invitation = $this->sendAndAgeTheHandoff();

		$this->assertNull($invitation->getMailHandoffAt());
		$this->assertCount(0, $this->conversions);
		$this->assertSame(0, $this->totalRewards());
		$this->assertSame(0, $this->recovery->recoverBatch(), 'nothing handed off, so nothing to recover');
		$this->assertSame(0, $this->usage['alice|' . ReferralDailyUsageMapper::dayOf(new \DateTimeImmutable('now', new \DateTimeZone('UTC')))]['handoffs'], 'the handoff slot was returned');
	}

	private function rebuildWithMailer(): void {
		$ref = new \ReflectionProperty(InvitationEmailService::class, 'mailer');
		$ref->setValue($this->emails, $this->mailer);
	}

	public function testARevokedInvitationNeverQualifiesEvenThroughRecovery(): void {
		$this->crashAfterRecord = true;
		$invitation = $this->sendAndAgeTheHandoff();
		$invitation->setStatusEnum(InvitationStatus::REVOKED);

		$this->recovery->recoverBatch();

		$this->assertCount(0, $this->conversions);
		$this->assertSame(0, $this->totalRewards());
	}

	public function testARetiredCampaignDoesNotRewardARecoveredHandoff(): void {
		$this->crashAfterRecord = true;
		$this->sendAndAgeTheHandoff();
		$this->campaignStatus = CampaignStatus::RETIRED;

		$this->recovery->recoverBatch();

		$this->assertCount(0, $this->conversions);
		$this->assertSame(0, $this->totalRewards());
	}

	public function testTheDailyRewardableLimitHoldsThroughRecoveryAndIsDeterministic(): void {
		$this->policy = new ReferralPolicy(dailyRewardableInvitations: 1);
		$this->crashAfterRecord = true;
		$first = $this->sendAndAgeTheHandoff();
		$second = $this->sendAndAgeTheHandoff();

		$this->recovery->recoverBatch();
		$this->recovery->recoverBatch();

		$this->assertCount(1, $this->conversions, 'one handoff is rewardable per day; the other is not');
		$this->assertSame(1, $this->totalRewards());
		$this->assertNotNull($first->getMailHandoffAt());
		$this->assertNotNull($second->getMailHandoffAt(), 'the denied invitation is still a recorded handoff');
	}

	public function testAHandoffOlderThanTheHorizonIsNoLongerRecoveredAutomatically(): void {
		$this->crashAfterRecord = true;
		$invitation = $this->sendAndAgeTheHandoff();
		$invitation->setMailHandoffAt(new \DateTime('-8 days', new \DateTimeZone('UTC')));

		$this->assertSame(0, $this->recovery->recoverBatch());
		$this->assertCount(0, $this->conversions);
	}

	public function testAHandoffInsideTheGracePeriodIsNotRacedByRecovery(): void {
		$this->crashAfterRecord = true;
		try {
			$this->emails->createAndSend('uuid', 'alice', 'bob@example.test');
		} catch (InvitationSendFailedException) {
		}

		$this->assertSame(0, $this->recovery->recoverBatch());
	}

	public function testAHandoffThatBecomesEligibleBehindTheCursorIsFoundOnceTheScanWraps(): void {
		// 119 handed-off invitations that can never qualify (revoked) keep every page full.
		for ($id = 1; $id <= 120; $id++) {
			$i = new ReferralInvitation();
			$i->setId($id);
			$i->setCampaignId(5);
			$i->setInviterUserId('mallory');
			$i->setStatusEnum($id === 5 ? InvitationStatus::ACTIVE : InvitationStatus::REVOKED);
			$i->setMailHandoffAt(new \DateTime($id === 5 ? '-5 minutes' : '-1 hour', new \DateTimeZone('UTC')));
			$this->invitations[$id] = $i;
		}

		// Invitation 5 is still inside the grace period while the cursor moves past it.
		$this->recovery->recoverBatch();
		$this->recovery->recoverBatch();
		$this->assertGreaterThan(5, $this->cursor, 'the cursor is now ahead of invitation 5');
		$this->assertCount(0, $this->conversions);

		// It becomes eligible behind the cursor. The scan wraps at the first short page.
		$this->invitations[5]->setMailHandoffAt(new \DateTime('-20 minutes', new \DateTimeZone('UTC')));
		$runs = 0;
		while ($this->conversions === [] && $runs < 10) {
			$this->recovery->recoverBatch();
			$runs++;
		}

		$this->assertCount(1, $this->conversions, 'invitation 5 was recovered');
		$this->assertLessThanOrEqual(3, $runs, 'within one pass over the remaining pages');
		$this->assertSame(1, $this->totalRewards());
	}
}
