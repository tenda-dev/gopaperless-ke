/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

let getImpl: (url: string) => unknown
let sendImpl: (method: string, url: string, body: unknown) => unknown
const sent: Array<{ method: string, url: string, body: any }> = []

vi.mock('@nextcloud/axios', () => {
	const send = (method: string) => (url: string, body?: unknown) => {
		sent.push({ method, url, body })
		return Promise.resolve().then(() => sendImpl(method, url, body))
	}
	return {
		default: {
			get: (url: string) => Promise.resolve(getImpl(url)),
			post: send('POST'),
			put: send('PUT'),
			delete: send('DELETE'),
		},
	}
})
vi.mock('@nextcloud/router', () => ({
	generateOcsUrl: (url: string, params: Record<string, unknown> = {}) => url.replace(/\{(\w+)\}/g, (_, k) => String(params[k])),
}))
vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal<typeof import('@nextcloud/l10n')>()),
	t: (_app: string, text: string, vars?: Record<string, unknown>) => text.replace(/\{(\w+)\}/g, (_, k) => String(vars?.[k])),
}))

import CampaignManagement from '../../views/CampaignManagement/CampaignManagement.vue'

const campaign = (status: string) => ({
	id: 5, uuid: 'u-5', code: 'LAUNCH', name: 'Launch', status, startsAt: null, endsAt: null,
	createdBy: 'admin', createdAt: '2026-12-01T00:00:00+00:00', updatedAt: '2026-12-01T00:00:00+00:00',
})
const config = () => ({
	campaignId: 5, qualifyingAction: 'FIRST_SIGNATURE', beneficiary: 'INVITER', rewardProductCode: 'SIGN_DOCUMENT', rewardUses: 3,
	referralTokenTtl: 30 * 86400, attributionWindow: 30 * 86400, maxConversionsPerInvitation: null, maxRewardsPerCampaign: null, updatedAt: '',
})
const ocs = (data: unknown) => ({ data: { ocs: { data } } })
const ocsFailure = (data: unknown) => Promise.reject({ response: { data: { ocs: { data } } } })
const button = (wrapper: ReturnType<typeof mount>, text: string) => wrapper.findAll('button').find(b => b.text().includes(text))!

function mountView() {
	return mount(CampaignManagement, { global: { stubs: { NcIconSvgWrapper: true } } })
}

