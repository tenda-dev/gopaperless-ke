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
use OCA\Libresign\Exception\Campaign\InvitationRenewalRequiredException;
use OCA\Libresign\Exception\Campaign\InvitationSendBusyException;
use OCA\Libresign\Exception\Campaign\InvitationSendFailedException;
use OCA\Libresign\Exception\Campaign\RecipientUnavailableException;
use OCA\Libresign\Service\Referral\CreatedInvitation;
use OCA\Libresign\Service\Referral\InvitationEmailService;
use OCA\Libresign\Service\Referral\InvitationMailHandoffService;
use OCA\Libresign\Service\Referral\InvitationService;
use OCA\Libresign\Service\Referral\ReferralLinkBuilder;
use OCA\Libresign\Service\Referral\ReferralTokenVault;
use OCA\Libresign\Service\Referral\RegisteredAccountLookup;
use OCA\Libresign\Service\Referral\Policy\ReferralUsageService;
use OCA\Libresign\Exception\Campaign\ReferralLimitExceededException;
use OCA\Libresign\Service\Referral\ReferralQualificationService;
use OCA\Libresign\Tests\Unit\Service\Campaign\CampaignFixtures;
use OCA\Libresign\Tests\Unit\Service\Referral\Mail\FakeInvitationMailer;
use OCP\IUserManager;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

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
	private RegisteredAccountLookup&MockObject $accounts;
	private ReferralTokenVault&MockObject $vault;
	private ReferralLinkBuilder&MockObject $links;
	/** @var list<array{string, mixed}> restore calls */
	private array $restored = [];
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
		$this->accounts = $this->createMock(RegisteredAccountLookup::class);
		$this->vault = $this->createMock(ReferralTokenVault::class);
		$this->links = $this->createMock(ReferralLinkBuilder::class);
		$this->links->method('build')->willReturnCallback(fn (string $raw) => 'https://example.test/p/ref/' . $raw);
		$this->campaigns->method('findByUuid')->willReturn($this->campaign());
		$this->invitationMapper->method('claimSend')->willReturnCallback(function (): bool {
			$this->order[] = 'claim';

			return true;
		});
		$this->invitationMapper->method('restoreSendClaim')->willReturnCallback(function (int $id): bool {
			$this->order[] = 'restore-claim';

			return true;
		});
		$this->order = [];
	}

	private function build(FakeInvitationMailer $mailer, ?ReferralUsageService $usage = null): InvitationEmailService {
		return new InvitationEmailService(
			$this->invitations, $mailer, $this->handoff, $this->qualification, $this->invitationMapper,
			$this->campaigns, $this->users, $usage ?? $this->usage, $this->accounts, $this->vault, $this->links,
			$this->createMock(LoggerInterface::class),
		);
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
		$this->invitations->method('createForRecipient')->willReturnCallback(function () use ($created) {
			$this->order[] = 'create';

			return $created;
		});
		$this->invitationMapper->method('findById')->willReturn($stored ?? $this->invitation());
		$this->campaigns->method('findById')->willReturn($campaign === null ? null : $this->campaign($campaign));

		return $this->build($mailer);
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
		$this->assertSame(['attempt', 'create', 'claim', 'reserve-handoff', 'record', 'convert'], $this->order);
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
		$this->invitations->expects($this->never())->method('createForRecipient');
		$service = $this->build($mailer);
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
		$this->invitations->method('createForRecipient')->willReturn($created);
		$this->invitationMapper->method('findById')->willReturn($this->invitation());
		$featured = $this->campaign();
		$featured->setCode('FEATURED_OFFERS_CAMPAIGN');
		$this->campaigns->method('findById')->willReturn($featured);
		$this->handoff->expects($this->never())->method('recordHandoff');
		$service = $this->build($mailer);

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
		$this->invitations->expects($this->never())->method('createForRecipient');
		$service = $this->build($mailer, $usage);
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

	private function stored(string $inviter = 'alice', InvitationStatus $status = InvitationStatus::ACTIVE, string $expires = '+1 day'): ReferralInvitation {
		$invitation = $this->invitation($status, $inviter);
		$invitation->setRecipientEmail('bob@example.test');
		$invitation->setTokenHash(str_repeat('a', 64));
		$invitation->setTokenCiphertext('sealed');
		$invitation->setTokenExpiresAt(new \DateTime($expires, new \DateTimeZone('UTC')));

		return $invitation;
	}

	public function testAnExistingAccountIsRejectedBeforeAnythingIsCreatedOrSent(): void {
		$this->accounts->method('exists')->with('bob@example.test')->willReturn(true);
		$this->invitations->expects($this->never())->method('createForRecipient');
		$this->invitationMapper->expects($this->never())->method('claimSend');
		$mailer = new FakeInvitationMailer();

		try {
			$this->build($mailer)->createAndSend('uuid', 'alice', 'Bob@Example.test');
			$this->fail('A registered address cannot be invited');
		} catch (RecipientUnavailableException) {
			$this->assertSame([], $mailer->sent);
			$this->assertSame(['attempt'], $this->order, 'the attempt is still counted, so probing is bounded');
		}
	}

	public function testTheRecipientIsNormalizedBeforeLookupAndStorage(): void {
		$this->accounts->expects($this->once())->method('exists')->with('bob@example.test')->willReturn(false);
		$this->invitationMapper->expects($this->once())->method('findByRecipientAndCampaign')->with('bob@example.test', 5)->willReturn(null);
		$this->invitations->expects($this->once())->method('createForRecipient')->with('uuid', 'alice', 'bob@example.test')
			->willReturn(new CreatedInvitation($this->invitation(), 'https://example.test/p/ref/RAW'));
		$this->invitationMapper->method('findById')->willReturn($this->invitation());
		$this->campaigns->method('findById')->willReturn($this->campaign());

		$this->build(new FakeInvitationMailer())->createAndSend('uuid', 'alice', '  Bob@Example.TEST ');
	}

	public function testAnOverlongAddressIsInvalidAndCostsNothing(): void {
		$this->usage->expects($this->never())->method('reserveAttempt');

		$this->expectException(\InvalidArgumentException::class);
		$this->build(new FakeInvitationMailer())->createAndSend('uuid', 'alice', str_repeat('a', 250) . '@example.test');
	}

	public function testAnotherInvitersInvitationIsRejectedIdenticallyToARegisteredAddress(): void {
		$this->invitationMapper->method('findByRecipientAndCampaign')->willReturn($this->stored('mallory'));
		$this->invitations->expects($this->never())->method('createForRecipient');
		$mailer = new FakeInvitationMailer();

		$this->expectException(RecipientUnavailableException::class);
		try {
			$this->build($mailer)->createAndSend('uuid', 'alice', 'bob@example.test');
		} finally {
			$this->assertSame([], $mailer->sent);
		}
	}

	public function testARevokedInvitationOfTheSameInviterIsNeverReusedOrReactivated(): void {
		$this->invitationMapper->method('findByRecipientAndCampaign')->willReturn($this->stored('alice', InvitationStatus::REVOKED));
		$this->invitationMapper->expects($this->never())->method('claimSend');

		$this->expectException(RecipientUnavailableException::class);
		$this->build(new FakeInvitationMailer())->createAndSend('uuid', 'alice', 'bob@example.test');
	}

	public function testAnExpiredOwnInvitationMustBeRenewedAndNothingIsSent(): void {
		$expired = $this->stored('alice', InvitationStatus::ACTIVE, '-1 hour');
		$this->invitationMapper->method('findByRecipientAndCampaign')->willReturn($expired);
		$mailer = new FakeInvitationMailer();

		try {
			$this->build($mailer)->createAndSend('uuid', 'alice', 'bob@example.test');
			$this->fail('Expired invitations are renewed explicitly, never silently');
		} catch (InvitationRenewalRequiredException $e) {
			$this->assertSame($expired, $e->invitation);
			$this->assertSame([], $mailer->sent);
		}
	}

	public function testAResendReusesTheInvitationAndTheSameLinkAndNeverCreatesANewOne(): void {
		$stored = $this->stored();
		$stored->setMailHandoffAt(new \DateTime('-1 hour', new \DateTimeZone('UTC')));
		$this->invitationMapper->method('findByRecipientAndCampaign')->willReturn($stored);
		$this->invitationMapper->method('findById')->willReturn($stored);
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->vault->method('open')->with('sealed', str_repeat('a', 64))->willReturn('RAWTOKEN');
		$this->invitations->expects($this->never())->method('createForRecipient');
		$this->handoff->method('recordHandoff')->willReturn(false);
		$this->qualification->expects($this->never())->method('onInvitationHandedOff');
		$mailer = new FakeInvitationMailer();

		$result = $this->build($mailer)->createAndSend('uuid', 'alice', 'bob@example.test');

		$this->assertTrue($result->reused);
		$this->assertFalse($result->handoffRecordedNow, 'a resend never starts qualification');
		$this->assertSame('https://example.test/p/ref/RAWTOKEN', $mailer->sent[0]->link);
	}

	public function testALinkThatCannotBeVerifiedAgainstItsHashIsNeverSent(): void {
		$this->invitationMapper->method('findByRecipientAndCampaign')->willReturn($this->stored());
		$this->vault->method('open')->willReturn(null);
		$mailer = new FakeInvitationMailer();

		try {
			$this->build($mailer)->createAndSend('uuid', 'alice', 'bob@example.test');
			$this->fail('An unrecoverable token needs renewal');
		} catch (InvitationRenewalRequiredException) {
			$this->assertSame([], $mailer->sent);
		}
	}

	public function testABusyClaimSendsNothingAndTakesNoHandoffSlot(): void {
		$stored = $this->stored();
		$this->invitationMapper = $this->createMock(ReferralInvitationMapper::class);
		$this->invitationMapper->method('findByRecipientAndCampaign')->willReturn($stored);
		$this->invitationMapper->method('findById')->willReturn($stored);
		$this->invitationMapper->method('claimSend')->willReturn(false);
		$this->invitationMapper->expects($this->never())->method('restoreSendClaim');
		$this->vault->method('open')->willReturn('RAWTOKEN');
		$this->usage->expects($this->never())->method('reserveHandoff');
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$mailer = new FakeInvitationMailer();

		try {
			$this->build($mailer)->createAndSend('uuid', 'alice', 'bob@example.test');
			$this->fail('Only one request may hold the send claim');
		} catch (InvitationSendBusyException) {
			$this->assertSame([], $mailer->sent);
		}
	}

	public function testATransportFailureGivesTheClaimBackSoTheInviterCanRetryAtOnce(): void {
		$mailer = new FakeInvitationMailer(failure: new \RuntimeException('rejected'));

		try {
			$this->service($mailer)->createAndSend('uuid', 'alice', 'bob@example.test');
			$this->fail('A failed send must surface');
		} catch (InvitationSendFailedException) {
			$this->assertSame(['attempt', 'create', 'claim', 'reserve-handoff', 'restore-claim'], $this->order);
		}
	}

	public function testTheHandoffLimitAlsoGivesTheClaimBack(): void {
		$usage = $this->createMock(ReferralUsageService::class);
		$usage->method('reserveAttempt')->willReturn('2026-12-08');
		$usage->method('reserveHandoff')->willThrowException(new ReferralLimitExceededException(ReferralLimitExceededException::HANDOFFS));
		$this->usage = $usage;

		try {
			$this->service(new FakeInvitationMailer())->createAndSend('uuid', 'alice', 'bob@example.test');
			$this->fail('The limit must refuse the send');
		} catch (InvitationSendFailedException) {
			$this->assertContains('restore-claim', $this->order);
		}
	}

	public function testASuccessfulSendKeepsTheClaimAsTheCooldown(): void {
		$this->handoff->method('recordHandoff')->willReturn(true);

		$this->service(new FakeInvitationMailer())->createAndSend('uuid', 'alice', 'bob@example.test');

		$this->assertNotContains('restore-claim', $this->order);
	}

	public function testAConcurrentCreatorWinningTheUniqueIndexIsResolvedByReusingItsInvitation(): void {
		$winner = $this->stored();
		$winner->setMailHandoffAt(new \DateTime('-1 hour', new \DateTimeZone('UTC')));
		$this->invitationMapper->method('findByRecipientAndCampaign')->willReturnOnConsecutiveCalls(null, $winner);
		$this->invitationMapper->method('findById')->willReturn($winner);
		$this->invitations->method('createForRecipient')->willThrowException($this->uniqueConstraintViolation());
		$this->campaigns->method('findById')->willReturn($this->campaign());
		$this->vault->method('open')->willReturn('RAWTOKEN');
		$this->handoff->method('recordHandoff')->willReturn(false);

		$result = $this->build(new FakeInvitationMailer())->createAndSend('uuid', 'alice', 'bob@example.test');

		$this->assertTrue($result->reused);
	}

	public function testAConcurrentCreatorOfAnotherInviterIsRejectedGenerically(): void {
		$this->invitationMapper->method('findByRecipientAndCampaign')->willReturnOnConsecutiveCalls(null, $this->stored('mallory'));
		$this->invitations->method('createForRecipient')->willThrowException($this->uniqueConstraintViolation());

		$this->expectException(RecipientUnavailableException::class);
		$this->build(new FakeInvitationMailer())->createAndSend('uuid', 'alice', 'bob@example.test');
	}
}
