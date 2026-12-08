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
use OCA\Libresign\Exception\Campaign\InvitationRenewalRequiredException;
use OCA\Libresign\Exception\Campaign\InvitationSendBusyException;
use OCA\Libresign\Exception\Campaign\InvitationSendFailedException;
use OCA\Libresign\Exception\Campaign\RecipientUnavailableException;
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
use OCA\Libresign\Service\Referral\ReferralLinkBuilder;
use OCA\Libresign\Service\Referral\ReferralQualificationService;
use OCA\Libresign\Service\Referral\ReferralTokenService;
use OCA\Libresign\Service\Referral\ReferralTokenVault;
use OCA\Libresign\Service\Referral\RegisteredAccountLookup;
use OCA\Libresign\Service\Reward\RewardResult;
use OCA\Libresign\Service\Reward\RewardService;
use OCA\Libresign\Tests\Unit\Service\Campaign\CampaignFixtures;
use OCA\Libresign\Tests\Unit\Service\Referral\Mail\FakeInvitationMailer;
use OCP\DB\Exception;
use OCP\IAppConfig;
use OCP\IDBConnection;
use OCP\IURLGenerator;
use OCP\IUserManager;
use OCP\Lock\ILockingProvider;
use OCP\Security\ICrypto;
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
	private bool $accountExists = false;
	private int $failRecordTimes = 0;
	private ReferralTokenService $tokens;

	public function setUp(): void {
		parent::setUp();
		$this->policy = new ReferralPolicy();
		$this->mailer = new FakeInvitationMailer();

		$invitationMapper = $this->createMock(ReferralInvitationMapper::class);
		$invitationMapper->method('findById')->willReturnCallback(fn (int $id) => $this->invitations[$id] ?? null);
		$invitationMapper->method('recordMailHandoff')->willReturnCallback(function (int $id, \DateTimeInterface $at): bool {
			if ($this->failRecordTimes > 0) {
				$this->failRecordTimes--;
				throw new Exception('simulated database failure after the transport accepted the message');
			}
			$i = $this->invitations[$id] ?? null;
			if ($i === null || $i->getMailHandoffAt() !== null || $i->getStatusEnum() !== InvitationStatus::ACTIVE) {
				return false;
			}
			$i->setMailHandoffAt(\DateTime::createFromInterface($at));

			return true;
		});
		$invitationMapper->method('findByRecipientAndCampaign')->willReturnCallback(function (string $email, int $campaignId): ?ReferralInvitation {
			foreach ($this->invitations as $i) {
				if ($i->getRecipientEmail() === $email && $i->getCampaignId() === $campaignId) {
					return $i;
				}
			}

			return null;
		});
		// The same rules as the SQL: active, unexpired, and the previous claim
		// aged out of the lease (never handed off) or the cooldown (handed off).
		$invitationMapper->method('claimSend')->willReturnCallback(function (int $id, \DateTimeInterface $now, int $lease, int $cooldown): bool {
			$i = $this->invitations[$id] ?? null;
			if ($i === null || $i->getStatusEnum() !== InvitationStatus::ACTIVE || $i->getTokenExpiresAt() <= $now) {
				return false;
			}
			$claimed = $i->getMailSendClaimedAt();
			$window = $i->getMailHandoffAt() === null ? $lease : $cooldown;
			if ($claimed !== null && $claimed >= \DateTimeImmutable::createFromInterface($now)->modify('-' . $window . ' seconds')) {
				return false;
			}
			$i->setMailSendClaimedAt(\DateTime::createFromInterface($now));

			return true;
		});
		$invitationMapper->method('restoreSendClaim')->willReturnCallback(function (int $id, \DateTimeInterface $claimedAt, ?\DateTimeInterface $prior): bool {
			$i = $this->invitations[$id] ?? null;
			if ($i === null || $i->getMailSendClaimedAt()?->getTimestamp() !== $claimedAt->getTimestamp()) {
				return false;
			}
			$i->setMailSendClaimedAt($prior === null ? null : \DateTime::createFromInterface($prior));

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
		$campaigns->method('findByUuid')->willReturnCallback(fn () => $this->campaign($this->campaignStatus));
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

		$this->tokens = new ReferralTokenService();
		$crypto = new class() implements ICrypto {
			public function calculateHMAC(string $message, string $password = ''): string {
				return hash('sha256', $message . $password);
			}

			public function encrypt(string $plaintext, string $password = ''): string {
				return 'sealed:' . $plaintext;
			}

			public function decrypt(string $authenticatedCiphertext, string $password = ''): string {
				if (!str_starts_with($authenticatedCiphertext, 'sealed:')) {
					throw new \Exception('Authenticating HMAC failed');
				}

				return substr($authenticatedCiphertext, 7);
			}
		};
		$vault = new ReferralTokenVault($crypto, $this->tokens);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRouteAbsolute')->willReturnCallback(fn (string $route, array $args) => 'https://example.test/p/ref/' . $args['token']);
		$links = new ReferralLinkBuilder($urls);

		$invitationService = $this->createMock(InvitationService::class);
		$invitationService->method('createForRecipient')->willReturnCallback(function (string $uuid, string $inviter, string $recipient) use ($links): CreatedInvitation {
			$raw = $this->tokens->generate();
			$i = new ReferralInvitation();
			$i->setId(count($this->invitations) + 1);
			$i->setCampaignId(5);
			$i->setInviterUserId($inviter);
			$i->setStatusEnum(InvitationStatus::ACTIVE);
			$i->setRecipientEmail($recipient);
			$i->setTokenHash($this->tokens->hash($raw));
			$i->setTokenCiphertext('sealed:' . $raw);
			$i->setTokenExpiresAt(new \DateTime('+1 day', new \DateTimeZone('UTC')));
			$this->invitations[$i->getId()] = $i;

			return new CreatedInvitation($i, $links->build($raw));
		});
		// Mirrors InvitationService::renew: same row and id, hand-off untouched.
		$invitationService->method('renew')->willReturnCallback(function (int $id, string $inviter) use ($links): CreatedInvitation {
			$i = $this->invitations[$id];
			$raw = $this->tokens->generate();
			$i->setTokenHash($this->tokens->hash($raw));
			$i->setTokenCiphertext($i->getRecipientEmail() === null ? null : 'sealed:' . $raw);
			$i->setTokenExpiresAt(new \DateTime('+1 day', new \DateTimeZone('UTC')));
			$i->setMailSendClaimedAt(null);

			return new CreatedInvitation($i, $links->build($raw));
		});
		$accounts = $this->createMock(RegisteredAccountLookup::class);
		$accounts->method('exists')->willReturnCallback(fn (): bool => $this->accountExists);
		$users = $this->createMock(IUserManager::class);
		$users->method('getDisplayName')->willReturn('Alice');

		$handoff = new class($invitationMapper, $this) extends InvitationMailHandoffService {
			public function __construct(
				private ReferralInvitationMapper $mapper,
				private ReferralHandoffRecoveryScenarioTest $test,
			) {
			}

			public function recordHandoff(int $invitationId): bool {
				return $this->mapper->recordMailHandoff($invitationId, new \DateTimeImmutable('now', new \DateTimeZone('UTC')));
			}
		};
		$qualificationForSend = new class($this) extends ReferralQualificationService {
			public function __construct(
				private ReferralHandoffRecoveryScenarioTest $test,
			) {
			}

			public function onInvitationHandedOff(ReferralInvitation $invitation): void {
				$this->test->afterRecord($invitation);
			}
		};
		$this->emails = new InvitationEmailService($invitationService, $this->mailer, $handoff, $qualificationForSend, $invitationMapper, $campaigns, $users, $usage, $accounts, $vault, $links, $this->createMock(LoggerInterface::class));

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

	private function sendAndAgeTheHandoff(string $inviter = 'alice', string $recipient = 'bob@example.test'): ReferralInvitation {
		try {
			$this->emails->createAndSend('uuid', $inviter, $recipient);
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
		$first = $this->sendAndAgeTheHandoff('alice', 'bob@example.test');
		$second = $this->sendAndAgeTheHandoff('alice', 'carol@example.test');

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

	private function theInvitation(string $recipient = 'bob@example.test'): ReferralInvitation {
		foreach ($this->invitations as $i) {
			if ($i->getRecipientEmail() === $recipient) {
				return $i;
			}
		}
		$this->fail('No invitation for ' . $recipient);
	}

	public function testAResendWaitsOutTheCooldownThenReusesTheInvitationAndLinkAndRewardsNothingMore(): void {
		$first = $this->sendAndAgeTheHandoff();
		$link = $this->mailer->sent[0]->link;
		$stamp = $first->getMailHandoffAt()->format('c');

		try {
			$this->emails->createAndSend('uuid', 'alice', 'bob@example.test');
			$this->fail('Inside the cooldown a resend must be refused');
		} catch (InvitationSendBusyException) {
			$this->assertCount(1, $this->mailer->sent);
		}

		$first->setMailSendClaimedAt(new \DateTime('-20 minutes', new \DateTimeZone('UTC')));
		$result = $this->emails->createAndSend('uuid', 'alice', 'Bob@Example.test');

		$this->assertTrue($result->reused);
		$this->assertFalse($result->handoffRecordedNow);
		$this->assertCount(1, $this->invitations, 'no second invitation');
		$this->assertCount(2, $this->mailer->sent);
		$this->assertSame($link, $this->mailer->sent[1]->link, 'the same token, so links already shared stay valid');
		$this->assertCount(1, $this->conversions);
		$this->assertSame(1, $this->totalRewards());
		$this->assertSame($stamp, $first->getMailHandoffAt()->format('c'), 'the first hand-off time is untouched');
		$this->assertSame(0, $this->recovery->recoverBatch());
	}

	public function testAFailedSendGivesTheClaimBackSoTheRetryIsImmediateAndOnlyTheSuccessQualifies(): void {
		$this->mailer = new FakeInvitationMailer(failure: new \RuntimeException('rejected'));
		$this->rebuildWithMailer();
		$this->sendAndAgeTheHandoff();
		$invitation = $this->theInvitation();
		$this->assertNull($invitation->getMailSendClaimedAt(), 'the claim was restored');
		$this->assertCount(0, $this->conversions);

		$this->mailer = new FakeInvitationMailer();
		$this->rebuildWithMailer();
		$result = $this->emails->createAndSend('uuid', 'alice', 'bob@example.test');

		$this->assertTrue($result->handoffRecordedNow);
		$this->assertCount(1, $this->conversions);
		$this->assertSame(1, $this->totalRewards());
		$this->assertCount(1, $this->invitations);
	}

	public function testACrashAfterTheTransportAcceptedLeavesTheLeaseThenTheRetryRecordsTheHandoffOnce(): void {
		$this->failRecordTimes = 1;
		try {
			$this->emails->createAndSend('uuid', 'alice', 'bob@example.test');
			$this->fail('The recording failure must surface');
		} catch (InvitationSendFailedException) {
		}
		$invitation = $this->theInvitation();
		$this->assertCount(1, $this->mailer->sent, 'the transport had accepted it');
		$this->assertNull($invitation->getMailHandoffAt());
		$this->assertNotNull($invitation->getMailSendClaimedAt(), 'the claim is kept as the lease');
		$this->assertCount(0, $this->conversions);

		try {
			$this->emails->createAndSend('uuid', 'alice', 'bob@example.test');
			$this->fail('Inside the lease nobody else may send');
		} catch (InvitationSendBusyException) {
		}

		$invitation->setMailSendClaimedAt(new \DateTime('-6 minutes', new \DateTimeZone('UTC')));
		$result = $this->emails->createAndSend('uuid', 'alice', 'bob@example.test');

		$this->assertTrue($result->handoffRecordedNow);
		$this->assertCount(2, $this->mailer->sent, 'email is at-least-once');
		$this->assertCount(1, $this->invitations);
		$this->assertCount(1, $this->conversions);
		$this->assertSame(1, $this->totalRewards());
	}

	public function testAnInFlightSendBlocksAnotherUntilTheLeaseExpires(): void {
		$this->crashAfterRecord = false;
		try {
			$this->failRecordTimes = 1;
			$this->emails->createAndSend('uuid', 'alice', 'bob@example.test');
		} catch (InvitationSendFailedException) {
		}
		$invitation = $this->theInvitation();

		// Another request arrives 4 minutes later: the first may still be in the transport.
		$invitation->setMailSendClaimedAt(new \DateTime('-4 minutes', new \DateTimeZone('UTC')));
		$this->expectException(InvitationSendBusyException::class);
		$this->emails->createAndSend('uuid', 'alice', 'bob@example.test');
	}

	public function testAHandedOffInvitationUsesTheLongerCooldownNotTheLease(): void {
		$invitation = $this->sendAndAgeTheHandoff();
		$invitation->setMailSendClaimedAt(new \DateTime('-10 minutes', new \DateTimeZone('UTC')));

		$this->expectException(InvitationSendBusyException::class);
		$this->emails->createAndSend('uuid', 'alice', 'bob@example.test');
	}

	public function testAnotherInviterCannotInviteTheSameRecipientAndNothingIsSent(): void {
		$this->sendAndAgeTheHandoff('alice');

		try {
			$this->emails->createAndSend('uuid', 'mallory', 'bob@example.test');
			$this->fail('One recipient has one invitation per campaign');
		} catch (RecipientUnavailableException) {
		}

		$this->assertCount(1, $this->invitations);
		$this->assertCount(1, $this->mailer->sent);
		$this->assertCount(1, $this->conversions);
		$this->assertSame('alice', $this->theInvitation()->getInviterUserId());
	}

	public function testARegisteredAddressGetsNoInvitationNoEmailAndNoReward(): void {
		$this->accountExists = true;

		try {
			$this->emails->createAndSend('uuid', 'alice', 'bob@example.test');
			$this->fail('A registered address cannot be invited');
		} catch (RecipientUnavailableException) {
		}

		$this->assertCount(0, $this->invitations);
		$this->assertSame([], $this->mailer->sent);
		$this->assertCount(0, $this->conversions);
		$this->assertSame(0, $this->totalRewards());
	}

	public function testARevokedHandedOffInvitationKeepsItsRecipientAndIsNeverReissued(): void {
		$invitation = $this->sendAndAgeTheHandoff();
		$invitation->setStatusEnum(InvitationStatus::REVOKED);

		try {
			$this->emails->createAndSend('uuid', 'alice', 'bob@example.test');
			$this->fail('A revoked invitation is terminal');
		} catch (RecipientUnavailableException) {
		}

		$this->assertCount(1, $this->invitations);
		$this->assertCount(1, $this->conversions, 'and no second reward is possible');
		$this->assertSame(1, $this->totalRewards());
	}

	public function testAnExpiredHandedOffInvitationIsRenewedExplicitlyKeepsItsIdAndEarnsNothingMore(): void {
		$invitation = $this->sendAndAgeTheHandoff();
		$oldLink = $this->mailer->sent[0]->link;
		$stamp = $invitation->getMailHandoffAt()->format('c');
		$invitation->setTokenExpiresAt(new \DateTime('-1 hour', new \DateTimeZone('UTC')));

		try {
			$this->emails->createAndSend('uuid', 'alice', 'bob@example.test');
			$this->fail('An expired invitation is never silently renewed');
		} catch (InvitationRenewalRequiredException) {
			$this->assertCount(1, $this->mailer->sent);
		}

		$result = $this->emails->renewAndSend($invitation->getId(), 'alice');

		$this->assertSame($invitation->getId(), $result->created->invitation->getId());
		$this->assertNotSame($oldLink, $result->created->link, 'the link was rotated');
		$this->assertCount(2, $this->mailer->sent);
		$this->assertSame($result->created->link, $this->mailer->sent[1]->link);
		$this->assertFalse($result->handoffRecordedNow);
		$this->assertSame($stamp, $invitation->getMailHandoffAt()->format('c'));
		$this->assertCount(1, $this->invitations);
		$this->assertCount(1, $this->conversions);
		$this->assertSame(1, $this->totalRewards());
		$this->assertSame(0, $this->recovery->recoverBatch());
	}

	public function testRenewingAnInvitationThatWasNeverHandedOffQualifiesOnItsFirstHandoffOnly(): void {
		$this->mailer = new FakeInvitationMailer(failure: new \RuntimeException('rejected'));
		$this->rebuildWithMailer();
		$invitation = $this->sendAndAgeTheHandoff();
		$invitation->setTokenExpiresAt(new \DateTime('-1 hour', new \DateTimeZone('UTC')));
		$this->assertCount(0, $this->conversions);

		$this->mailer = new FakeInvitationMailer();
		$this->rebuildWithMailer();
		$result = $this->emails->renewAndSend($invitation->getId(), 'alice');

		$this->assertTrue($result->handoffRecordedNow);
		$this->assertCount(1, $this->conversions);
		$this->assertSame(1, $this->totalRewards());
	}

	public function testOnlyTheOriginalInviterCanRenew(): void {
		$invitation = $this->sendAndAgeTheHandoff();
		$invitation->setTokenExpiresAt(new \DateTime('-1 hour', new \DateTimeZone('UTC')));

		$this->expectException(\OCA\Libresign\Exception\Campaign\CampaignNotFoundException::class);
		$this->emails->renewAndSend($invitation->getId(), 'mallory');
	}

	public function testRenewalIsRefusedOnceTheRecipientHasRegistered(): void {
		$invitation = $this->sendAndAgeTheHandoff();
		$invitation->setTokenExpiresAt(new \DateTime('-1 hour', new \DateTimeZone('UTC')));
		$this->accountExists = true;

		$this->expectException(RecipientUnavailableException::class);
		$this->emails->renewAndSend($invitation->getId(), 'alice');
	}

	public function testAnUnexpiredRecoverableInvitationDoesNotNeedRenewing(): void {
		$invitation = $this->sendAndAgeTheHandoff();

		$this->expectException(\OCA\Libresign\Exception\Campaign\InvalidCampaignException::class);
		$this->emails->renewAndSend($invitation->getId(), 'alice');
	}

	public function testAnUndecryptableTokenRequiresRenewalAndSendsNothing(): void {
		$invitation = $this->sendAndAgeTheHandoff();
		$invitation->setMailSendClaimedAt(new \DateTime('-20 minutes', new \DateTimeZone('UTC')));
		$invitation->setTokenCiphertext('garbage');

		try {
			$this->emails->createAndSend('uuid', 'alice', 'bob@example.test');
			$this->fail('A token that cannot be verified is never sent');
		} catch (InvitationRenewalRequiredException) {
			$this->assertCount(1, $this->mailer->sent);
		}
	}

	public function testATokenThatDecryptsToTheWrongValueIsNeverSent(): void {
		$invitation = $this->sendAndAgeTheHandoff();
		$invitation->setMailSendClaimedAt(new \DateTime('-20 minutes', new \DateTimeZone('UTC')));
		$invitation->setTokenCiphertext('sealed:' . str_repeat('b', 64));

		$this->expectException(InvitationRenewalRequiredException::class);
		$this->emails->createAndSend('uuid', 'alice', 'bob@example.test');
	}

	public function testTheHandoffLimitStopsAResendWithoutConsumingTheClaim(): void {
		$invitation = $this->sendAndAgeTheHandoff();
		$invitation->setMailSendClaimedAt(new \DateTime('-20 minutes', new \DateTimeZone('UTC')));
		$before = $invitation->getMailSendClaimedAt()->format('c');
		$this->policy = new ReferralPolicy(dailyHandoffs: 1);

		try {
			$this->emails->createAndSend('uuid', 'alice', 'bob@example.test');
			$this->fail('The daily hand-off limit must stop it');
		} catch (InvitationSendFailedException $e) {
			$this->assertInstanceOf(\OCA\Libresign\Exception\Campaign\ReferralLimitExceededException::class, $e->getPrevious());
		}

		$this->assertSame($before, $invitation->getMailSendClaimedAt()->format('c'), 'the claim was given back');
		$this->assertCount(1, $this->mailer->sent);
	}
}
