/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'
import { computed, ref } from 'vue'
import { flushPromises, mount } from '@vue/test-utils'

const fetchQuote = vi.fn()
vi.mock('@/payment/quote', async (orig) => ({
	...(await orig<typeof import('@/payment/quote')>()),
	requestQuote: (...a: unknown[]) => fetchQuote(...a),
}))

import { QuoteError } from '@/payment/quote'
import CreditQuantitySelector from '@/components/Payments/CreditQuantitySelector.vue'

function pricing() {
	return {
		loadingProduct: ref(false),
		error: ref(null),
		product: ref({ id: 1, code: 'SIGN_DOCUMENT', amount: 10000, currency: 'KES', uses: 1 }),
		unitPrice: computed(() => 10000),
		currency: computed(() => 'KES'),
		uses: computed(() => 1),
		isReady: computed(() => true),
		reload: vi.fn(),
	} as any
}

function quoted(quantity: number, offer: any = null) {
	return {
		pricing: {
			quantity,
			// Deliberately NOT unitAmount*quantity: proves the UI shows the backend figure.
			finalAmount: 12345,
			finalAmountFormatted: 'KES 123.45',
			savingsAmount: 0,
			savingsFormatted: null,
		},
		quote: null,
		quoteToken: null,
		quoteExpiresAt: null,
		offer,
	}
}

function mountSelector(props: Record<string, unknown> = {}) {
	return mount(CreditQuantitySelector, {
		props: { pricing: pricing(), minQuantity: 1, maxQuantity: 50, initialQuantity: 3, ...props },
		global: { stubs: { NcIconSvgWrapper: true } },
	})
}

describe('CreditQuantitySelector (backend quote)', () => {
	beforeEach(() => {
		vi.useFakeTimers()
		fetchQuote.mockReset()
	})

	it('renders the backend total, not unitPrice * quantity', async () => {
		fetchQuote.mockImplementation(async (i: any) => quoted(i.quantity))
		const w = mountSelector()
		await vi.advanceTimersByTimeAsync(300)
		await flushPromises()
		expect(w.text()).toContain('KES 123.45')
		expect(fetchQuote).toHaveBeenCalledWith(expect.objectContaining({ productCode: 'SIGN_DOCUMENT', quantity: 3 }), expect.anything())
	})

	it('blocks Continue until a quote answers the selected quantity, then emits it', async () => {
		fetchQuote.mockImplementation(async (i: any) => quoted(i.quantity))
		const w = mountSelector()
		const cta = () => w.find('.credits-modal__cta')
		expect(cta().attributes('disabled')).toBeDefined()

		await vi.advanceTimersByTimeAsync(300)
		await flushPromises()
		expect(cta().attributes('disabled')).toBeUndefined()

		await cta().trigger('click')
		const [payload] = w.emitted('selected')![0] as any[]
		expect(payload.quantity).toBe(3)
		expect(payload.quote.pricing.finalAmountFormatted).toBe('KES 123.45')
	})

	it('hides the quantity control for a FIXED offer', async () => {
		fetchQuote.mockImplementation(async (i: any) => quoted(i.quantity, { id: 1, code: 'P', quantityModel: 'FIXED', minQuantity: 5, maxQuantity: 5, quantityStep: 1 }))
		const w = mountSelector()
		await vi.advanceTimersByTimeAsync(300)
		await flushPromises()
		expect(w.find('.credits-modal__slider').exists()).toBe(false)
	})

	it('shows the slider for legacy quotes (no offer block)', async () => {
		fetchQuote.mockImplementation(async (i: any) => quoted(i.quantity))
		const w = mountSelector()
		await vi.advanceTimersByTimeAsync(300)
		await flushPromises()
		expect(w.find('.credits-modal__slider').exists()).toBe(true)
	})

	it('quotes an explicit Offer by code and never sends the product with it', async () => {
		fetchQuote.mockImplementation(async (i: any) => quoted(i.quantity))
		mountSelector({ offerCode: 'SIGN_DOCUMENT_DISCOUNTED' })
		await vi.advanceTimersByTimeAsync(300)
		await flushPromises()
		const intent = fetchQuote.mock.calls[0][0]
		expect(intent).toMatchObject({ offerCode: 'SIGN_DOCUMENT_DISCOUNTED', quantity: 3 })
		expect(intent).not.toHaveProperty('productCode')
	})

	it.each(['OFFER_NOT_FOUND', 'OFFER_UNAVAILABLE'] as const)(
		'reports a configuration problem, not a retryable price error, when the Offer is %s',
		async (code) => {
			fetchQuote.mockRejectedValue(new QuoteError(code, 'This offer is not available', 409))
			const w = mountSelector({ offerCode: 'SIGN_DOCUMENT_DISCOUNTED' })
			await vi.advanceTimersByTimeAsync(300)
			await flushPromises()
			const alert = w.get('[role="alert"]')
			expect(alert.text()).toContain('pricing configuration needs attention')
			expect(alert.find('button').exists()).toBe(false)
			// Nothing else was quoted in its place.
			expect(fetchQuote).toHaveBeenCalledTimes(1)
		},
	)

	it('keeps the retry for ordinary quote failures', async () => {
		fetchQuote.mockRejectedValue(new QuoteError('INVALID_QUANTITY', 'Bad quantity', 422))
		const w = mountSelector({ offerCode: 'SIGN_DOCUMENT_STANDARD' })
		await vi.advanceTimersByTimeAsync(300)
		await flushPromises()
		expect(w.find('[role="alert"] button').exists()).toBe(true)
	})
})
