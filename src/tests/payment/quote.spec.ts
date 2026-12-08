/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { beforeEach, describe, expect, it, vi } from 'vitest'

const post = vi.fn()
vi.mock('@nextcloud/axios', () => ({ default: { post: (...a: unknown[]) => post(...a) } }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (p: string) => `/ocs${p}` }))

import { requestQuote, toQuoteError } from '@/payment/quote'

const pricing = { productCode: 'SIGN_DOCUMENT', quantity: 3, finalAmount: 30000, finalAmountFormatted: 'KES 300.00' }

describe('requestQuote', () => {
	beforeEach(() => post.mockReset())

	it('posts the intent and unwraps the OCS payload', async () => {
		post.mockResolvedValue({ data: { ocs: { data: { success: true, pricing, quote: null, quoteToken: null, quoteExpiresAt: null, offer: null } } } })
		const res = await requestQuote({ productCode: 'SIGN_DOCUMENT', quantity: 3 })
		expect(post).toHaveBeenCalledWith('/ocs/apps/libresign/api/v1/payment/quote', { productCode: 'SIGN_DOCUMENT', quantity: 3 }, expect.objectContaining({ timeout: 15000 }))
		expect(res.pricing.finalAmountFormatted).toBe('KES 300.00')
		expect(res.quoteToken).toBeNull()
	})

	it('rejects an unsuccessful or empty payload', async () => {
		post.mockResolvedValue({ data: { ocs: { data: { success: false, error: 'nope' } } } })
		await expect(requestQuote({ productCode: 'X' })).rejects.toMatchObject({ code: 'UNKNOWN', message: 'nope' })
	})
})

describe('toQuoteError', () => {
	it.each([['QUOTE_EXPIRED', 410], ['QUOTE_CHANGED', 409]])('%s demands a re-quote', (code, status) => {
		const err = toQuoteError({ response: { status, data: { ocs: { data: { code, error: 'x' } } } } })
		expect(err?.requiresRequote).toBe(true)
		expect(err?.status).toBe(status)
	})

	it('ignores unrelated errors and unknown codes', () => {
		expect(toQuoteError(new Error('boom'))).toBeNull()
		expect(toQuoteError({ response: { status: 400, data: { ocs: { data: { code: 'SOMETHING_ELSE' } } } } })).toBeNull()
	})
})
