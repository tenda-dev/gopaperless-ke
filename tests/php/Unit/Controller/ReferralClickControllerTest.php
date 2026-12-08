<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Tests\Unit\Controller;

use OCA\Libresign\Controller\ReferralClickController;
use OCA\Libresign\Db\ReferralInteraction;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCA\Libresign\Service\PublicBrandedShellService;
use OCA\Libresign\Service\Referral\AutomatedRequestDetector;
use OCA\Libresign\Service\Referral\InteractionOutcome;
use OCA\Libresign\Service\Referral\InteractionResult;
use OCA\Libresign\Service\Referral\InteractionService;
use OCA\Libresign\Service\Referral\ReferralQualificationService;
use OCA\Libresign\Service\Referral\VisitorFingerprinter;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUser;
use OCP\IUserSession;
use PHPUnit\Framework\MockObject\MockObject;
use Psr\Log\LoggerInterface;

final class ReferralClickControllerTest extends \OCA\Libresign\Tests\Unit\TestCase {
	private IRequest&MockObject $request;
	private IUserSession&MockObject $session;
	private CampaignAccessService&MockObject $access;
	private InteractionService&MockObject $interactions;
	private ReferralQualificationService&MockObject $qualification;
	private VisitorFingerprinter&MockObject $fingerprinter;
	private AutomatedRequestDetector&MockObject $automated;
	private IInitialState&MockObject $initialState;
	private ReferralClickController $controller;

	public function setUp(): void {
		parent::setUp();
		$this->request = $this->createMock(IRequest::class);
		$this->request->method('getRemoteAddress')->willReturn('10.0.0.1');
		$this->request->method('getHeader')->willReturn('UA');
		$this->session = $this->createMock(IUserSession::class);
		$urls = $this->createMock(IURLGenerator::class);
		$urls->method('linkToRoute')->willReturn('/apps/libresign/');
		$this->initialState = $this->createMock(IInitialState::class);
		$this->access = $this->createMock(CampaignAccessService::class);
		$this->interactions = $this->createMock(InteractionService::class);
		$this->qualification = $this->createMock(ReferralQualificationService::class);
		$this->fingerprinter = $this->createMock(VisitorFingerprinter::class);
		$this->automated = $this->createMock(AutomatedRequestDetector::class);
		$shell = $this->createMock(PublicBrandedShellService::class);
		$shell->method('params')->willReturn([]);
		$this->controller = new ReferralClickController(
			$this->request, $this->session, $urls, $this->initialState, $this->access, $this->interactions,
			$this->qualification, $this->fingerprinter, $this->automated, $shell, $this->createMock(LoggerInterface::class),
		);
	}

	public function testOpeningTheLinkNeverRecordsOrQualifiesAnything(): void {
		$this->access->method('isEnabled')->willReturn(true);
		$this->interactions->method('isLinkUsable')->willReturn(true);
		$this->interactions->expects($this->never())->method('confirm');
		$this->qualification->expects($this->never())->method('onLinkConfirmed');
		$this->initialState->expects($this->once())->method('provideInitialState')->with('referral_landing', ['usable' => true]);

		$response = $this->controller->landing(str_repeat('a', 64));

		$this->assertInstanceOf(TemplateResponse::class, $response);
		$this->assertSame('no-referrer', $response->getHeaders()['Referrer-Policy']);
	}

	public function testLandingRedirectsWhenCampaignsAreDisabled(): void {
		$this->access->method('isEnabled')->willReturn(false);
		$this->interactions->expects($this->never())->method('isLinkUsable');

		$this->assertInstanceOf(RedirectResponse::class, $this->controller->landing('x'));
	}

	public function testAutomatedConfirmationsAreAcknowledgedButIgnored(): void {
		$this->access->method('isEnabled')->willReturn(true);
		$this->automated->method('isAutomated')->willReturn(true);
		$this->interactions->expects($this->never())->method('confirm');
		$this->qualification->expects($this->never())->method('onLinkConfirmed');

		$response = $this->controller->confirm('t');

		$this->assertSame(Http::STATUS_OK, $response->getStatus());
		$this->assertSame('ignored', $response->getData()['status']);
	}

	public function testADeliberateConfirmationRecordsSetsTheCookieAndQualifies(): void {
		$this->access->method('isEnabled')->willReturn(true);
		$this->automated->method('isAutomated')->willReturn(false);
		$this->fingerprinter->method('fingerprint')->with('10.0.0.1', 'UA')->willReturn('fp');
		$user = $this->createMock(IUser::class);
		$user->method('getUID')->willReturn('visitor');
		$this->session->method('getUser')->willReturn($user);
		$interaction = new ReferralInteraction();
		$interaction->setInteractionId('11111111-2222-4333-8444-555555555555');
		$interaction->setAttributionExpiresAt(new \DateTime('+30 days'));
		$this->interactions->expects($this->once())->method('confirm')->with('t', 'fp', 'visitor')->willReturn(new InteractionResult(InteractionOutcome::RECORDED, $interaction));
		$this->qualification->expects($this->once())->method('onLinkConfirmed')->with($interaction);

		$response = $this->controller->confirm('t');

		$this->assertTrue($response->getData()['success']);
		$cookies = $response->getCookies();
		$this->assertSame('11111111-2222-4333-8444-555555555555', $cookies['gp_referral']['value']);
		$this->assertSame('Lax', $cookies['gp_referral']['sameSite']);
	}

	public function testAnInvalidTokenSetsNoCookieAndQualifiesNothing(): void {
		$this->access->method('isEnabled')->willReturn(true);
		$this->automated->method('isAutomated')->willReturn(false);
		$this->interactions->method('confirm')->willReturn(new InteractionResult(InteractionOutcome::INVALID));
		$this->qualification->expects($this->never())->method('onLinkConfirmed');

		$response = $this->controller->confirm('t');

		$this->assertFalse($response->getData()['success']);
		$this->assertSame([], $response->getCookies());
	}

	public function testDisabledCampaignsAnswerNotFound(): void {
		$this->access->method('isEnabled')->willReturn(false);
		$this->assertSame(Http::STATUS_NOT_FOUND, $this->controller->confirm('t')->getStatus());
	}

	public function testConfirmationFailureIsContainedAsAnOpaqueServerError(): void {
		$this->access->method('isEnabled')->willReturn(true);
		$this->automated->method('isAutomated')->willReturn(false);
		$this->fingerprinter->method('fingerprint')->willThrowException(new \RuntimeException('secret detail'));

		$response = $this->controller->confirm('t');

		$this->assertSame(Http::STATUS_INTERNAL_SERVER_ERROR, $response->getStatus());
		$this->assertSame(['success' => false], $response->getData());
	}

	public function testOnlyConfirmIsAPostAndLandingIsAGetWithoutSideEffects(): void {
		$landing = (new \ReflectionMethod(ReferralClickController::class, 'landing'))->getAttributes(\OCP\AppFramework\Http\Attribute\FrontpageRoute::class)[0]->newInstance();
		$confirm = (new \ReflectionMethod(ReferralClickController::class, 'confirm'))->getAttributes(\OCP\AppFramework\Http\Attribute\ApiRoute::class)[0]->newInstance();
		$this->assertSame('GET', $landing->getVerb());
		$this->assertSame('POST', $confirm->getVerb());
	}
}
