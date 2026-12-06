/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { describe, expect, it } from 'vitest'

import {
	describeChanges,
	describePricingRule,
	draftFromVersion,
	emptyDraft,
	formatMinor,
	pricingRuleJson,
	toPublishInput,
	validateDraft,
} from '../../views/OfferManagement/offerTerms'
import type { OfferVersionDto } from '../../store/offerAdmin'

const version = (rule: Record<string, unknown>): OfferVersionDto => ({
	id: 101, offerId: 7, version: 1, quantityModel: 'FLEXIBLE', minQuantity: 5, maxQuantity: 100, quantityStep: 5,
	unitAmount: 8000, currency: 'KES', pricingRule: rule, productUsesPerUnit: 1, baseAmount: null, discountAmount: null,
	publishedAt: '2026-12-01T00:00:00+00:00',
})

describe('offer terms helpers', () => {
	it('round-trips a percent rule through the editable draft', () => {
		const draft = draftFromVersion(version({ type: 'percent', percentBps: 1000 }))
		expect(draft.pricingType).toBe('percent')
		expect(JSON.parse(pricingRuleJson(draft))).toEqual({ type: 'percent', percentBps: 1000 })
	})

	it('keeps a tiered rule as editable JSON for the server to validate', () => {
		const rule = { type: 'tiered', strategy: 'GRADUATED', tiers: [{ minQty: 1, maxQty: null, percentBps: 500 }] }
		const draft = draftFromVersion(version(rule))
		expect(JSON.parse(pricingRuleJson(draft))).toEqual(rule)
	})

	it('builds the publish payload with the serialised rule', () => {
		const input = toPublishInput(draftFromVersion(version({ type: 'none' })))
		expect(input).toMatchObject({ quantityModel: 'FLEXIBLE', unitAmount: 8000, quantityStep: 5, pricingRule: '{"type":"none"}' })
	})

	it('only reports what differs from the live version', () => {
		const base = draftFromVersion(version({ type: 'none' }))
		expect(describeChanges({ ...base }, base)).toEqual([])
		expect(describeChanges({ ...base, unitAmount: 9000 }, base)).toEqual(['Unit price (minor units): 8000 → 9000'])
	})

	it('flags shape errors but leaves commercial rules to the server', () => {
		expect(Object.keys(validateDraft(emptyDraft()))).toEqual(['unitAmount'])
		const bad = { ...emptyDraft(), unitAmount: 1.5, minQuantity: 0, pricingType: 'percent' as const, percentBps: 20000 }
		expect(Object.keys(validateDraft(bad)).sort()).toEqual(['minQuantity', 'percentBps', 'unitAmount'])
		expect(validateDraft({ ...emptyDraft(), unitAmount: 1, pricingType: 'tiered', tiersJson: '{' }).tiersJson).toBeDefined()
	})

	it('formats minor units and summarises rules', () => {
		expect(formatMinor(8000, 'KES')).toBe('KES 80.00')
		expect(describePricingRule({ type: 'percent', percentBps: 1000 })).toBe('10.00% off')
		expect(describePricingRule({ type: 'none' })).toBe('No discount')
	})
})