describe('CampaignManagement', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		sent.length = 0
		getImpl = (url: string) => url.endsWith('/5')
			? ocs({ campaign: campaign('draft'), referralConfig: config(), offers: [{ offerId: 7, offerCode: 'PACK_50', sort: 0 }] })
			: ocs({ campaigns: [campaign('draft')] })
		sendImpl = () => ocs({ success: true })
	})

	it('lists campaigns with their status', async () => {
		const wrapper = mountView()
		await flushPromises()
		expect(wrapper.text()).toContain('LAUNCH')
		expect(wrapper.text()).toContain('Draft')
	})

	it('refuses an empty code or name without calling the server', async () => {
		const wrapper = mountView()
		await flushPromises()
		await button(wrapper, 'New campaign').trigger('click')
		await wrapper.get('form.campaign-management__create').trigger('submit')
		expect(sent).toHaveLength(0)
		expect(wrapper.get('#campaign-code-error').text()).toContain('Enter a code')
		expect(wrapper.get('#campaign-name-error').text()).toContain('Enter a name')
	})

	it('creates a draft', async () => {
		sendImpl = () => ocs({ campaign: { ...campaign('draft'), id: 6, code: 'SPRING' } })
		const wrapper = mountView()
		await flushPromises()
		await button(wrapper, 'New campaign').trigger('click')
		await wrapper.get('#campaign-code').setValue('SPRING')
		await wrapper.get('#campaign-name').setValue('Spring')
		await wrapper.get('form.campaign-management__create').trigger('submit')
		await flushPromises()
		expect(sent[0]).toMatchObject({ method: 'POST', body: { code: 'SPRING', name: 'Spring' } })
		expect(wrapper.text()).toContain('Draft created')
	})

	it('saves the referral programme in seconds and shows what changed first', async () => {
		sendImpl = () => ocs({ referralConfig: { ...config(), rewardUses: 5, referralTokenTtl: 7 * 86400 } })
		const wrapper = mountView()
		await flushPromises()
		await wrapper.get('tbody tr').trigger('click')
		await flushPromises()
		await wrapper.get('#rc-uses').setValue('5')
		await wrapper.get('#rc-ttl').setValue('7')
		expect(wrapper.text()).toContain('Reward uses: 3 → 5')
		await button(wrapper, 'Save programme').trigger('click')
		await flushPromises()
		const put = sent.find(s => s.method === 'PUT')!
		expect(put.url).toContain('/5/referral-config')
		expect(put.body).toMatchObject({ rewardUses: 5, referralTokenTtl: 604800, attributionWindow: 2592000 })
		expect(wrapper.text()).toContain('Referral programme saved')
	})

	it('blocks a click campaign without both limits', async () => {
		const wrapper = mountView()
		await flushPromises()
		await wrapper.get('tbody tr').trigger('click')
		await flushPromises()
		await wrapper.get('#rc-action').setValue('LINK_CLICKED')
		await button(wrapper, 'Save programme').trigger('click')
		await flushPromises()
		expect(sent.find(s => s.method === 'PUT')).toBeUndefined()
		expect(wrapper.get('#rc-per-invitation-error').text()).toContain('Clicks need a limit')
	})

	it('shows the server reason when activation is refused', async () => {
		sendImpl = () => ocsFailure({ code: 'INVALID_CAMPAIGN', error: 'The referral programme is not valid.' })
		const wrapper = mountView()
		await flushPromises()
		await wrapper.get('tbody tr').trigger('click')
		await flushPromises()
		await button(wrapper, 'Activate').trigger('click')
		await flushPromises()
		expect(wrapper.text()).toContain('The referral programme is not valid.')
	})

	it('locks the programme once the campaign is active', async () => {
		getImpl = (url: string) => url.endsWith('/5')
			? ocs({ campaign: campaign('active'), referralConfig: config(), offers: [] })
			: ocs({ campaigns: [campaign('active')] })
		const wrapper = mountView()
		await flushPromises()
		await wrapper.get('tbody tr').trigger('click')
		await flushPromises()
		expect(wrapper.get('#rc-uses').attributes('disabled')).toBeDefined()
		expect(wrapper.text()).not.toContain('Save programme')
		expect(wrapper.text()).not.toContain('Activate')
	})

	it('asks before retiring, and retires once confirmed', async () => {
		sendImpl = () => ocs({ campaign: campaign('retired') })
		const wrapper = mountView()
		await flushPromises()
		await wrapper.get('tbody tr').trigger('click')
		await flushPromises()
		await button(wrapper, 'Retire').trigger('click')
		expect(sent).toHaveLength(0)
		await button(wrapper, 'Retire campaign').trigger('click')
		await flushPromises()
		expect(sent[0].url).toContain('/5/retire')
		expect(wrapper.text()).toContain('Campaign retired')
	})

	it('adds and removes offers', async () => {
		const wrapper = mountView()
		await flushPromises()
		await wrapper.get('tbody tr').trigger('click')
		await flushPromises()
		await wrapper.get('#campaign-offer-id').setValue('9')
		await wrapper.get('form.campaign-detail__add').trigger('submit')
		await flushPromises()
		expect(sent[0]).toMatchObject({ method: 'POST', body: { offerId: 9 } })
		await button(wrapper, 'Remove').trigger('click')
		await flushPromises()
		expect(sent.at(-1)).toMatchObject({ method: 'DELETE' })
		expect(sent.at(-1)!.url).toContain('/5/offers/7')
	})
})
