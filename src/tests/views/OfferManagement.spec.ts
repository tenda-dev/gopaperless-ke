/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { flushPromises, mount } from '@vue/test-utils'
import { createPinia, setActivePinia } from 'pinia'
import { beforeEach, describe, expect, it, vi } from 'vitest'

let getImpl: (url: string) => unknown
let postImpl: (url: string, body: unknown) => unknown
const posts: Array<{ url: string, body: any }> = []

vi.mock('@nextcloud/axios', () => ({
	default: {
		get: (url: string) => Promise.resolve(getImpl(url)),
		post: (url: string, body: unknown) => {
			posts.push({ url, body })
			return Promise.resolve().then(() => postImpl(url, body))
		},
	},
}))
vi.mock('@nextcloud/router', () => ({
	generateOcsUrl: (url: string, params: Record<string, unknown> = {}) => url.replace(/\{(\w+)\}/g, (_, k) => String(params[k])),
}))
vi.mock('@nextcloud/l10n', async (importOriginal) => ({
	...(await importOriginal<typeof import('@nextcloud/l10n')>()),
	t: (_app: string, text: string, vars?: Record<string, unknown>) => text.replace(/\{(\w+)\}/g, (_, k) => String(vars?.[k])),
}))

import OfferManagement from '../../views/OfferManagement/OfferManagement.vue'

const version = (id: number, n: number, unitAmount = 8000) => ({
	id, offerId: 7, version: n, quantityModel: 'FIXED', minQuantity: 50, maxQuantity: 50, quantityStep: 1, unitAmount,
	currency: 'KES', pricingRule: { type: 'none' }, productUsesPerUnit: 1, baseAmount: null, discountAmount: null,
	publishedAt: '2026-12-01T00:00:00+00:00',
})
const offer = (status: string, currentVersionId: number | null) => ({
	id: 7, code: 'PACK_50', classification: 'CREDIT_PACK', productCode: 'SIGN_DOCUMENT', status, currentVersionId,
	startsAt: null, endsAt: null, createdAt: '2026-12-01T00:00:00+00:00', updatedAt: '2026-12-01T00:00:00+00:00',
	currentVersion: currentVersionId ? version(currentVersionId, 1) : null,
})
const ocs = (data: unknown) => ({ data: { ocs: { data } } })
const ocsFailure = (data: unknown) => Promise.reject({ response: { data: { ocs: { data } } } })

function mountView() {
	return mount(OfferManagement, {
		global: {
			stubs: { NcIconSvgWrapper: true, ConfirmDialog: true },
		},
	})
}

