<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral\Policy;

use InvalidArgumentException;
use OCA\Libresign\AppInfo\Application;
use OCP\Exceptions\AppConfigTypeConflictException;
use OCP\IAppConfig;
use Psr\Log\LoggerInterface;

/**
 * The single authority for global referral abuse controls.
 *
 * Storage: one integer app-config key per setting. An absent key is
 * "unlimited" (the behaviour before these controls existed); a stored 0 is a
 * deliberate "admit nothing". A key that holds a non-integer is read as 0 so a
 * corrupted limit fails closed and is visible to the administrator, rather than
 * silently lifting the control.
 *
 * Resolution order for any future per-campaign override is
 * `campaign value ?? global value`; see effective(). No campaign persistence
 * exists yet.
 */
class ReferralPolicyService {
	public const KEY_ATTEMPTS = 'referral_limit_daily_attempts';
	public const KEY_HANDOFFS = 'referral_limit_daily_handoffs';
	public const KEY_REWARDABLE = 'referral_limit_daily_rewardable';
	public const KEY_BUDGET = 'referral_limit_campaign_reward_budget';
	public const MAX_VALUE = 1000000;

	/** setting name (API) => app-config key */
	private const KEYS = [
		'dailyInvitationAttempts' => self::KEY_ATTEMPTS,
		'dailyHandoffs' => self::KEY_HANDOFFS,
		'dailyRewardableInvitations' => self::KEY_REWARDABLE,
		'campaignRewardBudget' => self::KEY_BUDGET,
	];

	public function __construct(
		private IAppConfig $appConfig,
		private LoggerInterface $logger,
	) {
	}

	public function get(): ReferralPolicy {
		return new ReferralPolicy(
			$this->read(self::KEY_ATTEMPTS),
			$this->read(self::KEY_HANDOFFS),
			$this->read(self::KEY_REWARDABLE),
			$this->read(self::KEY_BUDGET),
		);
	}

	/**
	 * The policy that applies to one campaign: its own values where set,
	 * otherwise the global ones.
	 */
	public function effective(?ReferralPolicy $campaignOverride = null): ReferralPolicy {
		$global = $this->get();
		if ($campaignOverride === null) {
			return $global;
		}

		return new ReferralPolicy(
			$campaignOverride->dailyInvitationAttempts ?? $global->dailyInvitationAttempts,
			$campaignOverride->dailyHandoffs ?? $global->dailyHandoffs,
			$campaignOverride->dailyRewardableInvitations ?? $global->dailyRewardableInvitations,
			$campaignOverride->campaignRewardBudget ?? $global->campaignRewardBudget,
		);
	}

	/**
	 * Replaces the whole policy. Every setting must be present (null = no
	 * limit), so a partial or empty request can never be read as a decision.
	 * Validates everything before writing anything.
	 *
	 * @param array<string, mixed> $values
	 * @throws InvalidArgumentException
	 */
	public function update(array $values, string $actorUserId): ReferralPolicy {
		$next = [];
		foreach (self::KEYS as $name => $_key) {
			if (!array_key_exists($name, $values)) {
				throw new InvalidArgumentException("Missing setting: $name");
			}
			$next[$name] = $this->validate($name, $values[$name]);
		}
		foreach (array_diff(array_keys($values), array_keys(self::KEYS)) as $unknown) {
			throw new InvalidArgumentException('Unknown setting: ' . (string)$unknown);
		}

		$before = $this->get()->toArray();
		foreach (self::KEYS as $name => $key) {
			if ($before[$name] === $next[$name]) {
				continue;
			}
			$this->write($key, $next[$name]);
			// Admin audit trail: who, what, from, to. No user or recipient data.
			$this->logger->warning('[Referral] abuse control changed', [
				'actor' => $actorUserId,
				'setting' => $name,
				'previous' => $before[$name],
				'new' => $next[$name],
			]);
		}

		return $this->get();
	}

	private function validate(string $name, mixed $value): ?int {
		if ($value === null) {
			return null;
		}
		if (!is_int($value) || $value < 0 || $value > self::MAX_VALUE) {
			throw new InvalidArgumentException("$name must be empty (no limit) or a whole number from 0 to " . self::MAX_VALUE);
		}

		return $value;
	}

	private function read(string $key): ?int {
		if (!$this->appConfig->hasKey(Application::APP_ID, $key)) {
			return null;
		}
		try {
			return max(0, $this->appConfig->getValueInt(Application::APP_ID, $key, 0));
		} catch (AppConfigTypeConflictException) {
			$this->logger->warning('[Referral] abuse control holds a non-integer value; treating it as 0', ['key' => $key]);

			return 0;
		}
	}

	private function write(string $key, ?int $value): void {
		if ($value === null) {
			$this->appConfig->deleteKey(Application::APP_ID, $key);

			return;
		}
		try {
			$this->appConfig->setValueInt(Application::APP_ID, $key, $value);
		} catch (AppConfigTypeConflictException) {
			$this->appConfig->deleteKey(Application::APP_ID, $key);
			$this->appConfig->setValueInt(Application::APP_ID, $key, $value);
		}
	}
}
