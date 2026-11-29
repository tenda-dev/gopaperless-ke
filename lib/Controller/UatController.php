<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 Tenda World
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Controller;

use OCA\Libresign\AppInfo\Application;
use OCP\AppFramework\Controller;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\FrontpageRoute;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\OpenAPI;
use OCP\AppFramework\Http\Attribute\PublicPage;
use OCP\AppFramework\Http\ContentSecurityPolicy;
use OCP\AppFramework\Http\TemplateResponse;
use OCP\IRequest;
use OCP\IUserSession;
use OCP\Util;

/**
 * Serves the UAT Hub, a separate Vue app with its own client-side router.
 *
 * Public until further notice: anyone with the URL can open it, signed in or not.
 *
 * It lives under /uat because PageController::indexFPath owns every /f/* path.
 * The UAT content is bundled with the frontend, so there is nothing to load here.
 */
#[OpenAPI(scope: OpenAPI::SCOPE_IGNORE)]
class UatController extends Controller {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * UAT Hub home
	 *
	 * @return TemplateResponse<Http::STATUS_OK, array{}>
	 *
	 * 200: OK
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/uat')]
	public function index(): TemplateResponse {
		return $this->renderHub();
	}

	/**
	 * UAT Hub deep link; the path is only used by the frontend router
	 *
	 * @param string $path The path that was sent from frontend
	 * @return TemplateResponse<Http::STATUS_OK, array{}>
	 *
	 * 200: OK
	 */
	#[PublicPage]
	#[NoCSRFRequired]
	#[FrontpageRoute(verb: 'GET', url: '/uat/{path}', requirements: ['path' => '.+'])]
	public function indexPath(string $path): TemplateResponse {
		return $this->renderHub();
	}

	/**
	 * @return TemplateResponse<Http::STATUS_OK, array{}>
	 */
	private function renderHub(): TemplateResponse {
		Util::addScript(Application::APP_ID, 'libresign-uat');
		Util::addStyle(Application::APP_ID, 'libresign-uat');

		Util::addScript(Application::APP_ID, 'gopaperless');
		Util::addStyle(Application::APP_ID, 'gopaperless');

		// Visitors without a session get the public layout; users keep their header.
		$renderAs = $this->userSession->isLoggedIn()
			? TemplateResponse::RENDER_AS_USER
			: TemplateResponse::RENDER_AS_PUBLIC;

		$response = new TemplateResponse(Application::APP_ID, 'uat', [], $renderAs);
		$response->setContentSecurityPolicy(new ContentSecurityPolicy());

		return $response;
	}
}
