/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import axios from '@nextcloud/axios'
import { generateOcsUrl } from '@nextcloud/router'

import type { PaymentMethod } from './types'

/**
 * Quote client for POST /api/v1/payment/quote.
 *
 * The backend is the only pricing authority. The frontend never multiplies
 * or discounts anything: it renders the `*Formatted` strings it is given and
 * echoes the opaque `quoteToken` back at /payment/start for Offer purchases.
 */

/** Route-independent price resolved by the pricing engine. */
export interface QuotePricing {
	offerId: number | null
	offerVersionId: number | null
	offerCode: string | null
	offerVersion: number | null
	offerType: string | null
	productCode: string
	quantity: number
	unitAmount: number
	baseAmount: number
	discountAmount: number
	finalAmount: number
	currency: string
	unitAmountFormatted: string
	baseAmountFormatted: string
	discountAmountFormatted: string
	finalAmountFormatted: string
	savingsAmount: number
	savingsFormatted: string | null
	resolvedBenefitUses: number
	resolvedAt: string
}

/** Route-enriched amount; null until a payment method (and phone) is known. */
export interface QuoteRoute {
	pricing: QuotePricing
	provider: string | null
	capability: string | null
	displayCurrency: string | null
	displayAmount: number | null
	displayAmountFormatted: string | null
	fxRate: string | number | null
	fxRateSource: string | null
	fxRateLockedAt: string | null
	providerNormalisedAmount: number | null
}

/** Purchasing constraints of a persisted Offer; null for a legacy product. */
export interface QuoteOfferTerms {
	id: number
	code: string
	quantityModel: string
	minQuantity: number | null
	maxQuantity: number | null
	quantityStep: number | null
}

export interface QuoteResponse {
	pricing: QuotePricing
	quote: QuoteRoute | null
	/** Present only for Offer quotes. Legacy purchases are token-free. */
	quoteToken: string | null
	/** Unix seconds. */
	quoteExpiresAt: number | null
	offer: QuoteOfferTerms | null
}

/**
 * What is being priced. Offer identity (offerId/offerCode) selects the Offer
 * flow; productCode alone selects the legacy flow. Never send both.
 */
export interface QuoteIntent {
	productCode?: string
	offerId?: number
	offerCode?: string
	quantity?: number
	paymentMethod?: PaymentMethod
	phoneNumber?: string
}

export type QuoteErrorCode =
	| 'QUOTE_EXPIRED'
	| 'QUOTE_CHANGED'
	| 'INVALID_PURCHASE_INTENT'
	| 'INVALID_QUANTITY'
	| 'OFFER_NOT_FOUND'
	| 'OFFER_UNAVAILABLE'
	| 'UNKNOWN'

export class QuoteError extends Error {
	constructor(
		public readonly code: QuoteErrorCode,
		message: string,
		public readonly status: number | null = null,
	) {
		super(message)
		this.name = 'QuoteError'
	}

	/** The customer must see a fresh quote before paying. */
	get requiresRequote(): boolean {
		return this.code === 'QUOTE_EXPIRED' || this.code === 'QUOTE_CHANGED'
	}
}

/**
 * The Offer a purchase was configured to use does not exist or cannot be sold
 * right now. This is an administrator problem, not something the customer can
 * fix, and nothing else is charged in its place.
 */
export function isOfferConfigurationError(err: unknown): boolean {
	const code = (err instanceof QuoteError ? err : null)?.code
	return code === 'OFFER_NOT_FOUND' || code === 'OFFER_UNAVAILABLE'
}

export const OFFER_CONFIGURATION_MESSAGE = 'Credit purchases are unavailable because the pricing configuration needs attention. Please contact your administrator.'

const KNOWN_CODES: ReadonlySet<string> = new Set([
	'QUOTE_EXPIRED',
	'QUOTE_CHANGED',
	'INVALID_PURCHASE_INTENT',
	'INVALID_QUANTITY',
	'OFFER_NOT_FOUND',
	'OFFER_UNAVAILABLE',
])

/**
 * Normalise any thrown value from a payment call into a QuoteError when the
 * backend answered with a quote code; returns null for everything else
 * (network failures, unrelated errors).
 */
export function toQuoteError(err: unknown): QuoteError | null {
	if (err instanceof QuoteError) {
		return err
	}
	const response = (err as { response?: { status?: number, data?: any } })?.response
	const body = response?.data?.ocs?.data ?? response?.data
	const code = body?.code
	if (typeof code !== 'string' || !KNOWN_CODES.has(code)) {
		return null
	}
	return new QuoteError(
		code as QuoteErrorCode,
		typeof body?.error === 'string' ? body.error : 'Quote failed',
		response?.status ?? null,
	)
}

export async function requestQuote(
	intent: QuoteIntent,
	options: { signal?: AbortSignal } = {},
): Promise<QuoteResponse> {
	try {
		const { data } = await axios.post(
			generateOcsUrl('/apps/libresign/api/v1/payment/quote'),
			intent,
			{ timeout: 15000, signal: options.signal },
		)
		const res = data?.ocs?.data
		if (!res?.success || !res?.pricing) {
			throw new QuoteError('UNKNOWN', res?.error ?? 'Invalid quote response')
		}
		return res as QuoteResponse
	} catch (err) {
		throw toQuoteError(err) ?? err
	}
}
