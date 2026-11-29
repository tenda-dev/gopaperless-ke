
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Core journey: Register and obtain a Personal Digital Certificate.
// The certificate — including its one-time fee — is obtained entirely in Tendaworld
// onboarding (Nelson / SSO & Signing Integrations); GoPaperless only checks readiness.
// GoPaperless credits (F-04) are for signing documents, not certificate access.
export const j08: Journey = {
	id: 'J-08',
	slug: 'register-and-obtain-a-personal-digital-certificate',
	name: 'Register and obtain a Personal Digital Certificate',
	category: 'Accounts & Access',
	status: 'ready',
	tier: 'core',
	coreOrder: 2,
	difficulty: 'medium',
	duration: '~8 min',
	purpose: 'Follow a new customer from the GoPaperless registration entry point through onboarding, certificate payment and issuance, back to a GoPaperless account that is ready to sign.',
	scope: 'The observable onboarding flow and the transitions between its stages: registering from GoPaperless, completing onboarding on tendaworld.com (account creation, Terms of Service, personal details), paying for the certificate, creating the Personal Digital Certificate and a visible signature, and returning to GoPaperless ready to use. The certificate fee is paid in Tendaworld onboarding, not from GoPaperless signing credits. The signup bonus is noted.',
	exclusions: 'Logging in as an existing customer (J-11); resuming an interrupted signing after onboarding (J-10); wrong-account recovery (J-09); buying signing credits later (J-03, J-04).',
	prerequisites: [
		'A new user who does not yet have a GoPaperless account or certificate',
		'A Google account to register with',
		'A test M-Pesa number able to approve the certificate payment (reference shows KES 300)',
		'Personal details to enter (name, ID or passport number, phone)',
	],
	preparation: [
		'Open the GoPaperless login page.',
	],
	testData: [
		'A Google account not yet linked to GoPaperless',
		'A test M-Pesa number for the certificate payment',
		'Name, ID/passport number and phone to enter during onboarding',
	],
	scenarios: [
		{
			id: 'register-and-onboard',
			name: 'Scenario 1 — Register and complete onboarding',
			summary: 'Start registration in GoPaperless and complete account setup and personal details on tendaworld.com.',
			steps: [
				{
					id: 'J08-01',
					title: 'Choose Register',
					featureId: 'F-11',
					instruction: 'On the GoPaperless login page, choose **Register**.',
					expected: 'You are taken to Tendaworld onboarding to continue.',
				},
				{
					id: 'J08-02',
					title: 'Review the certificate offering',
					featureId: 'F-06',
					instruction: 'Read the Personal Digital Certificate offering shown during onboarding.',
					expected: 'The offering explains the certificate and its price (reference: KES 300 per year).',
				},
				{
					id: 'J08-03',
					title: 'Create your account with Google',
					featureId: 'F-11',
					instruction: 'Sign in or create your account using Google.',
					expected: 'Your Google account is linked to GoPaperless, and onboarding continues under your identity.',
				},
				{
					id: 'J08-04',
					title: 'Accept the Terms of Service',
					featureId: 'F-11',
					instruction: 'Open and accept the Terms of Service. Scroll to the end if required.',
					expected: 'You can accept the terms and continue onboarding.',
				},
				{
					id: 'J08-05',
					title: 'Enter your personal details',
					featureId: 'F-06',
					instruction: 'Enter the required personal details, including your name as it appears on your ID, ID or passport number, and phone number.',
					expected: 'Your details are accepted, and you can continue to payment.',
				},
			],
		},
		{
			id: 'pay-and-issue',
			name: 'Scenario 2 — Pay and receive the certificate',
			summary: 'Pay for the certificate, create it with a visible signature, and return to GoPaperless ready to sign.',
			steps: [
				{
					id: 'J08-06',
					title: 'Pay for the certificate',
					featureId: 'F-06',
					instruction: 'Choose mobile money and start the certificate payment (reference: KES 300).',
					expected: 'A payment prompt is sent to your phone, and the page waits for you to approve it.',
				},
				{
					id: 'J08-07',
					title: 'Approve the payment on your phone',
					featureId: 'F-06',
					instruction: 'Approve the M-Pesa prompt on your phone using your PIN.',
					expected: 'Payment is confirmed, and onboarding continues to certificate creation.',
				},
				{
					id: 'J08-08',
					title: 'Create your Personal Digital Certificate',
					featureId: 'F-06',
					instruction: 'Continue to certificate creation and create your Personal Digital Certificate.',
					expected: 'Your certificate is created for your identity.',
				},
				{
					id: 'J08-09',
					title: 'Add a visible signature',
					featureId: 'F-06',
					instruction: 'Create your visible signature by drawing, typing, or uploading it.',
					expected: 'Your visible signature is saved as part of your certificate.',
				},
				{
					id: 'J08-10',
					title: 'Finish and return to GoPaperless',
					featureId: 'F-06',
					instruction: 'Complete certificate issuance and continue back to GoPaperless.',
					expected: 'Your certificate is issued, and you return to GoPaperless with an account ready to sign.',
					extras: [
						{
							kind: 'checkpoint',
							text: 'A new account also receives a small signing-credit bonus (reference: 2 free certified signings).',
						},
					],
				},
			],
		},
		{
			id: 'interrupted-onboarding',
			name: 'Scenario 3 — Payment or details not completed',
			summary: 'Confirm that cancelling payment or leaving onboarding incomplete does not result in an issued certificate.',
			steps: [
				{
					id: 'J08-11',
					title: 'Cancel or fail the payment',
					featureId: 'F-06',
					instruction: 'At the payment step, decline the phone prompt, ignore it, or allow it to fail.',
					expected: 'No certificate is issued, and you are not returned to GoPaperless with an account ready to sign.',
				},
				{
					id: 'J08-12',
					title: 'Leave onboarding incomplete',
					featureId: 'F-06',
					instruction: 'Leave onboarding before certificate creation is complete. For example, leave required details blank or stop before creating the certificate.',
					expected: 'Onboarding remains incomplete. You cannot continue to GoPaperless as a certificate-ready account until the missing step is completed.',
					extras: [
						{
							kind: 'troubleshooting',
							text: 'If you had already started a signing request before onboarding, returning to it is covered by J-10.',
						},
					],
				},
			],
		},
	],
	featureIds: ['F-11', 'F-06'],
}
