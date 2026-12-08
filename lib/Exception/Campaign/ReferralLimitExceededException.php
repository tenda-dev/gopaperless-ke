<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Exception\Campaign;

/**
 * A daily referral abuse control refused the action. $code is stable for the API.
 */
final class ReferralLimitExceededException extends \RuntimeException {
	public const ATTEMPTS = 'DAILY_ATTEMPT_LIMIT';
	public const HANDOFFS = 'DAILY_HANDOFF_LIMIT';

	public function __construct(
		public readonly string $limit,
	) {
		parent::__construct('Daily referral limit reached: ' . $limit);
	}
}
