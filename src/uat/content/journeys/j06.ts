
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Core journey: Manage and consume signing entitlements.
// Covers credit balances, credit consumption after signing, and the no-credit gate.
export const j06: Journey = {
	id: 'J-06',
	slug: 'manage-and-consume-signing-entitlements',
	name: 'Manage and consume signing entitlements',
	category: 'Payments & Credits',
	status: 'ready',
	difficulty: 'medium',
	duration: '~8 min',
	purpose: 'Confirm that your signing credit balance is accurate and that exactly one credit is used for each successful signing, never when you start signing or a signing request.',
	scope: 'View your signing credit balance, confirm that a credit is used only after you successfully complete a signing, verify that each completed signing uses exactly one credit, and confirm that you are prompted to top up when you have no credits. Credits are only reserved or released when a requester sponsors signers, which is covered in J-07.',
	exclusions: 'Buying credits (J-03, J-04); sponsoring signers, including credit reservation and release (J-07).',
	prerequisites: [
		'A GoPaperless account you can log into',
		'A known certified-signature balance provided through admin-granted test credits (do not use real purchased credits)',
		'A document you can complete a signing with',
	],
	preparation: [
		'Log in to GoPaperless.',
		'Note your available certified-signature balance before starting.',
		'Have a document ready to sign.',
	],
	testData: [
		'Your starting credit balance',
		'A document you can sign',
	],
	scenarios: [
		{
			id: 'view-balance',
			name: 'Scenario 1 — View your signing credit balance',
			summary: 'Confirm that your available balance is consistent across the app and that no credits are reserved.',
			steps: [
				{
					id: 'J06-01',
					title: 'Open your credits summary',
					featureId: 'F-04',
					instruction: 'Open the credits summary using the credits card in the sidebar.',
					expected: 'Your available signing credit balance is displayed.',
				},
				{
					id: 'J06-02',
					title: 'Check the Dashboard credits card',
					featureId: 'F-04',
					instruction: 'Open the Dashboard and check the credits card.',
					expected: 'The same available balance is shown as in the credits summary.',
					extras: [
						{ kind: 'checkpoint', text: 'Reserved credits should be zero. Credits are only reserved when you sponsor signers, which is covered in J-07.' },
					],
				},
			],
		},
		{
			id: 'spend-after-signing',
			name: 'Scenario 2 — A credit is used only after you finish signing',
			summary: 'Starting a signing does not use a credit. Completing it successfully uses exactly one.',
			steps: [
				{
					id: 'J06-03',
					title: 'Note your balance',
					featureId: 'F-04',
					instruction: 'With at least one credit available, note your current balance.',
					expected: 'You have a starting balance you can compare against.',
				},
				{
					id: 'J06-04',
					title: 'Start signing without completing it',
					featureId: 'F-04',
					instruction: 'Start signing the document, but stop before completing the signing. Check your credit balance again.',
					expected: 'Your balance remains unchanged. Starting to sign does not use a credit.',
					extras: [
						{ kind: 'checkpoint', text: 'As a self-paying signer, you should not have credits reserved or consumed while a signing is still in progress.' },
					],
				},
				{
					id: 'J06-05',
					title: 'Complete the signing',
					featureId: 'F-04',
					instruction: 'Complete the signing, then check your balance again.',
					expected: 'Your balance decreases by exactly one credit after the signing succeeds.',
					extras: [
						{ kind: 'troubleshooting', text: 'A credit should be deducted after a successful signing. If the signing completes but your balance does not decrease, report it as a finding rather than treating it as expected behaviour.' },
					],
				},
			],
		},
		{
			id: 'no-credits-blocks',
			name: 'Scenario 3 — No credits prompts you to top up',
			summary: 'Confirm that you cannot start signing without credits and are prompted to top up.',
			steps: [
				{
					id: 'J06-06',
					title: 'Start with no credits',
					featureId: 'F-04',
					instruction: 'Using an account with no signing credits, start the signing action.',
					expected: 'GoPaperless displays the no-credits message and a Top up option instead of allowing you to sign.',
					extras: [
						{ kind: 'troubleshooting', text: 'An account with no credits must be prepared by an administrator. Ask them to provide an account with a zero balance or clear its test credits before running this step.' },
					],
				},
				{
					id: 'J06-07',
					title: 'Confirm you cannot continue signing',
					featureId: 'F-04',
					instruction: 'Try to continue signing without topping up.',
					expected: 'You cannot proceed with signing until you have credits. The Top up prompt prevents you from continuing.',
				},
			],
		},
		{
			id: 'one-credit-per-signing',
			name: 'Scenario 4 — One signing uses exactly one credit',
			summary: 'Confirm that a completed signing uses one credit only, even if you refresh your balance.',
			steps: [
				{
					id: 'J06-08',
					title: 'Complete one signing',
					featureId: 'F-04',
					instruction: 'Starting from a known balance, complete one signing.',
					expected: 'Your balance decreases by exactly one credit.',
				},
				{
					id: 'J06-09',
					title: 'Refresh your balance',
					featureId: 'F-04',
					instruction: 'Reopen or refresh the credits view several times.',
					expected: 'Your balance remains unchanged. The completed signing is counted once, and refreshing does not deduct another credit.',
				},
			],
		},
	],
	featureIds: ['F-04'],
}
