/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { describe, expect, it } from 'vitest'
import { ref } from 'vue'

import type { QuoteResponse } from '@/payment/quote'
import { usePaymentDisplay } from '@/payment/usePaymentDisplay'

function quote(extra: Partial<QuoteResponse> = {}): QuoteResponse {
	return {
		pricing: { currency: 'KES', finalAmount: 27000, finalAmountFormatted: 'KES 270.00' } as any,
		quote: null,
		quoteToken: null,
		quoteExpiresAt: null,
		offer: null,
		...extra,
	}
}

function display(q: QuoteResponse | null, ctx: any = null) {
	return usePaymentDisplay({
		quote: ref(q),
		mobilePaymentContext: ref(ctx),
		paymentPurpose: ref('credit_purchase') as any,
	})
}

describe('usePaymentDisplay', () => {
	it('renders nothing until the backend has quoted', () => {
		const d = display(null)
		expect(d.displayAmount.value).toBeNull()
		expect(d.paymentDisplayLabel.value).toBeNull()
	})

	it('shows the backend-formatted total verbatim (no local multiplication)', () => {
		const d = display(quote())
		expect(d.displayAmount.value).toEqual({ primary: 'KES 270.00', currency: 'KES', secondary: null, hasFx: false })
		expect(d.paymentDisplayLabel.value).toBe('KES 270.00')
	})

	it('shows the routed FX preview as primary and the source total as secondary', () => {
		const d = display(quote({ quote: { displayAmountFormatted: 'UGX 7,400', displayCurrency: 'UGX' } as any }))
		expect(d.displayAmount.value).toEqual({ primary: 'UGX 7,400', currency: 'UGX', secondary: 'KES 270.00', hasFx: true })
	})

	it('prefers the locked post-initiation amount over the preview', () => {
		const d = display(
			quote({ quote: { displayAmountFormatted: 'UGX 7,400', displayCurrency: 'UGX' } as any }),
			{ displayAmountFormatted: 'UGX 7,420', displayCurrency: 'UGX' },
		)
		expect(d.paymentDisplayLabel.value).toBe('UGX 7,420')
		expect(d.displayAmount.value?.secondary).toBe('KES 270.00')
	})
})
