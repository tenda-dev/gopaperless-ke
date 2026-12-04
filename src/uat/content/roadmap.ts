/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

export interface Phase {
	id: string
	title: string
	state: 'available' | 'planned' | 'future'
	summary: string
	items: string[]
}

export const phases: Phase[] = [
	{
		id: 'mvp',
		title: 'Phase 1: MVP',
		state: 'available',
		summary: 'What this version of the UAT Hub does today.',
		items: [
			'Browse and search testing journeys by category',
			'Read the steps and expected results of Draft journeys',
			'Guided testing and an Excel checklist for each journey, once its owner marks it Ready',
			'Features and the teams that own them',
			'The UAT guide',
		],
	},
	{
		id: 'coverage',
		title: 'Phase 2: Coverage Expansion',
		state: 'planned',
		summary: 'More journeys and reviewed content.',
		items: [
			'Owner review of Draft journeys so they can be marked Ready',
			'Steps for the Planned journeys',
			'Journeys for features that none covers yet, including account management and switching sessions',
			'Screenshots where they make a step clearer',
		],
	},
	{
		id: 'experience',
		title: 'Phase 3: Experience Refinement',
		state: 'future',
		summary: 'Improvements to consider after testers have used the Hub.',
		items: [
			'Changes to navigation and readability based on tester feedback',
			'Better support for testing on a phone',
		],
	},
]
