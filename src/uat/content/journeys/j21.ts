
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Canonical J-21 — Ready. Covers the signer-side flow for WhatsApp-originated
// agreements (Tuandikiane) when the signer does not yet have a MIMI identity:
// open the signing link, complete MIMI onboarding, return to the intended
// agreement, and sign. Maps to F-20 (WhatsApp signing), F-11 (MIMI sign-up),
// F-06 (certificate), and F-08 (signing), all Nelson's team.
// Onboarding context recovery (PR #70) provides navigation continuity only;
// it never grants signing authority or bypasses signer identity validation.
// Owner: Nelson (SSO & Signing).
export const j21: Journey = {
	id: 'J-21',
	slug: 'join-mimi-and-sign-a-whatsapp-agreement',
	name: 'Join MIMI and sign a WhatsApp agreement',
	category: 'Signing',
	status: 'ready',
	difficulty: 'advanced',
	duration: '~10 mins',
	purpose:
		'Confirm that a signer who does not yet have a MIMI identity can open a WhatsApp-originated signing link, complete MIMI sign-up and certificate setup, return to the intended agreement, and sign using their new identity.',
	scope:
		'Opening the signing link; recognising that MIMI sign-up is required; completing MIMI sign-up and obtaining a signing certificate; returning to the original agreement with the correct document, signer and role; and signing with the new MIMI passkey.',
	exclusions:
		'Signing when a MIMI identity already exists (J-20); sending the agreement as the requester (J-19); and creating an agreement using the structured agreement form (J-22). Wrong-account handling and general onboarding recovery are covered separately by J-09 and J-10.',
	prerequisites: [
		'A WhatsApp-originated signing link that invites a signer who does not yet have a MIMI identity',
		'The ability to complete MIMI sign-up for that signer, including identity verification and any required face check',
		'A phone number for the signer that is not already linked to a MIMI identity',
	],
	preparation: [
		'Start from the signing link with the signer signed out, so the onboarding path is exercised.',
		'Be ready to complete every step MIMI sign-up requires, including identity verification and certificate setup.',
		'Use a test agreement because signing cannot be undone.',
		'Pay attention to the agreement and signer details before and after onboarding so you can confirm you return to the original signing request.',
	],
	testData: [
		'The WhatsApp signing link',
		'The signer’s name and the role they are asked to sign as',
		'The name and contents of the test agreement',
		'The signer’s phone number and the details required to complete MIMI sign-up',
	],
	scenarios: [
		{
			id: 'open-join',
			name: 'Scenario 1 — Open the invitation and start sign-up',
			summary:
				'Open the signing link and confirm that you are directed to MIMI sign-up because you do not yet have a MIMI identity.',
			steps: [
				{
					id: 'J21-01',
					title: 'Open the invitation and start MIMI sign-up',
					featureId: 'F-20',
					instruction:
						'Open the signing link from the WhatsApp message and continue in the browser if asked.',
					expected:
						'Because you do not yet have a MIMI identity, you are directed to the MIMI sign-up flow instead of proceeding directly to signing.',
				},
			],
		},
		{
			id: 'mimi-signup',
			name: 'Scenario 2 — Complete MIMI sign-up',
			summary:
				'Complete MIMI onboarding and confirm that your identity and signing certificate are ready.',
			steps: [
				{
					id: 'J21-02',
					title: 'Complete MIMI sign-up and certificate setup',
					featureId: 'F-11',
					instruction:
						'Complete each step MIMI sign-up asks for, including identity verification and any required face check, until the onboarding flow indicates that you are finished.',
					expected:
						'MIMI sign-up completes successfully. Your new identity is established, your passkey is available, and your signing certificate is ready. Record any step that fails or any setup that remains incomplete.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Complete MIMI onboarding as you normally would. If any step cannot be completed, record where it stopped and do not continue as though sign-up succeeded.',
						},
					],
				},
			],
		},
		{
			id: 'return-sign',
			name: 'Scenario 3 — Return to the agreement and sign',
			summary:
				'Confirm that onboarding returns you to the original signing request with the correct document and signer details, then sign using your new MIMI identity.',
			steps: [
				{
					id: 'J21-03',
					title: 'Return to the original agreement',
					featureId: 'F-20',
					instruction:
						'When MIMI sign-up finishes, follow the return flow to GoPaperless and inspect the agreement you are taken back to.',
					expected:
						'You return to the agreement you originally opened. The document, your signer identity, and the signing role match the original invitation. You are not taken to a different agreement or a generic signing page.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Onboarding recovery restores your navigation context only. Confirm that you are still the intended signer and that GoPaperless presents the appropriate signing action. Returning to the agreement does not sign it or grant signing permission.',
						},
						{
							kind: 'troubleshooting',
							text:
								'If you are not returned to the original agreement, the document or signer details do not match, or the signing action is unavailable, record what happened and stop before signing.',
						},
					],
				},
				{
					id: 'J21-04',
					title: 'Sign with your new MIMI passkey',
					featureId: 'F-08',
					instruction:
						'Once you have confirmed that you are on the correct agreement and are presented with the signing action, choose to sign and approve the MIMI passkey prompt.',
					expected:
						'The passkey confirmation completes and GoPaperless confirms the signing outcome. Record the status or confirmation message displayed to verify that your signature was successfully recorded.',
					extras: [
						{
							kind: 'warning',
							text:
								'Signing cannot be undone. Use only a test agreement with no real personal information.',
						},
						{
							kind: 'troubleshooting',
							text:
								'If the passkey prompt does not appear, reports an error, or signing is not confirmed, record the issue. Do not assume the document was signed.',
						},
					],
				},
			],
		},
	],
	featureIds: ['F-20', 'F-11', 'F-06', 'F-08'],
}
