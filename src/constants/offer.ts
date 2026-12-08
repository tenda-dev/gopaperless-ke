/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Canonical Offer identities for the signing Product (`SIGN_DOCUMENT`).
 *
 * These are identities only. Their prices, tiers and validity live in the
 * published OfferVersion and are resolved by the backend, which is the sole
 * pricing authority. Which of them customers are sold is the administrator's
 * `credit_purchase_offer_code` setting; there is no default-Offer mechanism
 * beyond that single setting.
 */
export const STANDARD_SIGN_OFFER_CODE = 'SIGN_DOCUMENT_STANDARD'
export const DISCOUNTED_SIGN_OFFER_CODE = 'SIGN_DOCUMENT_DISCOUNTED'

export type OfferCode =
	| typeof STANDARD_SIGN_OFFER_CODE
	| typeof DISCOUNTED_SIGN_OFFER_CODE

/** Every canonical signing Offer, in display order. */
export const CANONICAL_SIGN_OFFER_CODES: readonly OfferCode[] = [
	STANDARD_SIGN_OFFER_CODE,
	DISCOUNTED_SIGN_OFFER_CODE,
]

export function isCanonicalOfferCode(value: unknown): value is OfferCode {
	return typeof value === 'string' && (CANONICAL_SIGN_OFFER_CODES as readonly string[]).includes(value)
}
