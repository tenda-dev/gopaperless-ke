<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Service\Referral;

use OCA\Libresign\Db\CampaignMapper;
use OCA\Libresign\Db\ReferralInvitation;
use OCA\Libresign\Db\ReferralInvitationMapper;
use OCA\Libresign\Enum\Campaign\CampaignStatus;
use OCA\Libresign\Enum\Referral\InvitationStatus;
use OCA\Libresign\Exception\Campaign\InvitationSendFailedException;
use OCA\Libresign\Service\Referral\CreatedInvitation;
use OCA\Libresign\Service\Referral\InvitationEmailService;
use OCA\Libresign\Service\Referral\InvitationMailHandoffService;
use OCA\Libresign\Service\Referral\InvitationService;
use OCA\Libresign\Service\Referral\Policy\ReferralUsageService;
use OCA\Libresign\Exception\Campaign\ReferralLimitExceededException;
use OCA\Libresign\Service\Referral\ReferralQualificationService;
use OCA\Libresign\Tests\Unit\Service\Campaign\CampaignFixtures;
use OCA\Libresign\Tests\Unit\Service\Referral\Mail\FakeInvitationMailer;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;

/**
 * The send-then-record sequence with the mail transport replaced by a test
 * double. This proves the ordering and gating of our code; it is not evidence
 * that real mail reaches Mailpit.
 */
final class InvitationEmailServiceTest extends \OCA\Libresign\Tests\Unit\TestCase {
	use CampaignFixtures;

	private InvitationService&MockObject $invitations;
	private InvitationMailHandoffService&MockObject $handoff;
	private ReferralQualificationService&MockObject $qualification;
	private ReferralInvitationMapper&MockObject $invitationMapper;
	private CampaignMapper&MockObject $campaigns;
	private IUserManager&MockObject $users;
	private ReferralUsageService&MockObject $usage;
	/** @var list<string> call order across collaborators */
	private array $order = [];

	public function setUp(): void {
		parent::setUp();
		$this->invitations = $this->createMock(InvitationService::class);
		$this->handoff = $this->createMock(InvitationMailHandoffService::class);
		$this->qualification = $this->createMock(ReferralQualificationService::class);
		$this->invitationMapper = $this->createMock(ReferralInvitationMapper::class);
		$this->campaigns = $this->createMock(CampaignMapper::class);
		$this->users = $this->createMock(IUserManager::class);
		$this->users->method('getDisplayName')->willReturn('Alice A');
		$this->usage = $this->createMock(ReferralUsageService::class);
		$this->usage->method('reserveAttempt')->willReturnCallback(function () {
			$this->order[] = 'attempt';

			return '2026-12-08';
		});
		$this->usage->method('reserveHandoff')->willReturnCallback(function () {
			$this->order[] = 'reserve-handoff';

			return '2026-12-08';
		});
		$this->order = [];
	}

	private function invitation(InvitationStatus $status = InvitationStatus::ACTIVE, string $inviter = 'alice'): ReferralInvitation {
		$invitation = new ReferralInvitation();
		$invitation->setId(3);
		$invitation->setCampaignId(5);
		$invitation->setInviterUserId($inviter);
		$invitation->setStatusEnum($status);
		$invitation->setTokenExpiresAt(new \DateTime('+1 day', new \DateTimeZone('UTC')));

		return $invitation;
	}

	private function service(FakeInvitationMailer $mailer, ?ReferralInvitation $stored = null, ?CampaignStatus $campaign = CampaignStatus::ACTIVE): InvitationEmailService {
		$created = new CreatedInvitation($this->invitation(), 'https://example.test/p/ref/RAWTOKEN');
		$this->invitations->method('create')->willReturnCallback(function () use ($created) {
			$this->order[] = 'create';

			return $created;
		});
		$this->invitationMapper->method('findById')->willReturn($stored ?? $this->invitation());
		$this->campaigns->method('findById')->willReturn($campaign === null ? null : $this->campaign($campaign));

		return new InvitationEmailService($this->invitations, $mailer, $this->handoff, $this->qualification, $this->invitationMapper, $this->campaigns, $this->users, $this->usage);
	}

