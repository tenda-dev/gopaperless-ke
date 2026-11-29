/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Team } from '../types'

// Teams are first-class, primary owners of features. Slugs are explicit and
// stable so team URLs survive refresh and sharing. The model is intentionally
// flat: members are informational only — no leads, roles, hierarchy or
// permissions. Additional teams can be added here without structural change.
export const teams: Team[] = [
	{
		id: 'core-ux-billing',
		slug: 'gopaperless-core-ux-billing',
		name: 'GoPaperless Core UX & Billing',
		shortName: 'Core',
		description: 'Core GoPaperless product experience and everything that bills for it.',
		responsibilities: [
			'Core GoPaperless UX and document workflows',
			'Document preparation and upload',
			'Request-signature experience',
			'Payments and billing',
			'M-Pesa, Daraja and DPO integrations',
			'Credits, entitlements and sponsorship',
			'Account management and account linkage',
			'Public workflows',
			'Recovery and onboarding continuity',
			'Operations dashboard and other core GoPaperless application features',
		],
		members: ['Bruno'],
	},
	{
		id: 'sso-signing',
		slug: 'gopaperless-sso-signing-integrations',
		name: 'GoPaperless SSO & Signing Integrations',
		shortName: 'Integrations',
		description: 'Identity, certificates and the signing integrations GoPaperless depends on.',
		responsibilities: [
			'SecuriSign SSO integration',
			'Personal digital certificate issuance integration',
			'GoPaperless signing integrations',
			'GoPaperless MIMI integration',
			'Signature integration and related signing infrastructure',
			'Signature-position sizing and integration-related functionality',
			'Tendaworld website and onboarding experience',
		],
		members: ['Nelson'],
	},
]
