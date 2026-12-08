<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Referral;

use OCA\Libresign\Db\ReferralInteraction;

final class InteractionResult {
	public function __construct(
		public readonly InteractionOutcome $outcome,
		public readonly ?ReferralInteraction $interaction = null,
	) {
	}

	/**
	 * Whether the visitor now holds an interaction worth remembering.
	 */
	public function hasInteraction(): bool {
		return $this->interaction !== null
			&& ($this->outcome === InteractionOutcome::RECORDED || $this->outcome === InteractionOutcome::ALREADY_RECORDED);
	}
}
