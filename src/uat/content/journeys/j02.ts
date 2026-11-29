
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Core journey: Receive and sign a document.
// Covers opening a signing invitation, preserving the signing context through
// authentication, completing signing, confirming the signing outcome, and
// validating the signed document both immediately after signing and independently.
export const j02: Journey = {
	id: 'J-02',
	slug: 'receive-and-sign-a-document',
	name: 'Receive and sign a document',
	category: 'Signing',
	status: 'ready',
	tier: 'core',
	coreOrder: 4,
	difficulty: 'easy',
	duration: '~8 min',
	purpose:
		'Confirm that you can open a document sent to you, complete any required authentication, sign it, confirm your signature was recorded, and review the document’s validation result.',
	scope:
		'Opening a signing invitation; returning to the intended signing document after authentication when required; confirming the document and signer context; completing certificate-related steps when needed; signing; confirming signing progress and signer details; and validating the signed document immediately after signing and independently through Documents.',
	exclusions:
		'Requesting signatures (J-01); purchasing credits (J-03); wrong-account recovery (J-09); and onboarding recovery (J-10).',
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
		'Have access to a completely signed test document for the independent validation scenario. This can be the document completed earlier if you were its only signer.',
	],
	testData: [
		'The name of the test document you were asked to sign',
		'The email address associated with the intended signer account',
		'A completely signed test document for independent validation, if the document signed earlier is not yet fully signed',
	],
	scenarios: [
		{
			id: 'from-email',
			name: 'Scenario 1 — Open your signing invitation',
			summary:
				'Open the signing invitation and confirm that GoPaperless takes you to the intended document, including after authentication if required.',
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
						'After opening the invitation and completing authentication if required, review the document GoPaperless opened for you.',
					expected:
						'You are taken directly to the document you were invited to sign, and the document and signer context match the invitation.',
				},
				{
					id: 'J02-02',
					title: 'Review the document before signing',
					featureId: 'F-08',
					instruction:
						'Review the document and confirm it is the one you expected to receive.',
					expected:
						'The document opens successfully, and you can review its contents before signing.',
				},
			],
		},
		{
			id: 'sign',
			name: 'Scenario 2 — Sign your document',
			summary:
				'Complete any certificate-related steps required and sign the document.',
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
				'Check the document’s signing progress and confirm that your signature is recorded.',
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
						'Open the signed document’s details and review the signer information.',
					expected:
						'Your signature is recorded against the document, and your signer information is displayed.',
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
			id: 'validate-after-signing',
			name: 'Scenario 4 — Validate right after signing',
			summary:
				'Confirm that GoPaperless takes you to the validation page after signing and review the result.',
			steps: [
				{
					id: 'J02-07',
					title: 'Confirm you are taken to validation after signing',
					featureId: 'F-12',
					instruction:
						'After completing signing, allow GoPaperless to finish and do not navigate away.',
					expected:
						'GoPaperless takes you to the validation page for the document you just signed, and your signing action is reflected on the page.',
				},
				{
					id: 'J02-08',
					title: 'Review the validation result',
					featureId: 'F-12',
					instruction:
						'On the validation page, review the document information and the list of signers.',
					expected:
						'The page displays the document information and signer details, including your signature information.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Review the signed document, not the unsigned original.',
						},
					],
				},
			],
		},
		{
			id: 'validate-from-documents',
			name: 'Scenario 5 — Validate a completed document from Documents',
			summary:
				'Reach validation independently through Documents and review the result for a completely signed document.',
			steps: [
				{
					id: 'J02-11',
					title: 'Open Validate from Documents',
					featureId: 'F-12',
					instruction:
						'Open the GoPaperless sidebar and go to **Documents**. Select a completely signed document, open its signature request tab, and choose **Validate**.',
					expected:
						'GoPaperless opens the validation page for the selected document.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Use a completely signed document. The Validate action is intended for signed documents.',
						},
					],
				},
				{
					id: 'J02-12',
					title: 'Review the validation result',
					featureId: 'F-12',
					instruction:
						'Review the document information and signer details shown on the validation page.',
					expected:
						'The validation page displays the document’s signing information and the signer details for the completed document.',
				},
			],
		},
	],
	featureIds: ['F-08', 'F-11', 'F-06', 'F-12', 'F-16'],
}
