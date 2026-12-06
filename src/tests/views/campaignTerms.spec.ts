/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { describe, expect, it } from 'vitest'

import { describeConfigChanges, draftFromConfig, emptyConfigDraft, toConfigInput, validateConfig } from '../../views/CampaignManagement/campaignTerms'

describe('campaignTerms', () => {
	it('converts stored seconds to days and back without drift', () => {
		const draft = draftFromConfig({
			campaignId: 1, qualifyingAction: 'FIRST_SIGNATURE', beneficiary: 'INVITER', rewardProductCode: 'SIGN_DOCUMENT', rewardUses: 3,
			referralTokenTtl: 7 * 86400, attributionWindow: 30 * 86400, maxConversionsPerInvitation: null, maxRewardsPerCampaign: 100, updatedAt: '',
		})
		expect(draft).toMatchObject({ tokenTtlDays: 7, attributionDays: 30, maxPerCampaign: 100 })
		expect(toConfigInput(draft)).toMatchObject({ referralTokenTtl: 604800, attributionWindow: 2592000, maxRewardsPerCampaign: 100 })
	})

	it('accepts the default draft', () => {
		expect(validateConfig(emptyConfigDraft())).toEqual({})
	})

	it('requires both limits for a click campaign', () => {
		const errors = validateConfig({ ...emptyConfigDraft(), qualifyingAction: 'LINK_CLICKED' })
		expect(Object.keys(errors).sort()).toEqual(['maxPerCampaign', 'maxPerInvitation'])
		expect(validateConfig({ ...emptyConfigDraft(), qualifyingAction: 'LINK_CLICKED', maxPerInvitation: 2, maxPerCampaign: 50 })).toEqual({})
	})

	it.each([
		['uses', { rewardUses: 0 }, 'rewardUses'],
		['uses fraction', { rewardUses: 1.5 }, 'rewardUses'],
		['ttl too long', { tokenTtlDays: 91 }, 'tokenTtlDays'],
		['window zero', { attributionDays: 0 }, 'attributionDays'],
		['negative cap', { maxPerCampaign: -1 }, 'maxPerCampaign'],
	])('rejects %s', (_label, patch, field) => {
		expect(validateConfig({ ...emptyConfigDraft(), ...patch })).toHaveProperty(field)
	})

	it('summarises only what changed', () => {
		const saved = emptyConfigDraft()
		const lines = describeConfigChanges(saved, { ...saved, rewardUses: 5, maxPerCampaign: 10 }, key => key)
		expect(lines).toEqual(['rewardUses: 1 → 5', 'maxPerCampaign: — → 10'])
		expect(describeConfigChanges(saved, { ...saved }, key => key)).toEqual([])
	})
})
