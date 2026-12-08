<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
namespace OCA\Libresign\Service;

use OCA\Libresign\AppInfo\Application;
use OCA\Libresign\Db\RequesterEmailIdentity;
use OCA\Libresign\Db\RequesterEmailIdentityMapper;
use OCP\AppFramework\Utility\ITimeFactory;
use OCP\IConfig;
use OCP\IDBConnection;

class RequesterIdentityService {
	/** User value: the address the person works as, set only after a SecurySign identity check. */
	public const ACTIVE_PROFILE = 'active_profile';
	/** User value: unix time of the last passed identity check for ACTIVE_PROFILE. */
	public const ACTIVE_PROFILE_VERIFIED_AT = 'active_profile_verified_at';
	/**
	 * Work mode (unmetered signing) lapses this long after the identity check
	 * that enabled it; the person re-verifies by switching profiles again.
	 */
	public const PROFILE_REVERIFY_SECONDS = 30 * 24 * 60 * 60;

	public function __construct(
		private RequesterEmailIdentityMapper $mapper,
		private SecurySignService $securySignService,
		private IDBConnection $db,
		private IConfig $config,
		private ITimeFactory $time,
	) {
	}

	/**
	 * The work address the person is signing as, or null in personal mode. Work
	 * mode is the profile they switched to after SecurySign's identity check, and
	 * only while it is still one of their active work (ASSOCIATED) addresses.
	 */
	public function workAddress(string $userId): ?string {
		$chosen = self::normalizeEmail($this->config->getUserValue($userId, Application::APP_ID, self::ACTIVE_PROFILE));
		if ($chosen === '') {
			return null;
		}
		// Work mode is unmetered signing, so the identity check behind it must be
		// fresh: without a recent verification the person falls back to metered
		// signing until they switch profiles (and pass the check) again.
		$verifiedAt = (int)$this->config->getUserValue($userId, Application::APP_ID, self::ACTIVE_PROFILE_VERIFIED_AT, '0');
		if ($verifiedAt <= 0 || $this->time->getTime() - $verifiedAt > self::PROFILE_REVERIFY_SECONDS) {
			return null;
		}
		foreach ($this->getForUser($userId) as $identity) {
			if ($identity->getNormalizedEmail() === $chosen && $identity->getIdentityType() === 'ASSOCIATED') {
				return $identity->getEmail();
			}
		}
		return null;
	}
	/** Synchronizes a login snapshot; removed identities are invalidated, not deleted. */
	public function synchronizeForUser(string $userId): void {
		if ($userId === '') {
			return;
		}
		$userInfo = $this->securySignService->userInfo();
		// SecurySign's userinfo has no email claim; the address is in preferred_username.
		$primaryRaw = (string)($userInfo['email'] ?? $userInfo['preferred_username'] ?? '');
		$primaryEmail = self::normalizeEmail($primaryRaw);
		if ($primaryEmail === '') {
			throw new \RuntimeException('Securysign UserInfo did not include a primary email.');
		}
		$hasAssociatedSnapshot = array_key_exists('signa_emails', $userInfo) && is_array($userInfo['signa_emails']);
		$associatedEmails = $hasAssociatedSnapshot ? $userInfo['signa_emails'] : [];
		$incoming = [$primaryEmail => ['email' => trim($primaryRaw), 'type' => 'PRIMARY']];
		foreach ($associatedEmails as $email) {
			if (!is_string($email)) {
				continue;
			}
			$normalized = self::normalizeEmail($email);
			if ($normalized === '' || $normalized === $primaryEmail) {
				continue;
			}
			$incoming[$normalized] = ['email' => trim($email), 'type' => 'ASSOCIATED'];
		}
		$now = new \DateTime('now', new \DateTimeZone('UTC'));
		$this->db->beginTransaction();
		try {
			$current = $this->mapper->findByUser($userId);
			$existingByEmail = [];
			foreach ($current as $identity) {
				$existingByEmail[$identity->getNormalizedEmail()] = $identity;
			}
			foreach ($incoming as $normalized => $details) {
				$identity = $existingByEmail[$normalized] ?? null;
				if (!$identity) {
					$identity = new RequesterEmailIdentity();
					$identity->setUserId($userId);
					$identity->setNormalizedEmail($normalized);
					$identity->setCreatedAt(clone $now);
				}
				$identity->setEmail($details['email']);
				$identity->setIdentityType($details['type']);
				$identity->setSource('Securysign');
				$identity->setLastVerifiedAt(clone $now);
				$identity->setInvalidateAt(null);
				$identity->setUpdatedAt(clone $now);
				if ($identity->getId() === null) {
					$this->mapper->insert($identity);
				} else {
					$this->mapper->update($identity);
				}
			}

			foreach ($existingByEmail as $normalized => $identity) {
				// A missing/non-array claim is not an authoritative empty snapshot.
				// Only invalidate associated identities when the claim is present.
				if (isset($incoming[$normalized]) || $identity->getInvalidateAt() !== null
					|| ($identity->getIdentityType() === 'ASSOCIATED' && !$hasAssociatedSnapshot)) {
					continue;
				}
				$identity->setInvalidateAt(clone $now);
				$identity->setUpdatedAt(clone $now);
				$this->mapper->update($identity);
			}
			$this->db->commit();
		} catch (\Throwable $e) {
			$this->db->rollBack();
			throw $e;
		}
	}
	/** @return list<RequesterEmailIdentity> */
	public function getForUser(string $userId, bool $includeInvalidated = false): array {
		$identities = $this->mapper->findByUser($userId);
		if ($includeInvalidated) {
			return $identities;
		}
		return array_values(array_filter($identities, static fn (RequesterEmailIdentity $identity): bool => $identity->isActive()));
	}
	/** Whether $email is one of the person's active work (ASSOCIATED) addresses. */
	public function isWorkAddress(string $userId, string $email): bool {
		$normalized = self::normalizeEmail($email);
		foreach ($this->getForUser($userId) as $identity) {
			if ($identity->getNormalizedEmail() === $normalized && $identity->getIdentityType() === 'ASSOCIATED') {
				return true;
			}
		}
		return false;
	}

	public function ownsActiveIdentity(string $userId, string $email): bool {
		$normalized = self::normalizeEmail($email);
		if ($normalized === '') {
			return false;
		}
		foreach ($this->getForUser($userId) as $identity) {
			if ($identity->getNormalizedEmail() === $normalized) {
				return true;
			}
		}
		return false;
	}
	public static function normalizeEmail(string $email): string {
		$email = trim($email);
		return $email === '' ? '' : mb_strtolower($email, 'UTF-8');
	}
}
