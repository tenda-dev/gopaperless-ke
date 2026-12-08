/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { describe, expect, it } from 'vitest'

import { resolveConfiguredCreditOffer } from '@/payment/useConfiguredCreditOffer'

describe('resolveConfiguredCreditOffer', () => {
	it('uses the Product path whenever Offer pricing is not authoritative, whatever is stored', () => {
		for (const code of ['SIGN_DOCUMENT_STANDARD', 'SIGN_DOCUMENT_DISCOUNTED', '', 'junk']) {
			expect(resolveConfiguredCreditOffer(false, code)).toEqual({ mode: 'product' })
		}
	})

	it('uses the configured canonical Offer when authoritative', () => {
		expect(resolveConfiguredCreditOffer(true, 'SIGN_DOCUMENT_STANDARD')).toEqual({ mode: 'offer', offerCode: 'SIGN_DOCUMENT_STANDARD' })
		expect(resolveConfiguredCreditOffer(true, 'SIGN_DOCUMENT_DISCOUNTED')).toEqual({ mode: 'offer', offerCode: 'SIGN_DOCUMENT_DISCOUNTED' })
	})

	it('reports a non-canonical stored value instead of choosing a price for it', () => {
		expect(resolveConfiguredCreditOffer(true, '')).toEqual({ mode: 'misconfigured', offerCode: '' })
		expect(resolveConfiguredCreditOffer(true, 'PROMO_2026')).toEqual({ mode: 'misconfigured', offerCode: 'PROMO_2026' })
	})
})
