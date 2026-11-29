/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Canonical J-15 — FUTURE, not implemented. No executable content, no download.
export const j15: Journey = {
	id: 'J-15',
	slug: 'account-management-account-linkage',
	name: 'Account Management / Account Linkage',
	category: 'Accounts & Access',
	status: 'planned',
	difficulty: 'advanced',
	duration: 'Not yet estimated',
	purpose: 'Placeholder for associating and switching between a user’s accounts.',
	scope: 'Design only. Canonical Nextcloud UID is authoritative; associations are symmetric with one canonical row; the target account must independently authenticate; explicit consent is required; one transaction model supports association and switching; device trust belongs to SecurySign/MIMI. None of this is implemented.',
	prerequisites: [],
	preparation: [],
	scenarios: [],
	featureIds: ['F-18'],
	readinessNote: 'Future — not implemented. Design only; do not present as implemented functionality. No executable scenarios or downloads. Owner: Bruno.',
}