	public function testASuccessfulSendRecordsTheHandoffThenProcessesTheConversionOnce(): void {
		$mailer = new FakeInvitationMailer();
		$this->handoff->expects($this->once())->method('recordHandoff')->with(3)->willReturnCallback(function () {
			$this->order[] = 'record';

			return true;
		});
		$this->qualification->expects($this->once())->method('onInvitationHandedOff')->willReturnCallback(function () {
			$this->order[] = 'convert';
		});

		$result = $this->service($mailer)->createAndSend('uuid', 'alice', 'bob@example.test', 'Bob');

		$this->assertTrue($result->handoffRecordedNow);
		$this->assertSame(['attempt', 'create', 'reserve-handoff', 'record', 'convert'], $this->order);
		$this->assertCount(1, $mailer->sent);
		$message = $mailer->sent[0];
		$this->assertSame('bob@example.test', $message->recipientEmail);
		$this->assertSame('Bob', $message->recipientName);
		$this->assertSame('Alice A', $message->inviterName);
		$this->assertSame('https://example.test/p/ref/RAWTOKEN', $message->link);
		$this->assertSame('Launch', $message->campaignName);
	}

	public function testAnInvalidRecipientSendsNothingCreatesNothingAndRecordsNothing(): void {
		$mailer = new FakeInvitationMailer(validAddress: false);
		$this->invitations = $this->createMock(InvitationService::class);
		$this->invitations->expects($this->never())->method('create');
		$service = new InvitationEmailService($this->invitations, $mailer, $this->handoff, $this->qualification, $this->invitationMapper, $this->campaigns, $this->users, $this->usage);
		$this->handoff->expects($this->never())->method('recordHandoff');
		$this->qualification->expects($this->never())->method('onInvitationHandedOff');

		$this->expectException(\InvalidArgumentException::class);
		try {
			$service->createAndSend('uuid', 'alice', 'not-an-email');
		} finally {
			$this->assertSame([], $mailer->sent);
		}
	}

	public function testATransportFailureRecordsNoHandoffConversionOrReward(): void {
		$mailer = new FakeInvitationMailer(failure: new \RuntimeException('The mail transport rejected the message'));
		$this->handoff->expects($this->never())->method('recordHandoff');
		$this->qualification->expects($this->never())->method('onInvitationHandedOff');

		try {
			$this->service($mailer)->createAndSend('uuid', 'alice', 'bob@example.test');
			$this->fail('A failed send must surface');
		} catch (InvitationSendFailedException $e) {
			$this->assertSame('The mail transport rejected the message', $e->getPrevious()?->getMessage());
			$this->assertSame('https://example.test/p/ref/RAWTOKEN', $e->created->link, 'the inviter keeps the link');
		}
	}

	/**
	 * @dataProvider ineligible
	 */
	public function testAnIneligibleInvitationIsNeverSentOrRecorded(?InvitationStatus $status, ?CampaignStatus $campaign, string $inviter): void {
		$mailer = new FakeInvitationMailer();
		$stored = $status === null ? null : $this->invitation($status, $inviter);
		$this->handoff->expects($this->never())->method('recordHandoff');
		$this->qualification->expects($this->never())->method('onInvitationHandedOff');
		$service = $this->service($mailer, $stored ?? $this->invitation(InvitationStatus::REVOKED), $campaign);

		$this->expectException(InvitationSendFailedException::class);
		try {
			$service->createAndSend('uuid', 'alice', 'bob@example.test');
		} finally {
			$this->assertSame([], $mailer->sent);
		}
	}

	public static function ineligible(): array {
		return [
			'revoked' => [InvitationStatus::REVOKED, CampaignStatus::ACTIVE, 'alice'],
			'expired' => [InvitationStatus::EXPIRED, CampaignStatus::ACTIVE, 'alice'],
			'someone elses' => [InvitationStatus::ACTIVE, CampaignStatus::ACTIVE, 'mallory'],
			'retired campaign' => [InvitationStatus::ACTIVE, CampaignStatus::RETIRED, 'alice'],
			'missing campaign' => [InvitationStatus::ACTIVE, null, 'alice'],
		];
	}

	public function testAMerchandisingCampaignInvitationIsNeverSent(): void {
		$mailer = new FakeInvitationMailer();
		$created = new CreatedInvitation($this->invitation(), 'https://example.test/p/ref/RAW');
		$this->invitations->method('create')->willReturn($created);
		$this->invitationMapper->method('findById')->willReturn($this->invitation());
		$featured = $this->campaign();
		$featured->setCode('FEATURED_OFFERS_CAMPAIGN');
		$this->campaigns->method('findById')->willReturn($featured);
		$this->handoff->expects($this->never())->method('recordHandoff');
		$service = new InvitationEmailService($this->invitations, $mailer, $this->handoff, $this->qualification, $this->invitationMapper, $this->campaigns, $this->users, $this->usage);

		$this->expectException(InvitationSendFailedException::class);
		$service->createAndSend('uuid', 'alice', 'bob@example.test');
	}