describe('OfferManagement', () => {
	beforeEach(() => {
		setActivePinia(createPinia())
		posts.length = 0
		getImpl = (url: string) => url.endsWith('/7')
			? ocs({ offer: offer('active', 101), versions: [version(101, 1)] })
			: ocs({ offers: [offer('active', 101)] })
		postImpl = () => ocs({ success: true })
	})

	it('lists offers with their live terms', async () => {
		const wrapper = mountView()
		await flushPromises()
		expect(wrapper.text()).toContain('PACK_50')
		expect(wrapper.text()).toContain('Active')
		expect(wrapper.text()).toContain('KES 80.00')
	})

	it('shows an empty state', async () => {
		getImpl = () => ocs({ offers: [] })
		const wrapper = mountView()
		await flushPromises()
		expect(wrapper.text()).toContain('No offers yet')
	})

	it('creates a draft through the form', async () => {
		postImpl = () => ocs({ offer: offer('draft', null) })
		const wrapper = mountView()
		await flushPromises()
		await wrapper.findAll('button').find(b => b.text().includes('New offer'))!.trigger('click')
		await wrapper.get('#offer-code').setValue('PACK_10')
		await wrapper.get('form.offer-create').trigger('submit')
		await flushPromises()
		expect(posts[0].body).toMatchObject({ code: 'PACK_10', classification: 'CREDIT_PACK', productCode: 'SIGN_DOCUMENT' })
		expect(wrapper.text()).toContain('Draft created')
	})

	it('refuses to submit an empty code', async () => {
		const wrapper = mountView()
		await flushPromises()
		await wrapper.findAll('button').find(b => b.text().includes('New offer'))!.trigger('click')
		await wrapper.get('form.offer-create').trigger('submit')
		expect(posts).toHaveLength(0)
		expect(wrapper.get('#offer-code-error').text()).toContain('Enter a code')
	})

	it('publishes a revision against the version the admin was looking at', async () => {
		const wrapper = mountView()
		await flushPromises()
		await wrapper.get('tbody tr').trigger('click')
		await flushPromises()
		await wrapper.get('#terms-unit').setValue('9000')
		expect(wrapper.text()).toContain('Unit price (minor units): 8000 → 9000')
		await wrapper.findAll('button').find(b => b.text().includes('Publish version 2'))!.trigger('click')
		await flushPromises()

		const publish = posts.find(p => p.url.endsWith('/7/publish'))!
		expect(publish.body).toMatchObject({ expectedCurrentVersionId: 101, unitAmount: 9000, pricingRule: '{"type":"none"}' })
		expect(wrapper.text()).toContain('New version published')
	})

	it('explains a concurrent publication and reloads the latest terms', async () => {
		let reloads = 0
		getImpl = (url: string) => {
			if (url.endsWith('/7')) {
				reloads++
				return ocs({ offer: offer('active', reloads > 1 ? 102 : 101), versions: [version(reloads > 1 ? 102 : 101, 1)] })
			}
			return ocs({ offers: [offer('active', 101)] })
		}
		postImpl = () => ocsFailure({ code: 'STALE_OFFER_VERSION', error: 'This offer was changed by someone else.', currentVersionId: 102 })
		const wrapper = mountView()
		await flushPromises()
		await wrapper.get('tbody tr').trigger('click')
		await flushPromises()
		await wrapper.get('#terms-unit').setValue('9000')
		await wrapper.findAll('button').find(b => b.text().includes('Publish version 2'))!.trigger('click')
		await flushPromises()

		expect(wrapper.get('[role="alert"]').text()).toContain('changed by someone else')
		expect(reloads).toBe(2)
	})

	it('blocks invalid terms client-side without calling the server', async () => {
		const wrapper = mountView()
		await flushPromises()
		await wrapper.get('tbody tr').trigger('click')
		await flushPromises()
		await wrapper.get('#terms-unit').setValue('-5')
		await wrapper.findAll('button').find(b => b.text().includes('Publish version 2'))!.trigger('click')
		expect(posts).toHaveLength(0)
		expect(wrapper.find('#terms-unit-error').exists()).toBe(true)
	})

	it('discards unpublished edits', async () => {
		const wrapper = mountView()
		await flushPromises()
		await wrapper.get('tbody tr').trigger('click')
		await flushPromises()
		await wrapper.get('#terms-unit').setValue('9000')
		await wrapper.findAll('button').find(b => b.text() === 'Discard')!.trigger('click')
		expect((wrapper.get('#terms-unit').element as HTMLInputElement).value).toBe('8000')
		expect(wrapper.text()).not.toContain('Unpublished changes')
	})

	it('does not offer revision for a retired offer and lists its history', async () => {
		getImpl = (url: string) => url.endsWith('/7')
			? ocs({ offer: offer('retired', 102), versions: [version(102, 2), version(101, 1)] })
			: ocs({ offers: [offer('retired', 102)] })
		const wrapper = mountView()
		await flushPromises()
		await wrapper.get('tbody tr').trigger('click')
		await flushPromises()
		expect(wrapper.find('#terms-unit').exists()).toBe(false)
		expect(wrapper.text()).toContain('Version history')
		expect(wrapper.findAll('table')[1].findAll('tbody tr')).toHaveLength(2)
	})
})
