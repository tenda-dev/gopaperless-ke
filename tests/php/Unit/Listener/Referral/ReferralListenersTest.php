<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Listener\Referral;

use OCA\Libresign\Db\SignRequest;
use OCA\Libresign\Enum\Referral\ReferralTrigger;
use OCA\Libresign\Events\SignedEvent;
use OCA\Libresign\Listener\Referral\ReferralAccountListener;
use OCA\Libresign\Listener\Referral\ReferralSignedListener;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCA\Libresign\Service\Referral\ReferralAccountAttributionService;
use OCA\Libresign\Service\Referral\ReferralQualificationService;
use OCA\Libresign\Service\Sponsorship\DTO\SignerResolutionDTO;
use OCA\Libresign\Service\Sponsorship\SignerResolverService;
use OCP\EventDispatcher\Event;
use OCP\IRequest;
use OCP\IUser;
use OCP\User\Events\UserCreatedEvent;
use OCP\User\Events\UserFirstTimeLoggedInEvent;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class ReferralListenersTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private CampaignAccessService&MockObject $access;
	private ReferralQualificationService&MockObject $qualification;
	private LoggerInterface&MockObject $logger;
	private ReferralAccountAttributionService&MockObject $accountAttribution;

	public function setUp(): void {
		parent::setUp();
		$this->access = $this->createMock(CampaignAccessService::class);
		$this->qualification = $this->createMock(ReferralQualificationService::class);
		$this->logger = $this->createMock(LoggerInterface::class);
		$this->accountAttribution = $this->createMock(ReferralAccountAttributionService::class);
	}

	private function accountListener(?string $cookie = 'cookie'): ReferralAccountListener {
		$request = $this->createMock(IRequest::class);
		$request->method('getCookie')->with('gp_referral')->willReturn($cookie);

		return new ReferralAccountListener($request, $this->access, $this->qualification, $this->accountAttribution, $this->logger);
	}

	private function user(): IUser {
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('bob');

		return $user;
	}

	public function testAccountCreationReportsTheCookieWhenEnabled(): void {
		$this->access->method('isEnabled')->willReturn(true);
		$this->qualification->expects($this->once())->method('onAccountEvent')->with(ReferralTrigger::ACCOUNT_CREATED, 'bob', 'cookie');

		$this->accountListener()->handle(new UserCreatedEvent($this->user(), 'pw'));
	}

	public function testFirstLoginReportsItsOwnTrigger(): void {
		$this->access->method('isEnabled')->willReturn(true);
		$this->qualification->expects($this->once())->method('onAccountEvent')->with(ReferralTrigger::FIRST_LOGIN, 'bob', 'cookie');

		$this->accountListener()->handle(new UserFirstTimeLoggedInEvent($this->user()));
	}

	public function testInertWhenCampaignsAreDisabled(): void {
		$this->access->method('isEnabled')->willReturn(false);
		$this->qualification->expects($this->never())->method('onAccountEvent');

		$this->accountListener()->handle(new UserCreatedEvent($this->user(), 'pw'));
	}

	public function testUnrelatedEventsAreIgnored(): void {
		$this->access->expects($this->never())->method('isEnabled');
		$this->accountListener()->handle(new Event());
	}

	public function testAFailureNeverBreaksAccountCreation(): void {
		$this->access->method('isEnabled')->willReturn(true);
		$this->qualification->method('onAccountEvent')->willThrowException(new \RuntimeException('boom'));
		$this->logger->expects($this->once())->method('error');

		$this->accountListener()->handle(new UserCreatedEvent($this->user(), 'pw'));
	}

	public function testInvitationAttributionRunsForAccountCreationAndFirstLoginWithTheCookie(): void {
		$this->access->method('isEnabled')->willReturn(true);
		$user = $this->user();
		$this->accountAttribution->expects($this->exactly(2))->method('attribute')->with($user, 'cookie');

		$this->accountListener()->handle(new UserCreatedEvent($user, 'pw'));
		$this->accountListener()->handle(new UserFirstTimeLoggedInEvent($user));
	}

	public function testInvitationAttributionIsInertWhenCampaignsAreDisabled(): void {
		$this->access->method('isEnabled')->willReturn(false);
		$this->accountAttribution->expects($this->never())->method('attribute');

		$this->accountListener()->handle(new UserCreatedEvent($this->user(), 'pw'));
	}

	public function testAnAttributionFailureNeverBreaksAccountCreationOrTheConversionPath(): void {
		$this->access->method('isEnabled')->willReturn(true);
		$this->qualification->expects($this->once())->method('onAccountEvent');
		$this->accountAttribution->method('attribute')->willThrowException(new \RuntimeException('boom'));
		$this->logger->expects($this->once())->method('error');

		$this->accountListener()->handle(new UserCreatedEvent($this->user(), 'pw'));
	}

	public function testAConversionFailureDoesNotStopInvitationAttribution(): void {
		$this->access->method('isEnabled')->willReturn(true);
		$this->qualification->method('onAccountEvent')->willThrowException(new \RuntimeException('boom'));
		$this->accountAttribution->expects($this->once())->method('attribute');

		$this->accountListener()->handle(new UserCreatedEvent($this->user(), 'pw'));
	}

	private function signedEvent(): SignedEvent {
		$signRequest = new SignRequest();
		$signRequest->setId(77);
		$event = $this->createMock(SignedEvent::class);
		$event->method('getSignRequest')->willReturn($signRequest);

		return $event;
	}

	public function testASignatureIsReportedForTheResolvedSignerNotTheFileOwner(): void {
		$this->access->method('isEnabled')->willReturn(true);
		$resolver = $this->createMock(SignerResolverService::class);
		$resolver->method('resolve')->with(77)->willReturn(SignerResolutionDTO::resolved('bob'));
		$this->qualification->expects($this->once())->method('onAccountEvent')->with(ReferralTrigger::DOCUMENT_SIGNED, 'bob');

		(new ReferralSignedListener($this->access, $resolver, $this->qualification, $this->logger))->handle($this->signedEvent());
	}

	public function testAnUnresolvedSignerReportsNothing(): void {
		$this->access->method('isEnabled')->willReturn(true);
		$resolver = $this->createMock(SignerResolverService::class);
		$resolver->method('resolve')->willReturn(SignerResolutionDTO::unresolved('no_identity'));
		$this->qualification->expects($this->never())->method('onAccountEvent');

		(new ReferralSignedListener($this->access, $resolver, $this->qualification, $this->logger))->handle($this->signedEvent());
	}

	public function testSignedListenerIsInertWhenDisabledAndNeverThrows(): void {
		$resolver = $this->createMock(SignerResolverService::class);
		$this->access->method('isEnabled')->willReturn(false);
		$resolver->expects($this->never())->method('resolve');
		(new ReferralSignedListener($this->access, $resolver, $this->qualification, $this->logger))->handle($this->signedEvent());

		$access = $this->createMock(CampaignAccessService::class);
		$access->method('isEnabled')->willThrowException(new \RuntimeException('x'));
		$this->logger->expects($this->once())->method('error');
		(new ReferralSignedListener($access, $resolver, $this->qualification, $this->logger))->handle($this->signedEvent());
	}
}
