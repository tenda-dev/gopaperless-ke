/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest'
import { effectScope, nextTick, ref } from 'vue'

import { QuoteError, type QuoteIntent, type QuoteResponse } from '@/payment/quote'
import { useQuote } from '@/payment/useQuote'

function response(quantity: number, extra: Partial<QuoteResponse> = {}): QuoteResponse {
	return {
		pricing: { quantity, finalAmount: quantity * 100, finalAmountFormatted: `KES ${quantity}.00` } as any,
		quote: null,
		quoteToken: null,
		quoteExpiresAt: null,
		offer: null,
		...extra,
	}
}

function setup(fetchQuote: any, debounceMs = 250) {
	const quantity = ref(1)
	const method = ref<'mobile' | 'card' | undefined>(undefined)
	const scope = effectScope()
	const q = scope.run(() => useQuote({
		intent: (): QuoteIntent | null => (quantity.value > 0
			? { productCode: 'SIGN_DOCUMENT', quantity: quantity.value, paymentMethod: method.value as any }
			: null),
		debounceMs,
		fetchQuote,
	}))!
	return { q, quantity, method, scope }
}

describe('useQuote', () => {
	beforeEach(() => vi.useFakeTimers())
	afterEach(() => vi.useRealTimers())

	it('quotes once after a burst of quantity changes', async () => {
		const fetchQuote = vi.fn(async (i: QuoteIntent) => response(i.quantity!))
		const { q, quantity } = setup(fetchQuote)
		await vi.advanceTimersByTimeAsync(250)
		expect(fetchQuote).toHaveBeenCalledTimes(1)

		quantity.value = 2
		await nextTick()
		quantity.value = 3
		await nextTick()
		quantity.value = 4
		await nextTick()
		await vi.advanceTimersByTimeAsync(250)

		expect(fetchQuote).toHaveBeenCalledTimes(2)
		expect(q.pricing.value?.quantity).toBe(4)
		expect(q.isCurrent.value).toBe(true)
	})

	it('never lets a slow earlier response overwrite a newer quote', async () => {
		const resolvers: Record<number, (r: QuoteResponse) => void> = {}
		const fetchQuote = vi.fn((i: QuoteIntent) => new Promise<QuoteResponse>((res) => { resolvers[i.quantity!] = res }))
		const { q, quantity } = setup(fetchQuote, 0)
		await nextTick()
		quantity.value = 5
		await nextTick()

		resolvers[5](response(5))
		await vi.advanceTimersByTimeAsync(0)
		resolvers[1](response(1))
		await vi.advanceTimersByTimeAsync(0)

		expect(q.pricing.value?.quantity).toBe(5)
	})

	it('keeps the previous quote visible but not current while re-quoting', async () => {
		const fetchQuote = vi.fn(async (i: QuoteIntent) => response(i.quantity!))
		const { q, quantity } = setup(fetchQuote)
		await vi.advanceTimersByTimeAsync(250)
		quantity.value = 7
		await nextTick()

		expect(q.pricing.value?.quantity).toBe(1)
		expect(q.isLoading.value).toBe(true)
		expect(q.isCurrent.value).toBe(false)
	})

	it('surfaces a requote-demanding error and refresh() retries immediately', async () => {
		const fetchQuote = vi.fn()
			.mockRejectedValueOnce(new QuoteError('QUOTE_CHANGED', 'changed', 409))
			.mockResolvedValueOnce(response(1))
		const { q } = setup(fetchQuote)
		await vi.advanceTimersByTimeAsync(250)
		expect(q.status.value).toBe('error')
		expect((q.error.value as QuoteError).requiresRequote).toBe(true)

		q.refresh()
		await vi.advanceTimersByTimeAsync(0)
		expect(q.status.value).toBe('ready')
		expect(q.error.value).toBeNull()
	})

	it('clears and requests nothing for a null intent', async () => {
		const fetchQuote = vi.fn(async (i: QuoteIntent) => response(i.quantity!))
		const { q, quantity } = setup(fetchQuote)
		await vi.advanceTimersByTimeAsync(250)
		quantity.value = 0
		await nextTick()
		await vi.advanceTimersByTimeAsync(250)

		expect(fetchQuote).toHaveBeenCalledTimes(1)
		expect(q.quote.value).toBeNull()
		expect(q.status.value).toBe('idle')
	})

	it('reports expiry from the token deadline without calling the server', async () => {
		const now = Math.floor(Date.now() / 1000)
		const fetchQuote = vi.fn(async () => response(1, { quoteToken: 't', quoteExpiresAt: now + 5 }))
		const { q } = setup(fetchQuote)
		await vi.advanceTimersByTimeAsync(250)
		expect(q.isExpired.value).toBe(false)
		expect(q.quoteToken.value).toBe('t')

		await vi.advanceTimersByTimeAsync(6000)
		expect(q.isExpired.value).toBe(true)
		expect(fetchQuote).toHaveBeenCalledTimes(1)
	})
})