	public function testARepeatedHandoffStartsNoConversionProcessing(): void {
		$mailer = new FakeInvitationMailer();
		$this->handoff->method('recordHandoff')->willReturn(false);
		$this->qualification->expects($this->never())->method('onInvitationHandedOff');

		$result = $this->service($mailer)->createAndSend('uuid', 'alice', 'bob@example.test');

		$this->assertFalse($result->handoffRecordedNow);
		$this->assertCount(1, $mailer->sent, 'the email went out; email is at-least-once');
	}

	public function testADatabaseFailureWhileRecordingSurfacesAndStartsNoConversion(): void {
		$mailer = new FakeInvitationMailer();
		$this->handoff->method('recordHandoff')->willThrowException(new \OCP\DB\Exception('down'));
		$this->qualification->expects($this->never())->method('onInvitationHandedOff');

		$this->expectException(InvitationSendFailedException::class);
		$this->service($mailer)->createAndSend('uuid', 'alice', 'bob@example.test');
	}

	public function testTheDailyAttemptLimitStopsEverythingBeforeAnythingIsCreated(): void {
		$usage = $this->createMock(ReferralUsageService::class);
		$usage->method('reserveAttempt')->willThrowException(new ReferralLimitExceededException(ReferralLimitExceededException::ATTEMPTS));
		$this->usage = $usage;
		$mailer = new FakeInvitationMailer();
		$this->invitations = $this->createMock(InvitationService::class);
		$this->invitations->expects($this->never())->method('create');
		$service = new InvitationEmailService($this->invitations, $mailer, $this->handoff, $this->qualification, $this->invitationMapper, $this->campaigns, $this->users, $usage);
		$this->handoff->expects($this->never())->method('recordHandoff');

		try {
			$service->createAndSend('uuid', 'alice', 'bob@example.test');
			$this->fail('The limit must refuse the attempt');
		} catch (ReferralLimitExceededException $e) {
			$this->assertSame(ReferralLimitExceededException::ATTEMPTS, $e->limit);
			$this->assertSame([], $mailer->sent);
		}
	}

	public function testTheDailyHandoffLimitStopsTheSendBeforeTheTransportAndRecordsNothing(): void {
		$usage = $this->createMock(ReferralUsageService::class);
		$usage->method('reserveAttempt')->willReturn('2026-12-08');
		$usage->method('reserveHandoff')->willThrowException(new ReferralLimitExceededException(ReferralLimitExceededException::HANDOFFS));
		$usage->expects($this->never())->method('releaseHandoff');
		$this->usage = $usage;
		$mailer = new FakeInvitationMailer();
		$this->handoff->expects($this->never())->method('recordHandoff');
		$this->qualification->expects($this->never())->method('onInvitationHandedOff');

		try {
			$this->service($mailer)->createAndSend('uuid', 'alice', 'bob@example.test');
			$this->fail('The limit must refuse the send');
		} catch (InvitationSendFailedException $e) {
			$this->assertInstanceOf(ReferralLimitExceededException::class, $e->getPrevious());
			$this->assertSame([], $mailer->sent);
			$this->assertSame('https://example.test/p/ref/RAWTOKEN', $e->created->link);
		}
	}

	public function testAFailedSendReturnsTheHandoffSlotButNotTheAttemptSlot(): void {
		$usage = $this->createMock(ReferralUsageService::class);
		$usage->expects($this->once())->method('reserveAttempt')->willReturn('2026-12-08');
		$usage->expects($this->once())->method('reserveHandoff')->willReturn('2026-12-08');
		$usage->expects($this->once())->method('releaseHandoff')->with('alice', '2026-12-08');
		$this->usage = $usage;
		$mailer = new FakeInvitationMailer(failure: new \RuntimeException('rejected'));

		$this->expectException(InvitationSendFailedException::class);
		$this->service($mailer)->createAndSend('uuid', 'alice', 'bob@example.test');
	}

	public function testASuccessfulSendKeepsItsHandoffSlot(): void {
		$usage = $this->createMock(ReferralUsageService::class);
		$usage->method('reserveAttempt')->willReturn('2026-12-08');
		$usage->method('reserveHandoff')->willReturn('2026-12-08');
		$usage->expects($this->never())->method('releaseHandoff');
		$this->usage = $usage;
		$this->handoff->method('recordHandoff')->willReturn(true);

		$this->service(new FakeInvitationMailer())->createAndSend('uuid', 'alice', 'bob@example.test');
	}
}
