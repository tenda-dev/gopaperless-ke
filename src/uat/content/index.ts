/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Feature, FeatureId, Journey, Owner, Scenario, Step, Team, TeamId } from '../types'

import { features } from './features'
import { journeys } from './journeys'
import { owners } from './owners'
import { teams } from './teams'

export { features, journeys, owners, teams }

export function featureById(id: string): Feature | undefined {
	return features.find((feature) => feature.id === id)
}

export function journeyById(id: string): Journey | undefined {
	return journeys.find((journey) => journey.id === id)
}

/** The only place ownership is resolved: step -> feature -> owner. */
export function ownerForFeature(id: FeatureId): Owner | undefined {
	const ownerId = featureById(id)?.ownerId
	return owners.find((owner) => owner.id === ownerId)
}

export interface FlatStep {
	step: Step
	scenario: Scenario
}

/** One entry per step, in order. The runner and the workbook both use this. */
export function flattenSteps(journey: Journey): FlatStep[] {
	return journey.scenarios.flatMap((scenario) => scenario.steps.map((step) => ({ step, scenario })))
}

export function featuresForJourney(journey: Journey): Feature[] {
	const fromSteps = flattenSteps(journey).flatMap(({ step }) => step.featureId ? [step.featureId] : [])
	const ids: FeatureId[] = [...new Set([...fromSteps, ...(journey.featureIds ?? [])])]
	return ids.flatMap((id) => featureById(id) ?? [])
}

/** Derived, never stored. */
/**
 * The four foundational customer journeys, in canonical order
 * (Log in, Register, Send, Sign). Shown above the supporting journeys.
 */
export function coreJourneys(source: Journey[] = journeys): Journey[] {
	return source.filter((journey) => journey.tier === 'core')
		.slice().sort((a, b) => (a.coreOrder ?? 99) - (b.coreOrder ?? 99))
}

/** Every journey that is not a core customer journey. */
export function supportingJourneys(source: Journey[] = journeys): Journey[] {
	return source.filter((journey) => journey.tier !== 'core')
}

export function journeysForFeature(id: FeatureId, source: Journey[] = journeys): Journey[] {
	return source.filter((journey) => featuresForJourney(journey).some((feature) => feature.id === id))
}

// --- Teams (primary ownership): Team -> Features -> Journeys ---

export function teamById(id: string): Team | undefined {
	return teams.find((team) => team.id === id)
}

export function teamBySlug(slug: string): Team | undefined {
	return teams.find((team) => team.slug === slug)
}

/** The team that primarily owns a feature. */
export function teamForFeature(id: FeatureId): Team | undefined {
	const teamId = featureById(id)?.teamId
	return teams.find((team) => team.id === teamId)
}

export function featuresForTeam(id: TeamId): Feature[] {
	return features.filter((feature) => feature.teamId === id || feature.sharedTeamId === id)
}

/** Every team a feature belongs to: its primary team plus any shared team. */
export function teamsForFeature(id: FeatureId): Team[] {
	const feature = featureById(id)
	if (!feature) {
		return []
	}
	const ids = new Set<TeamId>([feature.teamId, ...(feature.sharedTeamId ? [feature.sharedTeamId] : [])])
	return teams.filter((team) => ids.has(team.id))
}

/** Teams involved in a journey, via the features it covers (may span teams). */
export function teamsForJourney(journey: Journey): Team[] {
	const ids = new Set<TeamId>()
	for (const feature of featuresForJourney(journey)) {
		ids.add(feature.teamId)
		if (feature.sharedTeamId) {
			ids.add(feature.sharedTeamId)
		}
	}
	return teams.filter((team) => ids.has(team.id))
}

/** Journeys that cover at least one feature owned by the team. */
export function journeysForTeam(id: TeamId, source: Journey[] = journeys): Journey[] {
	return source.filter((journey) => teamsForJourney(journey).some((team) => team.id === id))
}

// --- Journey slugs (shareable URLs) ---

export function journeyBySlug(slug: string): Journey | undefined {
	return journeys.find((journey) => journey.slug === slug)
}

/** Resolve a journey by its id (J-01) or its slug. Used by shareable routes. */
export function resolveJourney(idOrSlug: string): Journey | undefined {
	return journeyById(idOrSlug) ?? journeyBySlug(idOrSlug)
}
