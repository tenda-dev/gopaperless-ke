/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import type { OfferVersionDto, PublishInput, QuantityModel } from '@/store/offerAdmin'

export type PricingType = 'none' | 'flat' | 'percent' | 'tiered'

/** The editable shape of a version's terms; numbers stay nullable while typing. */
export interface TermsDraft {
	quantityModel: QuantityModel
	minQuantity: number | null
	maxQuantity: number | null
	quantityStep: number | null
	unitAmount: number | null
	currency: string
	pricingType: PricingType
	flatAmount: number | null
	percentBps: number | null
	tiersJson: string
}

export function emptyDraft(): TermsDraft {
	return {
		quantityModel: 'FIXED',
		minQuantity: 1,
		maxQuantity: 1,
		quantityStep: 1,
		unitAmount: null,
		currency: 'KES',
		pricingType: 'none',
		flatAmount: null,
		percentBps: null,
		tiersJson: '',
	}
}

export function draftFromVersion(version: OfferVersionDto | null): TermsDraft {
	if (version === null) {
		return emptyDraft()
	}
	const rule = version.pricingRule as { type?: PricingType, flatAmount?: number, percentBps?: number }
	const type = (rule.type ?? 'none') as PricingType
	return {
		quantityModel: version.quantityModel,
		minQuantity: version.minQuantity,
		maxQuantity: version.maxQuantity,
		quantityStep: version.quantityStep,
		unitAmount: version.unitAmount,
		currency: version.currency,
		pricingType: type,
		flatAmount: rule.flatAmount ?? null,
		percentBps: rule.percentBps ?? null,
		// A tiered rule is edited as the JSON the backend validates; the server
		// stays the only parser of its arithmetic and strictness.
		tiersJson: type === 'tiered' ? JSON.stringify(version.pricingRule, null, 2) : '',
	}
}

/** Serialised pricing_rule exactly as the publication endpoint expects it. */
export function pricingRuleJson(draft: TermsDraft): string {
	switch (draft.pricingType) {
	case 'flat':
		return JSON.stringify({ type: 'flat', flatAmount: draft.flatAmount })
	case 'percent':
		return JSON.stringify({ type: 'percent', percentBps: draft.percentBps })
	case 'tiered':
		return draft.tiersJson.trim()
	default:
		return JSON.stringify({ type: 'none' })
	}
}

export function toPublishInput(draft: TermsDraft): PublishInput {
	return {
		quantityModel: draft.quantityModel,
		minQuantity: draft.minQuantity ?? 0,
		maxQuantity: draft.maxQuantity ?? 0,
		quantityStep: draft.quantityStep ?? 0,
		unitAmount: draft.unitAmount ?? 0,
		currency: draft.currency,
		pricingRule: pricingRuleJson(draft),
	}
}

/** Only the client-side shape errors; every commercial rule is the server's. */
export function validateDraft(draft: TermsDraft): Record<string, string> {
	const errors: Record<string, string> = {}
	const whole = (value: number | null) => value !== null && Number.isInteger(value)

	if (!whole(draft.unitAmount) || (draft.unitAmount as number) < 0) {
		errors.unitAmount = 'Enter a whole number of minor units.'
	}
	if (!whole(draft.minQuantity) || (draft.minQuantity as number) < 1) {
		errors.minQuantity = 'Minimum must be at least 1.'
	}
	if (!whole(draft.maxQuantity) || (draft.maxQuantity as number) < (draft.minQuantity ?? 1)) {
		errors.maxQuantity = 'Maximum cannot be below the minimum.'
	}
	if (!whole(draft.quantityStep) || (draft.quantityStep as number) < 1) {
		errors.quantityStep = 'Step must be at least 1.'
	}
	if (draft.pricingType === 'flat' && (!whole(draft.flatAmount) || (draft.flatAmount as number) < 0)) {
		errors.flatAmount = 'Enter a whole number of minor units.'
	}
	if (draft.pricingType === 'percent' && (!whole(draft.percentBps) || (draft.percentBps as number) < 0 || (draft.percentBps as number) > 10000)) {
		errors.percentBps = 'Enter basis points between 0 and 10000.'
	}
	if (draft.pricingType === 'tiered') {
		try {
			JSON.parse(draft.tiersJson)
		} catch {
			errors.tiersJson = 'Enter valid JSON.'
		}
	}
	return errors
}

/** Human summary of what differs from the live version, for the unsaved bar. */
export function describeChanges(draft: TermsDraft, base: TermsDraft): string[] {
	const changes: string[] = []
	const compare = (label: string, now: unknown, before: unknown) => {
		if (now !== before) {
			changes.push(`${label}: ${before ?? '—'} → ${now ?? '—'}`)
		}
	}
	compare('Quantity model', draft.quantityModel, base.quantityModel)
	compare('Minimum quantity', draft.minQuantity, base.minQuantity)
	compare('Maximum quantity', draft.maxQuantity, base.maxQuantity)
	compare('Quantity step', draft.quantityStep, base.quantityStep)
	compare('Unit price (minor units)', draft.unitAmount, base.unitAmount)
	compare('Currency', draft.currency, base.currency)
	compare('Pricing rule', draft.pricingType, base.pricingType)
	if (draft.pricingType === base.pricingType) {
		compare('Flat discount', draft.flatAmount, base.flatAmount)
		compare('Percent discount (bps)', draft.percentBps, base.percentBps)
		if (draft.pricingType === 'tiered' && draft.tiersJson.trim() !== base.tiersJson.trim()) {
			changes.push('Tiers edited')
		}
	}
	return changes
}

export function describePricingRule(rule: Record<string, unknown>): string {
	switch (rule.type) {
	case 'flat':
		return `Flat −${rule.flatAmount}`
	case 'percent':
		return `${(Number(rule.percentBps) / 100).toFixed(2)}% off`
	case 'tiered':
		return 'Tiered'
	default:
		return 'No discount'
	}
}

/** Minor units rendered as a major-unit amount with the currency code. */
export function formatMinor(amount: number, currency: string): string {
	return `${currency} ${(amount / 100).toLocaleString('en-KE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
}
