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

import { defineComponent, h } from 'vue'

import OfferManagement from '../../views/OfferManagement/OfferManagement.vue'

const version = (id: number, n: number, unitAmount = 8000, pricingRule: Record<string, unknown> = { type: 'none' }) => ({
	id, offerId: 7, version: n, quantityModel: 'FIXED', minQuantity: 50, maxQuantity: 50, quantityStep: 1, unitAmount,
	currency: 'KES', pricingRule, productUsesPerUnit: 1, baseAmount: null, discountAmount: null,
	publishedAt: '2026-12-01T00:00:00+00:00',
})
const offer = (status: string, currentVersionId: number | null, rule: Record<string, unknown> = { type: 'none' }, validity: { startsAt: string | null, endsAt: string | null } = { startsAt: null, endsAt: null }) => ({
	id: 7, code: 'PACK_50', classification: 'CREDIT_PACK', productCode: 'SIGN_DOCUMENT', status, currentVersionId,
	...validity, createdAt: '2026-12-01T00:00:00+00:00', updatedAt: '2026-12-01T00:00:00+00:00',
	currentVersion: currentVersionId ? version(currentVersionId, 1, 8000, rule) : null,
})
const TIERS = [{ minQty: 1, maxQty: 10, percentBps: 0 }, { minQty: 11, maxQty: null, percentBps: 500 }]

const ocs = (data: unknown) => ({ data: { ocs: { data } } })
const ocsFailure = (data: unknown) => Promise.reject({ response: { data: { ocs: { data } } } })

/** A real NcDialog needs a portal; this keeps its content in place and exposes its close request. */
const NcDialogStub = defineComponent({
	props: { name: { type: String, default: '' } },
	emits: ['update:open'],
	setup(props, { slots, emit }) {
		return () => h('div', { role: 'dialog', 'aria-label': props.name }, [
			h('button', { type: 'button', 'data-test': 'dialog-close', onClick: () => emit('update:open', false) }, 'x'),
			slots.default?.(),
		])
	},
})

type Wrapper = ReturnType<typeof mountView>

function mountView() {
	return mount(OfferManagement, {
		global: { stubs: { NcIconSvgWrapper: true, NcDialog: NcDialogStub } },
	})
}

const button = (wrapper: Wrapper, text: string) => wrapper.findAll('button').find(b => b.text().includes(text))!
const click = async (wrapper: Wrapper, text: string) => {
	await button(wrapper, text).trigger('click')
	await flushPromises()
}
const dialogs = (wrapper: Wrapper) => wrapper.findAll('[role="dialog"]')
const dialogNames = (wrapper: Wrapper) => dialogs(wrapper).map(d => d.attributes('aria-label'))
/** There must never be two modals (two backdrops) at once. */
const expectSingleDialog = (wrapper: Wrapper) => expect(dialogs(wrapper).length).toBeLessThanOrEqual(1)

async function openOffer(wrapper: Wrapper) {
	await flushPromises()
	await wrapper.get('tbody tr').trigger('click')
	await flushPromises()
}
async function openVersionDialog(wrapper: Wrapper) {
	await openOffer(wrapper)
	await wrapper.get('[data-test="new-version"]').trigger('click')
	await flushPromises()
}
/** Submits the terms form, then answers the confirmation step. */
async function publish(wrapper: Wrapper, label: string) {
	await click(wrapper, label)
	await wrapper.get('[data-test="confirm-publish"]').trigger('click')
	await flushPromises()
}

