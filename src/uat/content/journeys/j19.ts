
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Canonical J-19 — Ready. Covers the requester/moderator flow for WhatsApp-
// originated agreements (Tuandikiane): review the drafted agreement, confirm
// signing details, and send it for signing, purchasing additional credits when
// necessary. Owned by Nelson's team and mapped to F-20 (WhatsApp signing) and
// F-11 (MIMI passkey). Payment within this flow is part of F-20; the payment
// rails themselves are covered separately by J-03, J-04, and J-05.
export const j19: Journey = {
	id: 'J-19',
	slug: 'seal-and-send-a-whatsapp-agreement',
	name: 'Seal and send a WhatsApp agreement for signing',
	category: 'Signing',
	status: 'ready',
	difficulty: 'advanced',
	duration: '~10 min (execution; setup may take longer)',
	purpose:
		'Confirm that a requester can open a WhatsApp-originated agreement, review its details, and initiate signing using their passkey, completing payment upfront if their available credits are insufficient.',
	scope:
		'Opening the review link; signing in; reviewing the agreement, its signers and who pays; confirming credit coverage; sending for signing with the MIMI passkey; and, when credits are short, paying by M-Pesa or card before the agreement is sent.',
	exclusions:
		'Signing the agreement as a signer (J-20, J-21); the structured agreement form (J-22); and standard in-app requests (J-01).',
	prerequisites: [
		'A GoPaperless account you can sign in to',
		'A WhatsApp-originated review link for an agreement that lists you as the requester',
		'For the credit-covered scenario: a requester account whose credits cover all required signatures',
		'For the payment scenarios: a requester account whose credits do not cover all required signatures',
		'A Safaricom (M-Pesa) number you can approve a payment on',
		'A test card for the card-payment scenario',
	],
	preparation: [
		'Have the review link ready on the device where you will sign in.',
		'Know how many signatures the agreement needs and how many credits the requester has, so you can tell the covered and short cases apart.',
		'Use the appropriate account or credit balance for the scenario you are testing.',
		'For the paid path, be ready to approve an M-Pesa prompt or complete a card payment on the payment provider’s page.',
		'Use a test agreement because sending it for signing may be irreversible.',
	],
	testData: [
		'The review link for the agreement',
		'The names of the signers shown on the agreement',
		'An account with sufficient credits for the credit-covered scenario',
		'An account with insufficient credits for the payment scenarios',
		'The M-Pesa number and, for the card path, the test card details',
	],
	scenarios: [
		{
			id: 'open-review',
			name: 'Scenario 1 — Open and review the agreement',
			summary:
				'Open the review link, sign in, and review the drafted agreement, its signers and who pays.',
			steps: [
				{
					id: 'J19-01',
					title: 'Open the review link and sign in',
					featureId: 'F-20',
					instruction:
						'Open the review link you received, and sign in to GoPaperless if prompted.',
					expected:
						'After signing in, GoPaperless opens the review page for the agreement you were sent, not a generic page.',
				},
				{
					id: 'J19-02',
					title: 'Review the agreement, signers and who pays',
					featureId: 'F-20',
					instruction:
						'Review the document, the list of signers and their roles, and the “Pay for signers” setting.',
					expected:
						'The document opens for review, each signer is listed with a role, and the page shows whether you are paying for the signers or each signer pays for themselves.',
				},
			],
		},
		{
			id: 'send-covered',
			name: 'Scenario 2 — Send for signing when credits cover it',
			summary:
				'When your credits cover the signatures, send the agreement for signing with your passkey.',
			steps: [
				{
					id: 'J19-03',
					title: 'Confirm your credits cover the signatures',
					featureId: 'F-20',
					instruction:
						'Use an account with enough credits to cover all required signatures and check the credits line on the review page.',
					expected:
						'The page shows that your credits cover all required signatures, so no additional payment is required.',
				},
				{
					id: 'J19-04',
					title: 'Send the agreement for signing with your passkey',
					featureId: 'F-11',
					instruction:
						'Choose to send the agreement for signing, and approve the MIMI passkey prompt when it appears.',
					expected:
						'The agreement is sent. GoPaperless confirms the sending outcome, and the agreement is available for the signers to access.',
					extras: [
						{
							kind: 'warning',
							text:
								'Sending for signing cannot be undone. Use only a test agreement with no real personal information.',
						},
						{
							kind: 'troubleshooting',
							text:
								'If the passkey prompt does not appear or reports that MIMI is not answering, record the issue. Do not assume the agreement was sent.',
						},
					],
				},
			],
		},
		{
			id: 'pay-mpesa',
			name: 'Scenario 3 — Pay by M-Pesa when credits are short',
			summary:
				'When your credits do not cover the signatures, pay by M-Pesa and continue with sending the agreement.',
			steps: [
				{
					id: 'J19-05',
					title: 'Pay by M-Pesa when your credits are short',
					featureId: 'F-20',
					instruction:
						'On a review page where your credits do not cover the signatures, select M-Pesa using your own number and choose to pay the amount shown.',
					expected:
						'The page shows the credit shortfall and the M-Pesa payment prompt appears on your phone for the amount shown.',
				},
				{
					id: 'J19-06',
					title: 'Complete payment and continue sending',
					featureId: 'F-20',
					instruction:
						'Approve the M-Pesa prompt with your PIN. Follow the next step presented to continue sending the agreement, and approve the MIMI passkey prompt if requested.',
					expected:
						'Record whether payment is confirmed, whether a receipt reference is displayed, whether the passkey prompt appears, and whether the agreement is successfully sent.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Verify whether payment confirmation automatically opens the passkey prompt or whether you must take another action to continue. Do not assume these steps are automatic.',
						},
					],
				},
			],
		},
		{
			id: 'pay-card',
			name: 'Scenario 4 — Pay by card when credits are short',
			summary:
				'When your credits do not cover the signatures, use card payment and continue with sending the agreement.',
			steps: [
				{
					id: 'J19-07',
					title: 'Pay by card instead',
					featureId: 'F-20',
					instruction:
						'On a review page where your credits are short, choose Card and complete the payment using the prepared test card on the payment provider’s page.',
					expected:
						'The card payment completes successfully and you are returned to the agreement workflow. Record any payment confirmation or reference displayed.',
				},
				{
					id: 'J19-08',
					title: 'Continue and send the agreement',
					featureId: 'F-11',
					instruction:
						'Continue sending the agreement and approve the MIMI passkey prompt when it appears.',
					expected:
						'You can continue through the sending flow. Record whether passkey confirmation is presented and whether the agreement is successfully sent.',
				},
			],
		},
		{
			id: 'unsuccessful-payment',
			name: 'Scenario 5 — Handle a cancelled payment',
			summary:
				'Cancel a payment attempt and observe what happens to the agreement and the available next actions.',
			steps: [
				{
					id: 'J19-09',
					title: 'Cancel the M-Pesa payment',
					featureId: 'F-20',
					instruction:
						'On an agreement where credits are short, start the M-Pesa payment and cancel the payment prompt before completing it.',
					expected:
						'The payment attempt does not complete successfully. Record the message or status displayed and whether the agreement remains available to review.',
				},
				{
					id: 'J19-10',
					title: 'Check the agreement and available next actions',
					featureId: 'F-20',
					instruction:
						'Return to the agreement review page if the application allows it, then inspect the payment status and available actions.',
					expected:
						'Record whether the agreement remains unsent, whether sending is blocked by insufficient credits, and whether another payment attempt or payment method is offered. Report what is displayed without assuming retry options are available.',
				},
			],
		},
	],
	featureIds: ['F-20', 'F-11'],
}
