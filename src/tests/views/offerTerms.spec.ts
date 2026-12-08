/*
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import { describe, expect, it } from 'vitest'

import {
	describeChanges,
	describePricingRule,
	describeTiers,
	describeValidity,
	draftFromVersion,
	emptyDraft,
	formatMinor,
	pricingRuleJson,
	productLabel,
	strategyLabel,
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
	describe('explicit tier strategy', () => {
		const tiers = [{ minQty: 1, maxQty: 10, percentBps: 0 }, { minQty: 11, maxQty: null, percentBps: 500 }]
		const tiered = (draft = emptyDraft()) => ({ ...draft, unitAmount: 100, pricingType: 'tiered' as const, tiersJson: JSON.stringify(tiers) })

		it('never defaults: a new tiered draft has no strategy and cannot be published', () => {
			const draft = tiered()
			expect(draft.strategy).toBe('')
			expect(validateDraft(draft).strategy).toBeDefined()
		})

		it.each(['WHOLE_ORDER', 'GRADUATED'] as const)('writes the chosen %s strategy into the published rule', (strategy) => {
			const draft = { ...tiered(), strategy }
			expect(validateDraft(draft)).toEqual({})
			expect(JSON.parse(pricingRuleJson(draft))).toEqual({ type: 'tiered', strategy, tiers })
		})

		it('a historical version without a strategy opens unchosen, not as GRADUATED', () => {
			const draft = draftFromVersion(version({ type: 'tiered', tiers }))
			expect(draft.strategy).toBe('')
			expect(validateDraft({ ...draft, unitAmount: 1 }).strategy).toBeDefined()
		})

		it('keeps the recorded strategy when revising', () => {
			expect(draftFromVersion(version({ type: 'tiered', strategy: 'WHOLE_ORDER', tiers })).strategy).toBe('WHOLE_ORDER')
		})

		it('asks for the tiers as a non-empty array, not a whole rule', () => {
			const draft = { ...tiered(), strategy: 'WHOLE_ORDER' as const }
			expect(validateDraft({ ...draft, tiersJson: '{"type":"tiered","tiers":[]}' }).tiersJson).toBeDefined()
			expect(validateDraft({ ...draft, tiersJson: '[]' }).tiersJson).toBeDefined()
			expect(validateDraft({ ...draft, tiersJson: '{' }).tiersJson).toBeDefined()
		})

		it('reports a strategy change', () => {
			const base = draftFromVersion(version({ type: 'tiered', strategy: 'GRADUATED', tiers }))
			expect(describeChanges({ ...base, strategy: 'WHOLE_ORDER' }, base)).toEqual(['Tier strategy: Graduated → Whole order'])
		})

		it('summarises the rule with its strategy and tier count', () => {
			expect(describePricingRule({ type: 'tiered', strategy: 'WHOLE_ORDER', tiers })).toBe('Tiered · Whole order · 2 tiers')
			expect(describePricingRule({ type: 'tiered', tiers })).toBe('Tiered · Not recorded · 2 tiers')
			expect(strategyLabel(undefined)).toBe('Not recorded')
		})

		it('lists published tiers for display without pricing anything', () => {
			expect(describeTiers({ type: 'tiered', strategy: 'WHOLE_ORDER', tiers }, 'KES')).toEqual([
				{ range: '1–10', rate: '0.00% off' },
				{ range: '11+', rate: '5.00% off' },
			])
			expect(describeTiers({ type: 'none' }, 'KES')).toEqual([])
		})
	})

	it('describes validity and products for administrators', () => {
		expect(describeValidity(null, null)).toBe('No dates set')
		expect(describeValidity('2026-12-01T00:00:00+00:00', null)).toBe('From 2026-12-01')
		expect(describeValidity(null, '2026-12-31T00:00:00+00:00')).toBe('Until 2026-12-31')
		expect(describeValidity('2026-12-01T00:00:00+00:00', '2026-12-31T00:00:00+00:00')).toBe('2026-12-01 → 2026-12-31')
		expect(productLabel('SIGN_DOCUMENT')).toBe('Document signing')
		expect(productLabel('SOMETHING_ELSE')).toBe('SOMETHING_ELSE')
	})
})
