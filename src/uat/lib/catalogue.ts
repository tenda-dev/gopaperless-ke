/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

// Presentation helpers over the Hub's content. They derive; they never decide
// readiness (see gating.ts) and never hold content of their own.

import type { Journey, JourneyStatus, OwnerId, Step } from '../types'

import { t } from '@nextcloud/l10n'

import { featuresForJourney, flattenSteps, journeys, owners } from '../content'

export const STATUS_MEANING: Record<JourneyStatus, string> = {
	ready: t('libresign', 'Owner-reviewed and available for guided testing and checklist downloads.'),
	draft: t('libresign', 'Content can be read, but it is not yet verified and should not be treated as ready for execution.'),
	planned: t('libresign', 'Only the scope or intention is currently defined.'),
}

export function countByStatus(list: Journey[] = journeys): Record<JourneyStatus, number> {
	const counts: Record<JourneyStatus, number> = { ready: 0, draft: 0, planned: 0 }
	for (const journey of list) {
		counts[journey.status]++
	}
	return counts
}

export const stepCount = (journey: Journey) => flattenSteps(journey).length

const SHORT_NAMES: Record<OwnerId, string> = {
	bruno: 'Bruno',
	nelson: 'Nelson',
	shared: t('libresign', 'Shared'),
	unconfirmed: t('libresign', 'Not yet confirmed'),
}

/** Splits the registry's "Name — remit" label for display. The values stay the registry's. */
export function ownerView(id: OwnerId) {
	const owner = owners.find((entry) => entry.id === id)!
	const [, remit = ''] = owner.team.split(' — ')
	return { id, name: SHORT_NAMES[id], remit, team: owner.team, contact: owner.contact }
}

export function journeyOwners(journey: Journey) {
	return [...new Set(featuresForJourney(journey).map((feature) => feature.ownerId))].map(ownerView)
}

/** Test data lines whose <TOKEN> appears anywhere in the step's text. */
export function testDataFor(journey: Journey, step: Step): string[] {
	const text = [step.instruction, step.expected, ...(step.extras ?? []).map((extra) => 'text' in extra ? extra.text : '')].join(' ')
	return (journey.testData ?? []).filter((line) => (line.match(/<[A-Z-]+>/g) ?? []).some((token) => text.includes(token)))
}

/** Other journeys named by ID in this journey's authored text. */
export function relatedJourneys(journey: Journey, source: Journey[] = journeys): Journey[] {
	const text = [journey.purpose, journey.scope, journey.exclusions ?? '', ...journey.prerequisites, ...journey.preparation,
		...flattenSteps(journey).flatMap(({ step }) => [step.instruction, step.expected, ...(step.extras ?? []).map((extra) => 'text' in extra ? extra.text : '')])].join(' ')
	const ids = new Set(text.match(/J-\d{2}/g) ?? [])
	return source.filter((other) => other.id !== journey.id && ids.has(other.id))
}
