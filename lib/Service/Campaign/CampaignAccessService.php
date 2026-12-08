<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Campaign;

use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Exception\LibresignException;
use OCP\AppFramework\Http;
use OCP\Exceptions\AppConfigTypeConflictException;
use OCP\IAppConfig;
use OCP\IGroupManager;
use OCP\IUser;

/**
 * Single authorization gate for the Campaign and referral surface.
 *
 * Management access = `campaigns_enabled` AND (Nextcloud admin OR member of
 * the `campaign_managers` group). The frontend capability flag is visibility
 * only; every endpoint must assert here. Fails closed: a missing or mistyped
 * flag reads as disabled.
 *
 * The group is created lazily the first time an authorization check runs with
 * the feature enabled. Nothing is ever added to it automatically.
 */
class CampaignAccessService {
	public const CONFIG_ENABLED = 'campaigns_enabled';
	public const MANAGERS_GROUP = 'campaign_managers';

	private bool $groupEnsured = false;

	public function __construct(
		private IAppConfig $appConfig,
		private IGroupManager $groupManager,
	) {
	}

	public function isEnabled(): bool {
		try {
			return $this->appConfig->getValueBool(Application::APP_ID, self::CONFIG_ENABLED, false);
		} catch (AppConfigTypeConflictException) {
			return false;
		}
	}

	/**
	 * For endpoints open to any user (inviting, public referral links) that
	 * only need the feature switched on.
	 *
	 * @throws LibresignException 403 when campaigns are disabled
	 */
	public function assertEnabled(): void {
		if (!$this->isEnabled()) {
			throw $this->forbidden();
		}
	}

	public function isManager(?IUser $user): bool {
		if ($user === null || $user->getUID() === '') {
			return false;
		}
		$this->ensureManagersGroup();
		if ($this->groupManager->isAdmin($user->getUID())) {
			return true;
		}

		return in_array(self::MANAGERS_GROUP, $this->groupManager->getUserGroupIds($user), true);
	}

	/**
	 * Non-throwing form for visibility decisions. Never a substitute for
	 * assertManage() on a data endpoint.
	 */
	public function canManage(?IUser $user): bool {
		return $this->isEnabled() && $this->isManager($user);
	}

	/**
	 * @throws LibresignException 403 when disabled or not a manager
	 *                            (deliberately indistinguishable)
	 */
	public function assertManage(?IUser $user): void {
		$this->assertEnabled();
		if (!$this->isManager($user)) {
			throw $this->forbidden();
		}
	}

	/**
	 * Campaign analytics follow the management policy.
	 *
	 * @throws LibresignException
	 */
	public function assertViewAnalytics(?IUser $user): void {
		$this->assertManage($user);
	}

	/**
	 * Best effort and at most once per request: a failure must never turn an
	 * authorization check into an error.
	 */
	private function ensureManagersGroup(): void {
		if ($this->groupEnsured) {
			return;
		}
		$this->groupEnsured = true;
		try {
			if (!$this->groupManager->groupExists(self::MANAGERS_GROUP)) {
				$this->groupManager->createGroup(self::MANAGERS_GROUP);
			}
		} catch (\Throwable) {
			// Access decisions do not depend on the group existing.
		}
	}

	private function forbidden(): LibresignException {
		return new LibresignException('Forbidden', Http::STATUS_FORBIDDEN);
	}
}
