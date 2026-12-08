/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { mount } from '@vue/test-utils'
import { describe, expect, it, vi } from 'vitest'

vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal<typeof import('@nextcloud/l10n')>()),
	t: (_app: string, text: string) => text,
}))

import ReferralConfigForm from '../../../views/CampaignManagement/ReferralConfigForm.vue'

const config = (qualifyingAction: string) => ({
	campaignId: 1, qualifyingAction, beneficiary: 'INVITER', rewardProductCode: 'SIGN_DOCUMENT', rewardUses: 1,
	referralTokenTtl: 30 * 86400, attributionWindow: 30 * 86400, maxConversionsPerInvitation: null, maxRewardsPerCampaign: null, updatedAt: '',
} as any)

const mountForm = (action: string) => mount(ReferralConfigForm, { props: { config: config(action), readOnly: false, saving: false } })

describe('ReferralConfigForm', () => {
	it('offers exactly the supported qualifying actions', () => {
		const values = mountForm('FIRST_SIGNATURE').findAll('#rc-action option').map(o => o.attributes('value'))
		expect(values).toEqual(['INVITATION_SENT', 'LINK_CLICKED', 'REGISTRATION_COMPLETED', 'FIRST_LOGIN', 'FIRST_SIGNATURE'])
		expect(values).not.toContain('FIRST_PAID_PURCHASE')
	})

	it('shows the attribution window for an invitee-activity action', () => {
		expect(mountForm('FIRST_SIGNATURE').find('#rc-window').exists()).toBe(true)
	})

	it('hides the attribution window and explains the action for INVITATION_SENT', () => {
		const wrapper = mountForm('INVITATION_SENT')
		expect(wrapper.find('#rc-window').exists()).toBe(false)
		expect(wrapper.text()).toContain('accepted by the mail server')
		expect(wrapper.find('#rc-ttl').exists()).toBe(true)
	})

	it('saves INVITATION_SENT with the existing attribution window untouched', async () => {
		const wrapper = mountForm('INVITATION_SENT')
		await wrapper.get('form').trigger('submit')
		expect(wrapper.emitted('save')?.[0][0]).toMatchObject({ qualifyingAction: 'INVITATION_SENT', attributionWindow: 30 * 86400 })
	})
})
