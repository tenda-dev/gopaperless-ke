/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { describe, expect, it } from 'vitest'

import { features, flattenSteps, journeys } from '../../uat/content'
import { filterFeatures, filterJourneys } from '../../uat/lib/filter'
import { canDownload, canStart, canViewSteps, hasSteps } from '../../uat/lib/gating'
import { stepNotes } from '../../uat/lib/stepNotes'
import { readyCopy } from './fixtures'

const ids = (list: { id: string }[]) => list.map((item) => item.id)

describe('catalogue search and filter', () => {
	it('returns everything with no query and All', () => {
		expect(filterJourneys(journeys, '', 'All')).toHaveLength(journeys.length)
		expect(filterFeatures(features, '  ', 'All')).toHaveLength(features.length)
	})

	it('matches all words, case-insensitively', () => {
		expect(ids(filterJourneys(journeys, 'GUEST upload', 'All'))).toEqual(['J-13'])
		expect(filterJourneys(journeys, 'guest zebra', 'All')).toEqual([])
	})

	it('combines category and query', () => {
		expect(ids(filterJourneys(journeys, '', 'Payments & Credits'))).toEqual(['J-03', 'J-04', 'J-05', 'J-06', 'J-07'])
		expect(ids(filterJourneys(journeys, 'sponsor', 'Public'))).toEqual([])
	})

	it('finds journeys by feature name and features by owner', () => {
		expect(ids(filterJourneys(journeys, 'signature position', 'All'))).toContain('J-01')
		expect(ids(filterFeatures(features, 'public upload', 'All'))).toContain('F-09')
	})
})

describe('step notes', () => {
	// The split relies on how a note is worded. Pinned, so a content edit that moves a note is noticed.
	it('shows these setup conditions before the action, and no others', () => {
		const withPreconditions = journeys.flatMap((j) => flattenSteps(j))
			.filter(({ step }) => stepNotes(step).preconditions.length)
			.map(({ step }) => step.id)
		expect(withPreconditions).toEqual(['J05-01', 'J05-04', 'J05-09', 'J05-12', 'J05-14', 'J05-16', 'J05-18', 'J05-24', 'J05-31'])
	})

	it('places every note in exactly one group', () => {
		for (const { step } of journeys.flatMap((j) => flattenSteps(j))) {
			const grouped = Object.values(stepNotes(step)).flat()
			expect(grouped, step.id).toHaveLength(step.extras?.length ?? 0)
		}
	})
})

describe('readiness gating', () => {
	it('opens the Ready journeys that have steps', () => {
		const ready = ['J-01', 'J-02', 'J-03', 'J-04', 'J-05', 'J-06', 'J-07', 'J-08', 'J-09', 'J-10', 'J-11', 'J-12', 'J-13', 'J-14', 'J-17', 'J-18', 'J-19', 'J-20', 'J-21', 'J-22']
		expect(journeys.filter(canStart).map((j) => j.id)).toEqual(ready)
		expect(journeys.filter(canDownload).map((j) => j.id)).toEqual(ready)
	})

	it('never starts or downloads a Draft, and reads only the Drafts that have steps', () => {
		for (const journey of journeys.filter((j) => j.status === 'draft')) {
			expect(canStart(journey), journey.id).toBe(false)
			expect(canDownload(journey), journey.id).toBe(false)
			// A Draft with no authored steps yet (e.g. J-08) is not readable; one with steps is.
			expect(canViewSteps(journey), journey.id).toBe(hasSteps(journey))
		}
	})

	it('opens a Ready journey that has steps', () => {
		expect(canStart(readyCopy())).toBe(true)
		expect(canDownload(readyCopy())).toBe(true)
	})

	it('never opens a journey without steps, even if marked Ready', () => {
		const empty = readyCopy('J-15')
		expect(canStart(empty)).toBe(false)
		expect(canDownload(empty)).toBe(false)
		expect(canViewSteps(empty)).toBe(false)
	})
})
