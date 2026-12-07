/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

let getImpl: (url: string) => unknown
let typesImpl: () => unknown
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
	purpose: 'CUSTOM', canonical: false, activation: { ready: true, blockers: [] },
})
const featured = (status: string) => ({ ...campaign(status), id: 8, code: 'FEATURED_OFFERS_CAMPAIGN', name: 'Featured Offers', purpose: 'MERCHANDISING', canonical: true })
const type = (code: string, over: Record<string, unknown> = {}) => ({
	code, label: code === 'INVITE_USER_CAMPAIGN' ? 'Invite people' : 'Featured Offers', defaultName: code === 'INVITE_USER_CAMPAIGN' ? 'Invite people' : 'Featured Offers',
	purpose: code === 'INVITE_USER_CAMPAIGN' ? 'REFERRAL' : 'MERCHANDISING', state: 'none', current: null, retiredCount: 0, available: true, unavailableReason: null, ...over,
})
const catalogue = (over: Record<string, Record<string, unknown>> = {}) => ({
	types: ['INVITE_USER_CAMPAIGN', 'FEATURED_OFFERS_CAMPAIGN'].map(code => type(code, over[code])),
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
		typesImpl = () => catalogue()
		getImpl = (url: string) => url.endsWith('/types')
			? ocs(typesImpl())
			: url.endsWith('/5')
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
		expect(wrapper.get('#campaign-type-error').text()).toContain('Choose a type')
		expect(wrapper.get('#campaign-name-error').text()).toContain('Enter a name')
		await wrapper.get('#campaign-type').setValue('__custom__')
		await wrapper.get('form.campaign-management__create').trigger('submit')
		expect(wrapper.get('#campaign-code-error').text()).toContain('Enter a code')
		expect(sent).toHaveLength(0)
	})

	it('creates a draft', async () => {
		sendImpl = () => ocs({ campaign: { ...campaign('draft'), id: 6, code: 'SPRING' } })
		const wrapper = mountView()
		await flushPromises()
		await button(wrapper, 'New campaign').trigger('click')
		await flushPromises()
		await wrapper.get('#campaign-type').setValue('__custom__')
		await wrapper.get('#campaign-code').setValue('SPRING')
		await wrapper.get('#campaign-name').setValue('Spring')
		await wrapper.get('form.campaign-management__create').trigger('submit')
		await flushPromises()
		expect(sent[0]).toMatchObject({ method: 'POST', body: { code: 'SPRING', name: 'Spring' } })
		expect(wrapper.text()).toContain('Draft created')
	})

	it('offers the canonical types from the backend and creates one by its code', async () => {
		sendImpl = () => ocs({ campaign: featured('draft') })
		const wrapper = mountView()
		await flushPromises()
		await button(wrapper, 'New campaign').trigger('click')
		await flushPromises()
		const options = wrapper.findAll('#campaign-type option').map(o => o.attributes('value'))
		expect(options).toEqual(['', 'INVITE_USER_CAMPAIGN', 'FEATURED_OFFERS_CAMPAIGN', '__custom__'])
		await wrapper.get('#campaign-type').setValue('FEATURED_OFFERS_CAMPAIGN')
		expect((wrapper.get('#campaign-name').element as HTMLInputElement).value).toBe('Featured Offers')
		expect(wrapper.find('#campaign-code').exists()).toBe(false)
		await wrapper.get('form.campaign-management__create').trigger('submit')
		await flushPromises()
		expect(sent[0]).toMatchObject({ method: 'POST', body: { code: 'FEATURED_OFFERS_CAMPAIGN', name: 'Featured Offers' } })
	})

	it('disables a type that already has a live campaign and says why', async () => {
		typesImpl = () => catalogue({
			INVITE_USER_CAMPAIGN: { state: 'draft', available: false, unavailableReason: 'EXISTS_DRAFT' },
			FEATURED_OFFERS_CAMPAIGN: { state: 'active', available: false, unavailableReason: 'EXISTS_ACTIVE' },
		})
		const wrapper = mountView()
		await flushPromises()
		await button(wrapper, 'New campaign').trigger('click')
		await flushPromises()
		const invite = wrapper.get('#campaign-type option[value="INVITE_USER_CAMPAIGN"]')
		expect(invite.attributes('disabled')).toBeDefined()
		expect(invite.text()).toContain('a draft already exists')
		expect(wrapper.get('#campaign-type option[value="FEATURED_OFFERS_CAMPAIGN"]').text()).toContain('already active')
		expect(wrapper.get('#campaign-type option[value="__custom__"]').attributes('disabled')).toBeUndefined()
	})

	it('allows replacing a type whose only campaigns are retired', async () => {
		typesImpl = () => catalogue({ FEATURED_OFFERS_CAMPAIGN: { state: 'retired_only', retiredCount: 2 } })
		const wrapper = mountView()
		await flushPromises()
		await button(wrapper, 'New campaign').trigger('click')
		await flushPromises()
		expect(wrapper.get('#campaign-type option[value="FEATURED_OFFERS_CAMPAIGN"]').attributes('disabled')).toBeUndefined()
		await wrapper.get('#campaign-type').setValue('FEATURED_OFFERS_CAMPAIGN')
		expect(wrapper.text()).toContain('creates a new campaign with its own history')
	})

	it('shows the conflict when a canonical type was taken meanwhile', async () => {
		sendImpl = () => ocsFailure({ code: 'CAMPAIGN_EXISTS', error: 'A campaign of this type already exists and is not retired' })
		const wrapper = mountView()
		await flushPromises()
		await button(wrapper, 'New campaign').trigger('click')
		await flushPromises()
		await wrapper.get('#campaign-type').setValue('INVITE_USER_CAMPAIGN')
		await wrapper.get('form.campaign-management__create').trigger('submit')
		await flushPromises()
		expect(wrapper.text()).toContain('already exists and is not retired')
	})

	it('hides the referral programme for a Featured Offers campaign and lets it activate', async () => {
		getImpl = (url: string) => url.endsWith('/types')
			? ocs(catalogue())
			: url.endsWith('/8')
				? ocs({ campaign: featured('draft'), referralConfig: null, offers: [] })
				: ocs({ campaigns: [featured('draft')] })
		sendImpl = () => ocs({ campaign: featured('active') })
		const wrapper = mountView()
		await flushPromises()
		await wrapper.get('tbody tr').trigger('click')
		await flushPromises()
		expect(wrapper.text()).not.toContain('Save programme')
		expect(wrapper.text()).toContain('Featured offers')
		expect(button(wrapper, 'Activate').attributes('disabled')).toBeUndefined()
		await button(wrapper, 'Activate').trigger('click')
		await flushPromises()
		expect(sent[0].url).toContain('/8/activate')
	})

	it('explains why a referral draft cannot activate yet', async () => {
		const blocked = { ...campaign('draft'), code: 'INVITE_USER_CAMPAIGN', purpose: 'REFERRAL', canonical: true, activation: { ready: false, blockers: [{ code: 'REFERRAL_CONFIG_REQUIRED', message: 'A referral campaign needs a valid referral configuration before it can go live' }] } }
		getImpl = (url: string) => url.endsWith('/types')
			? ocs(catalogue())
			: url.endsWith('/5')
				? ocs({ campaign: blocked, referralConfig: null, offers: [] })
				: ocs({ campaigns: [blocked] })
		const wrapper = mountView()
		await flushPromises()
		await wrapper.get('tbody tr').trigger('click')
		await flushPromises()
		expect(wrapper.text()).toContain('needs a valid referral configuration')
		expect(button(wrapper, 'Activate').attributes('disabled')).toBeDefined()
	})

	it('renames an active campaign and keeps its dates read-only', async () => {
		getImpl = (url: string) => url.endsWith('/types')
			? ocs(catalogue())
			: url.endsWith('/5')
				? ocs({ campaign: campaign('active'), referralConfig: config(), offers: [] })
				: ocs({ campaigns: [campaign('active')] })
		sendImpl = () => ocs({ campaign: { ...campaign('active'), name: 'Renamed' } })
		const wrapper = mountView()
		await flushPromises()
		await wrapper.get('tbody tr').trigger('click')
		await flushPromises()
		expect(wrapper.find('input[type="date"]').exists()).toBe(false)
		await wrapper.get('#campaign-rename').setValue('Renamed')
		await wrapper.get('form.campaign-detail__rename').trigger('submit')
		await flushPromises()
		expect(sent[0]).toMatchObject({ method: 'PUT', body: { name: 'Renamed' } })
		expect(sent[0].url).toContain('/5/name')
		expect(wrapper.text()).toContain('Campaign renamed')
	})

	it('cannot rename a retired campaign', async () => {
		getImpl = (url: string) => url.endsWith('/types')
			? ocs(catalogue())
			: url.endsWith('/5')
				? ocs({ campaign: campaign('retired'), referralConfig: null, offers: [] })
				: ocs({ campaigns: [campaign('retired')] })
		const wrapper = mountView()
		await flushPromises()
		await wrapper.get('tbody tr').trigger('click')
		await flushPromises()
		expect(wrapper.find('#campaign-rename').exists()).toBe(false)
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
