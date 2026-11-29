/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export type OwnerId = 'bruno' | 'nelson' | 'shared' | 'unconfirmed'
export type TeamId = 'core-ux-billing' | 'sso-signing'
export type FeatureId = `F-${number}`
export type JourneyId = `J-${number}`

/** ready = owner-reviewed; draft = unverified; planned = no executable content. */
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
	/** Compact label used in UI filters. */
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
	/** Primary team responsible for the feature. */
	teamId: TeamId
	/** Additional team responsible for shared feature ownership. */
	sharedTeamId?: TeamId
	/** Individual feature owner, used in the checklist's Feature Owner column. */
	ownerId: OwnerId
	status?: string
}

export interface AssetRef {
	src: string
	alt: string
	caption?: string
}

/**
 * Optional annotations associated with a step.
 * Their order is preserved when rendered.
 * Text annotations and links are included in workbook exports;
 * screenshots are displayed in the UAT Hub.
 */
export type StepExtra =
	| { kind: 'screenshot', asset: AssetRef }
	| { kind: 'tip', text: string }
	| { kind: 'warning', text: string }
	| { kind: 'link', label: string, href: string }
	| { kind: 'checkpoint', text: string }
	| { kind: 'troubleshooting', text: string }

export interface Step {
	/** Stable step identifier used to derive the Test ID. */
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
	/** Stable slug used in shareable journey URLs. */
	slug: string
	name: string
	category: Category
	status: JourneyStatus
	difficulty: 'easy' | 'medium' | 'advanced'
	duration: string
	recommended?: boolean
	/** Identifies a foundational customer journey displayed in the core section. */
	tier?: 'core'
	/** Position within the Core Customer Journeys section (1-based). */
	coreOrder?: number
	purpose: string
	scope: string
	exclusions?: string
	prerequisites: string[]
	preparation: string[]
	testData?: string[]
	scenarios: Scenario[]
	/** Additional feature references beyond those assigned to individual steps. */
	featureIds?: FeatureId[]
	/** Explains why a journey is not yet executable. */
	readinessNote?: string
}
