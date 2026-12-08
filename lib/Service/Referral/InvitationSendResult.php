<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

/**
 * The email was handed to the transport. $handoffRecordedNow is false when the
 * hand-off had already been recorded by an earlier call.
 */
final class InvitationSendResult {
	public function __construct(
		public readonly CreatedInvitation $created,
		public readonly bool $handoffRecordedNow,
	) {
	}
}
