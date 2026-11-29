
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Canonical J-20 — Ready. Covers the signer-side flow for WhatsApp-originated
// agreements (Tuandikiane): open the signing link, review the agreement and
// signing details, and sign using an existing MIMI identity. When the signer is
// responsible for their own signature, they may use available credits or pay
// through M-Pesa. Maps to F-20 (WhatsApp signing), F-08 (signing), and F-11
// (MIMI passkey), all Nelson's team. Payment within this flow is part of F-20;
// payment rails themselves are covered separately by J-03, J-04, and J-05.
export const j20: Journey = {
	id: 'J-20',
	slug: 'sign-a-whatsapp-agreement-with-mimi',
	name: 'Sign a WhatsApp agreement with your MIMI identity',
	category: 'Signing',
	status: 'ready',
	difficulty: 'medium',
	duration: '~10 min',
	purpose:
		'Confirm that a signer who already has a MIMI identity can open a WhatsApp-originated signing link, review the agreement and their signing details, and sign using their passkey — paying for their own signature first when it is not covered for them.',
	scope:
		'Opening the signing link from WhatsApp; reviewing the agreement, signer details and payment responsibility; signing with the MIMI passkey; confirming the signing outcome; and, when the signer must pay, using their own credits or paying by M-Pesa before signing.',
	exclusions:
		'Signing without an existing MIMI identity (J-21); sending the agreement as the requester (J-19); and creating an agreement using the structured agreement form (J-22).',
	prerequisites: [
		'A signer account that already has a MIMI identity and passkey',
		'A WhatsApp-originated signing link that invites the signer to sign',
		'For the credit-covered scenario: an agreement where the signer is responsible for their signature and has enough credits to cover it',
		'For the payment scenario: an agreement where the signer is responsible for their signature and does not have enough credits to cover it',
		'A Safaricom (M-Pesa) number the signer can approve a payment on, for the payment scenario',
	],
	preparation: [
		'Open the signing link on the device that holds the signer’s MIMI passkey.',
		'Confirm whether the requester is paying for the signatures or whether you are expected to cover your own signature.',
		'For the credit-covered scenario, ensure the signer has enough credits to cover their signature.',
		'For the payment scenario, ensure the signer does not have enough credits and have their M-Pesa number ready.',
		'Use a test agreement because signing cannot be undone.',
	],
	testData: [
		'The WhatsApp signing link',
		'The signer’s name and the role they are asked to sign as',
		'The name of the test agreement',
		'An account with sufficient credits for the credit-covered scenario',
		'An account with insufficient credits for the payment scenario',
		'The M-Pesa number for the payment scenario',
	],
	scenarios: [
		{
			id: 'open-sign',
			name: 'Scenario 1 — Open the signing link and review',
			summary:
				'Open the WhatsApp signing link and review the agreement, your signing details and who is paying.',
			steps: [
				{
					id: 'J20-01',
					title: 'Open the signing link from WhatsApp',
					featureId: 'F-20',
					instruction:
						'Open the signing link from the WhatsApp message and continue in the browser if asked.',
					expected:
						'The signing page opens for the agreement you were invited to sign, showing the document and the role you are asked to sign as.',
				},
				{
					id: 'J20-02',
					title: 'Review the agreement and your signing details',
					featureId: 'F-08',
					instruction:
						'Review the agreement content, confirm your name and signing role, inspect the signature shown for you, and check who is responsible for paying for the signature.',
					expected:
						'You can review the agreement, identify yourself and your signing role, see the signature presented for you, and determine whether the requester is paying or you are expected to pay for your signature.',
				},
			],
		},
		{
			id: 'sign-mimi',
			name: 'Scenario 2 — Sign with your MIMI passkey',
			summary:
				'Sign an agreement covered by the requester or otherwise available for signing without requiring you to make an additional payment.',
			steps: [
				{
					id: 'J20-03',
					title: 'Sign with your MIMI passkey',
					featureId: 'F-11',
					instruction:
						'Choose to sign and approve the MIMI passkey prompt when it appears.',
					expected:
						'The passkey confirmation completes and GoPaperless displays the signing outcome. Record the status or confirmation message shown.',
					extras: [
						{
							kind: 'warning',
							text:
								'Signing cannot be undone. Use only a test agreement with no real personal information.',
						},
						{
							kind: 'troubleshooting',
							text:
								'If the passkey prompt does not appear or reports that MIMI is not answering, record the issue. Do not assume the document was signed.',
						},
					],
				},
			],
		},
		{
			id: 'signer-covered',
			name: 'Scenario 3 — Sign using your own credits',
			summary:
				'When you are responsible for your own signature but have enough credits, sign without making an additional payment.',
			steps: [
				{
					id: 'J20-04',
					title: 'Confirm your credits cover your signature',
					featureId: 'F-20',
					instruction:
						'Open an agreement where you are responsible for your own signature and have enough credits. Check the credits information before signing.',
					expected:
						'The page shows that your available credits cover your signature and no additional payment is requested.',
				},
				{
					id: 'J20-05',
					title: 'Sign using your credits',
					featureId: 'F-11',
					instruction:
						'Choose to sign and approve the MIMI passkey prompt when it appears.',
					expected:
						'The signing flow completes without requesting an additional payment. Record the signing confirmation and any credit information displayed.',
					extras: [
						{
							kind: 'warning',
							text:
								'Signing cannot be undone. Use only a test agreement with no real personal information.',
						},
					],
				},
			],
		},
		{
			id: 'signer-pays',
			name: 'Scenario 4 — Pay for your own signature using M-Pesa',
			summary:
				'When the requester is not covering your signature and your credits are insufficient, pay using M-Pesa before signing.',
			steps: [
				{
					id: 'J20-06',
					title: 'Pay for your signature using M-Pesa',
					featureId: 'F-20',
					instruction:
						'On an agreement where you must cover your own signature and your credits are insufficient, select M-Pesa using your own number and choose to pay the amount shown.',
					expected:
						'The page shows the credit shortfall and an M-Pesa payment prompt appears on your phone for the amount displayed.',
				},
				{
					id: 'J20-07',
					title: 'Complete payment and continue signing',
					featureId: 'F-11',
					instruction:
						'Approve the M-Pesa prompt with your PIN. Follow the next step presented to continue signing and approve the MIMI passkey prompt when it appears.',
					expected:
						'Record whether payment is confirmed, whether a receipt reference is displayed, whether the passkey prompt appears, and whether your signature is successfully completed.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Verify whether payment confirmation automatically opens the passkey prompt or whether you must take another action to continue signing. Do not assume the sequence is automatic.',
						},
						{
							kind: 'warning',
							text:
								'Only approve the payment for the test agreement and the amount shown on the payment prompt.',
						},
					],
				},
			],
		},
		{
			id: 'signer-payment-cancelled',
			name: 'Scenario 5 — Handle a cancelled payment',
			summary:
				'Cancel an M-Pesa payment attempt and observe whether signing remains blocked and what options are available.',
			steps: [
				{
					id: 'J20-08',
					title: 'Cancel the M-Pesa payment',
					featureId: 'F-20',
					instruction:
						'On an agreement where you are responsible for your signature and your credits are insufficient, start the M-Pesa payment and cancel the payment prompt before completing it.',
					expected:
						'The payment attempt does not complete successfully. Record the message or status displayed and whether the agreement remains available for review.',
				},
				{
					id: 'J20-09',
					title: 'Check the signing status and available actions',
					featureId: 'F-20',
					instruction:
						'Return to the signing page if the application allows it and inspect the payment status and available signing actions.',
					expected:
						'Record whether signing remains blocked due to insufficient credits, whether the agreement remains unsigned, and whether another payment attempt or payment method is offered. Report what is displayed without assuming retry options are available.',
				},
			],
		},
	],
	featureIds: ['F-20', 'F-08', 'F-11'],
}
