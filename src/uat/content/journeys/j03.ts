
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Core journey: Purchase credits using mobile money.
// Covers first-time and repeat purchases, payment confirmation, and balance updates.
export const j03: Journey = {
	id: 'J-03',
	slug: 'purchase-credits-using-mobile-money',
	name: 'Purchase credits using mobile money',
	category: 'Payments & Credits',
	status: 'ready',
	difficulty: 'medium',
	duration: '~6 min',
	purpose: 'Buy certified-signature credits using your mobile-money account so you have credits available to sign documents.',
	scope: 'Buying credits by mobile money. Scenario A covers a first purchase, where your provider (M-Pesa or Airtel Money) may be detected automatically or need to be selected. Scenario B covers a later purchase using the same number, where the provider is remembered. Both Top up entry points are covered.',
	exclusions: 'Paying by card (J-04), how mobile-money numbers are routed to a provider (J-05), and sponsored signing (J-07).',
	prerequisites: [
		'A GoPaperless account you can log into',
		'Completed GoPaperless onboarding and access to the Dashboard',
		'A mobile-money account you can use to approve a payment',
		'The price per certified signature for this test environment',
	],
	preparation: [
		'Log in to GoPaperless and open the Dashboard.',
		'Have your mobile-money phone ready and note your current certified-signature balance.',
		'Confirm the price per certified signature for this environment before you start.',
	],
	testData: [
		'A mobile-money number you can approve a payment on (M-Pesa or Airtel Money)',
		'The expected price per certified signature for this environment',
	],
	scenarios: [
		{
			id: 'first-purchase',
			name: 'Scenario A — First mobile-money purchase',
			summary: 'Buy credits for the first time, select your provider if asked, and confirm your balance increases.',
			steps: [
				{
					id: 'J03-01',
					title: 'Open the top-up dialog',
					featureId: 'F-04',
					instruction: 'Open the credit top-up dialog using either the **Top up** button in the account area of the sidebar or the **Top up** button on the credits card on the Dashboard.',
					expected: 'The credit purchase dialog opens.',
					extras: [
						{ kind: 'checkpoint', text: 'Both Top up buttons open the same purchase dialog. Open each one once to confirm they both work.' },
					],
				},
				{
					id: 'J03-02',
					title: 'Choose how many signatures to buy',
					featureId: 'F-04',
					instruction: 'Choose how many certified signatures you want to buy.',
					expected: 'The displayed total updates to match the quantity you selected.',
					extras: [
						{ kind: 'checkpoint', text: 'The total should equal the unit price multiplied by the quantity. Check it against the price you confirmed for this environment; do not assume a fixed amount.' },
					],
				},
				{
					id: 'J03-03',
					title: 'Choose Mobile money',
					featureId: 'F-01',
					instruction: 'Choose **Mobile money** as your payment method.',
					expected: 'A field for entering your mobile-money phone number is shown.',
				},
				{
					id: 'J03-04',
					title: 'Enter your mobile-money number',
					featureId: 'F-03',
					instruction: 'Enter the mobile-money number you will use to approve the payment.',
					expected: 'If the number is valid a green checkmark appears.',
					extras: [
						{ kind: 'checkpoint', text: 'If a provider is shown, it should match your number’s network.' },
					],
				},
				{
					id: 'J03-05',
					title: 'Choose your provider if asked',
					featureId: 'F-03',
					instruction: 'If asked to choose a provider, select **M-Pesa** or **Airtel Money** to match your number.',
					expected: 'Your chosen provider is selected and you can continue. If your provider was detected automatically, no choice is needed.',
				},
				{
					id: 'J03-06',
					title: 'Confirm the purchase',
					featureId: 'F-01',
					instruction: 'Confirm the purchase to start the payment.',
					expected: 'GoPaperless starts the payment. This does not mean the payment has succeeded yet.',
					extras: [
						{ kind: 'checkpoint', text: 'The amount being charged should match the total shown before you confirmed the purchase.' },
					],
				},
				{
					id: 'J03-07',
					title: 'Approve the payment on your phone',
					featureId: 'F-01',
					instruction: 'When the mobile-money request arrives on your phone, approve it by entering your PIN).',
					expected: 'Your phone receives a mobile-money prompt for the amount shown, and you can approve it.',
					extras: [
						{ kind: 'troubleshooting', text: 'If your environment provides a reliable way to cancel or decline the request on your phone, you can check that GoPaperless does not confirm the payment or add credits. Do not force a failure any other way.' },
					],
				},
				{
					id: 'J03-08',
					title: 'Wait for confirmation',
					featureId: 'F-01',
					instruction: 'Return to GoPaperless and wait for it to check the payment.',
					expected: 'GoPaperless shows that it is waiting for the payment and does not yet show that the payment succeeded.',
					extras: [
						{ kind: 'checkpoint', text: 'The waiting (pending) state is different from the success state. Your credits should not change while the payment is still pending.' },
					],
				},
				{
					id: 'J03-09',
					title: 'Check the payment succeeded',
					featureId: 'F-01',
					instruction: 'Wait for the payment result.',
					expected: 'GoPaperless confirms that the payment was successful.',
				},
				{
					id: 'J03-10',
					title: 'Continue',
					featureId: 'F-04',
					instruction: 'Choose **Continue**.',
					expected: 'You return to your credits, and the purchase dialog closes.',
				},
				{
					id: 'J03-11',
					title: 'Check your balance increased',
					featureId: 'F-04',
					instruction: 'Check your certified-signature balance.',
					expected: 'Your balance has increased by exactly the number of signatures you purchased.',
					extras: [
						{ kind: 'checkpoint', text: 'A single payment must add credits only once.' },
					],
				},
			],
		},
		{
			id: 'subsequent-purchase',
			name: 'Scenario B — Later purchase from a remembered number',
			summary: 'Buy credits again using the same number and confirm the provider is remembered without having to choose it again.',
			steps: [
				{
					id: 'J03-12',
					title: 'Open Top up again',
					featureId: 'F-04',
					instruction: 'Open the credit top-up dialog using either Top up button.',
					expected: 'The credit purchase dialog opens.',
				},
				{
					id: 'J03-13',
					title: 'Choose a quantity',
					featureId: 'F-04',
					instruction: 'Choose how many certified signatures you want to buy.',
					expected: 'The displayed total updates to match the quantity you selected.',
				},
				{
					id: 'J03-14',
					title: 'Choose Mobile money',
					featureId: 'F-01',
					instruction: 'Choose **Mobile money**.',
					expected: 'The mobile-money number field is shown.',
				},
				{
					id: 'J03-15',
					title: 'Enter the same number as before',
					featureId: 'F-03',
					instruction: 'Enter the same mobile-money number you used in Scenario A.',
					expected: 'Your provider is recognised automatically, and you are not asked to choose it again.',
					extras: [
						{ kind: 'checkpoint', text: 'For a number you have used before, you should not have to select M-Pesa or Airtel Money manually.' },
					],
				},
				{
					id: 'J03-16',
					title: 'Start the payment',
					featureId: 'F-01',
					instruction: 'Confirm the purchase to start the payment.',
					expected: 'GoPaperless starts the payment for the amount shown. The payment has not succeeded yet.',
				},
				{
					id: 'J03-17',
					title: 'Approve and wait',
					featureId: 'F-01',
					instruction: 'Approve the payment request on your phone, then wait for GoPaperless to check the payment.',
					expected: 'GoPaperless shows that it is waiting for the payment, then confirms when the payment succeeds.',
				},
				{
					id: 'J03-18',
					title: 'Complete and check your balance',
					featureId: 'F-04',
					instruction: 'Choose **Continue**, then check your certified-signature balance.',
					expected: 'Your balance has increased by exactly the number of signatures you purchased this time.',
				},
			],
		},
	],
}
