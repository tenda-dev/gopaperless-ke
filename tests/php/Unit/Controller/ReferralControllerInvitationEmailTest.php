<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Controller;

use OCA\Libresign\Controller\ReferralController;
use OCA\Libresign\Db\ReferralInvitation;
use OCA\Libresign\Exception\Campaign\InvitationRenewalRequiredException;
use OCA\Libresign\Exception\Campaign\InvitationSendBusyException;
use OCA\Libresign\Exception\Campaign\InvitationSendFailedException;
use OCA\Libresign\Exception\Campaign\RecipientUnavailableException;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCA\Libresign\Service\Referral\CreatedInvitation;
use OCA\Libresign\Service\Referral\InvitationEmailService;
use OCA\Libresign\Service\Referral\InvitationSendResult;
use OCA\Libresign\Service\Referral\InvitationService;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

/**
 * How invitation creation reports an optional email send.
 */
final class ReferralControllerInvitationEmailTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private InvitationService&MockObject $invitations;
	private InvitationEmailService&MockObject $emails;
	private ReferralController $controller;

	public function setUp(): void {
		parent::setUp();
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('alice');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$this->invitations = $this->createMock(InvitationService::class);
		$this->emails = $this->createMock(InvitationEmailService::class);
		$this->controller = new ReferralController(
			$this->createMock(IRequest::class),
			$session,
			$this->createMock(CampaignAccessService::class),
			$this->invitations,
			$this->emails,
			$this->createMock(LoggerInterface::class),
		);
	}

	private function created(): CreatedInvitation {
		$invitation = new ReferralInvitation();
		$invitation->setId(3);
		$invitation->setCampaignId(5);
		$invitation->setInviterUserId('alice');
		$invitation->setTokenExpiresAt(new \DateTime('+1 day'));

		return new CreatedInvitation($invitation, 'https://example.test/p/ref/RAW');
	}

	public function testCreatingWithoutARecipientIsUnchangedAndSendsNothing(): void {
		$this->invitations->expects($this->once())->method('create')->willReturn($this->created());
		$this->emails->expects($this->never())->method('createAndSend');

		$data = $this->controller->create('uuid')->getData();

		$this->assertTrue($data['success']);
		$this->assertSame('https://example.test/p/ref/RAW', $data['link']);
		$this->assertArrayNotHasKey('emailHandedOff', $data);
	}

	public function testABlankRecipientIsTreatedAsNoRecipient(): void {
		$this->invitations->expects($this->once())->method('create')->willReturn($this->created());
		$this->emails->expects($this->never())->method('createAndSend');

		$this->assertTrue($this->controller->create('uuid', '   ')->getData()['success']);
	}

	public function testASuccessfulSendReportsTheHandoff(): void {
		$this->invitations->expects($this->never())->method('create');
		$this->emails->expects($this->once())->method('createAndSend')->with('uuid', 'alice', 'bob@example.test', 'Bob')
			->willReturn(new InvitationSendResult($this->created(), true));

		$response = $this->controller->create('uuid', ' bob@example.test ', 'Bob');

		$this->assertSame(200, $response->getStatus());
		$this->assertTrue($response->getData()['emailHandedOff']);
		$this->assertSame('https://example.test/p/ref/RAW', $response->getData()['link']);
	}

	public function testAnInvalidRecipientIsABadRequest(): void {
		$this->emails->method('createAndSend')->willThrowException(new \InvalidArgumentException('Invalid email address'));

		$response = $this->controller->create('uuid', 'nope');

		$this->assertSame(400, $response->getStatus());
		$this->assertSame('INVALID_RECIPIENT', $response->getData()['code']);
		$this->assertArrayNotHasKey('link', $response->getData());
	}

	public function testAFailedSendIsAnErrorThatStillHandsBackTheLink(): void {
		$this->emails->method('createAndSend')->willThrowException(new InvitationSendFailedException($this->created(), new \RuntimeException('rejected')));

		$response = $this->controller->create('uuid', 'bob@example.test');

		$this->assertSame(502, $response->getStatus());
		$this->assertFalse($response->getData()['success']);
		$this->assertSame('SEND_FAILED', $response->getData()['code']);
		$this->assertArrayNotHasKey('emailHandedOff', $response->getData());
		$this->assertSame('https://example.test/p/ref/RAW', $response->getData()['link']);
		$this->assertStringNotContainsString('rejected', (string)$response->getData()['error'], 'no transport detail leaks to the client');
	}

	public function testAResendIsReportedAsOneAndStaysASuccess(): void {
		$this->emails->method('createAndSend')->willReturn(new InvitationSendResult($this->created(), false, true));

		$data = $this->controller->create('uuid', 'bob@example.test')->getData();

		$this->assertTrue($data['success']);
		$this->assertTrue($data['resent']);
		$this->assertFalse($data['renewed']);
		$this->assertTrue($data['emailHandedOff']);
	}

	public function testAFirstSendIsNotReportedAsAResend(): void {
		$this->emails->method('createAndSend')->willReturn(new InvitationSendResult($this->created(), true, false));

		$this->assertFalse($this->controller->create('uuid', 'bob@example.test')->getData()['resent']);
	}

	public function testARegisteredAddressAndAnotherInvitersInvitationGetTheIdenticalResponse(): void {
		$this->emails->method('createAndSend')->willThrowException(new RecipientUnavailableException());
		$response = $this->controller->create('uuid', 'bob@example.test');
		$other = $this->controller->create('uuid', 'carol@example.test');

		$this->assertSame(422, $response->getStatus());
		$this->assertSame('RECIPIENT_UNAVAILABLE', $response->getData()['code']);
		$this->assertEquals($response->getData(), $other->getData());
		$this->assertArrayNotHasKey('invitation', $response->getData());
		$this->assertArrayNotHasKey('link', $response->getData());
	}

	public function testAnExpiredOwnInvitationAsksForRenewalAndNeverSendsALink(): void {
		$this->emails->method('createAndSend')->willThrowException(new InvitationRenewalRequiredException($this->created()->invitation));

		$response = $this->controller->create('uuid', 'bob@example.test');

		$this->assertSame(409, $response->getStatus());
		$this->assertSame('RENEWAL_REQUIRED', $response->getData()['code']);
		$this->assertSame(3, $response->getData()['invitation']['id']);
		$this->assertArrayNotHasKey('link', $response->getData());
	}

	public function testTheCooldownIsATooManyRequestsWithNoLink(): void {
		$this->emails->method('createAndSend')->willThrowException(new InvitationSendBusyException());

		$response = $this->controller->create('uuid', 'bob@example.test');

		$this->assertSame(429, $response->getStatus());
		$this->assertSame('SEND_COOLDOWN', $response->getData()['code']);
		$this->assertArrayNotHasKey('link', $response->getData());
	}

	public function testRenewingReportsRenewedAndTheEmailHandoff(): void {
		$this->emails->expects($this->once())->method('renewAndSend')->with(3, 'alice')->willReturn(new InvitationSendResult($this->created(), false, true));

		$data = $this->controller->renew(3)->getData();

		$this->assertTrue($data['success']);
		$this->assertTrue($data['renewed']);
		$this->assertFalse($data['resent']);
		$this->assertSame('https://example.test/p/ref/RAW', $data['link']);
	}

	public function testRenewingALinkOnlyInvitationReportsNoEmail(): void {
		$this->emails->method('renewAndSend')->willReturn(new InvitationSendResult($this->created(), false, false));

		$this->assertArrayNotHasKey('emailHandedOff', $this->controller->renew(3)->getData());
	}

	public function testRenewalOutcomesUseTheSameMapping(): void {
		$this->emails->method('renewAndSend')->willThrowException(new RecipientUnavailableException());

		$this->assertSame('RECIPIENT_UNAVAILABLE', $this->controller->renew(3)->getData()['code']);
	}

	public function testTransportErrorsNeverReachTheClient(): void {
		$this->emails->method('createAndSend')->willThrowException(new InvitationSendFailedException($this->created(), new \RuntimeException('smtp.internal.example: 550 secret detail')));

		$response = $this->controller->create('uuid', 'bob@example.test');

		$this->assertStringNotContainsString('smtp', json_encode($response->getData()));
		$this->assertStringNotContainsString('550', json_encode($response->getData()));
	}
}
