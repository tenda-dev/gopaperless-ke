/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import { beforeEach, describe, expect, it } from 'vitest'

import { resetJourneyRuns, useJourneyRun } from '../../uat/composables/useJourneyRun'
import { readyCopy } from './fixtures'

describe('useJourneyRun', () => {
	beforeEach(resetJourneyRuns)

	it('advances and marks the step it leaves as done', () => {
		const run = useJourneyRun(readyCopy())
		run.advance()
		expect(run.index.value).toBe(1)
		expect([...run.doneIds.value]).toEqual(['J01-01'])
	})

	it('never finishes by advancing', () => {
		const run = useJourneyRun(readyCopy())
		for (let i = 0; i < 20; i++) {
			run.advance()
		}
		expect(run.index.value).toBe(run.steps.length - 1)
		expect(run.complete.value).toBe(false)
	})

	it('finishes only from the last step and only on request', () => {
		const run = useJourneyRun(readyCopy())
		run.finish()
		expect(run.complete.value).toBe(false)
		run.goTo(run.steps.length - 1)
		run.finish()
		expect(run.complete.value).toBe(true)
	})

	it('records no result of any kind on completion', () => {
		const run = useJourneyRun(readyCopy())
		run.goTo(run.steps.length - 1)
		run.finish()
		expect(Object.keys(run)).not.toContain('status')
		expect(Object.keys(run)).not.toContain('passed')
		// Jumping ahead does not mark skipped steps as done.
		expect([...run.doneIds.value]).toEqual([run.steps.at(-1)?.step.id])
	})

	it('clamps out-of-range and invalid indexes', () => {
		const run = useJourneyRun(readyCopy())
		run.goTo(99)
		expect(run.index.value).toBe(run.steps.length - 1)
		run.goTo(Number.NaN)
		expect(run.index.value).toBe(0)
		run.back()
		expect(run.index.value).toBe(0)
	})

	it('keeps place in memory without touching browser storage', () => {
		useJourneyRun(readyCopy()).advance()
		expect(useJourneyRun(readyCopy()).index.value).toBe(1)
		expect(localStorage.length).toBe(0)
		expect(sessionStorage.length).toBe(0)
	})

	it('restarts cleanly', () => {
		const run = useJourneyRun(readyCopy())
		run.advance()
		run.restart()
		expect(run.index.value).toBe(0)
		expect(run.doneIds.value.size).toBe(0)
	})
})
