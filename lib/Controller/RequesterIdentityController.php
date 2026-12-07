<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Controller;

use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Service\RequesterIdentityService;
use OCA\Libresign\Service\SecurySignService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoAdminRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IConfig;
use OCP\IRequest;
use OCP\ISession;
use OCP\IURLGenerator;
use OCP\IUserSession;
use Psr\Log\LoggerInterface;

class RequesterIdentityController extends AEnvironmentAwareController {
	public const ACTIVE_PROFILE = RequesterIdentityService::ACTIVE_PROFILE;
	/** Session: the identity check a profile switch is waiting on. */
	private const PENDING_SWITCH = 'libresign.profile_switch';
	/** SecurySign's sign_in link lasts 600 seconds. */
	private const SWITCH_WINDOW = 600;

	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private RequesterIdentityService $requesterIdentityService,
		private SecurySignService $securySign,
		private ISession $session,
		private IConfig $config,
		private IURLGenerator $urls,
		private LoggerInterface $logger,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	/**
	 * Return the currently active requester identities associated with the signed-in
	 * Nextcloud account, and the one the person works as. Invalidated identities are
	 * intentionally omitted from this user-facing selection endpoint.
	 *
	 * @return DataResponse<array{identities: list<array{id: int, email: string, normalizedEmail: string, type: string, source: string, lastVerifiedAt: ?string}>, active: ?string}>
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'GET', url: '/api/{apiVersion}/requester-identities', requirements: ['apiVersion' => '(v1)'])]
	public function index(): DataResponse {
		$user = $this->userSession->getUser();
		if ($user === null) {
			return new DataResponse(['identities' => [], 'active' => null]);
		}
		// The login listener runs before user_oidc stores the token, so it finds none.
		// Sync on the first read of each session instead, when the token is there.
		if ($this->session->get('libresign.identities_synced') !== true) {
			try {
				$this->requesterIdentityService->synchronizeForUser($user->getUID());
				$this->session->set('libresign.identities_synced', true);
			} catch (\Throwable $e) {
				$this->logger->warning('Requester identity sync on read failed', ['exception' => $e]);
			}
		}
		$active = $this->requesterIdentityService->getForUser($user->getUID());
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
		}, $active);

		$chosen = $this->config->getUserValue($user->getUID(), Application::APP_ID, self::ACTIVE_PROFILE);
		$working = $chosen !== '' && $this->requesterIdentityService->ownsActiveIdentity($user->getUID(), $chosen) ? $chosen : null;
		return new DataResponse(['identities' => array_values($identities), 'active' => $working]);
	}

	/**
	 * Start switching to another of the person's own addresses: SecurySign's
	 * identity check (SIDV) for their account, in a frame on this page.
	 *
	 * @return DataResponse<array{frameUrl: string}>|DataResponse<array{error: string}>
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/requester-identities/switch', requirements: ['apiVersion' => '(v1)'])]
	public function startSwitch(string $email): DataResponse {
		$user = $this->userSession->getUser();
		if ($user === null || !$this->requesterIdentityService->ownsActiveIdentity($user->getUID(), $email)) {
			return new DataResponse(['error' => 'not_yours'], Http::STATUS_NOT_FOUND);
		}
		try {
			$check = $this->securySign->startIdentityCheck($this->urls->linkToRouteAbsolute('user_oidc.login.code'), bin2hex(random_bytes(8)));
		} catch (\RuntimeException $e) {
			$this->logger->warning('Profile switch could not start', ['exception' => $e]);
			return new DataResponse(['error' => 'unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}
		$this->session->set(self::PENDING_SWITCH, ['id' => $check['id'], 'sub' => $check['sub'], 'email' => $email, 'at' => time()]);
		return new DataResponse(['frameUrl' => $check['frameUrl']]);
	}

	/**
	 * Finish the switch once SecurySign says this person passed the check. One
	 * check, one switch, within SecurySign's 10 minutes.
	 *
	 * @return DataResponse<array{active: string}>|DataResponse<array{error: string}>
	 */
	#[NoAdminRequired]
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/requester-identities/switch/confirm', requirements: ['apiVersion' => '(v1)'])]
	public function confirmSwitch(): DataResponse {
		$user = $this->userSession->getUser();
		$pending = $this->session->get(self::PENDING_SWITCH);
		$this->session->remove(self::PENDING_SWITCH);
		if ($user === null || !is_array($pending) || time() - (int)($pending['at'] ?? 0) > self::SWITCH_WINDOW) {
			return new DataResponse(['error' => 'expired'], Http::STATUS_GONE);
		}
		try {
			$passed = $this->securySign->identityCheckPassed((string)$pending['id'], (string)$pending['sub']);
		} catch (\RuntimeException $e) {
			$this->logger->warning('Profile switch could not be confirmed', ['exception' => $e]);
			return new DataResponse(['error' => 'unavailable'], Http::STATUS_SERVICE_UNAVAILABLE);
		}
		if (!$passed || !$this->requesterIdentityService->ownsActiveIdentity($user->getUID(), (string)$pending['email'])) {
			return new DataResponse(['error' => 'not_confirmed'], Http::STATUS_FORBIDDEN);
		}
		$this->config->setUserValue($user->getUID(), Application::APP_ID, self::ACTIVE_PROFILE, (string)$pending['email']);
		$this->config->setUserValue($user->getUID(), Application::APP_ID, RequesterIdentityService::ACTIVE_PROFILE_VERIFIED_AT, (string)time());
		return new DataResponse(['active' => (string)$pending['email']]);
	}
}
