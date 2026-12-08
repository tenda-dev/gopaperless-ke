<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Controller;

use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Service\Referral\Policy\ReferralPolicyService;
use OCP\AppFramework\Http;
use OCP\AppFramework\Http\Attribute\ApiRoute;
use OCP\AppFramework\Http\Attribute\NoCSRFRequired;
use OCP\AppFramework\Http\Attribute\PasswordConfirmationRequired;
use OCP\AppFramework\Http\DataResponse;
use OCP\IL10N;
use OCP\IRequest;
use OCP\IUserSession;

/**
 * Global referral abuse controls, for Nextcloud administrators only.
 *
 * Deliberately not #[NoAdminRequired]: the framework's admin gate is the
 * authorisation, so campaign managers and ordinary users never reach it. The
 * save requires a recent password confirmation and replaces the whole policy;
 * every setting must be sent (null = no limit) so an empty request is never
 * read as a decision.
 */
class ReferralPolicyController extends AEnvironmentAwareController {
	public function __construct(
		IRequest $request,
		private IUserSession $userSession,
		private ReferralPolicyService $policy,
		private IL10N $l10n,
	) {
		parent::__construct(Application::APP_ID, $request);
	}

	#[NoCSRFRequired]
	#[ApiRoute(verb: 'GET', url: '/api/{apiVersion}/admin/referral-policy', requirements: ['apiVersion' => '(v1)'])]
	public function get(): DataResponse {
		return new DataResponse(['policy' => $this->policy->get()->toArray()]);
	}

	/**
	 * @param array<string, mixed>|null $policy all four settings; null = no limit
	 */
	#[NoCSRFRequired]
	#[PasswordConfirmationRequired]
	#[ApiRoute(verb: 'POST', url: '/api/{apiVersion}/admin/referral-policy', requirements: ['apiVersion' => '(v1)'])]
	public function set(?array $policy = null): DataResponse {
		if ($policy === null) {
			return new DataResponse(['status' => 'error', 'message' => $this->l10n->t('Specify the referral limits.')], Http::STATUS_BAD_REQUEST);
		}
		try {
			$saved = $this->policy->update($policy, (string)$this->userSession->getUser()?->getUID());
		} catch (\InvalidArgumentException $e) {
			return new DataResponse(['status' => 'error', 'message' => $e->getMessage()], Http::STATUS_BAD_REQUEST);
		}

		return new DataResponse([
			'message' => $this->l10n->t('Referral abuse controls saved'),
			'policy' => $saved->toArray(),
		]);
	}
}
