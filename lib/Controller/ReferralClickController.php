<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Controller;

use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Service\Campaign\CampaignAccessService;
use OCA\Libresign\Service\PublicBrandedShellService;
use OCA\Libresign\Service\Referral\AutomatedRequestDetector;
use OCA\Libresign\Service\Referral\InteractionOutcome;
use OCA\Libresign\Service\Referral\InteractionService;
use OCA\Libresign\Service\Referral\ReferralAttributionService;
use OCA\Libresign\Service\Referral\ReferralQualificationService;
use OCA\Libresign\Service\Referral\VisitorFingerprinter;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\AnonRateLimit;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\DataResponse;
use OCP\AppFramework\Http\RedirectResponse;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\AppFramework\Services\IInitialState;
use OCP\IRequest;
use OCP\IURLGenerator;
use OCP\IUserSession;
use OCP\Util;
use Psr\Log\LoggerInterface;

/**
 * Public side of a referral link: a landing page, and the confirmation the
 * visitor sends from it.
 *
 * Invariants:
 *  - Inert unless campaigns are enabled.
 *  - Opening the link (GET) never records or qualifies anything; scanners and
 *    previews issue GETs. Only the confirmation POST, which keeps CSRF
 *    protection and so needs the page's session and script, can.
 *  - The continuity cookie holds an interaction id and nothing that grants
 *    access.
 */
class ReferralClickController extends AEnvironmentAwareController {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private IURLGenerator $urlGenerator,
		private IInitialState $initialState,
		private CampaignAccessService $access,
		private InteractionService $interactions,
		private ReferralQualificationService $qualification,
		private VisitorFingerprinter $fingerprinter,
		private AutomatedRequestDetector $automated,
		private PublicBrandedShellService $publicBrandedShell,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Landing page for a referral link. Read-only.
	 *
	 * @return TemplateResponse<Http::STATUS_OK, array{}>|RedirectResponse<Http::STATUS_SEE_OTHER, array{}>
	 *
	 * 200: OK
	 * 303: Campaigns are disabled
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[AnonRateLimit(limit: 30, period: 60)]
	#[FrontpageRoute(verb: 'GET', url: '/p/ref/{token}')]
	public function landing(string $token): TemplateResponse|RedirectResponse {
		if (!$this->access->isEnabled()) {
			return new RedirectResponse($this->urlGenerator->linkToRoute('libresign.page.index'));
		}

		$this->initialState->provideInitialState('referral_landing', [
			'usable' => $this->interactions->isLinkUsable($token),
		]);

		Util::addScript(Application::APP_ID, 'libresign-main');
		Util::addStyle(Application::APP_ID, 'libresign-main');
		Util::addScript(Application::APP_ID, 'gopaperless');
		Util::addStyle(Application::APP_ID, 'gopaperless');

		$response = new TemplateResponse(Application::APP_ID, 'main', $this->publicBrandedShell->params(), TemplateResponse::RENDER_AS_PUBLIC);

		$policy = new ContentSecurityPolicy();
		$policy->addAllowedFrameDomain('\'self\'');
		$policy->addAllowedWorkerSrcDomain("'self'");
		$response->setContentSecurityPolicy($policy);
		// The token is a path segment; keep it out of the Referer sent to anything the page loads.
		$response->addHeader('Referrer-Policy', 'no-referrer');

		return $response;
	}

	/**
	 * The visitor's confirmation. Responses never reveal why a link was
	 * rejected beyond what the landing page already showed.
	 */
	#[NoAdminRequired]
	#[PublicPage]
	#[AnonRateLimit(limit: 10, period: 60)]
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/referral/confirm', requirements: ['apiVersion' => '(v1)'])]
	public function confirm(string $token): DataResponse {
		if (!$this->access->isEnabled()) {
			return new DataResponse(['success' => false], Http::STATUS_NOT_FOUND);
		}
		if ($this->automated->isAutomated($this->request)) {
			// Acknowledged but ignored, so a scanner learns nothing from the reply.
			return new DataResponse(['success' => true, 'status' => 'ignored']);
		}

		try {
			$fingerprint = $this->fingerprinter->fingerprint($this->request->getRemoteAddress(), $this->request->getHeader('User-Agent'));
			$result = $this->interactions->confirm($token, $fingerprint, $this->userSession->getUser()?->getUID());

			$response = new DataResponse(['success' => $result->outcome !== InteractionOutcome::INVALID, 'status' => $result->outcome->value]);
			if ($result->hasInteraction() && $result->interaction !== null) {
				$response->addCookie(
					ReferralAttributionService::COOKIE_NAME,
					$result->interaction->getInteractionId(),
					$result->interaction->getAttributionExpiresAt(),
					'Lax',
				);
				$this->qualification->onLinkConfirmed($result->interaction);
			}

			return $response;
		} catch (\Throwable $e) {
			$this->logger->error('Referral confirmation failed', ['exception' => $e]);

			return new DataResponse(['success' => false], Http::STATUS_INTERNAL_SERVER_ERROR);
		}
	}
}
