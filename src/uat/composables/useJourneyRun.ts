/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../types'

import { computed, reactive } from 'vue'

import { flattenSteps } from '../content'

interface RunState {
	index: number
	done: Set<string>
	complete: boolean
}

// Memory only, on purpose: a reload clears it. Nothing is stored or sent.
const runs = reactive(new Map<string, RunState>())

export function resetJourneyRuns(): void {
	runs.clear()
}

export function useJourneyRun(journey: Journey) {
	if (!runs.has(journey.id)) {
		runs.set(journey.id, { index: 0, done: new Set<string>(), complete: false })
	}
	const state = runs.get(journey.id) as RunState
	const steps = flattenSteps(journey)
	const last = steps.length - 1

	function goTo(index: number): void {
		state.index = Math.min(Math.max(Math.trunc(index) || 0, 0), Math.max(last, 0))
		state.complete = false
	}

	/** Mark the current step done and move on. Never finishes the journey. */
	function advance(): void {
		if (state.index < last) {
			state.done.add(steps[state.index].step.id)
			goTo(state.index + 1)
		}
	}

	/** Finishing is a separate, explicit action. "Done" is not a pass. */
	function finish(): void {
		if (state.index === last) {
			state.done.add(steps[last].step.id)
			state.complete = true
		}
	}

	function restart(): void {
		state.done.clear()
		goTo(0)
	}

	return {
		steps,
		index: computed(() => state.index),
		current: computed(() => steps[state.index]),
		doneIds: computed(() => state.done),
		complete: computed(() => state.complete),
		goTo,
		advance,
		back: () => goTo(state.index - 1),
		finish,
		restart,
	}
}
