<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCA\Libresign\Db\RequesterEmailIdentityMapper;
use OCA\Libresign\Service\Identify\Search\AssociatedRequesterEmailSearchAdapter;
use OCP\IUser;
use OCP\IUserManager;

/**
 * Authoritative "does an account already exist for this address" and "which
 * addresses identify this account". Deliberately not AccountDiscoveryPolicy:
 * that decides what a requester may discover, this decides what is registered,
 * so a disabled account counts and no discoverability setting can hide one.
 *
 * Paths: the system or primary email (IUserManager::getByEmail), the uid
 * itself (a MIMI uid is the address), and active associated requester emails.
 */
class RegisteredAccountLookup {
	public function __construct(
		private IUserManager $users,
		private AssociatedRequesterEmailSearchAdapter $associated,
		private RequesterEmailIdentityMapper $identities,
	) {
	}

	public function exists(string $email): bool {
		$normalized = RecipientEmail::normalize($email);
		if ($normalized === '') {
			return false;
		}
		// The address as typed too: uid matching is case-sensitive.
		foreach (array_unique([$normalized, trim($email)]) as $variant) {
			if ($this->users->getByEmail($variant) !== [] || $this->users->userExists($variant)) {
				return true;
			}
		}

		return $this->associated->findAccountsByEmail($normalized) !== [];
	}

	/**
	 * @return list<string> normalized, distinct
	 */
	public function candidateEmails(IUser $user): array {
		$candidates = [$user->getSystemEMailAddress(), $user->getPrimaryEMailAddress()];
		$uid = $user->getUID();
		if (str_contains($uid, '@')) {
			$candidates[] = $uid;
		}
		foreach ($this->identities->findByUser($uid) as $identity) {
			if ($identity->isActive()) {
				$candidates[] = $identity->getNormalizedEmail();
			}
		}

		$normalized = [];
		foreach ($candidates as $candidate) {
			$candidate = RecipientEmail::normalize((string)$candidate);
			if ($candidate !== '' && str_contains($candidate, '@')) {
				$normalized[$candidate] = true;
			}
		}

		return array_keys($normalized);
	}
}
