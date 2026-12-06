/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { flushPromises, mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'

const posts: Array<{ url: string, body: any }> = []
let postImpl: () => unknown
let usable = true
const assign = vi.fn()

vi.mock('@nextcloud/axios', () => ({
	default: { post: (url: string, body: unknown) => { posts.push({ url, body }); return Promise.resolve().then(() => postImpl()) } },
}))
vi.mock('@nextcloud/initial-state', () => ({ loadState: () => ({ usable }) }))
vi.mock('@nextcloud/router', () => ({
	generateOcsUrl: (url: string) => url,
	generateUrl: (url: string) => url,
}))
vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal<typeof import('@nextcloud/l10n')>()),
	t: (_app: string, text: string) => text,
}))
vi.mock('vue-router', () => ({ useRoute: () => ({ params: { token: 'tok' } }) }))

import ReferralLanding from '../../../views/Referral/ReferralLanding.vue'

const ocs = (status: string) => ({ data: { ocs: { data: { status } } } })

describe('ReferralLanding', () => {
	beforeEach(() => {
		posts.length = 0
		usable = true
		assign.mockReset()
		vi.stubGlobal('location', { assign })
	})

	it('records nothing just by being opened', async () => {
		mount(ReferralLanding)
		await flushPromises()
		expect(posts).toHaveLength(0)
	})

	it('confirms only on the visitor\'s click, then moves on', async () => {
		postImpl = () => ocs('recorded')
		const wrapper = mount(ReferralLanding)
		await wrapper.get('button').trigger('click')
		await flushPromises()
		expect(posts).toHaveLength(1)
		expect(posts[0]).toMatchObject({ url: '/apps/libresign/api/v1/referral/confirm', body: { token: 'tok' } })
		expect(assign).toHaveBeenCalledWith('/apps/libresign/p/upload')
	})

	it('explains an unusable link without offering to continue', async () => {
		usable = false
		const wrapper = mount(ReferralLanding)
		expect(wrapper.text()).toContain('no longer available')
		expect(wrapper.text()).not.toContain('Continue')
	})

	it('switches to the unavailable message when the server rejects the link', async () => {
		postImpl = () => ocs('expired')
		const wrapper = mount(ReferralLanding)
		await wrapper.get('button').trigger('click')
		await flushPromises()
		expect(wrapper.text()).toContain('no longer available')
		expect(assign).not.toHaveBeenCalled()
	})

	it('reports a failed request and lets the visitor retry', async () => {
		postImpl = () => { throw new Error('network') }
		const wrapper = mount(ReferralLanding)
		await wrapper.get('button').trigger('click')
		await flushPromises()
		expect(wrapper.text()).toContain('Something went wrong')
		expect(wrapper.text()).toContain('Continue')
	})
})
