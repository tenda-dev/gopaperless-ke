/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Canonical J-18 — FUTURE, not implemented. No executable content, no download.
export const j18: Journey = {
	id: 'J-18',
	slug: 'invite-a-user-to-gopaperless',
	name: 'Invite a user to GoPaperless',
	category: 'Accounts & Access',
	status: 'planned',
	difficulty: 'medium',
	duration: 'Not yet estimated',
	purpose: 'Placeholder for inviting someone to register for GoPaperless.',
	scope: 'Inviting a person to register for GoPaperless. This is not inviting a document signer, sponsoring signers, account linkage or account switching. Not implemented.',
	prerequisites: [],
	preparation: [],
	scenarios: [],
	featureIds: ['F-19'],
	readinessNote: 'Future — not implemented. No executable scenarios or downloads. Owner: Bruno.',
}
