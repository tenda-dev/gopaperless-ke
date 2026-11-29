
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Core journey: Receive and sign a document.
// Covers opening a signing invitation, preserving the signing context through
// authentication, completing signing, and confirming the result.
export const j02: Journey = {
	id: 'J-02',
	slug: 'receive-and-sign-a-document',
	name: 'Receive and sign a document',
	category: 'Signing',
	status: 'ready',
	tier: 'core',
	coreOrder: 4,
	difficulty: 'easy',
	duration: '~6 min',
	purpose:
		'Confirm that you can open a document sent to you, complete any required authentication, sign it, and verify that your signature was applied.',
	scope:
		'Opening a signing invitation; returning to the intended signing document after authentication when required; confirming the document and signer context; completing certificate-related steps when needed; signing; and confirming the signing outcome.',
	exclusions:
		'Requesting signatures (J-01); purchasing credits (J-03); wrong-account recovery (J-09); onboarding recovery (J-10); and independently validating a signed PDF, which is covered separately from the signing experience.',
	prerequisites: [
		'A GoPaperless account you can log into',
		'A signing request sent to you that you have not yet signed',
		'A personal certificate ready to use',
		'A test document with no sensitive or personal information',
	],
	preparation: [
		'Have access to the email inbox that received the GoPaperless signing invitation.',
		'Have your signing method ready, such as drawing, typing, or uploading your signature if the workflow requests it.',
		'If you need to test authentication, begin logged out of GoPaperless before opening the invitation.',
	],
	testData: [
		'The name of the test document you were asked to sign',
		'The email address associated with the intended signer account',
	],
	scenarios: [
		{
			id: 'from-email',
			name: 'Scenario 1 — Open your signing invitation',
			summary:
				'Open the signing invitation from your email and confirm that the link takes you to the intended document, including after logging in if authentication is required.',
			steps: [
				{
					id: 'J02-09',
					title: 'Open your signing invitation',
					featureId: 'F-08',
					instruction:
						'Open the GoPaperless signing invitation email and select the signing link.',
					expected:
						'The link opens the GoPaperless signing experience for the document you were invited to sign.',
				},
				{
					id: 'J02-10',
					title: 'Log in if asked',
					featureId: 'F-11',
					instruction:
						'If prompted, log in to GoPaperless using the account you intend to sign with.',
					expected:
						'After authentication, GoPaperless returns you to the signing request instead of leaving you to find the document manually.',
					extras: [
						{
							kind: 'troubleshooting',
							text:
								'If you land in the wrong account, follow wrong-account recovery (J-09). If you are new and redirected to onboarding, follow onboarding recovery (J-10).',
						},
					],
				},
				{
					id: 'J02-01',
					title: 'Confirm you landed on the intended document',
					featureId: 'F-08',
					instruction:
						'After opening the invitation link and completing authentication if required, review the document that GoPaperless opened for you.',
					expected:
						'You are taken directly to the document you were invited to sign. The document and signer context match the invitation.',
				},
				{
					id: 'J02-02',
					title: 'Review the document before signing',
					featureId: 'F-08',
					instruction:
						'Review the document and confirm it is the one you expected to receive.',
					expected:
						'The document opens successfully and you can review its contents before signing.',
				},
			],
		},
		{
			id: 'sign',
			name: 'Scenario 2 — Sign your document',
			summary:
				'Complete any certificate-related step required and sign the document.',
			steps: [
				{
					id: 'J02-03',
					title: 'Confirm your certificate is ready',
					featureId: 'F-06',
					instruction:
						'If a certificate step appears, follow the instructions and continue with signing.',
					expected:
						'You can proceed to signing, or GoPaperless clearly explains what is needed to make your certificate ready.',
					extras: [
						{
							kind: 'troubleshooting',
							text:
								'If you are asked to purchase credits or unlock a certificate, pause and record the issue. Complete the appropriate credit or certificate journey before returning to J-02.',
						},
					],
				},
				{
					id: 'J02-04',
					title: 'Sign the document',
					featureId: 'F-08',
					instruction:
						'Choose **Sign document** and complete the signing step shown.',
					expected:
						'Signing completes without an error, and your signature is applied to the document.',
					extras: [
						{
							kind: 'warning',
							text:
								'Signing cannot be undone. Use only a test document.',
						},
					],
				},
			],
		},
		{
			id: 'verify',
			name: 'Scenario 3 — Confirm your signature was applied',
			summary:
				'Check the document’s signing status and confirm that your signature is recorded.',
			steps: [
				{
					id: 'J02-05',
					title: 'Check the document’s signing status',
					featureId: 'F-16',
					instruction:
						'Open the document or return to My Documents if needed, then check its signing status.',
					expected:
						'The document reflects the signing progress. It shows **Signed** when all signers have completed signing, or **Partially signed** when other signers are still outstanding.',
				},
				{
					id: 'J02-06',
					title: 'Confirm your signature is recorded',
					featureId: 'F-12',
					instruction:
						'Open the document’s validation or signature details, where available, and check the signer information.',
					expected:
						'Your signature is recorded against the document, and your name appears among the expected signers.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Signing the document and all other signers completing the workflow are separate events. The document may remain partially signed while others are still outstanding.',
						},
					],
				},
			],
		},
		{
			id: 'validate',
			name: 'Scenario 4 — Independently validate a signed document',
			summary:
				'Use GoPaperless Validate to inspect the signature validation result of a signed PDF.',
			steps: [
				{
					id: 'J02-07',
					title: 'Open Validate',
					featureId: 'F-12',
					instruction:
						'Choose **Validate** in the left navigation.',
					expected:
						'The Validate signature page opens.',
				},
				{
					id: 'J02-08',
					title: 'Check the signed document',
					featureId: 'F-12',
					instruction:
						'Upload the signed PDF, or validate it using its ID or UUID if that option is available.',
					expected:
						'A validation result is displayed for the document.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Use the completed signed document for validation, not the unsigned original.',
						},
					],
				},
				{
					id: 'J02-11',
					title: 'Review the validation result',
					featureId: 'F-12',
					instruction:
						'Check the overall validation result and expand the details for each signer.',
					expected:
						'The document is reported as valid, and the signer details match the people expected to have signed it.',
				},
			],
		},
	],
	featureIds: ['F-08', 'F-11', 'F-06', 'F-12', 'F-16'],
}
