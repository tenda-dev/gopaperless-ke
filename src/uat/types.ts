/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// Working ownership split (Part 4 of the audit reconciliation). Contacts are
// deliberately unconfirmed; `shared` is for journeys/features that genuinely
// cross Bruno's and Nelson's areas; `unconfirmed` is for owners not yet set.
export type OwnerId = 'bruno' | 'nelson' | 'shared' | 'unconfirmed'
export type TeamId = 'core-ux-billing' | 'sso-signing'
export type FeatureId = `F-${number}`
export type JourneyId = `J-${number}`

/** ready = owner-reviewed; draft = has steps, unverified; planned = no executable content. */
export type JourneyStatus = 'ready' | 'draft' | 'planned'

export const CATEGORIES = [
	'Signing',
	'Documents',
	'Payments & Credits',
	'Accounts & Access',
	'Public',
	'Security & Recovery',
] as const
export type Category = typeof CATEGORIES[number]

/** Values of the Status dropdown in the exported workbook. */
export const TEST_STATUSES = ['Not Started', 'Pass', 'Fail', 'Blocked', 'Out of Scope'] as const
export type TestStatus = typeof TEST_STATUSES[number]

export interface Owner {
	id: OwnerId
	team: string
	contact: string
}

/**
 * A team is the primary owner of features (Team -> Features -> Journeys).
 * Membership is informational metadata only: no leads, roles or permissions.
 * Slugs are explicit and stable (shareable URLs), never derived at runtime.
 */
export interface Team {
	id: TeamId
	slug: string
	name: string
	/** Compact label for tight UI (segmented team filter). Not a replacement for name. */
	shortName: string
	description: string
	responsibilities: string[]
	members: string[]
}

/**
 * Concise on purpose: traceability and ownership. Testing guidance belongs in
 * journeys, never here. `status` is a short code-reality note from the audit
 * (e.g. "Implemented, gated", "Future", "Unresolved") — not operational proof.
 */
export interface Feature {
	id: FeatureId
	name: string
	description: string
	category: Category
	/** Primary owner: the team responsible for the feature. */
	teamId: TeamId
	/** A second team the feature genuinely spans (e.g. shared ownership). Appears under both teams. */
	sharedTeamId?: TeamId
	/** Individual contributor, kept for the checklist's Feature Owner column and back-compat. */
	ownerId: OwnerId
	status?: string
}

export interface AssetRef {
	src: string
	alt: string
	caption?: string
}

/**
 * Optional and ordered. Text notes and links are also written into the step's
 * workbook cells (see lib/checklist.ts); screenshots are on-screen only.
 */
export type StepExtra =
	| { kind: 'screenshot', asset: AssetRef }
	| { kind: 'tip', text: string }
	| { kind: 'warning', text: string }
	| { kind: 'link', label: string, href: string }
	| { kind: 'checkpoint', text: string }
	| { kind: 'troubleshooting', text: string }

export interface Step {
	/** Stable, assigned once and never renumbered. The Test ID is derived from it. */
	id: string
	title: string
	featureId?: FeatureId
	instruction: string
	expected: string
	extras?: StepExtra[]
}

export interface Scenario {
	id: string
	name: string
	summary: string
	steps: Step[]
}

export interface Journey {
	id: JourneyId
	/** Explicit, stable slug for shareable journey URLs. */
	slug: string
	name: string
	category: Category
	status: JourneyStatus
	difficulty: 'easy' | 'medium' | 'advanced'
	duration: string
	recommended?: boolean
	/**
	 * Catalogue tier. 'core' marks one of the four foundational customer
	 * journeys shown first, above the supporting and specialized journeys.
	 * Absent means a supporting journey.
	 */
	tier?: 'core'
	/** Order within the Core Customer Journeys section (1-based). */
	coreOrder?: number
	purpose: string
	scope: string
	exclusions?: string
	prerequisites: string[]
	preparation: string[]
	testData?: string[]
	scenarios: Scenario[]
	/** Extra coverage references. The effective set is derived from the steps plus these. */
	featureIds?: FeatureId[]
	/**
	 * Why a non-Ready journey is not executable (runtime-unverified,
	 * deployment-unverified, future, unresolved, …). Preserves the reason the
	 * status alone cannot carry. Never implies readiness.
	 */
	readinessNote?: string
}
