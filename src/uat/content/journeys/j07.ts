
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Core journey: Request signatures while covering signers using requester credits.
// Sponsorship is part of the normal document-signing workflow.
// Credits are reserved when the request is submitted and consumed individually
// when sponsored signers successfully complete signing.
export const j07: Journey = {
	id: 'J-07',
	slug: 'sponsor-signers-using-requester-credits',
	name: 'Sponsor signers using requester credits',
	category: 'Payments & Credits',
	status: 'ready',
	difficulty: 'medium',
	duration: '~15 min',
	purpose:
		'As a requester, pay for other people to sign your documents using your own credits, and confirm credits are reserved when you send the request, spent only when sponsored signers complete signing, and returned when signing is cancelled.',
	scope:
		'Preparing a signing request; adding signers; choosing which signers you pay for; configuring signature positions; submitting a request; checking credit coverage; recovering from insufficient credits by purchasing more and retrying; and verifying credit reservation, consumption, and release.',
	exclusions:
		'Buying credits as a standalone activity (J-03, J-04); shared entitlement priority, FIFO allocation, and duplicate-safe settlement (J-06); signer search and selection as a standalone capability (primarily J-01, feature F-22).',
	prerequisites: [
		'Sponsorship is enabled on the test environment.',
		'A requester GoPaperless account you can log into, with known certified-signature credits available for testing.',
		'At least two separate signer identities you control, with the ability to receive signing requests.',
		'A sample PDF with no sensitive or personal information.',
		'For the insufficient-credit scenario, access to a requester account or test setup with fewer available credits than the number of sponsored signers.',
	],
	preparation: [
		'Log in to GoPaperless as the requester.',
		'Open Request Signature or Sign Now.',
		'Note the requester’s starting credit balance, where visible. If available and necessary for verification, use the Operations or entitlement view to distinguish available and reserved credits.',
		'Have the sample PDF and signer identities ready.',
		'For the insufficient-credit scenario, ensure the test account cannot cover the number of signers you intend to sponsor.',
	],
	testData: [
		'Requester account and starting credit balance.',
		'At least two signer identities you control.',
		'A sample PDF with no sensitive information.',
		'A test account or balance configuration with insufficient credits for Scenario 4.',
	],
	scenarios: [
		{
			id: 'sponsor-one-signer',
			name: 'Scenario 1 — Sponsor a signer and send the request',
			summary:
				'Prepare a document, choose to pay for a signer, send the signing request, and verify that your credit is reserved and then spent when signing is completed.',
			steps: [
				{
					id: 'J07-01',
					title: 'Upload a document for signing',
					featureId: 'F-05',
					instruction:
						'Open Request Signature or Sign Now, upload the sample PDF, and continue to the document signing request.',
					expected:
						'Your document is uploaded and ready for you to add signers.',
				},
				{
					id: 'J07-02',
					title: 'Add a signer and choose to pay for them',
					featureId: 'F-05',
					instruction:
						'Add a signer using an account or email you control. In the signer details, turn on **Pay for this signer**.',
					expected:
						'The signer is added to your request and is marked as someone whose signing cost you will cover.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Choosing to pay for the signer does not reserve credits yet. You are still preparing your request.',
						},
					],
				},
				{
					id: 'J07-03',
					title: 'Check your credits before sending',
					featureId: 'F-04',
					instruction:
						'Before submitting the request, check your credit balance.',
					expected:
						'Your available credits have not been reduced by preparing the request or choosing to sponsor the signer. No credit has been reserved yet.',
				},
				{
					id: 'J07-20',
					title: 'Set the signer’s signature position',
					featureId: 'F-13',
					instruction:
						'Continue to signature positions and place the required signature field for the signer on the document. Save your positions.',
					expected:
						'The signature field is placed on the document and the request is ready to be sent.',
				},
				{
					id: 'J07-04',
					title: 'Request signatures',
					featureId: 'F-05',
					instruction:
						'Choose **Request signatures** to send the document to the signer.',
					expected:
						'The request is submitted successfully. The sponsored signer’s credit is reserved for the signing request.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Credits are reserved at submission, not when you upload the document, add a signer, enable sponsorship, or set signature positions.',
						},
					],
				},
				{
					id: 'J07-05',
					title: 'Complete signing as the sponsored signer',
					featureId: 'F-05',
					instruction:
						'Open the signing request as the signer and complete the signing process.',
					expected:
						'The signer can complete signing without being required to purchase their own signing credit because the requester is covering the cost.',
					extras: [
						{
							kind: 'troubleshooting',
							text:
								'The signer must have a working signing setup and certificate. If they cannot complete signing in this environment, record the issue and stop here. Credit consumption cannot be verified without a completed signature.',
						},
					],
				},
				{
					id: 'J07-06',
					title: 'Confirm your credit was used',
					featureId: 'F-04',
					instruction:
						'Return to the requester account and check the credit balance after the sponsored signer has completed signing.',
					expected:
						'The sponsored signing credit is consumed. The reservation is no longer outstanding, and your balance reflects the completed signing.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'One successfully completed sponsored signing consumes one requester credit. Reservation and consumption are separate events.',
						},
					],
				},
			],
		},
		{
			id: 'prepare-does-not-reserve',
			name: 'Scenario 2 — Preparing a request does not use credits yet',
			summary:
				'Confirm that uploading a document, adding signers, choosing sponsorship, and preparing the request do not reserve credits before it is sent.',
			steps: [
				{
					id: 'J07-07',
					title: 'Prepare a signing request',
					featureId: 'F-05',
					instruction:
						'Start a new signing request, upload a sample document, add a signer, and turn on **Pay for this signer**. Do not send the request.',
					expected:
						'Your document and signer are ready, and the signer is marked as sponsored while the request remains in preparation.',
				},
				{
					id: 'J07-08',
					title: 'Make changes before sending',
					featureId: 'F-05',
					instruction:
						'While preparing the request, change the signer configuration. For example, switch **Pay for this signer** off and on, or add and remove a signer.',
					expected:
						'You can make changes to the request without sending it. The signer configuration reflects your latest changes.',
				},
				{
					id: 'J07-09',
					title: 'Confirm your credits have not been reserved',
					featureId: 'F-04',
					instruction:
						'Check your credit balance before sending the request.',
					expected:
						'Preparing the request has not reserved credits or reduced your available balance.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Credit reservation occurs when a valid signing request is submitted. A draft or prepared request does not reserve sponsorship credits.',
						},
					],
				},
			],
		},
		{
			id: 'multiple-and-mixed',
			name: 'Scenario 3 — Sponsor some signers, not others',
			summary:
				'Add several signers to the same document and choose individually who you will pay for. Confirm that only applicable sponsored signers are covered when the request is sent.',
			steps: [
				{
					id: 'J07-10',
					title: 'Add several signers to your document',
					featureId: 'F-05',
					instruction:
						'Prepare a signing request and add at least three signers. If the workflow supports it in your test setup, include yourself as one of the signers.',
					expected:
						'All intended signers are added to the document request.',
				},
				{
					id: 'J07-11',
					title: 'Choose which signers you will pay for',
					featureId: 'F-05',
					instruction:
						'For the other signers, turn **Pay for this signer** on for some and leave it off for others. If you added yourself as a signer, review the information shown for your own signing credit.',
					expected:
						'Each other signer has the sponsorship choice you intended. If you are also signing, GoPaperless explains that your own signing credit will automatically be reserved when you submit the request; no sponsorship toggle is shown for yourself.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Other signers are sponsored individually through the Pay for this signer option. A requester who is also a signer is treated separately: their own signing credit is automatically reserved when the request is submitted.',
						},
					],
				},
				{
					id: 'J07-12',
					title: 'Set signature positions and send the request',
					featureId: 'F-13',
					instruction:
						'Configure the required signature positions for the signers, save them, and choose **Request signatures**.',
					expected:
						'The request is successfully submitted and sent to the intended signers.',
				},
				{
					id: 'J07-13',
					title: 'Check which credits were reserved',
					featureId: 'F-04',
					instruction:
						'Check the requester’s credit balance and, where available, the reserved-credit details for the submitted request.',
					expected:
						'Credits are reserved for the signers whose signing costs the requester is covering, including the requester’s own signing credit if they are also a signer. Signers not sponsored by the requester are not covered by the requester’s credits.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Verify the reservation against the actual signer configuration. The requester’s own signing credit is automatically reserved when they are included as a signer.',
						},
					]
				},
			],
		},
		{
			id: 'insufficient-coverage',
			name: 'Scenario 4 — Buy credits when you do not have enough',
			summary:
				'Submit a signing request with more sponsored signers than your available credits can cover. Recover by buying the minimum required credits, or more, and retry the request.',
			steps: [
				{
					id: 'J07-14',
					title: 'Prepare a request that needs more credits than you have',
					featureId: 'F-05',
					instruction:
						'Prepare a document, add more sponsored signers than your available credits can cover, and configure the required signature positions.',
					expected:
						'The document is ready to send, but the number of sponsored signers exceeds your available credit balance.',
				},
				{
					id: 'J07-15',
					title: 'Submit the request',
					featureId: 'F-05',
					instruction:
						'Choose **Request signatures** to submit the signing request.',
					expected:
						'GoPaperless prevents the request from being submitted and explains that you need additional signing credits. A purchase-credits prompt is presented with the shortfall identified.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'The request is rejected before it is saved or published. No credits are reserved for the failed submission.',
						},
					],
				},
				{
					id: 'J07-16',
					title: 'Confirm the blocked request did not use credits',
					featureId: 'F-04',
					instruction:
						'Check your credit balance after the submission was blocked.',
					expected:
						'Your credit balance is unchanged. The unsuccessful submission did not reserve or consume credits.',
				},
				{
					id: 'J07-22',
					title: 'Review the credits you need to buy',
					featureId: 'F-04',
					instruction:
						'Review the purchase-credits prompt presented after your request was blocked.',
					expected:
						'The minimum purchase quantity is set to the number of additional credits required to cover the request.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'The minimum required quantity represents the shortfall, not necessarily the total number of sponsored signers.',
						},
					],
				},
				{
					id: 'J07-23',
					title: 'Choose the amount of credits to purchase',
					featureId: 'F-04',
					instruction:
						'Review the preselected minimum quantity. If the purchase flow allows it, increase the quantity to buy more credits than the minimum required.',
					expected:
						'You can proceed with the minimum quantity required or choose a larger quantity within the available purchase limits.',
				},
				{
					id: 'J07-24',
					title: 'Purchase credits and retry the request',
					featureId: 'F-04',
					instruction:
						'Complete the test credit purchase for an amount sufficient to cover the shortfall. Return to the prepared signing request and choose **Request signatures** again.',
					expected:
						'The request is revalidated and, once sufficient credits are available, is successfully submitted. The required credits are reserved for the sponsored signers.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'The retry is a new submission and is validated again. Purchasing credits does not automatically submit the previously blocked request.',
						},
					],
				},
			],
		},
		{
			id: 'cancel-releases',
			name: 'Scenario 5 — Cancelling a request returns reserved credits',
			summary:
				'Confirm that cancelling a signing request before sponsored signers complete signing releases the outstanding credits back to the requester.',
			steps: [
				{
					id: 'J07-17',
					title: 'Send a sponsored signing request',
					featureId: 'F-05',
					instruction:
						'Using Scenario 1, submit a signing request with at least one sponsored signer. Do not have the sponsored signer complete signing yet.',
					expected:
						'The request is active, and credits for the sponsored signer are reserved.',
				},
				{
					id: 'J07-18',
					title: 'Cancel the signing request',
					featureId: 'F-05',
					instruction:
						'Cancel the entire signing request before the sponsored signer completes signing.',
					expected:
						'The signing request is cancelled and is no longer active for signing.',
				},
				{
					id: 'J07-19',
					title: 'Confirm your credits were returned',
					featureId: 'F-04',
					instruction:
						'Check your requester credit balance after cancelling the request.',
					expected:
						'Outstanding credits reserved for the cancelled request are returned to your available balance. Because the sponsored signer did not complete signing, the credit was not consumed.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Cancelling the request releases its outstanding reservations. Credits already consumed by completed sponsored signings are not expected to be returned.',
						},
					],
				},
			],
		},
		{
			id: 'remove-sponsored-signer',
			name: 'Scenario 6 — Removing a sponsored signer returns their credit',
			summary:
				'Confirm that removing an individual sponsored signer releases their reservation without treating it as cancellation of the entire signing workflow.',
			steps: [
				{
					id: 'J07-25',
					title: 'Send a request with a sponsored signer',
					featureId: 'F-05',
					instruction:
						'Prepare and submit a signing request with at least two signers, including one whose signing cost you are covering. Do not have the sponsored signer complete signing.',
					expected:
						'The request is submitted and the sponsored signer’s credit is reserved.',
				},
				{
					id: 'J07-26',
					title: 'Remove the sponsored signer',
					featureId: 'F-05',
					instruction:
						'Remove the sponsored signer from the signing request while the request is still active.',
					expected:
						'The selected signer is removed from the request without cancelling the entire workflow, where supported by the current workflow.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Removing a signer and cancelling the entire request are separate operations. This action should release the removed signer’s reservation, not automatically release all other signers’ reservations.',
						},
					],
				},
				{
					id: 'J07-27',
					title: 'Check that the removed signer’s credit was returned',
					featureId: 'F-04',
					instruction:
						'Check the requester’s available and reserved credits after removing the sponsored signer.',
					expected:
						'The credit reserved for the removed signer is released and returned to the requester’s available balance. Reservations for any remaining sponsored signers are not incorrectly released.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Only the removed signer’s reservation should be released by this operation. If this was the last signer, the document may return to draft status.',
						},
					],
				},
			],
		},
	],
	featureIds: ['F-05', 'F-04', 'F-13', 'F-22'],
}
