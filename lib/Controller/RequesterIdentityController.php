<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Controller;


use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Service\RequesterIdentityService;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IRequest;
use OCP\IUserSession;

class RequesterIdentityController extends AEnvironmentAwareController {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private RequesterIdentityService $requesterIdentityService,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Return the currently active requester identities associated with the signed-in
	 * Nextcloud account. Invalidated identities are intentionally omitted from this
	 * user-facing selection endpoint.
	 *
	 * @return DataResponse<array{identities: list<array{id: int, email: string, normalizedEmail: string, type: string, source: string, lastVerifiedAt: ?string}>}>
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/{apiVersion}/requester-identities', requirements: ['apiVersion' => '(v1)'])]
	public function index(): DataResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataResponse(['identities' => []]);
		}
		$identities = array_map(static function ($identity): array {
			$lastVerifiedAt = $identity->getLastVerifiedAt();
			return [
				'id' => $identity->getId(),
				'email' => $identity->getEmail(),
				'normalizedEmail' => $identity->getNormalizedEmail(),
				'type' => $identity->getIdentityType(),
				'source' => $identity->getSource(),
				'lastVerifiedAt' => $lastVerifiedAt?->format('c'),
			];
		}, $this->requesterIdentityService->getForUser($user->getUID()));

		return new DataResponse(['identities' => array_values($identities)]);
	}
}
