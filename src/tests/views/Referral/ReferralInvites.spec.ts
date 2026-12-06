/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

let getImpl: (url: string) => unknown
const posts: Array<{ url: string, body: any }> = []
const gets: string[] = []

vi.mock('@nextcloud/axios', () => ({
	default: {
		get: (url: string) => { gets.push(url); return Promise.resolve(getImpl(url)) },
		post: (url: string, body: unknown) => { posts.push({ url, body }); return Promise.resolve(postImpl(url)) },
	},
}))
let postImpl: (url: string) => unknown
vi.mock('@nextcloud/router', () => ({
	generateOcsUrl: (url: string, params: Record<string, unknown> = {}) => url.replace(/\{(\w+)\}/g, (_, k) => String(params[k])),
}))
vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal<typeof import('@nextcloud/l10n')>()),
	t: (_app: string, text: string, vars?: Record<string, unknown>) => text.replace(/\{(\w+)\}/g, (_, k) => String(vars?.[k])),
}))

import ReferralInvites from '../../../views/Referral/ReferralInvites.vue'
import { useReferralStore } from '../../../store/referral'

const ocs = (data: unknown) => ({ data: { ocs: { data } } })
const invitation = (id: number, status = 'active') => ({ id, status, tokenExpiresAt: '2027-01-01T00:00:00+00:00', createdAt: '2026-12-01T00:00:00+00:00' })
const button = (wrapper: ReturnType<typeof mount>, text: string) => wrapper.findAll('button').find(b => b.text().includes(text))!

describe('ReferralInvites', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		posts.length = 0
		gets.length = 0
		getImpl = (url: string) => url.endsWith('/campaigns')
			? ocs({ campaigns: [{ uuid: 'u-5', name: 'Launch', rewardProductCode: 'SIGN_DOCUMENT', rewardUses: 3, qualifyingAction: 'FIRST_SIGNATURE' }] })
			: ocs({ invitations: [invitation(1)] })
		postImpl = (url: string) => url.endsWith('/revoke')
			? ocs({ invitation: invitation(1, 'revoked') })
			: ocs({ invitation: invitation(2), link: 'https://example.test/p/ref/abc' })
	})

	const mountView = () => mount(ReferralInvites, { global: { stubs: { NcIconSvgWrapper: true } } })

	it('shows the reward and the existing invitations', async () => {
		const wrapper = mountView()
		await flushPromises()
		expect(wrapper.text()).toContain('Reward: 3 document signatures')
		expect(wrapper.text()).toContain('Active')
	})

	it('shows an empty state when no campaign is running', async () => {
		getImpl = () => ocs({ campaigns: [] })
		const wrapper = mountView()
		await flushPromises()
		expect(wrapper.text()).toContain('no referral campaign running')
		expect(button(wrapper, 'Create invitation link')).toBeUndefined()
	})

	it('shows a new link once and drops it when invitations are listed again', async () => {
		const wrapper = mountView()
		await flushPromises()
		await button(wrapper, 'Create invitation link').trigger('click')
		await flushPromises()
		expect(posts[0].body).toEqual({ campaignUuid: 'u-5' })
		expect((wrapper.get('input.referral-invites__link').element as HTMLInputElement).value).toBe('https://example.test/p/ref/abc')

		await useReferralStore().fetchInvitations('u-5')
		await flushPromises()
		expect(wrapper.find('input.referral-invites__link').exists()).toBe(false)
	})

	it('revokes an active invitation', async () => {
		const wrapper = mountView()
		await flushPromises()
		await button(wrapper, 'Revoke').trigger('click')
		await flushPromises()
		expect(posts[0].url).toContain('/invitations/1/revoke')
		expect(wrapper.text()).toContain('Revoked')
		expect(wrapper.text()).toContain('no longer works')
	})
})
