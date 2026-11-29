/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Canonical J-14 — a NEW catalogue entry.
export const j14: Journey = {
	id: 'J-14',
	slug: 'request-signatures-through-whatsapp',
	name: 'Request signatures through WhatsApp',
	category: 'Signing',
	status: 'planned',
	difficulty: 'advanced',
	duration: 'Not yet estimated',
	purpose: 'Confirm the WhatsApp signing integration from request through delivery, authentication and signing.',
	scope: 'Initiate a request, WhatsApp delivery, authentication, MIMI/passkey, SecurySign signing, completion and return/receipt.',
	exclusions: 'Standard in-app request (J-01).',
	prerequisites: [],
	preparation: [],
	scenarios: [],
	featureIds: ['F-20', 'F-11', 'F-08'],
	readinessNote: 'Not executable: implemented but gated (whatsapp_enabled, default off) and deployment-unverified. Local E2E evidence is not deployment evidence. Owner: Nelson.',
}
