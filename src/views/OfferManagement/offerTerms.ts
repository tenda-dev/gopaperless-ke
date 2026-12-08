/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */
import type { OfferVersionDto, PublishInput, QuantityModel } from '@/store/offerAdmin'

export type PricingType = 'none' | 'flat' | 'percent' | 'tiered'
export type TierStrategy = 'GRADUATED' | 'WHOLE_ORDER'

/** Human labels for the products an Offer can sell. Unknown codes show as they are. */
const PRODUCT_LABELS: Record<string, string> = {
	SIGN_DOCUMENT: 'Document signing',
	CERTIFICATE_ACCESS: 'Certificate access',
}

export function productLabel(code: string): string {
	return PRODUCT_LABELS[code] ?? code
}

/**
 * What each strategy means, in words only. The arithmetic itself belongs to the
 * server's PricingRule; this never computes a price.
 */
export const STRATEGY_HELP: Record<TierStrategy, string> = {
	WHOLE_ORDER: 'Whole order: the rate of the tier the quantity falls in applies to every unit (volume pricing).',
	GRADUATED: 'Graduated: each tier’s rate applies only to the units inside that tier.',
}

export function strategyLabel(strategy: unknown): string {
	switch (strategy) {
	case 'WHOLE_ORDER':
		return 'Whole order'
	case 'GRADUATED':
		return 'Graduated'
	default:
		return 'Not recorded'
	}
}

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
	/** Empty until the author chooses: a tiered rule is never published under an implied strategy. */
	strategy: TierStrategy | ''
	/** The tiers only, as a JSON array; the strategy is its own explicit field. */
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
		strategy: '',
		tiersJson: '',
	}
}

export function draftFromVersion(version: OfferVersionDto | null): TermsDraft {
	if (version === null) {
		return emptyDraft()
	}
	const rule = version.pricingRule as { type?: PricingType, flatAmount?: number, percentBps?: number, strategy?: string, tiers?: unknown }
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
		// A historical version that never recorded a strategy starts unchosen, so
		// revising it forces an explicit decision instead of inheriting a guess.
		strategy: type === 'tiered' && (rule.strategy === 'GRADUATED' || rule.strategy === 'WHOLE_ORDER') ? rule.strategy : '',
		// The tiers are edited as the JSON the backend validates; the server stays
		// the only parser of their arithmetic and strictness.
		tiersJson: type === 'tiered' ? JSON.stringify(rule.tiers ?? [], null, 2) : '',
	}
}

/** Serialised pricing_rule exactly as the publication endpoint expects it. */
export function pricingRuleJson(draft: TermsDraft): string {
	switch (draft.pricingType) {
	case 'flat':
		return JSON.stringify({ type: 'flat', flatAmount: draft.flatAmount })
	case 'percent':
		return JSON.stringify({ type: 'percent', percentBps: draft.percentBps })
	case 'tiered': {
		// Always written with the strategy the author chose. An unparseable
		// tiers field is rejected by validateDraft before this is used.
		let tiers: unknown = []
		try {
			tiers = JSON.parse(draft.tiersJson)
		} catch {
			tiers = draft.tiersJson
		}
		return JSON.stringify({ type: 'tiered', strategy: draft.strategy || undefined, tiers })
	}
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
		if (draft.strategy !== 'GRADUATED' && draft.strategy !== 'WHOLE_ORDER') {
			errors.strategy = 'Choose how the tiers are applied.'
		}
		try {
			const tiers = JSON.parse(draft.tiersJson)
			if (!Array.isArray(tiers) || tiers.length === 0) {
				errors.tiersJson = 'Enter the tiers as a JSON array, for example [{"minQty":1,"maxQty":10,"percentBps":500}].'
			}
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
		if (draft.pricingType === 'tiered') {
			compare('Tier strategy', draft.strategy ? strategyLabel(draft.strategy) : '', base.strategy ? strategyLabel(base.strategy) : '')
			if (draft.tiersJson.trim() !== base.tiersJson.trim()) {
				changes.push('Tiers edited')
			}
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
	case 'tiered': {
		const count = Array.isArray(rule.tiers) ? rule.tiers.length : 0
		return `Tiered · ${strategyLabel(rule.strategy)} · ${count} ${count === 1 ? 'tier' : 'tiers'}`
	}
	default:
		return 'No discount'
	}
}

/** Minor units rendered as a major-unit amount with the currency code. */
export function formatMinor(amount: number, currency: string): string {
	return `${currency} ${(amount / 100).toLocaleString('en-KE', { minimumFractionDigits: 2, maximumFractionDigits: 2 })}`
}

/** The validity window as one line; an unset end is open-ended, not "never". */
export function describeValidity(startsAt: string | null, endsAt: string | null): string {
	const day = (value: string) => value.slice(0, 10)
	if (startsAt && endsAt) {
		return `${day(startsAt)} → ${day(endsAt)}`
	}
	if (startsAt) {
		return `From ${day(startsAt)}`
	}
	if (endsAt) {
		return `Until ${day(endsAt)}`
	}
	return 'No dates set'
}

export interface TierRow {
	range: string
	rate: string
}

/** Published tiers as display rows, formatted from the stored rule without pricing anything. */
export function describeTiers(rule: Record<string, unknown>, currency: string): TierRow[] {
	if (rule.type !== 'tiered' || !Array.isArray(rule.tiers)) {
		return []
	}
	return (rule.tiers as Array<{ minQty: number, maxQty: number | null, percentBps?: number | null, flatAmount?: number | null }>).map(tier => ({
		range: tier.maxQty === null ? `${tier.minQty}+` : tier.minQty === tier.maxQty ? String(tier.minQty) : `${tier.minQty}–${tier.maxQty}`,
		rate: tier.percentBps !== undefined && tier.percentBps !== null
			? `${(tier.percentBps / 100).toFixed(2)}% off`
			: `−${formatMinor(tier.flatAmount ?? 0, currency)}`,
	}))
}
