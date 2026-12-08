/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { mount } from '@vue/test-utils'
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { computed, defineComponent, h, ref } from 'vue'

const state: Record<string, unknown> = {}
vi.mock('@nextcloud/initial-state', () => ({
	loadState: (_app: string, key: string, fallback: unknown) => (key in state ? state[key] : fallback),
}))
vi.mock('@nextcloud/l10n', () => globalThis.mockNextcloudL10n())
vi.mock('@/composables/useProductPricing', () => ({
	useProductPricing: () => ({
		loadingProduct: ref(false), error: ref(null), product: ref({ id: 1, code: 'SIGN_DOCUMENT', amount: 100, currency: 'KES', uses: 1 }),
		unitPrice: computed(() => 100), currency: computed(() => 'KES'), uses: computed(() => 1), isReady: computed(() => true), reload: vi.fn(),
	}),
}))
vi.mock('@/payment/usePaymentRecovery', () => ({
	usePaymentRecovery: () => ({ isChecking: ref(false), hasRecovery: ref(false), recoveryPayment: ref(null), checkRecovery: vi.fn(), resumeRecovery: vi.fn(), discardRecovery: vi.fn() }),
}))

import CreditPurchaseFlow from '@/components/Payments/CreditPurchaseFlow.vue'

const SelectorStub = defineComponent({
	props: ['offerCode'],
	emits: ['selected'],
	setup: (props) => () => h('div', { 'data-test': 'selector', 'data-offer': props.offerCode ?? '' }),
})
const StepStub = defineComponent({
	props: ['offerCode', 'productCode', 'quantity'],
	setup: (props) => () => h('div', { 'data-test': 'step', 'data-offer': props.offerCode ?? '', 'data-product': props.productCode }),
})

function mountFlow(props: Record<string, unknown> = {}) {
	return mount(CreditPurchaseFlow, {
		props: { productCode: 'SIGN_DOCUMENT', paymentPurpose: 'credit_purchase', allowQuantitySelection: true, presentation: {}, ...props } as never,
		global: {
			stubs: {
				NcDialog: { template: '<div><slot /></div>' },
				CreditQuantitySelector: SelectorStub,
				PaymentStep: StepStub,
				PaymentRecoveryCard: true,
			},
		},
	})
}

function configure(authoritative: boolean, code: string) {
	state.pricing_engine_authoritative = authoritative
	state.credit_purchase_offer_code = code
}

describe('CreditPurchaseFlow configured Offer', () => {
	beforeEach(() => {
		for (const key of Object.keys(state)) {
			delete state[key]
		}
	})

	it.each([
		['SIGN_DOCUMENT_STANDARD'],
		['SIGN_DOCUMENT_DISCOUNTED'],
	])('quotes the configured %s Offer and nothing else', (code) => {
		configure(true, code)
		const w = mountFlow()
		expect(w.get('[data-test="selector"]').attributes('data-offer')).toBe(code)
	})

	it('never shows customers an Offer picker', () => {
		configure(true, 'SIGN_DOCUMENT_DISCOUNTED')
		const w = mountFlow()
		expect(w.find('[data-test="offer-picker"]').exists()).toBe(false)
		expect(w.find('input[type="radio"]').exists()).toBe(false)
	})

	it('hands the configured Offer to the payment step when the quantity is preselected', () => {
		configure(true, 'SIGN_DOCUMENT_DISCOUNTED')
		const w = mountFlow({ allowQuantitySelection: false, quantity: 20 })
		const step = w.get('[data-test="step"]')
		expect(step.attributes('data-offer')).toBe('SIGN_DOCUMENT_DISCOUNTED')
		// The Product identity still travels for benefit fulfilment.
		expect(step.attributes('data-product')).toBe('SIGN_DOCUMENT')
	})

	it('keeps the existing Product path when Offer pricing is not authoritative', () => {
		configure(false, 'SIGN_DOCUMENT_DISCOUNTED')
		const w = mountFlow()
		expect(w.get('[data-test="selector"]').attributes('data-offer')).toBe('')
	})

	it('keeps the Product path when nothing is configured at all', () => {
		const w = mountFlow()
		expect(w.get('[data-test="selector"]').attributes('data-offer')).toBe('')
	})

	it.each([
		[''],
		['SOMETHING_ELSE'],
	])('fails safely instead of substituting a price when the stored Offer is %j', (code) => {
		configure(true, code)
		const w = mountFlow()
		expect(w.find('[data-test="pricing-misconfigured"]').exists()).toBe(true)
		expect(w.find('[data-test="selector"]').exists()).toBe(false)
		expect(w.find('[data-test="step"]').exists()).toBe(false)
	})

	it('also fails safely when the quantity is preselected', () => {
		configure(true, 'SOMETHING_ELSE')
		const w = mountFlow({ allowQuantitySelection: false, quantity: 5 })
		expect(w.find('[data-test="pricing-misconfigured"]').exists()).toBe(true)
		expect(w.find('[data-test="step"]').exists()).toBe(false)
	})

	it('does not apply Offer pricing to purchases that are not signing credits', () => {
		configure(true, 'SIGN_DOCUMENT_DISCOUNTED')
		const w = mountFlow({ productCode: 'CERTIFICATE_ACCESS' })
		expect(w.get('[data-test="selector"]').attributes('data-offer')).toBe('')
	})
})
