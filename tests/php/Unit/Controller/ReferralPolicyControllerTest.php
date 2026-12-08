<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Controller;

use OCA\Libresign\Controller\ReferralPolicyController;
use OCA\Libresign\Service\Referral\Policy\ReferralPolicy;
use OCA\Libresign\Service\Referral\Policy\ReferralPolicyService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;

final class ReferralPolicyControllerTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private ReferralPolicyService&MockObject $policy;
	private ReferralPolicyController $controller;

	public function setUp(): void {
		parent::setUp();
		$this->policy = $this->createMock(ReferralPolicyService::class);
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('root');
		$session = $this->createMock(IUserSession::class);
		$session->method('getUser')->willReturn($user);
		$l10n = $this->createMock(IL10N::class);
		$l10n->method('t')->willReturnArgument(0);
		$this->controller = new ReferralPolicyController($this->createMock(IRequest::class), $session, $this->policy, $l10n);
	}

	public function testGetReturnsTheStoredPolicyWithNullForUnlimited(): void {
		$this->policy->method('get')->willReturn(new ReferralPolicy(dailyHandoffs: 5));

		$data = $this->controller->get()->getData();

		$this->assertSame(['dailyInvitationAttempts' => null, 'dailyHandoffs' => 5, 'dailyRewardableInvitations' => null, 'campaignRewardBudget' => null], $data['policy']);
	}

	public function testSetPassesThePolicyAndTheActingAdminToTheService(): void {
		$sent = ['dailyInvitationAttempts' => 20, 'dailyHandoffs' => null, 'dailyRewardableInvitations' => 0, 'campaignRewardBudget' => 100];
		$this->policy->expects($this->once())->method('update')->with($sent, 'root')->willReturn(new ReferralPolicy(20, null, 0, 100));

		$response = $this->controller->set($sent);

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame(0, $response->getData()['policy']['dailyRewardableInvitations']);
	}

	public function testAMissingBodyIsRejectedNotReadAsADecision(): void {
		$this->policy->expects($this->never())->method('update');

		$this->assertSame(Http::STATUS_BAD_REQUEST, $this->controller->set(null)->getStatus());
	}

	public function testValidationFailuresAre400WithTheReason(): void {
		$this->policy->method('update')->willThrowException(new \InvalidArgumentException('dailyHandoffs must be empty (no limit) or a whole number from 0 to 1000000'));

		$response = $this->controller->set(['dailyHandoffs' => -1]);

		$this->assertSame(Http::STATUS_BAD_REQUEST, $response->getStatus());
		$this->assertStringContainsString('dailyHandoffs', $response->getData()['message']);
	}

	public function testItIsAdminOnlyAndTheSaveNeedsAPasswordConfirmation(): void {
		$class = new \ReflectionClass(ReferralPolicyController::class);
		$this->assertSame([], $class->getAttributes(NoAdminRequired::class));
		foreach (['get', 'set'] as $method) {
			$this->assertSame([], $class->getMethod($method)->getAttributes(NoAdminRequired::class), "$method must not be open to non-admins");
		}
		$this->assertNotSame([], $class->getMethod('set')->getAttributes(PasswordConfirmationRequired::class));
	}
}