describe('OfferManagement', () => {
	let current: ReturnType<typeof offer>
	let getCount: number
	beforeEach(() => {
		setActivePinia(createPinia())
		posts.length = 0
		getCount = 0
		current = offer('active', 101)
		getImpl = (url: string) => {
			getCount++
			return url.endsWith('/7')
				? ocs({ offer: current, versions: current.currentVersion ? [current.currentVersion] : [] })
				: ocs({ offers: [current] })
		}
		postImpl = () => ocs({ success: true })
	})

	describe('catalogue', () => {
		it('is a listing: offers with product, status, live terms and validity, and no inline forms', async () => {
			const wrapper = mountView()
			await flushPromises()
			expect(wrapper.text()).toContain('Offer management')
			expect(wrapper.text()).toContain('PACK_50')
			expect(wrapper.text()).toContain('Active')
			expect(wrapper.text()).toContain('Document signing')
			expect(wrapper.text()).toContain('KES 80.00')
			expect(wrapper.text()).toContain('No dates set')
			expect(wrapper.find('form').exists()).toBe(false)
			expect(dialogs(wrapper)).toHaveLength(0)
		})

		it('shows an empty state', async () => {
			getImpl = () => ocs({ offers: [] })
			const wrapper = mountView()
			await flushPromises()
			expect(wrapper.text()).toContain('No offers yet')
		})

		it('shows the validity window', async () => {
			current = offer('active', 101, { type: 'none' }, { startsAt: '2026-12-01T00:00:00+00:00', endsAt: '2026-12-31T00:00:00+00:00' })
			const wrapper = mountView()
			await flushPromises()
			expect(wrapper.text()).toContain('2026-12-01 → 2026-12-31')
		})
	})

	describe('create offer dialog', () => {
		it('opens in a dialog and refuses an empty code', async () => {
			const wrapper = mountView()
			await flushPromises()
			await click(wrapper, 'Create offer')
			expect(dialogNames(wrapper)).toEqual(['Create offer'])
			await wrapper.get('form.offer-create').trigger('submit')
			expect(posts).toHaveLength(0)
			expect(wrapper.get('#offer-code-error').text()).toContain('Enter a code')
		})

		it('creates the draft, closes, refreshes the catalogue and offers to open the new offer', async () => {
			const draft = { ...offer('draft', null), id: 8, code: 'PACK_10' }
			postImpl = () => ocs({ offer: draft })
			const wrapper = mountView()
			await flushPromises()
			await click(wrapper, 'Create offer')
			await wrapper.get('#offer-code').setValue('PACK_10')
			await wrapper.get('form.offer-create').trigger('submit')
			await flushPromises()

			expect(posts[0].body).toMatchObject({ code: 'PACK_10', classification: 'CREDIT_PACK', productCode: 'SIGN_DOCUMENT' })
			expect(dialogs(wrapper)).toHaveLength(0)
			expect(wrapper.text()).toContain('Draft created')
			expect(wrapper.text()).toContain('PACK_10')

			getImpl = (url: string) => url.endsWith('/8') ? ocs({ offer: draft, versions: [] }) : ocs({ offers: [draft] })
			await wrapper.get('[data-test="open-created"]').trigger('click')
			await flushPromises()
			expect(dialogNames(wrapper)).toEqual(['PACK_10'])
			expect(wrapper.get('[data-test="lifecycle"]').text()).toContain('not on sale')
		})

		it('keeps a server refusal visible inside the dialog and keeps the dialog open', async () => {
			postImpl = () => ocsFailure({ error: 'Offer code already exists' })
			const wrapper = mountView()
			await flushPromises()
			await click(wrapper, 'Create offer')
			await wrapper.get('#offer-code').setValue('PACK_50')
			await wrapper.get('form.offer-create').trigger('submit')
			await flushPromises()
			expect(dialogNames(wrapper)).toEqual(['Create offer'])
			expect(wrapper.get('[role="alert"]').text()).toContain('already exists')
		})
	})

	describe('offer details dialog', () => {
		it('opens from a row and from the Manage action, loading the offer once each', async () => {
			const wrapper = mountView()
			await openOffer(wrapper)
			expect(dialogNames(wrapper)).toEqual(['PACK_50'])
			await wrapper.get('[data-test="dialog-close"]').trigger('click')
			expect(dialogs(wrapper)).toHaveLength(0)

			getCount = 0
			await wrapper.get('[data-test="manage-offer"]').trigger('click')
			await flushPromises()
			expect(dialogNames(wrapper)).toEqual(['PACK_50'])
			expect(getCount).toBe(1)
		})

		it('shows product, validity, live terms and the immutable history', async () => {
			current = offer('active', 101, { type: 'none' }, { startsAt: '2026-12-01T00:00:00+00:00', endsAt: '2026-12-31T00:00:00+00:00' })
			const wrapper = mountView()
			await openOffer(wrapper)
			expect(wrapper.get('[data-test="validity"]').text()).toBe('2026-12-01 → 2026-12-31')
			expect(wrapper.text()).toContain('Document signing (SIGN_DOCUMENT)')
			expect(wrapper.text()).toContain('Published terms · v1')
			expect(wrapper.text()).toContain('immutable')
			expect(wrapper.get('[data-test="lifecycle"]').text()).toContain('never change in place')
			expect(wrapper.text()).toContain('Version history')
			expect(wrapper.find('#terms-unit').exists()).toBe(false)
		})

		it('explains a draft and offers its first version', async () => {
			current = offer('draft', null)
			const wrapper = mountView()
			await openOffer(wrapper)
			expect(wrapper.get('[data-test="lifecycle"]').text()).toContain('not on sale')
			expect(wrapper.get('[data-test="new-version"]').text()).toBe('Create first version')
			expect(wrapper.text()).not.toContain('Published terms')
			expect(wrapper.text()).toContain('No version has been published yet.')
		})

		it('offers neither a new version nor retirement for a retired offer, and lists its history', async () => {
			current = offer('retired', 102)
			getImpl = (url: string) => url.endsWith('/7')
				? ocs({ offer: current, versions: [version(102, 2), version(101, 1)] })
				: ocs({ offers: [current] })
			const wrapper = mountView()
			await openOffer(wrapper)
			expect(wrapper.find('[data-test="new-version"]').exists()).toBe(false)
			expect(button(wrapper, 'Retire')).toBeUndefined()
			expect(wrapper.findAll('table').at(-1)!.findAll('tbody tr')).toHaveLength(2)
		})

		it('shows the published tier strategy, the tiers and the history', async () => {
			const rule = { type: 'tiered', strategy: 'WHOLE_ORDER', tiers: TIERS }
			current = offer('active', 101, rule)
			const wrapper = mountView()
			await openOffer(wrapper)
			expect(wrapper.get('[data-test="published-rule"]').text()).toBe('Tiered · Whole order · 2 tiers')
			expect(wrapper.text()).toContain('11+')
			expect(wrapper.text()).toContain('5.00% off')
			expect(wrapper.findAll('table').at(-1)!.text()).toContain('Tiered · Whole order · 2 tiers')
		})

		it('does not assume a strategy for a historical version that never recorded one', async () => {
			current = offer('active', 101, { type: 'tiered', tiers: TIERS })
			const wrapper = mountView()
			await openOffer(wrapper)
			expect(wrapper.get('[data-test="published-rule"]').text()).toContain('Not recorded')
		})

		it('shows a load failure inside the dialog', async () => {
			getImpl = (url: string) => url.endsWith('/7') ? Promise.reject({ response: { data: { ocs: { data: { error: 'Offer not found' } } } } }) : ocs({ offers: [current] })
			const wrapper = mountView()
			await openOffer(wrapper)
			expect(dialogs(wrapper)).toHaveLength(1)
			expect(wrapper.get('[role="alert"]').text()).toContain('Offer not found')
		})
	})

	describe('offer version dialog', () => {
		it('moves from details to the version dialog without stacking modals', async () => {
			const wrapper = mountView()
			await openOffer(wrapper)
			expectSingleDialog(wrapper)
			await wrapper.get('[data-test="new-version"]').trigger('click')
			await flushPromises()
			expectSingleDialog(wrapper)
			expect(dialogNames(wrapper)).toEqual(['New version of PACK_50'])
			expect((wrapper.get('#terms-unit').element as HTMLInputElement).value).toBe('8000')

			await click(wrapper, 'Back to offer')
			expectSingleDialog(wrapper)
			expect(dialogNames(wrapper)).toEqual(['PACK_50'])
		})

		it('AC1: publishes a first standard version once, in minor units, and returns to the refreshed offer', async () => {
			current = offer('draft', null)
			postImpl = () => {
				current = offer('active', 101)
				return ocs({ success: true })
			}
			const wrapper = mountView()
			await openVersionDialog(wrapper)
			expect(dialogNames(wrapper)).toEqual(['First version of PACK_50'])

			await wrapper.get('#terms-model').setValue('FIXED')
			await wrapper.get('#terms-unit').setValue('8000')
			await wrapper.get('#terms-min').setValue('50')
			await wrapper.get('#terms-max').setValue('50')
			await wrapper.get('#terms-step').setValue('1')
			// The field is the minor-unit amount; the hint is only a read-back of it.
			expect(wrapper.text()).toContain('KES 80.00')

			await click(wrapper, 'Publish first version')
			// Nothing is sent until the administrator confirms; confirming happens in the same dialog.
			expect(posts).toHaveLength(0)
			expectSingleDialog(wrapper)
			expect(wrapper.get('[data-test="publish-review"]').text()).toContain('Published versions never change')
			await wrapper.get('[data-test="confirm-publish"]').trigger('click')
			await flushPromises()

			const post = posts.find(p => p.url.endsWith('/7/publish'))!
			expect(post.body).toMatchObject({
				expectedCurrentVersionId: null, quantityModel: 'FIXED', minQuantity: 50, maxQuantity: 50, quantityStep: 1,
				unitAmount: 8000, currency: 'KES', pricingRule: '{"type":"none"}',
			})
			expectSingleDialog(wrapper)
			expect(dialogNames(wrapper)).toEqual(['PACK_50'])
			expect(wrapper.text()).toContain('New version published')
			expect(wrapper.text()).toContain('Published terms · v1')
			expect(wrapper.text()).toContain('Active')
		})

		it('publishes a revision against the version the administrator was looking at', async () => {
			const wrapper = mountView()
			await openVersionDialog(wrapper)
			await wrapper.get('#terms-unit').setValue('9000')
			expect(wrapper.text()).toContain('Unit price (minor units): 8000 → 9000')
			await publish(wrapper, 'Publish version 2')

			const post = posts.find(p => p.url.endsWith('/7/publish'))!
			expect(post.body).toMatchObject({ expectedCurrentVersionId: 101, unitAmount: 9000, pricingRule: '{"type":"none"}' })
			expect(wrapper.text()).toContain('New version published')
		})

		it('refreshes the catalogue after publishing', async () => {
			postImpl = () => {
				current = { ...offer('active', 102), currentVersion: version(102, 2, 9000) }
				return ocs({ success: true })
			}
			const wrapper = mountView()
			await openVersionDialog(wrapper)
			await wrapper.get('#terms-unit').setValue('9000')
			await publish(wrapper, 'Publish version 2')
			await wrapper.get('[data-test="dialog-close"]').trigger('click')
			expect(wrapper.get('tbody tr').text()).toContain('KES 90.00')
			expect(wrapper.get('tbody tr').text()).toContain('v2')
		})

		it('explains a concurrent publication, stays on the form and reloads the latest terms', async () => {
			postImpl = () => {
				current = { ...offer('active', 102), currentVersion: version(102, 2, 8500) }
				return ocsFailure({ code: 'STALE_OFFER_VERSION', error: 'This offer was changed by someone else.', currentVersionId: 102 })
			}
			const wrapper = mountView()
			await openVersionDialog(wrapper)
			await wrapper.get('#terms-unit').setValue('9000')
			await publish(wrapper, 'Publish version 2')

			expect(dialogNames(wrapper)).toEqual(['New version of PACK_50'])
			expect(wrapper.get('[role="alert"]').text()).toContain('changed by someone else')
			// Rebased on what is actually current.
			expect((wrapper.get('#terms-unit').element as HTMLInputElement).value).toBe('8500')
		})

		it('keeps a server refusal visible in the dialog', async () => {
			postImpl = () => ocsFailure({ error: 'Tiered pricing requires an explicit strategy: GRADUATED or WHOLE_ORDER' })
			const wrapper = mountView()
			await openVersionDialog(wrapper)
			await wrapper.get('#terms-unit').setValue('9000')
			await publish(wrapper, 'Publish version 2')
			expect(dialogNames(wrapper)).toEqual(['New version of PACK_50'])
			expect(wrapper.get('[role="alert"]').text()).toContain('explicit strategy')
		})

		it('blocks invalid terms client-side without calling the server', async () => {
			const wrapper = mountView()
			await openVersionDialog(wrapper)
			await wrapper.get('#terms-unit').setValue('-5')
			await click(wrapper, 'Publish version 2')
			expect(posts).toHaveLength(0)
			expect(wrapper.find('#terms-unit-error').exists()).toBe(true)
			expect(wrapper.find('[data-test="publish-review"]').exists()).toBe(false)
		})

		it('returns from the review step to editing without sending anything', async () => {
			const wrapper = mountView()
			await openVersionDialog(wrapper)
			await wrapper.get('#terms-unit').setValue('9000')
			await click(wrapper, 'Publish version 2')
			await click(wrapper, 'Keep editing')
			expect(posts).toHaveLength(0)
			expect(wrapper.find('[data-test="publish-review"]').exists()).toBe(false)
			expect((wrapper.get('#terms-unit').element as HTMLInputElement).value).toBe('9000')
		})

		it('discards unpublished edits', async () => {
			const wrapper = mountView()
			await openVersionDialog(wrapper)
			await wrapper.get('#terms-unit').setValue('9000')
			await click(wrapper, 'Discard')
			expect((wrapper.get('#terms-unit').element as HTMLInputElement).value).toBe('8000')
		})

		it('does not drop unpublished edits when the dialog is closed', async () => {
			const wrapper = mountView()
			await openVersionDialog(wrapper)
			await wrapper.get('#terms-unit').setValue('9000')
			await wrapper.get('[data-test="dialog-close"]').trigger('click')
			expect(wrapper.find('[data-test="discard-prompt"]').exists()).toBe(true)
			expect(dialogNames(wrapper)).toEqual(['New version of PACK_50'])

			await click(wrapper, 'Keep editing')
			expect((wrapper.get('#terms-unit').element as HTMLInputElement).value).toBe('9000')

			await wrapper.get('[data-test="dialog-close"]').trigger('click')
			await click(wrapper, 'Discard and close')
			expect(dialogNames(wrapper)).toEqual(['PACK_50'])
		})

		it('closes straight away when there is nothing to lose', async () => {
			const wrapper = mountView()
			await openVersionDialog(wrapper)
			await wrapper.get('[data-test="dialog-close"]').trigger('click')
			await flushPromises()
			expect(dialogNames(wrapper)).toEqual(['PACK_50'])
		})

		it('does not close while a publication is in flight, and still completes it', async () => {
			let release!: () => void
			postImpl = () => new Promise(resolve => {
				release = () => {
					current = { ...offer('active', 102), currentVersion: version(102, 2, 9000) }
					resolve(ocs({ success: true }))
				}
			})
			const wrapper = mountView()
			await openVersionDialog(wrapper)
			await wrapper.get('#terms-unit').setValue('9000')
			await publish(wrapper, 'Publish version 2')
			expect(dialogNames(wrapper)).toEqual(['New version of PACK_50'])

			await wrapper.get('[data-test="dialog-close"]').trigger('click')
			await flushPromises()
			expect(dialogNames(wrapper)).toEqual(['New version of PACK_50'])
			expect(wrapper.find('[data-test="discard-prompt"]').exists()).toBe(false)

			release()
			await flushPromises()
			expect(dialogNames(wrapper)).toEqual(['PACK_50'])
			expect(wrapper.text()).toContain('New version published')
		})

		it('refuses a tiered rule until a strategy is chosen, then publishes it explicitly', async () => {
			const wrapper = mountView()
			await openVersionDialog(wrapper)
			await wrapper.get('#terms-rule').setValue('tiered')
			await wrapper.get('#terms-tiers').setValue(JSON.stringify(TIERS))
			expect((wrapper.get('#terms-strategy').element as HTMLSelectElement).value).toBe('')

			await click(wrapper, 'Publish version 2')
			expect(posts).toHaveLength(0)
			expect(wrapper.get('#terms-strategy-error').text()).toContain('Choose how the tiers are applied')
			expect(wrapper.find('[data-test="publish-review"]').exists()).toBe(false)

			await wrapper.get('#terms-strategy').setValue('WHOLE_ORDER')
			await publish(wrapper, 'Publish version 2')
			const post = posts.find(p => p.url.endsWith('/7/publish'))!
			expect(JSON.parse(post.body.pricingRule)).toEqual({ type: 'tiered', strategy: 'WHOLE_ORDER', tiers: TIERS })
		})

		it('opens a historical tiered version without a strategy unchosen', async () => {
			current = offer('active', 101, { type: 'tiered', tiers: TIERS })
			const wrapper = mountView()
			await openVersionDialog(wrapper)
			expect((wrapper.get('#terms-strategy').element as HTMLSelectElement).value).toBe('')
		})
	})

	describe('retirement', () => {
		it('asks first, in place of the details dialog, and says it is not deletion', async () => {
			const wrapper = mountView()
			await openOffer(wrapper)
			await click(wrapper, 'Retire')

			expectSingleDialog(wrapper)
			expect(dialogNames(wrapper)).toEqual(['Retire this offer?'])
			expect(wrapper.text()).toContain('cannot be reactivated')
			expect(wrapper.text()).toContain('not deletion')
			expect(posts).toHaveLength(0)
		})

		it('cancelling returns to the offer untouched', async () => {
			const wrapper = mountView()
			await openOffer(wrapper)
			await click(wrapper, 'Retire')
			await click(wrapper, 'Cancel')
			expect(dialogNames(wrapper)).toEqual(['PACK_50'])
			expect(posts).toHaveLength(0)
		})

		it('retires on confirmation and shows the refreshed offer and catalogue', async () => {
			postImpl = () => {
				current = offer('retired', 101)
				return ocs({ success: true })
			}
			const wrapper = mountView()
			await openOffer(wrapper)
			await click(wrapper, 'Retire')
			const confirm = wrapper.findAll('button').filter(b => b.text() === 'Retire').at(-1)!
			await confirm.trigger('click')
			await flushPromises()

			expect(posts.some(p => p.url.endsWith('/7/retire'))).toBe(true)
			expect(dialogNames(wrapper)).toEqual(['PACK_50'])
			expect(wrapper.text()).toContain('Offer retired')
			expect(wrapper.find('[data-test="new-version"]').exists()).toBe(false)
			await wrapper.get('[data-test="dialog-close"]').trigger('click')
			expect(wrapper.get('tbody tr').text()).toContain('Retired')
		})

		it('shows a retirement failure back on the offer', async () => {
			postImpl = () => ocsFailure({ error: 'Offer cannot be retired' })
			const wrapper = mountView()
			await openOffer(wrapper)
			await click(wrapper, 'Retire')
			await wrapper.findAll('button').filter(b => b.text() === 'Retire').at(-1)!.trigger('click')
			await flushPromises()
			expect(dialogNames(wrapper)).toEqual(['PACK_50'])
			expect(wrapper.get('[role="alert"]').text()).toContain('cannot be retired')
		})
	})
})
