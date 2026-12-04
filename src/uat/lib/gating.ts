/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey, JourneyStatus } from '../types'

import { flattenSteps } from '../content'

export function hasSteps(journey: Journey): boolean {
	return flattenSteps(journey).length > 0
}

/** Guided testing: owner-reviewed journeys only. */
export function canStart(journey: Journey): boolean {
	return journey.status === 'ready' && hasSteps(journey)
}

/** Read-only step viewing: anything with real steps that is not merely planned. */
export function canViewSteps(journey: Journey): boolean {
	return journey.status !== 'planned' && hasSteps(journey)
}

/** Execution checklist: Ready only. Drafts are deliberately not downloadable. */
export function canDownload(journey: Journey): boolean {
	return journey.status === 'ready' && hasSteps(journey)
}

export const STATUS_LABELS: Record<JourneyStatus, string> = {
	ready: 'Ready',
	draft: 'Draft',
	planned: 'Planned',
}
