/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

/**
 * Canonical Campaign identities. A canonical Campaign's purpose is derived
 * from its immutable code, never stored. These mirror
 * `OCA\Libresign\Enum\Campaign\CanonicalCampaign`; the management screen
 * takes the list of creatable types from the backend catalogue, so these
 * constants exist for comparisons and tests, not for building the dropdown.
 */
export const INVITE_USER_CAMPAIGN = 'INVITE_USER_CAMPAIGN'
export const FEATURED_OFFERS_CAMPAIGN = 'FEATURED_OFFERS_CAMPAIGN'

export type CanonicalCampaignCode =
	| typeof INVITE_USER_CAMPAIGN
	| typeof FEATURED_OFFERS_CAMPAIGN

/** Every canonical Campaign, in display order. */
export const CANONICAL_CAMPAIGN_CODES: readonly CanonicalCampaignCode[] = [
	INVITE_USER_CAMPAIGN,
	FEATURED_OFFERS_CAMPAIGN,
]

export type CampaignPurpose = 'REFERRAL' | 'MERCHANDISING' | 'CUSTOM'

export function isCanonicalCampaignCode(value: unknown): value is CanonicalCampaignCode {
	return typeof value === 'string' && (CANONICAL_CAMPAIGN_CODES as readonly string[]).includes(value)
}
