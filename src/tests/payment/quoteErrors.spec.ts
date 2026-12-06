/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { describe, expect, it, vi } from 'vitest'

let impl: () => Promise<unknown> = async () => undefined
vi.mock('@nextcloud/axios', () => ({ default: { post: () => impl() } }))
vi.mock('@nextcloud/router', () => ({ generateOcsUrl: (p: string) => `/ocs${p}` }))

import { QuoteError, requestQuote } from '@/payment/quote'

async function caught(fn: () => Promise<unknown>): Promise<unknown> {
	try {
		await fn()
	} catch (e) {
		return e
	}
	return undefined
}

describe('requestQuote error mapping', () => {

	it('maps a backend quote code to a QuoteError', async () => {
		impl = async () => { throw { response: { status: 409, data: { ocs: { data: { code: 'OFFER_UNAVAILABLE', error: 'Offer unavailable' } } } } } }
		const err = await caught(() => requestQuote({ offerCode: 'X' }))
		expect(err).toBeInstanceOf(QuoteError)
		expect(err).toMatchObject({ code: 'OFFER_UNAVAILABLE', status: 409, requiresRequote: false })
	})

	it('passes network errors through untouched', async () => {
		const net = new Error('Network Error')
		impl = async () => { throw net }
		expect(await caught(() => requestQuote({ productCode: 'X' }))).toBe(net)
	})
})
