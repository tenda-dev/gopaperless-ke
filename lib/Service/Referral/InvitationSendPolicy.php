<?php

declare(strict_types=1);

/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

/**
 * Fixed rules of the invitation email lifecycle. Deliberately constants, not
 * admin settings: they protect reward integrity and mail reputation, and are
 * not commercial terms.
 */
final class InvitationSendPolicy {
	/**
	 * How long a first send may be in flight before another request may take
	 * over its claim. SMTP time-outs apply per socket operation
	 * (mail_smtptimeout, 10 s) across roughly ten operations, so a legitimate
	 * send finishes well inside this. A send that outlives it can at worst
	 * produce one duplicate email; the hand-off compare-and-set still rewards
	 * once.
	 */
	public const SEND_LEASE_SECONDS = 300;

	/** Minimum time between two sends of an invitation that was already handed off. */
	public const RESEND_COOLDOWN_SECONDS = 900;

	/** How long recipient addresses are kept after their Campaign ended. */
	public const RECIPIENT_RETENTION_DAYS = 90;

	private function __construct() {
	}
}
