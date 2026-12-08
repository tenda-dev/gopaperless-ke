<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

/**
 * Deterministic conversion identities. The mode is part of the hashed input so
 * an anonymous click and an account-based conversion can never collide on the
 * same key, however their ids line up.
 */
final class ReferralConversionKey {
	/**
	 * One conversion per distinct confirmed interaction.
	 */
	public static function forClick(int $invitationId, string $interactionId): string {
		return hash('sha256', 'click:' . $invitationId . ':' . $interactionId);
	}

	/**
	 * One conversion per invitation handed to the mail transport, however many
	 * times the hand-off is retried or the message resent.
	 */
	public static function forHandoff(int $invitationId): string {
		return hash('sha256', 'handoff:' . $invitationId);
	}

	/**
	 * One conversion per invited account within a Campaign.
	 */
	public static function forUser(int $campaignId, string $invitedUserId): string {
		return hash('sha256', 'user:' . $campaignId . ':' . $invitedUserId);
	}
}
