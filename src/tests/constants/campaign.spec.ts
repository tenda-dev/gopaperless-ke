/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { readFileSync } from 'node:fs'
import { resolve } from 'node:path'
import { describe, expect, it } from 'vitest'

import {
	CANONICAL_CAMPAIGN_CODES,
	FEATURED_OFFERS_CAMPAIGN,
	INVITE_USER_CAMPAIGN,
	isCanonicalCampaignCode,
} from '../../constants/campaign'

describe('canonical campaign constants', () => {
	it('lists both canonical codes in display order', () => {
		expect(CANONICAL_CAMPAIGN_CODES).toEqual([INVITE_USER_CAMPAIGN, FEATURED_OFFERS_CAMPAIGN])
	})

	it('recognises only the exact codes', () => {
		expect(isCanonicalCampaignCode('FEATURED_OFFERS_CAMPAIGN')).toBe(true)
		expect(isCanonicalCampaignCode('featured_offers_campaign')).toBe(false)
		expect(isCanonicalCampaignCode('LAUNCH')).toBe(false)
		expect(isCanonicalCampaignCode(null)).toBe(false)
	})

	it('matches the backend enum', () => {
		const php = readFileSync(resolve(__dirname, '../../../lib/Enum/Campaign/CanonicalCampaign.php'), 'utf8')
		const cases = [...php.matchAll(/^\s*case\s+([A-Z_]+)\s*=\s*'([A-Z_]+)'/gm)].map(m => m[2])
		expect(cases).toEqual([...CANONICAL_CAMPAIGN_CODES])
	})
})
