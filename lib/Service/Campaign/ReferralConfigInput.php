<?php

declare(strict_types=1);
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

namespace OCA\Libresign\Service\Campaign;

use OCA\Libresign\Db\CampaignReferralConfig;
use OCA\Libresign\Enum\ProductCode;
use OCA\Libresign\Enum\Referral\ReferralQualifyingAction;
use OCA\Libresign\Exception\Campaign\InvalidCampaignException;

/**
 * Administrator-proposed referral settings, validated as a unit.
 *
 * Lifetimes are in seconds. A confirmed click has no account behind it to
 * bound abuse, so a click-qualified Campaign must state both caps.
 */
final class ReferralConfigInput {
	/**
	 * Actions whose triggering event is not observed yet, so a Campaign using
	 * one could be activated and never reward anyone. Rejected until the event
	 * is wired in. INVITATION_SENT is wired (InvitationEmailService emits the
	 * hand-off) but stays here as the single activation switch: it is removed
	 * once the send has been verified against a real mail transport and the
	 * abuse limits for rewarding a send are approved. Until then no Campaign can
	 * be configured to reward it, so the email still sends and records its
	 * hand-off but never creates a conversion or reward.
	 */
	public const UNOBSERVED_ACTIONS = [
		ReferralQualifyingAction::FIRST_PAID_PURCHASE,
		ReferralQualifyingAction::INVITATION_SENT,
	];

	public const MIN_WINDOW_SECONDS = 86400;
	public const MAX_WINDOW_SECONDS = 7776000;

	public function __construct(
		public readonly string $qualifyingAction,
		public readonly string $rewardProductCode,
		public readonly int $rewardUses,
		public readonly int $referralTokenTtl = CampaignReferralConfig::DEFAULT_WINDOW_SECONDS,
		public readonly int $attributionWindow = CampaignReferralConfig::DEFAULT_WINDOW_SECONDS,
		public readonly ?int $maxConversionsPerInvitation = null,
		public readonly ?int $maxRewardsPerCampaign = null,
	) {
	}

	public static function fromEntity(CampaignReferralConfig $config): self {
		return new self(
			$config->getQualifyingAction(),
			$config->getRewardProductCode(),
			$config->getRewardUses(),
			$config->getReferralTokenTtl(),
			$config->getAttributionWindow(),
			$config->getMaxConversionsPerInvitation(),
			$config->getMaxRewardsPerCampaign(),
		);
	}

	/**
	 * @throws InvalidCampaignException
	 */
	public function validate(): void {
		$action = ReferralQualifyingAction::tryFrom($this->qualifyingAction);
		if ($action === null) {
			throw new InvalidCampaignException('Unknown qualifying action');
		}
		if (in_array($action, self::UNOBSERVED_ACTIONS, true)) {
			throw new InvalidCampaignException('This qualifying action is not available yet');
		}
		if (ProductCode::tryFrom($this->rewardProductCode) === null) {
			throw new InvalidCampaignException('Unknown reward product');
		}
		if ($this->rewardUses < 1 || $this->rewardUses > 2147483647) {
			throw new InvalidCampaignException('Reward uses must be a positive whole number');
		}
		foreach (['Referral link lifetime' => $this->referralTokenTtl, 'Attribution window' => $this->attributionWindow] as $label => $seconds) {
			if ($seconds < self::MIN_WINDOW_SECONDS || $seconds > self::MAX_WINDOW_SECONDS) {
				throw new InvalidCampaignException($label . ' must be between 1 and 90 days');
			}
		}
		foreach (['Maximum conversions per invitation' => $this->maxConversionsPerInvitation, 'Maximum rewards per campaign' => $this->maxRewardsPerCampaign] as $label => $cap) {
			if ($cap !== null && $cap < 1) {
				throw new InvalidCampaignException($label . ' must be at least 1 when set');
			}
		}
		if ($action === ReferralQualifyingAction::LINK_CLICKED
			&& ($this->maxConversionsPerInvitation === null || $this->maxRewardsPerCampaign === null)) {
			throw new InvalidCampaignException('A click-qualified campaign must set both the per-invitation and per-campaign caps');
		}
	}
}
