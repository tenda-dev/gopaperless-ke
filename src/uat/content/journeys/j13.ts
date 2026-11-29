
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Core journey: Upload and prepare a document as a guest.
// Covers guest preparation, authentication, claiming, and ownership transfer.
export const j13: Journey = {
	id: 'J-13',
	slug: 'upload-and-prepare-a-document-as-a-guest',
	name: 'Upload and prepare a document as a guest',
	category: 'Public',
	status: 'ready',
	difficulty: 'easy',
	duration: '~8 min',
	purpose: 'Confirm that a visitor can prepare a document without signing in, then log in and claim it before continuing with signing preparation.',
	scope: 'Covers the public Prepare, Fields, and Review stages, followed by the login hand-off and document claim. Claiming requires authentication and email verification before ownership is transferred. Signature invitations are not sent during the guest preparation or claim process.',
	exclusions: 'Signing the document (J-02); the public landing page and its entry points (J-12); resuming signing after signer onboarding (J-10).',
	prerequisites: [
		'The public workflow is enabled on the test environment',
		'A private browser window with no active session',
		'A GoPaperless account whose email address you can use during the claim step',
		'A sample PDF without sensitive information',
	],
	preparation: [
		'Open a private browser window with no active session.',
	],
	testData: [
		'A test email address matching the GoPaperless account you will use to claim the document',
		'The public workflow URL for the test environment (/p/workflow)',
	],
	scenarios: [
		{
			id: 'prepare',
			name: 'Scenario 1 — Prepare a document as a guest',
			summary: 'Upload a document, add your email and a signer, and prepare the signature fields without logging in.',
			steps: [
				{
					id: 'J13-01',
					title: 'Upload a document',
					featureId: 'F-09',
					instruction: 'Open the public workflow and upload your sample PDF.',
					expected: 'The document uploads without requiring you to log in, and you can see it in the workflow.',
				},
				{
					id: 'J13-02',
					title: 'Add your email and a signer',
					featureId: 'F-09',
					instruction: 'Enter your test email address and add at least one signer.',
					expected: 'The signer is added successfully, and you can continue to the Fields stage.',
				},
				{
					id: 'J13-03',
					title: 'Place signature fields',
					featureId: 'F-09',
					instruction: 'Continue to **Fields** and place a signature field for each signer.',
					expected: 'The signature fields appear where you placed them, and you can continue to the Review stage.',
				},
			],
		},
		{
			id: 'hand-off',
			name: 'Scenario 2 — Review and continue to login',
			summary: 'Review the prepared document and continue to the login step.',
			steps: [
				{
					id: 'J13-04',
					title: 'Review your document',
					featureId: 'F-09',
					instruction: 'Check the **Review** stage.',
					expected: 'Your document, signers, and signature fields are displayed for review. Nothing has been sent to the signers.',
				},
				{
					id: 'J13-05',
					title: 'Continue to login',
					featureId: 'F-11',
					instruction: 'Choose **Continue** to proceed.',
					expected: 'You are asked to log in to GoPaperless before proceeding. The guest workflow cannot send the signing request on its own.',
				},
			],
		},
		{
			id: 'claim',
			name: 'Scenario 3 — Log in and claim your document',
			summary: 'Log in, verify your email, and take ownership of the prepared document.',
			steps: [
				{
					id: 'J13-06',
					title: 'Check the claim prompt',
					featureId: 'F-11',
					instruction: 'Complete login and check the claim prompt for the document you prepared.',
					expected: 'You are shown a prompt to claim the document, with the requester email partially hidden, and asked to confirm your email.',
					extras: [
						{
							kind: 'checkpoint',
							text: 'Logging in alone does not transfer ownership. You must also complete the claim using the authenticated session and the guest workflow context.',
						},
					],
				},
				{
					id: 'J13-07',
					title: 'Confirm your email and claim the document',
					featureId: 'F-11',
					instruction: 'Enter the email address matching your GoPaperless account and confirm the claim.',
					expected: 'The document is claimed successfully, ownership is transferred to your account, and you land in signing preparation.',
					extras: [
						{
							kind: 'checkpoint',
							text: 'No signature invitations have been sent. They are sent only when you, as the authenticated owner, submit the signing request.',
						},
					],
				},
			],
		},
		{
			id: 'claim-boundary',
			name: 'Scenario 4 — Verify claim restrictions',
			summary: 'An incorrect email cannot claim the document, and a document cannot be claimed again after ownership has transferred.',
			steps: [
				{
					id: 'J13-08',
					title: 'Try claiming with the wrong email',
					featureId: 'F-11',
					instruction: 'Prepare another guest document, log in, and enter an email that does not match the account at the claim step.',
					expected: 'The claim is refused with a generic verification error. The message does not reveal or confirm the stored email, and ownership is not transferred.',
				},
				{
					id: 'J13-09',
					title: 'Try claiming a document that is already claimed',
					featureId: 'F-11',
					instruction: 'Return to a document you have already claimed, for example by reusing its claim link in the same browser, and attempt to claim it again.',
					expected: 'The claim is refused. Ownership cannot be transferred a second time, and the guest capability no longer grants anonymous access after the original claim succeeds.',
				},
			],
		},
	],
	featureIds: ['F-09', 'F-11', 'F-22'],
}
