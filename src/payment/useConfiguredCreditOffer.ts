/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { loadState } from '@nextcloud/initial-state'

import { isCanonicalOfferCode, type OfferCode } from '@/constants/offer'

/**
 * How a credit purchase is priced for this instance.
 *
 * - `product`: Offer pricing is not authoritative, so the existing Product
 *   path runs unchanged.
 * - `offer`: Offer pricing is authoritative and the administrator's selection
 *   is a canonical Offer; the purchase is quoted and charged by that Offer.
 * - `misconfigured`: Offer pricing is authoritative but the stored selection
 *   is not usable. Nothing is substituted: no Product price, no other Offer.
 *
 * Which Offer is configured is read from server-provided initial state. The
 * backend remains the pricing authority and still validates every quote and
 * payment; this only decides what the customer's flow asks it to price.
 */
export type ConfiguredCreditOffer =
	| { mode: 'product' }
	| { mode: 'offer', offerCode: OfferCode }
	| { mode: 'misconfigured', offerCode: string }

export function resolveConfiguredCreditOffer(authoritative: boolean, configuredCode: string): ConfiguredCreditOffer {
	if (!authoritative) {
		return { mode: 'product' }
	}
	return isCanonicalOfferCode(configuredCode)
		? { mode: 'offer', offerCode: configuredCode }
		: { mode: 'misconfigured', offerCode: configuredCode }
}

export function useConfiguredCreditOffer(): ConfiguredCreditOffer {
	return resolveConfiguredCreditOffer(
		loadState<boolean>('libresign', 'pricing_engine_authoritative', false),
		loadState<string>('libresign', 'credit_purchase_offer_code', ''),
	)
}
