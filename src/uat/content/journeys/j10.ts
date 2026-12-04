
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Core journey: Resume signing after Tendaworld onboarding.
// Covers onboarding recovery, authentication, identity validation, and resuming the original request.
export const j10: Journey = {
	id: 'J-10',
	slug: 'resume-signing-after-tendaworld-onboarding',
	name: 'Resume signing after Tendaworld onboarding',
	category: 'Security & Recovery',
	status: 'ready',
	difficulty: 'advanced',
	duration: '~20 min',
	purpose: 'Verify that an unregistered signer interrupted by onboarding completes Tendaworld onboarding, establishes their identity, and is brought back to their original document — without the recovery context ever standing in for authentication or signing authorization.',
	scope: 'An unregistered signer opens a request, is redirected to Tendaworld onboarding, establishes their identity/certificate, returns and authenticates through SecurySign SSO, has the intended identity validated, and resumes the original request to sign. The recovery context restores navigation only; it is encrypted, short-lived, tied to the signer’s identity, and fails closed when expired, invalid, mismatched or tampered. Feature flag is off by default',
	exclusions: 'Any attempt to get around identity checks, context expiry or signing authorization; normal registration (J-08) and wrong-account recovery (J-09).',
	prerequisites: [
		'Onboarding recovery is enabled on the test environment (onboarding_recovery_enabled, off by default — an admin must turn it on)',
		'A signing request sent to an email that is not yet a registered GoPaperless signer',
		'Access to that mailbox (for example, Mailpit on staging) to open the invitation',
		'The ability to complete Tendaworld onboarding for that email',
	],
	preparation: [
		'Confirm the invited email is not already registered as a GoPaperless signer.',
		'Open the mailbox that received the invitation.',
	],
	testData: [
		'An unregistered signer email and its mailbox',
		'A signing request addressed to that email',
	],
	scenarios: [
		{
			id: 'onboard-and-resume',
			name: 'Scenario 1 — Onboard, return, and sign',
			summary: 'An unregistered signer completes Tendaworld onboarding and returns to the original document to sign.',
			steps: [
				{
					id: 'J10-01',
					title: 'Open the emailed signing invitation',
					featureId: 'F-10',
					instruction: 'Open the signing invitation in the mailbox and follow its link.',
					expected: 'The signing request opens.',
				},
				{
					id: 'J10-02',
					title: 'Confirm onboarding is required',
					featureId: 'F-10',
					instruction: 'Observe what GoPaperless does when the invited signer is not registered.',
					expected: 'GoPaperless recognises that the signer is not registered and redirects them to onboarding instead of the legacy account-creation flow.',
				},
				{
					id: 'J10-03',
					title: 'Continue to Tendaworld onboarding',
					featureId: 'F-10',
					instruction: 'Allow the redirect to proceed.',
					expected: 'You arrive at Tendaworld onboarding, and GoPaperless retains the context of the signing request you came from.',
				},
				{
					id: 'J10-04',
					title: 'Complete onboarding',
					featureId: 'F-10',
					instruction: 'Complete Tendaworld onboarding and establish your identity and account for the invited email.',
					expected: 'Onboarding completes, and your identity is established.',
				},
				{
					id: 'J10-05',
					title: 'Return and authenticate',
					featureId: 'F-11',
					instruction: 'Return to GoPaperless and authenticate through the normal SecurySign / MIMI login.',
					expected: 'You authenticate normally. Returning from onboarding does not log you in automatically.',
					extras: [
						{
							kind: 'checkpoint',
							text: 'The onboarding context takes you back to the right place but does not act as a signing credential or bypass login.',
						},
					],
				},
				{
					id: 'J10-06',
					title: 'Resume the original signing request',
					featureId: 'F-10',
					instruction: 'Allow GoPaperless to return you to the signing request after login.',
					expected: 'Your identity is validated, and you return to the original signing request from the invitation rather than landing on an unrelated page or blank dashboard.',
				},
				{
					id: 'J10-07',
					title: 'Accept the Terms of Service and sign',
					featureId: 'F-08',
					instruction: 'Accept the Terms of Service if prompted, then complete signing.',
					expected: 'You sign the original document through the normal signing flow.',
				},
			],
		},
		{
			id: 'context-not-authorization',
			name: 'Scenario 2 — The recovery context is navigation only',
			summary: 'Confirm that returning from onboarding does not skip authentication or signing authorization.',
			steps: [
				{
					id: 'J10-08',
					title: 'Return from onboarding without authenticating',
					featureId: 'F-11',
					instruction: 'After onboarding, attempt to reach the signing request without completing login.',
					expected: 'You are still required to authenticate. The recovery context alone cannot give you access to the request.',
				},
				{
					id: 'J10-09',
					title: 'Confirm signing still requires authorization',
					featureId: 'F-08',
					instruction: 'Once authenticated and returned to the request, proceed to sign.',
					expected: 'Signing follows the normal authorization flow. The recovery context has not authorized the signature.',
				},
			],
		},
		{
			id: 'fail-closed',
			name: 'Scenario 3 — Expired or invalid context fails closed',
			summary: 'Confirm that an expired or altered onboarding context cannot silently resume the request.',
			steps: [
				{
					id: 'J10-10',
					title: 'Return with an expired or invalid context',
					featureId: 'F-10',
					instruction: 'Return to GoPaperless after the onboarding context has expired, or attempt to return with an altered context.',
					expected: 'GoPaperless does not resume the request using the invalid context. The recovery attempt fails safely.',
					extras: [
						{
							kind: 'troubleshooting',
							text: 'Forcing expiry by waiting out its lifetime or testing a tampered context requires an administrator-assisted controlled setup. This is not an ordinary click-through scenario.',
						},
					],
				},
				{
					id: 'J10-11',
					title: 'Confirm normal access still works',
					featureId: 'F-11',
					instruction: 'Authenticate normally and navigate to your documents.',
					expected: 'You can still sign in and access your documents through the normal flow. A failed recovery blocks the recovery path, not legitimate account access.',
				},
			],
		},
	],
	featureIds: ['F-10', 'F-11', 'F-08'],
}
