/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Category, Feature, Journey } from '../types'

import { featuresForJourney, ownerForFeature } from '../content'

export type CategoryFilter = Category | 'All'

/** Every word must appear somewhere, in any order. */
function matches(haystack: string, query: string): boolean {
	const text = haystack.toLowerCase()
	return query.toLowerCase().split(/\s+/).filter(Boolean).every((word) => text.includes(word))
}

export function filterJourneys(list: Journey[], query: string, category: CategoryFilter): Journey[] {
	return list.filter((journey) => (category === 'All' || journey.category === category)
		&& matches([journey.name, journey.purpose, ...featuresForJourney(journey).map((feature) => feature.name)].join(' '), query))
}

export function filterFeatures(list: Feature[], query: string, category: CategoryFilter): Feature[] {
	return list.filter((feature) => (category === 'All' || feature.category === category)
		&& matches([feature.name, feature.description, ownerForFeature(feature.id)?.team ?? ''].join(' '), query))
}
