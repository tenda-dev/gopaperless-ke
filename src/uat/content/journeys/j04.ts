
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Core journey: Purchase credits using DPO card payment.
// Covers card purchases, payment confirmation, and credit balance updates.
export const j04: Journey = {
	id: 'J-04',
	slug: 'purchase-credits-using-dpo-card-payment',
	name: 'Purchase credits using DPO card payment',
	category: 'Payments & Credits',
	status: 'ready',
	difficulty: 'medium',
	duration: '~6 min',
	purpose: 'Buy certified-signature credits using your debit or credit card so you have credits available to sign documents.',
	scope: 'Buy credits using a card. Choose how many credits you want, pay on the card payment page hosted by DPO, return to GoPaperless, wait for the payment to be confirmed, and check that your balance has increased. This journey also covers both Top up entry points and checking the quantity and price.',
	exclusions: 'Mobile money payments, including Airtel Money (J-03); how mobile-money numbers are routed (J-05); registration or onboarding.',
	prerequisites: [
		'A GoPaperless account you can log into',
		'You have completed GoPaperless onboarding and can open the application',
		'A valid debit or credit card you can use to complete a real payment on the hosted payment page',
		'You know the price per certified signature for this test environment',
	],
	preparation: [
		'Log in to GoPaperless.',
		'Have your card ready and note your current certified-signature balance.',
		'Confirm the price per certified signature for this environment before you start.',
	],
	testData: [
		'A card you can use to complete a payment on the hosted payment page',
		'The expected price per certified signature for this environment',
	],
	scenarios: [
		{
			id: 'card-purchase',
			name: 'Scenario 1 — Successfully purchase credits using a card',
			summary: 'Buy credits using a card and confirm that your balance increases.',
			steps: [
				{
					id: 'J04-01',
					title: 'Open the top-up dialog',
					featureId: 'F-04',
					instruction: 'Open the credit top-up dialog using either the **Top up** button in the sidebar account area or the one on the Dashboard credits card.',
					expected: 'The credit purchase dialog opens.',
				},
				{
					id: 'J04-02',
					title: 'Choose a quantity and check the price',
					featureId: 'F-04',
					instruction: 'Choose how many certified signatures you want to buy and check the total.',
					expected: 'The total updates to reflect the quantity you selected.',
					extras: [
						{ kind: 'checkpoint', text: 'The total matches the quantity multiplied by the unit price confirmed for this environment. Do not assume a fixed price.' },
					],
				},
				{
					id: 'J04-03',
					title: 'Choose Card',
					featureId: 'F-02',
					instruction: 'Select **Card** as your payment method.',
					expected: 'Card is selected, and you can continue to the card payment page.',
				},
				{
					id: 'J04-04',
					title: 'Continue to card payment',
					featureId: 'F-02',
					instruction: 'Select **Continue to card payment**.',
					expected: 'You are redirected to the card payment page hosted by DPO. You are no longer on a GoPaperless screen.',
				},
				{
					id: 'J04-05',
					title: 'Complete the card payment',
					featureId: 'F-02',
					instruction: 'Enter your card details on the hosted payment page and complete the payment.',
					expected: 'The payment page processes your payment and redirects you back towards GoPaperless.',
				},
				{
					id: 'J04-06',
					title: 'Wait for GoPaperless to confirm your payment',
					featureId: 'F-02',
					instruction: 'Wait on the GoPaperless screen that appears after you return.',
					expected: 'GoPaperless shows that it is checking your payment with the payment partner. It does not yet confirm that the payment succeeded.',
					extras: [
						{ kind: 'checkpoint', text: 'Returning to GoPaperless does not mean the payment succeeded. GoPaperless must confirm the result with the payment partner before treating it as paid.' },
					],
				},
				{
					id: 'J04-07',
					title: 'Check the payment result',
					featureId: 'F-02',
					instruction: 'Wait for the payment result and select **Continue** if prompted.',
					expected: 'GoPaperless confirms that the payment was successful.',
				},
				{
					id: 'J04-08',
					title: 'Return to where you started',
					featureId: 'F-04',
					instruction: 'Continue through GoPaperless when prompted.',
					expected: 'You return to the screen you started from, or to the document you were working on.',
				},
				{
					id: 'J04-09',
					title: 'Check your credit balance',
					featureId: 'F-04',
					instruction: 'Check your certified-signature balance.',
					expected: 'Your balance has increased by exactly the number of credits you purchased.',
					extras: [
						{ kind: 'checkpoint', text: 'A successful payment must add the purchased credits only once.' },
					],
				},
			],
		},
		{
			id: 'entry-points',
			name: 'Scenario 2 — Verify the available purchase entry points',
			summary: 'Confirm that both Top up buttons open the same purchase experience.',
			steps: [
				{
					id: 'J04-10',
					title: 'Open Top up from the sidebar',
					featureId: 'F-04',
					instruction: 'Select **Top up** in the account area of the sidebar.',
					expected: 'The credit purchase dialog opens.',
				},
				{
					id: 'J04-11',
					title: 'Close the dialog without buying',
					featureId: 'F-04',
					instruction: 'Close the dialog without selecting a payment method or making a purchase.',
					expected: 'The dialog closes without purchasing any credits.',
				},
				{
					id: 'J04-12',
					title: 'Open Top up from the Dashboard',
					featureId: 'F-04',
					instruction: 'Open the Dashboard and select **Top up** on the credits card.',
					expected: 'The same credit purchase dialog opens.',
				},
			],
		},
		{
			id: 'quantity-and-price',
			name: 'Scenario 3 — Verify quantity and price calculation',
			summary: 'Confirm that the total matches the selected quantity and configured unit price.',
			steps: [
				{
					id: 'J04-13',
					title: 'Open the purchase dialog',
					featureId: 'F-04',
					instruction: 'Open the credit top-up dialog.',
					expected: 'The purchase dialog opens.',
				},
				{
					id: 'J04-14',
					title: 'Try different quantities',
					featureId: 'F-04',
					instruction: 'Select a few different quantities of certified signatures, one after another.',
					expected: 'The displayed total changes each time you select a different quantity.',
				},
				{
					id: 'J04-15',
					title: 'Check the total',
					featureId: 'F-04',
					instruction: 'Compare the displayed total with the selected quantity and the price per certified signature for this environment.',
					expected: 'The total matches the configured unit price multiplied by the quantity you selected.',
					extras: [
						{ kind: 'checkpoint', text: 'Confirm the unit price for this environment before checking the total. Do not assume a fixed amount.' },
					],
				},
			],
		},
		{
			id: 'credit-allocation',
			name: 'Scenario 4 — Verify credit allocation after a successful payment',
			summary: 'Confirm that a successful card payment adds exactly the number of credits purchased.',
			steps: [
				{
					id: 'J04-16',
					title: 'Record your current balance',
					featureId: 'F-04',
					instruction: 'Note your certified-signature balance before making a purchase.',
					expected: 'You have a starting balance to compare against after the purchase.',
				},
				{
					id: 'J04-17',
					title: 'Buy a known quantity by card',
					featureId: 'F-02',
					instruction: 'Buy a known quantity of certified signatures using the successful card-payment flow from Scenario 1.',
					expected: 'The card payment completes, and GoPaperless confirms that it was successful.',
				},
				{
					id: 'J04-18',
					title: 'Check the balance increase',
					featureId: 'F-04',
					instruction: 'Once GoPaperless confirms the payment, check your certified-signature balance again.',
					expected: 'Your balance has increased by exactly the quantity you purchased, and the credits were added only after the payment was confirmed as successful.',
				},
			],
		},
	],
	featureIds: ['F-02', 'F-03', 'F-04'],
}
