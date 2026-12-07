/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import type { CampaignPurpose } from '@/constants/campaign'
import type { CampaignStatus, ReferralConfigDto, ReferralConfigInput } from '@/store/campaignAdmin'

const DAY = 86400

export const STATUS_TONES: Record<CampaignStatus, 'neutral' | 'success' | 'warning'> = {
	draft: 'neutral',
	active: 'success',
	retired: 'warning',
}

export const PURPOSE_LABELS: Record<CampaignPurpose, string> = {
	REFERRAL: 'Referral',
	MERCHANDISING: 'Featured offers',
	CUSTOM: 'Custom',
}

/** Why a canonical type cannot be created right now; keys are the backend's reason codes. */
export const UNAVAILABLE_REASONS: Record<string, string> = {
	EXISTS_DRAFT: 'a draft already exists',
	EXISTS_ACTIVE: 'already active',
	REFERRAL_DISABLED: 'referrals are disabled',
}

/** Actions the backend accepts today; first paid purchase is not observed yet. */
export const ACTION_VALUES = ['LINK_CLICKED', 'REGISTRATION_COMPLETED', 'FIRST_LOGIN', 'FIRST_SIGNATURE'] as const

/** The editable shape of the referral programme. Numbers stay nullable while typing. */
export interface ConfigDraft {
	qualifyingAction: string
	rewardProductCode: string
	rewardUses: number | null
	tokenTtlDays: number | null
	attributionDays: number | null
	maxPerInvitation: number | null
	maxPerCampaign: number | null
}

export function emptyConfigDraft(): ConfigDraft {
	return {
		qualifyingAction: 'FIRST_SIGNATURE',
		rewardProductCode: 'SIGN_DOCUMENT',
		rewardUses: 1,
		tokenTtlDays: 30,
		attributionDays: 30,
		maxPerInvitation: null,
		maxPerCampaign: null,
	}
}

export function draftFromConfig(config: ReferralConfigDto | null): ConfigDraft {
	if (config === null) {
		return emptyConfigDraft()
	}
	return {
		qualifyingAction: config.qualifyingAction,
		rewardProductCode: config.rewardProductCode,
		rewardUses: config.rewardUses,
		tokenTtlDays: Math.round(config.referralTokenTtl / DAY),
		attributionDays: Math.round(config.attributionWindow / DAY),
		maxPerInvitation: config.maxConversionsPerInvitation,
		maxPerCampaign: config.maxRewardsPerCampaign,
	}
}

const positive = (n: number | null): n is number => n !== null && Number.isInteger(n) && n >= 1

/** Field errors, empty when the draft can be saved. The server validates again. */
export function validateConfig(draft: ConfigDraft): Record<string, string> {
	const errors: Record<string, string> = {}
	if (!positive(draft.rewardUses)) {
		errors.rewardUses = 'Enter a whole number of uses, 1 or more.'
	}
	for (const [key, value] of [['tokenTtlDays', draft.tokenTtlDays], ['attributionDays', draft.attributionDays]] as const) {
		if (!positive(value) || value > 90) {
			errors[key] = 'Enter a whole number of days between 1 and 90.'
		}
	}
	for (const [key, value] of [['maxPerInvitation', draft.maxPerInvitation], ['maxPerCampaign', draft.maxPerCampaign]] as const) {
		if (value !== null && !positive(value)) {
			errors[key] = 'Leave empty for no limit, or enter 1 or more.'
		}
	}
	// A click needs no account, so without both limits one visitor could
	// mint rewards without end. The server enforces this too.
	if (draft.qualifyingAction === 'LINK_CLICKED') {
		if (draft.maxPerInvitation === null) {
			errors.maxPerInvitation = 'Clicks need a limit per invitation.'
		}
		if (draft.maxPerCampaign === null) {
			errors.maxPerCampaign = 'Clicks need a limit for the whole campaign.'
		}
	}
	return errors
}

export function toConfigInput(draft: ConfigDraft): ReferralConfigInput {
	return {
		qualifyingAction: draft.qualifyingAction,
		rewardProductCode: draft.rewardProductCode,
		rewardUses: draft.rewardUses as number,
		referralTokenTtl: (draft.tokenTtlDays as number) * DAY,
		attributionWindow: (draft.attributionDays as number) * DAY,
		maxConversionsPerInvitation: draft.maxPerInvitation,
		maxRewardsPerCampaign: draft.maxPerCampaign,
	}
}

/** Labels for the unsaved-changes summary; empty when nothing differs. */
export function describeConfigChanges(
	saved: ConfigDraft,
	current: ConfigDraft,
	label: (key: keyof ConfigDraft) => string,
): string[] {
	const show = (v: unknown) => v === null || v === '' ? '—' : String(v)
	return (Object.keys(current) as Array<keyof ConfigDraft>)
		.filter(key => current[key] !== saved[key])
		.map(key => `${label(key)}: ${show(saved[key])} → ${show(current[key])}`)
}
