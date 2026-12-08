/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { t } from '@nextcloud/l10n'

import type { ReferralCampaignDto } from '@/store/referral'

/**
 * Wording for what a campaign rewards. It only restates what the backend
 * returned (reward product, uses and qualifying action); it never works out a
 * reward or infers one from an Offer.
 */
type RewardFacts = Pick<ReferralCampaignDto, 'rewardProductCode' | 'rewardUses' | 'qualifyingAction'>

/** The reward is earned by the inviter's own event, not by anything the invitee does. */
export function isInviterSideAction(action: string): boolean {
	return action === 'INVITATION_SENT'
}

export function rewardAmount(campaign: RewardFacts): string {
	const uses = campaign.rewardUses
	if (campaign.rewardProductCode === 'SIGN_DOCUMENT') {
		return uses === 1
			? t('libresign', '1 free signing credit')
			: t('libresign', '{uses} free signing credits', { uses })
	}
	if (campaign.rewardProductCode === 'CERTIFICATE_ACCESS') {
		return uses === 1
			? t('libresign', '1 free certificate access')
			: t('libresign', '{uses} free certificate accesses', { uses })
	}
	return t('libresign', '{uses} free uses', { uses })
}

export function rewardCondition(action: string): string {
	switch (action) {
	case 'INVITATION_SENT':
		return t('libresign', 'when your invitation email is successfully sent')
	case 'LINK_CLICKED':
		return t('libresign', 'when your invited friend opens your invitation link')
	case 'REGISTRATION_COMPLETED':
		return t('libresign', 'when your invited friend creates an account')
	case 'FIRST_LOGIN':
		return t('libresign', 'when your invited friend signs in for the first time')
	case 'FIRST_SIGNATURE':
		return t('libresign', 'when your invited friend signs their first document')
	default:
		return t('libresign', 'when your invited friend completes the campaign action')
	}
}

export function rewardSentence(campaign: RewardFacts): string {
	return t('libresign', 'Earn {reward} {condition}.', {
		reward: rewardAmount(campaign),
		condition: rewardCondition(campaign.qualifyingAction),
	})
}

export function rewardHeadline(campaign: RewardFacts): string {
	return campaign.rewardProductCode === 'SIGN_DOCUMENT'
		? t('libresign', 'Earn free signing credits by inviting your friends and family.')
		: t('libresign', 'Earn a free reward by inviting your friends and family.')
}
