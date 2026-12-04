<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Identify\Search;

use OCA\Libresign\Db\RequesterEmailIdentityMapper;
use OCP\IUser;
use OCP\IUserManager;

/**
 * Resolves Securysign-associated requester email addresses to canonical
 * Nextcloud accounts.
 *
 * This adapter performs identity lookup only. Account discoverability,
 * full-match configuration and group restrictions remain the responsibility
 * of the existing discovery policy and collaborator plugin.
 */
class AssociatedRequesterEmailSearchAdapter {
	public function __construct(
		private RequesterEmailIdentityMapper $requesterEmailIdentityMapper,
		private IUserManager $userManager,
	) {
	}

	/**
	 * Return every account mapped to an active associated requester email.
	 * Multiple accounts are intentionally returned; callers apply the normal
	 * discoverability policy and must not silently choose one.
	 *
	 * @return list<IUser>
	 */
	public function findAccountsByEmail(string $email): array {
		$normalizedEmail = mb_strtolower(trim($email), 'UTF-8');
		if ($normalizedEmail === '') {
			return [];
		}

		$accounts = [];
		foreach ($this->requesterEmailIdentityMapper->findActiveByNormalizedEmail($normalizedEmail) as $identity) {
			$user = $this->userManager->get($identity->getUserId());
			if ($user === null) {
				continue;
			}
			$accounts[$user->getUID()] = $user;
		}

		return array_values($accounts);
	}

	/**
	 * Resolve an associated email only when its ownership mapping is unique.
	 *
	 * @return array{account: ?IUser, exists: bool}
	 */
	public function resolveUniqueAccountByEmail(string $email): array {
		$accounts = $this->findAccountsByEmail($email);

		return [
			'account' => count($accounts) === 1 ? $accounts[0] : null,
			'exists' => $accounts !== [],
		];
	}
}
