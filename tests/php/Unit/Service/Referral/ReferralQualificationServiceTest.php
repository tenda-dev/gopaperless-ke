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
use OCA\Libresign\Db\ReferralInteraction;
use OCA\Libresign\Db\ReferralInteractionMapper;
use OCA\Libresign\Db\ReferralInvitation;
use OCA\Libresign\Db\ReferralInvitationMapper;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Enum\Referral\ConversionStatus;
use OCA\Libresign\Enum\Referral\ReferralTrigger;
use OCA\Libresign\Enum\Reward\RewardOutcome;
use OCA\Libresign\Service\Referral\ReferralAttributionService;
use OCA\Libresign\Service\Referral\ReferralConversionKey;
use OCA\Libresign\Service\Referral\ReferralQualificationService;
use OCA\Libresign\Service\Reward\ConversionRef;
use OCA\Libresign\Service\Reward\RewardResult;
use OCA\Libresign\Service\Reward\RewardService;
use OCA\Libresign\Tests\Unit\Service\Campaign\CampaignFixtures;
use OCA\Libresign\Enum\Referral\InvitationStatus;
use OCA\Libresign\Service\Referral\Policy\ReferralUsageService;
use OCP\IDBConnection;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class ReferralQualificationServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	use CampaignFixtures;

	private CampaignMapper&MockObject $campaigns;
	private CampaignReferralConfigMapper&MockObject $configs;
	private ReferralInvitationMapper&MockObject $invitations;
	private ReferralInteractionMapper&MockObject $interactions;
	private ReferralConversionMapper&MockObject $conversions;
	private ReferralAttributionService&MockObject $attribution;
	private RewardService&MockObject $rewards;
	private IDBConnection&MockObject $db;
	private LoggerInterface&MockObject $logger;
	private ReferralUsageService&MockObject $usage;
	private bool $rewardableSlotFree = true;
	private ReferralQualificationService $service;

	public function setUp(): void {
		parent::setUp();
		$this->campaigns = $this->createMock(CampaignMapper::class);
		$this->configs = $this->createMock(CampaignReferralConfigMapper::class);
		$this->invitations = $this->createMock(ReferralInvitationMapper::class);
		$this->interactions = $this->createMock(ReferralInteractionMapper::class);
		$this->conversions = $this->createMock(ReferralConversionMapper::class);
		$this->attribution = $this->createMock(ReferralAttributionService::class);
		$this->rewards = $this->createMock(RewardService::class);
		$this->db = $this->createMock(IDBConnection::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->usage = $this->createMock(ReferralUsageService::class);
		$this->usage->method('prepareRewardable')->willReturn('2026-12-08');
		$this->usage->method('tryReserveRewardable')->willReturnCallback(fn (): bool => $this->rewardableSlotFree);
		$this->service = new ReferralQualificationService(
			$this->campaigns, $this->configs, $this->invitations, $this->interactions,
			$this->conversions, $this->attribution, $this->rewards, $this->db, $this->logger, $this->usage,
		);
	}

	private function invitation(string $inviter = 'alice'): ReferralInvitation {
		$invitation = new ReferralInvitation();
		$invitation->setId(3);
		$invitation->setCampaignId(5);
		$invitation->setInviterUserId($inviter);
		$invitation->setStatusEnum(InvitationStatus::ACTIVE);

		return $invitation;
	}

	private function interaction(string $expires = '+10 days'): ReferralInteraction {
		$interaction = new ReferralInteraction();
		$interaction->setInteractionId('11111111-2222-4333-8444-555555555555');
		$interaction->setInvitationId(3);
		$interaction->setCampaignId(5);
		$interaction->setAttributionExpiresAt(new \DateTime($expires, new \DateTimeZone('UTC')));

		return $interaction;
	}

	private function pending(): ReferralConversion {
		$conversion = new ReferralConversion();
		$conversion->setId(42);
		$conversion->setCampaignId(5);
		$conversion->setInvitationId(3);
		$conversion->setInteractionId('11111111-2222-4333-8444-555555555555');
		$conversion->setInvitedUserId('bob');
		$conversion->setQualifyingAction('FIRST_SIGNATURE');
		$conversion->setConversionKey(ReferralConversionKey::forUser(5, 'bob'));
		$conversion->setStatusEnum(ConversionStatus::PENDING);

		return $conversion;
	}

	private function lockHeld(string $action, ?int $perInvitation = null): void {
		$this->configs->method('findByCampaignId')->willReturn($this->referralConfig($action, $perInvitation, $perInvitation === null ? null : 100));
		$this->configs->method('findByCampaignIdForUpdate')->willReturn($this->referralConfig($action, $perInvitation, $perInvitation === null ? null : 100));
	}

	public function testAConfirmedClickQualifiesImmediatelyAndRewardsTheInviter(): void {
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('LINK_CLICKED', 2);
		$this->conversions->method('findByKey')->willReturn(null);
		$this->conversions->method('countQualifiedByInvitation')->willReturn(0);
		$this->conversions->expects($this->once())->method('insert')->willReturnCallback(function (ReferralConversion $c) {
			$this->assertSame(ConversionStatus::QUALIFIED, $c->getStatusEnum());
			$this->assertSame(ReferralConversionKey::forClick(3, '11111111-2222-4333-8444-555555555555'), $c->getConversionKey());
			$c->setId(42);

			return $c;
		});
		$this->invitations->method('findById')->willReturn($this->invitation());
		$this->rewards->expects($this->once())->method('issue')->willReturnCallback(function (ConversionRef $ref) {
			$this->assertSame('alice', $ref->beneficiaryUserId);
			$this->assertSame(42, $ref->conversionId);

			return new RewardResult(RewardOutcome::ISSUED);
		});
		$this->conversions->method('update')->willReturnArgument(0);

		$this->service->onLinkConfirmed($this->interaction());
	}

	public function testAClickOnACampaignWhoseActionIsNotAClickDoesNotQualify(): void {
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('FIRST_SIGNATURE');
		$this->conversions->expects($this->never())->method('insert');
		$this->rewards->expects($this->never())->method('issue');

		$this->service->onLinkConfirmed($this->interaction());
	}

	public function testTheCapPerInvitationStopsFurtherClicksWithoutAReward(): void {
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('LINK_CLICKED', 2);
		$this->conversions->method('findByKey')->willReturn(null);
		$this->conversions->method('countQualifiedByInvitation')->willReturn(2);
		$this->conversions->expects($this->never())->method('insert');
		$this->rewards->expects($this->never())->method('issue');
		$this->db->expects($this->once())->method('commit');

		$this->service->onLinkConfirmed($this->interaction());
	}

	public function testNothingQualifiesOnceTheCampaignIsRetired(): void {
		$this->campaigns->method('findById')->willReturn($this->campaign(CampaignStatus::RETIRED));
		$this->lockHeld('LINK_CLICKED', 2);
		$this->db->expects($this->never())->method('beginTransaction');
		$this->rewards->expects($this->never())->method('issue');

		$this->service->onLinkConfirmed($this->interaction());
	}

	public function testANewAccountIsBoundPendingFromTheContinuityCookie(): void {
		$this->attribution->method('resolve')->with('cookie-value')->willReturn($this->interaction());
		$this->invitations->method('findById')->willReturn($this->invitation());
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('FIRST_SIGNATURE');
		$this->conversions->method('findByKey')->willReturn(null);
		$this->conversions->method('findPendingByInvitedUser')->willReturn([]);
		$this->conversions->expects($this->once())->method('insert')->willReturnCallback(function (ReferralConversion $c) {
			$this->assertSame(ConversionStatus::PENDING, $c->getStatusEnum());
			$this->assertSame('bob', $c->getInvitedUserId());
			$this->assertSame(ReferralConversionKey::forUser(5, 'bob'), $c->getConversionKey());

			return $c;
		});
		$this->rewards->expects($this->never())->method('issue');

		$this->service->onAccountEvent(ReferralTrigger::ACCOUNT_CREATED, 'bob', 'cookie-value');
	}

	public function testRegistrationAndFirstLoginBindingTheSameAccountOnlyOnce(): void {
		$this->attribution->method('resolve')->willReturn($this->interaction());
		$this->invitations->method('findById')->willReturn($this->invitation());
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('FIRST_SIGNATURE');
		$this->conversions->method('findByKey')->willReturn($this->pending());
		$this->conversions->method('findPendingByInvitedUser')->willReturn([]);
		$this->conversions->expects($this->never())->method('insert');

		$this->service->onAccountEvent(ReferralTrigger::FIRST_LOGIN, 'bob', 'cookie-value');
	}

	public function testALosingBindRaceIsNotAnError(): void {
		$this->attribution->method('resolve')->willReturn($this->interaction());
		$this->invitations->method('findById')->willReturn($this->invitation());
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('FIRST_SIGNATURE');
		$this->conversions->method('findByKey')->willReturn(null);
		$this->conversions->method('findPendingByInvitedUser')->willReturn([]);
		$this->conversions->method('insert')->willThrowException($this->uniqueConstraintViolation());
		$this->logger->expects($this->never())->method('error');

		$this->service->onAccountEvent(ReferralTrigger::ACCOUNT_CREATED, 'bob', 'cookie-value');
	}

	public function testAnInvitationSentCampaignNeverQualifiesOnAClick(): void {
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('INVITATION_SENT');
		$this->conversions->expects($this->never())->method('insert');
		$this->rewards->expects($this->never())->method('issue');

		$this->service->onLinkConfirmed($this->interaction());
	}

	/**
	 * Registration through the link of a hand-off campaign makes no conversion
	 * row: it would read as "hand-off processed" to the recovery scan, and the
	 * reward belongs to the inviter's own event. The invitee is therefore not
	 * bound to the invitation beyond the interaction itself.
	 */
	public function testRegistrationThroughAnInvitationSentCampaignBindsNothingAndRewardsNothing(): void {
		$this->attribution->method('resolve')->willReturn($this->interaction());
		$this->invitations->method('findById')->willReturn($this->invitation());
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('INVITATION_SENT');
		$this->conversions->method('findPendingByInvitedUser')->willReturn([]);
		$this->conversions->expects($this->never())->method('insert');
		$this->rewards->expects($this->never())->method('issue');

		$this->service->onAccountEvent(ReferralTrigger::ACCOUNT_CREATED, 'bob', 'cookie-value');
		$this->service->onAccountEvent(ReferralTrigger::FIRST_LOGIN, 'bob', 'cookie-value');
	}

	public function testInvitingYourselfNeverBinds(): void {
		$this->attribution->method('resolve')->willReturn($this->interaction());
		$this->invitations->method('findById')->willReturn($this->invitation('bob'));
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('FIRST_SIGNATURE');
		$this->conversions->method('findPendingByInvitedUser')->willReturn([]);
		$this->conversions->expects($this->never())->method('insert');

		$this->service->onAccountEvent(ReferralTrigger::ACCOUNT_CREATED, 'bob', 'cookie-value');
	}

	public function testAnExpiredOrMissingCookieBindsNothing(): void {
		$this->attribution->method('resolve')->willReturn(null);
		$this->conversions->method('findPendingByInvitedUser')->willReturn([]);
		$this->conversions->expects($this->never())->method('insert');

		$this->service->onAccountEvent(ReferralTrigger::ACCOUNT_CREATED, 'bob', null);
	}

	public function testAnExistingAccountIsNeverBoundByALaterAction(): void {
		// Signing is not an account-first-seen trigger, so no cookie is even consulted.
		$this->attribution->expects($this->never())->method('resolve');
		$this->conversions->method('findPendingByInvitedUser')->willReturn([]);

		$this->service->onAccountEvent(ReferralTrigger::DOCUMENT_SIGNED, 'carol', 'cookie-value');
	}

	public function testTheQualifyingActionQualifiesAPendingConversionAndRewards(): void {
		$conversion = $this->pending();
		$this->conversions->method('findPendingByInvitedUser')->with('bob')->willReturn([$conversion]);
		$this->conversions->method('findById')->willReturn($conversion);
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('FIRST_SIGNATURE');
		$this->interactions->method('findByInteractionId')->willReturn($this->interaction());
		$this->invitations->method('findById')->willReturn($this->invitation());
		$this->conversions->method('update')->willReturnArgument(0);
		$this->rewards->expects($this->once())->method('issue')->willReturn(new RewardResult(RewardOutcome::ISSUED));

		$this->service->onAccountEvent(ReferralTrigger::DOCUMENT_SIGNED, 'bob');

		$this->assertSame(ConversionStatus::REWARDED, $conversion->getStatusEnum());
		$this->assertNotNull($conversion->getQualifiedAt());
	}

	public function testTheWrongActionLeavesTheConversionPending(): void {
		$conversion = $this->pending();
		$this->conversions->method('findPendingByInvitedUser')->willReturn([$conversion]);
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('FIRST_SIGNATURE');
		$this->conversions->expects($this->never())->method('update');
		$this->rewards->expects($this->never())->method('issue');

		$this->service->onAccountEvent(ReferralTrigger::FIRST_LOGIN, 'bob');

		$this->assertSame(ConversionStatus::PENDING, $conversion->getStatusEnum());
	}

	public function testAnActionAfterTheAttributionWindowExpiresTheConversionInsteadOfRewarding(): void {
		$conversion = $this->pending();
		$this->conversions->method('findPendingByInvitedUser')->willReturn([$conversion]);
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('FIRST_SIGNATURE');
		$this->interactions->method('findByInteractionId')->willReturn($this->interaction('-1 hour'));
		$this->conversions->expects($this->once())->method('update')->willReturnArgument(0);
		$this->rewards->expects($this->never())->method('issue');

		$this->service->onAccountEvent(ReferralTrigger::DOCUMENT_SIGNED, 'bob');

		$this->assertSame(ConversionStatus::EXPIRED, $conversion->getStatusEnum());
	}

	public function testRetiringTheCampaignClosesPendingConversions(): void {
		$conversion = $this->pending();
		$this->conversions->method('findPendingByInvitedUser')->willReturn([$conversion]);
		$this->campaigns->method('findById')->willReturn($this->campaign(CampaignStatus::RETIRED));
		$this->lockHeld('FIRST_SIGNATURE');
		$this->rewards->expects($this->never())->method('issue');

		$this->service->onAccountEvent(ReferralTrigger::DOCUMENT_SIGNED, 'bob');

		$this->assertSame(ConversionStatus::EXPIRED, $conversion->getStatusEnum());
	}

	public function testAConversionQualifiedByARacingRequestIsNotRewardedTwiceByThisOne(): void {
		$stale = $this->pending();
		$fresh = $this->pending();
		$fresh->setStatusEnum(ConversionStatus::QUALIFIED);
		$this->conversions->method('findPendingByInvitedUser')->willReturn([$stale]);
		$this->conversions->method('findById')->willReturn($fresh);
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('FIRST_SIGNATURE');
		$this->interactions->method('findByInteractionId')->willReturn($this->interaction());
		$this->conversions->expects($this->never())->method('update');

		$this->service->onAccountEvent(ReferralTrigger::DOCUMENT_SIGNED, 'bob');
	}

	public function testAnUnobservedActionNeverQualifiesEvenIfConfigured(): void {
		$conversion = $this->pending();
		$conversion->setQualifyingAction('FIRST_PAID_PURCHASE');
		$this->conversions->method('findPendingByInvitedUser')->willReturn([$conversion]);
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('FIRST_PAID_PURCHASE');
		$this->rewards->expects($this->never())->method('issue');

		$this->service->onAccountEvent(ReferralTrigger::DOCUMENT_SIGNED, 'bob');
	}

	public function testSettlementMarksCapReachedConversionsFailedSoReconciliationStopsRetrying(): void {
		$conversion = $this->pending();
		$conversion->setStatusEnum(ConversionStatus::QUALIFIED);
		$this->invitations->method('findById')->willReturn($this->invitation());
		$this->rewards->method('issue')->willReturn(new RewardResult(RewardOutcome::CAP_REACHED));
		$this->conversions->expects($this->once())->method('update')->willReturnArgument(0);

		$this->service->settleReward($conversion);

		$this->assertSame(ConversionStatus::FAILED, $conversion->getStatusEnum());
	}

	public function testATransientRewardFailureLeavesTheConversionQualifiedForRetry(): void {
		$conversion = $this->pending();
		$conversion->setStatusEnum(ConversionStatus::QUALIFIED);
		$this->invitations->method('findById')->willReturn($this->invitation());
		$this->rewards->method('issue')->willReturn(new RewardResult(RewardOutcome::FAILED));
		$this->conversions->expects($this->never())->method('update');

		$this->service->settleReward($conversion);

		$this->assertSame(ConversionStatus::QUALIFIED, $conversion->getStatusEnum());
	}

	public function testReferralFailuresNeverEscapeIntoTheCallersFlow(): void {
		$this->conversions->method('findPendingByInvitedUser')->willThrowException(new \RuntimeException('db gone'));
		$this->logger->expects($this->once())->method('error');

		$this->service->onAccountEvent(ReferralTrigger::DOCUMENT_SIGNED, 'bob');
		$this->service->onLinkConfirmed($this->interaction());
	}

	public function testSettlementRunsOutsideTheQualificationTransaction(): void {
		$order = [];
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('LINK_CLICKED', 2);
		$this->conversions->method('findByKey')->willReturn(null);
		$this->conversions->method('countQualifiedByInvitation')->willReturn(0);
		$this->conversions->method('insert')->willReturnCallback(function (ReferralConversion $c) {
			$c->setId(42);

			return $c;
		});
		$this->invitations->method('findById')->willReturn($this->invitation());
		$this->db->method('commit')->willReturnCallback(function () use (&$order) {
			$order[] = 'commit';
		});
		$this->rewards->method('issue')->willReturnCallback(function () use (&$order) {
			$order[] = 'issue';

			return new RewardResult(RewardOutcome::ISSUED);
		});
		$this->conversions->method('update')->willReturnArgument(0);

		$this->service->onLinkConfirmed($this->interaction());

		$this->assertSame(['commit', 'issue'], $order);
	}

	// --- recovery of long-pending conversions ---------------------------------

	public function testRecoveryClosesAPendingConversionOfARetiredCampaign(): void {
		$conversion = $this->pending();
		$this->campaigns->method('findById')->willReturn($this->campaign(CampaignStatus::RETIRED));
		$this->lockHeld('FIRST_LOGIN');
		$this->conversions->expects($this->once())->method('closePending')->with(42, ConversionStatus::EXPIRED)->willReturn(true);

		$this->assertNull($this->service->openPendingInteraction($conversion));
	}

	public function testRecoveryClosesAPendingConversionWhoseWindowHasClosed(): void {
		$conversion = $this->pending();
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('FIRST_LOGIN');
		$this->interactions->method('findByInteractionId')->willReturn($this->interaction('-1 minute'));
		$this->conversions->expects($this->once())->method('closePending')->with(42, ConversionStatus::EXPIRED)->willReturn(true);

		$this->assertNull($this->service->openPendingInteraction($conversion));
	}

	public function testRecoveryClosesAPendingConversionWhoseInteractionIsGone(): void {
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('FIRST_LOGIN');
		$this->interactions->method('findByInteractionId')->willReturn(null);
		$this->conversions->expects($this->once())->method('closePending')->with(42, ConversionStatus::EXPIRED);

		$this->assertNull($this->service->openPendingInteraction($this->pending()));
	}

	public function testRecoveryHandsBackTheInteractionWhileTheWindowIsOpen(): void {
		$interaction = $this->interaction();
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('FIRST_LOGIN');
		$this->interactions->method('findByInteractionId')->willReturn($interaction);
		$this->conversions->expects($this->never())->method('closePending');

		$this->assertSame($interaction, $this->service->openPendingInteraction($this->pending()));
	}

	public function testRecoveryDoesNothingWhenTheCampaignOrItsConfigIsMissing(): void {
		$this->campaigns->method('findById')->willReturn(null);
		$this->conversions->expects($this->never())->method('closePending');

		$this->assertNull($this->service->openPendingInteraction($this->pending()));
	}

	public function testAVerifiedFirstLoginQualifiesAndRewardsOnceThroughTheNormalPath(): void {
		$conversion = $this->pending();
		$conversion->setQualifyingAction('FIRST_LOGIN');
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('FIRST_LOGIN');
		$this->conversions->method('findById')->willReturn($conversion);
		$this->interactions->method('findByInteractionId')->willReturn($this->interaction());
		$this->invitations->method('findById')->willReturn($this->invitation());
		$this->conversions->method('update')->willReturnArgument(0);
		$this->rewards->expects($this->once())->method('issue')->willReturn(new RewardResult(RewardOutcome::ISSUED));

		$this->service->applyVerifiedEvent($conversion, ReferralTrigger::FIRST_LOGIN);

		$this->assertSame(ConversionStatus::REWARDED, $conversion->getStatusEnum());
		$this->assertNotNull($conversion->getQualifiedAt());
	}

	public function testRepeatingRecoveryOfAnAlreadySettledConversionDoesNotQualifyOrRewardAgain(): void {
		$stale = $this->pending();
		$settled = $this->pending();
		$settled->setStatusEnum(ConversionStatus::REWARDED);
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('FIRST_LOGIN');
		$this->conversions->method('findById')->willReturn($settled);
		$this->interactions->method('findByInteractionId')->willReturn($this->interaction());
		$this->conversions->expects($this->never())->method('update');
		$this->conversions->expects($this->never())->method('insert');
		$this->rewards->expects($this->never())->method('issue');

		$this->service->applyVerifiedEvent($stale, ReferralTrigger::FIRST_LOGIN);
	}

	public function testAVerifiedEventForADifferentActionLeavesTheConversionPending(): void {
		$conversion = $this->pending();
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('FIRST_LOGIN');
		$this->conversions->expects($this->never())->method('update');
		$this->rewards->expects($this->never())->method('issue');

		$this->service->applyVerifiedEvent($conversion, ReferralTrigger::ACCOUNT_CREATED);

		$this->assertSame(ConversionStatus::PENDING, $conversion->getStatusEnum());
	}

	public function testRecoveryStillHonoursThePerInvitationCap(): void {
		$conversion = $this->pending();
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('FIRST_LOGIN', 1);
		$this->conversions->method('findById')->willReturn($conversion);
		$this->interactions->method('findByInteractionId')->willReturn($this->interaction());
		$this->conversions->method('countQualifiedByInvitation')->willReturn(1);
		$this->conversions->expects($this->once())->method('update');
		$this->rewards->expects($this->never())->method('issue');

		$this->service->applyVerifiedEvent($conversion, ReferralTrigger::FIRST_LOGIN);

		$this->assertSame(ConversionStatus::EXPIRED, $conversion->getStatusEnum());
	}

	public function testRecoveryDoesNotQualifyWhileTheCampaignIsNotAcceptingActivity(): void {
		$conversion = $this->pending();
		$this->campaigns->method('findById')->willReturn($this->campaign(CampaignStatus::DRAFT));
		$this->lockHeld('FIRST_LOGIN');
		$this->conversions->expects($this->never())->method('update');
		$this->rewards->expects($this->never())->method('issue');

		$this->service->applyVerifiedEvent($conversion, ReferralTrigger::FIRST_LOGIN);

		$this->assertSame(ConversionStatus::PENDING, $conversion->getStatusEnum());
	}
	public function testAnInvitationSentConfigurationIsInertAndNeverCreatesAConversionOrReward(): void {
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('INVITATION_SENT');
		$this->attribution->method('resolve')->willReturn($this->interaction());
		$this->invitations->method('findById')->willReturn($this->invitation());
		$this->conversions->method('findPendingByInvitedUser')->willReturn([]);
		$this->conversions->expects($this->never())->method('insert');
		$this->conversions->expects($this->never())->method('update');
		$this->rewards->expects($this->never())->method('issue');

		$this->service->onLinkConfirmed($this->interaction());
		foreach ([ReferralTrigger::ACCOUNT_CREATED, ReferralTrigger::FIRST_LOGIN, ReferralTrigger::DOCUMENT_SIGNED, ReferralTrigger::PAYMENT_COMPLETED, ReferralTrigger::INVITATION_HANDED_OFF] as $trigger) {
			$this->service->onAccountEvent($trigger, 'bob', 'cookie');
		}
	}
	public function testAFirstHandoffQualifiesOnceAndRewardsTheInviter(): void {
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('INVITATION_SENT');
		$this->conversions->method('findByKey')->willReturn(null);
		$this->conversions->method('countQualifiedByInvitation')->willReturn(0);
		$this->conversions->expects($this->once())->method('insert')->willReturnCallback(function (ReferralConversion $c) {
			$this->assertSame(ConversionStatus::QUALIFIED, $c->getStatusEnum());
			$this->assertSame(ReferralConversionKey::forHandoff(3), $c->getConversionKey());
			$this->assertSame('INVITATION_SENT', $c->getQualifyingAction());
			$this->assertNull($c->getInvitedUserId());
			$this->assertNull($c->getInteractionId());
			$c->setId(77);

			return $c;
		});
		$this->invitations->method('findById')->willReturn($this->invitation());
		$this->rewards->expects($this->once())->method('issue')->willReturnCallback(function (ConversionRef $ref) {
			$this->assertSame(77, $ref->conversionId);
			$this->assertSame('alice', $ref->beneficiaryUserId);

			return new RewardResult(RewardOutcome::ISSUED);
		});

		$this->service->onInvitationHandedOff($this->invitation());
	}

	public function testRepeatingTheHandoffProcessingMakesNoSecondConversionOrReward(): void {
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('INVITATION_SENT');
		$existing = $this->pending();
		$existing->setConversionKey(ReferralConversionKey::forHandoff(3));
		$existing->setStatusEnum(ConversionStatus::QUALIFIED);
		$this->conversions->method('findByKey')->with(ReferralConversionKey::forHandoff(3))->willReturn($existing);
		$this->conversions->expects($this->never())->method('insert');
		$this->rewards->expects($this->never())->method('issue');

		$this->service->onInvitationHandedOff($this->invitation());
		$this->service->onInvitationHandedOff($this->invitation());
	}

	/**
	 * @dataProvider handoffNotApplicable
	 */
	public function testAHandoffDoesNothingWhenTheCampaignDoesNotUseIt(string $action, CampaignStatus $status): void {
		$this->campaigns->method('findById')->willReturn($this->campaign($status));
		$this->lockHeld($action);
		$this->conversions->expects($this->never())->method('insert');
		$this->rewards->expects($this->never())->method('issue');

		$this->service->onInvitationHandedOff($this->invitation());
	}

	public static function handoffNotApplicable(): array {
		return [
			'another action' => ['FIRST_SIGNATURE', CampaignStatus::ACTIVE],
			'click action' => ['LINK_CLICKED', CampaignStatus::ACTIVE],
			'retired campaign' => ['INVITATION_SENT', CampaignStatus::RETIRED],
			'draft campaign' => ['INVITATION_SENT', CampaignStatus::DRAFT],
		];
	}

	public function testTheHandoffCapPerInvitationStillApplies(): void {
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('INVITATION_SENT', 1);
		$this->conversions->method('findByKey')->willReturn(null);
		$this->conversions->method('countQualifiedByInvitation')->willReturn(1);
		$this->conversions->expects($this->never())->method('insert');
		$this->rewards->expects($this->never())->method('issue');

		$this->service->onInvitationHandedOff($this->invitation());
	}

	public function testAHandoffProblemNeverBreaksTheCaller(): void {
		$this->campaigns->method('findById')->willThrowException(new \RuntimeException('db'));
		$this->logger->expects($this->once())->method('error');

		$this->service->onInvitationHandedOff($this->invitation());
	}

	/**
	 * @dataProvider inactiveStatuses
	 */
	public function testAnInactiveInvitationNeverQualifies(InvitationStatus $status): void {
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('INVITATION_SENT');
		$invitation = $this->invitation();
		$invitation->setStatusEnum($status);
		$this->conversions->expects($this->never())->method('insert');
		$this->rewards->expects($this->never())->method('issue');

		$this->service->onInvitationHandedOff($invitation);
	}

	public static function inactiveStatuses(): array {
		return ['revoked' => [InvitationStatus::REVOKED], 'expired' => [InvitationStatus::EXPIRED]];
	}

	public function testTheDailyRewardableLimitRefusesTheConversionAndTheRewardAndGivesBackTheTransaction(): void {
		$this->rewardableSlotFree = false;
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('INVITATION_SENT');
		$this->conversions->method('findByKey')->willReturn(null);
		$this->conversions->method('countQualifiedByInvitation')->willReturn(0);
		$this->conversions->expects($this->never())->method('insert');
		$this->rewards->expects($this->never())->method('issue');
		$this->db->expects($this->once())->method('beginTransaction');
		$this->db->expects($this->once())->method('rollBack');
		$this->db->expects($this->never())->method('commit');

		$this->service->onInvitationHandedOff($this->invitation());
	}

	public function testTheRewardableSlotIsTakenForTheDayOfTheHandoffNotTheDayOfProcessing(): void {
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('INVITATION_SENT');
		$this->conversions->method('findByKey')->willReturn(null);
		$this->conversions->method('countQualifiedByInvitation')->willReturn(0);
		$this->conversions->method('insert')->willReturnArgument(0);
		$this->rewards->method('issue')->willReturn(new RewardResult(RewardOutcome::ISSUED));
		$invitation = $this->invitation();
		$handedOff = new \DateTime('2026-12-01 23:59:00', new \DateTimeZone('UTC'));
		$invitation->setMailHandoffAt($handedOff);
		$usage = $this->createMock(ReferralUsageService::class);
		$usage->expects($this->once())->method('prepareRewardable')->with('alice', $this->callback(fn (\DateTimeInterface $at) => $at->format('c') === $handedOff->format('c')))->willReturn('2026-12-01');
		$usage->expects($this->once())->method('tryReserveRewardable')->with('alice', '2026-12-01')->willReturn(true);
		$service = new ReferralQualificationService($this->campaigns, $this->configs, $this->invitations, $this->interactions, $this->conversions, $this->attribution, $this->rewards, $this->db, $this->logger, $usage);

		$service->onInvitationHandedOff($invitation);
	}

	public function testAnAlreadyProcessedHandoffTouchesNoCounter(): void {
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('INVITATION_SENT');
		$this->conversions->method('findByKey')->willReturn($this->pending());
		$usage = $this->createMock(ReferralUsageService::class);
		$usage->expects($this->never())->method('prepareRewardable');
		$usage->expects($this->never())->method('tryReserveRewardable');
		$service = new ReferralQualificationService($this->campaigns, $this->configs, $this->invitations, $this->interactions, $this->conversions, $this->attribution, $this->rewards, $this->db, $this->logger, $usage);

		$service->onInvitationHandedOff($this->invitation());
	}

	public function testClickConversionsAreNotSubjectToTheRewardableLimit(): void {
		$this->rewardableSlotFree = false;
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->lockHeld('LINK_CLICKED', 2);
		$this->conversions->method('findByKey')->willReturn(null);
		$this->conversions->method('countQualifiedByInvitation')->willReturn(0);
		$this->conversions->expects($this->once())->method('insert')->willReturnArgument(0);
		$this->rewards->method('issue')->willReturn(new RewardResult(RewardOutcome::ISSUED));

		$this->service->onLinkConfirmed($this->interaction());
	}
}
