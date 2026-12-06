<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Reward;

use OCA\Libresign\Db\CampaignReward;
use OCA\Libresign\Enum\Reward\RewardOutcome;

final class RewardResult {
	public function __construct(
		public readonly RewardOutcome $outcome,
		public readonly ?CampaignReward $reward = null,
	) {
	}

	/**
	 * Whether the beneficiary holds the reward after this call.
	 */
	public function isGranted(): bool {
		return $this->outcome === RewardOutcome::ISSUED || $this->outcome === RewardOutcome::ALREADY_ISSUED;
	}
}
