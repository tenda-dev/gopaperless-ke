<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCA\Libresign\Db\ReferralInteraction;
use OCA\Libresign\Db\ReferralInteractionMapper;

/**
 * Resolves the continuity cookie to the interaction it stands for, so later
 * account events can be attributed to a referral.
 *
 * The cookie carries only an interaction id. It is attribution evidence, not
 * a credential: it never authenticates anyone and authorises no action, and a
 * forged or stale value simply resolves to nothing.
 */
class ReferralAttributionService {
	public const COOKIE_NAME = 'gp_referral';

	private const INTERACTION_ID_PATTERN = '/^[0-9a-f]{8}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{4}-[0-9a-f]{12}$/';

	public function __construct(
		private ReferralInteractionMapper $interactionMapper,
	) {
	}

	/**
	 * The interaction behind the cookie value, if it is still inside its
	 * attribution window.
	 */
	public function resolve(?string $cookieValue, \DateTimeInterface $now): ?ReferralInteraction {
		if ($cookieValue === null || preg_match(self::INTERACTION_ID_PATTERN, $cookieValue) !== 1) {
			return null;
		}
		$interaction = $this->interactionMapper->findByInteractionId($cookieValue);

		return $interaction !== null && $interaction->isAttributableAt($now) ? $interaction : null;
	}
}
