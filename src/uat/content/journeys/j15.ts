/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Canonical J-15 — UNRESOLVED. Represented as planned with no content. Do not
// fabricate scenarios.
export const j15: Journey = {
	id: 'J-15',
	slug: 'mimi-originated-signing-request',
	name: 'MIMI-originated signing request',
	category: 'Signing',
	status: 'planned',
	difficulty: 'medium',
	duration: 'Not yet estimated',
	purpose: 'Placeholder for a possible signing request that originates from MIMI.',
	scope: 'Unresolved. The audit found no distinct request-origination workflow separate from MIMI authentication.',
	prerequisites: [],
	preparation: [],
	scenarios: [],
	featureIds: ['F-21'],
	readinessNote: 'Unresolved — scope not established. Not an implemented journey. Owner (Nelson) to define whether this is a distinct origination channel or just MIMI authentication (J-11) before any content is written.',
}
