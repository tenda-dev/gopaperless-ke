
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Core journey: Resolve and route mobile payments.
// Covers provider detection, mobile-money routing, repeat payments, and phone exceptions.
export const j05: Journey = {
	id: 'J-05',
	slug: 'resolve-and-route-mobile-payments',
	name: 'Resolve and route mobile payments',
	category: 'Payments & Credits',
	status: 'ready',
	difficulty: 'advanced',
	duration: 'Not yet estimated',
	purpose: 'Confirm that GoPaperless identifies the correct mobile-money provider for a phone number and routes payments correctly, including when an administrator overrides the default routing.',
	scope: 'First-time payment routing, Airtel Money (DPO) confirmation and repeat payments, unsupported or unrecognised numbers, and administrator-managed phone exceptions. M-Pesa payments through Daraja do not require a confirmation or repeat-payment step.',
	exclusions: 'Buying credits, checking prices or balances (J-03), and card payments (J-04).',
	prerequisites: [
		'For payment scenarios (S01–S04, S06, S08 and S09), the UAT coordinator has confirmed that the test environment, phone routing, M-Pesa and Airtel Money are ready.',
		'For payment scenarios, you are signed in, have completed onboarding and can open Top up.',
		'S05 and S07 have their own setup requirements, listed in their first steps. S07 requires administrator access.',
	],
	preparation: [
		'To prepare a payment scenario, open Top up, choose a quantity and select Mobile money. For Airtel Money, the total must be at least KES 10.',
		'If Resume payment appears, select **Start over** unless a step tells you otherwise.',
		'Use only phone numbers whose owners have agreed to participate. Confirm whether the test will charge real money.',
		'A payment is successful only when GoPaperless displays **Payment confirmed**. A message on the phone alone is not enough.',
		'If **Still waiting for payment confirmation** appears, select **Retry payment** to check the status. Do not start another payment. If the status remains unresolved, mark the step Blocked.',
		'If a payment fails, is cancelled or is left unapproved, stop the scenario and tell the coordinator.',
	],
	testData: [
		'<SAF-A>: a Safaricom number that has not moved networks and has no phone exception (S01)',
		'<AIR-A>: a fresh Airtel number that has not moved networks (S02, S03)',
		'<AIR-B>: a different fresh Airtel number controlled by the team (S04)',
		'<INCOMPLETE>, such as +254 12, and <UNSUPPORTED>, a valid random UK number (S05)',
		'<UNRECOGNISED>: a random Telkom Kenya number beginning 077 (S06)',
		'<ADMIN-CHECK>: a number reserved for the administrator check, with no exception (S07)',
		'<PORTED-TO-AIRTEL>: a fresh number with a Safaricom-style prefix, now on Airtel, with Airtel Money (S08)',
		'<PORTED-TO-SAFARICOM>: a fresh number with an Airtel-style prefix, now on Safaricom, with M-Pesa (S09)',
	],
	scenarios: [
		{
			id: 'safaricom-mpesa',
			name: 'S01: First Safaricom payment',
			summary: 'Pay directly through M-Pesa without a provider confirmation step.',
			steps: [
				{
					id: 'J05-01',
					title: 'Enter the number',
					featureId: 'F-03',
					instruction: 'Open Top up and enter `<SAF-A>`.',
					expected: '**M-Pesa · Kenya** appears. There is no provider choice or **Change** option, and the button reads **Continue**.',
					extras: [
						{ kind: 'checkpoint', text: 'Before starting, make sure the payment setup requirements in Prerequisites and Preparation are met and an M-Pesa phone is available. Use <SAF-A>: a Safaricom number that has not moved networks and has no phone exception.' },
					],
				},
				{
					id: 'J05-02',
					title: 'Send the payment request',
					featureId: 'F-01',
					instruction: 'Select **Continue** once.',
					expected: 'An M-Pesa payment request is sent without another confirmation step. GoPaperless waits for the payment result and does not yet show success.',
					extras: [
						{ kind: 'warning', text: 'If **Still waiting for payment confirmation** appears, select **Retry payment** to check the status. Do not start another payment. If it remains unresolved, mark the step Blocked. If the payment fails, is cancelled or is left unapproved, stop and tell the coordinator. They must retire the number; do not try it again.' },
					],
				},
				{
					id: 'J05-03',
					title: 'Approve the payment',
					featureId: 'F-01',
					instruction: 'Check the amount, approve the payment on your phone and wait.',
					expected: 'The amount is correct, and **Payment confirmed** appears in GoPaperless.',
					extras: [
						{ kind: 'warning', text: 'If **Still waiting for payment confirmation** appears, select **Retry payment** to check the status. Do not start another payment. If it remains unresolved, mark the step Blocked. If the payment fails, is cancelled or is left unapproved, stop and tell the coordinator. They must retire the number; do not try it again.' },
					],
				},
			],
		},
		{
			id: 'airtel-first',
			name: 'S02: First Airtel payment',
			summary: 'Detect Airtel Money, confirm the provider and complete a payment.',
			steps: [
				{
					id: 'J05-04',
					title: 'Enter the number',
					featureId: 'F-03',
					instruction: 'Open Top up and enter `<AIR-A>`.',
					expected: 'The number is accepted, and **Continue** is available. A provider name is not shown yet.',
					extras: [
						{ kind: 'checkpoint', text: 'Before starting, make sure the payment setup requirements in Prerequisites and Preparation are met and an Airtel Money phone is available. Use <AIR-A>: a fresh Airtel number that has not moved networks.' },
					],
				},
				{
					id: 'J05-05',
					title: 'Check the detected provider',
					featureId: 'F-03',
					instruction: 'Select **Continue**. If Airtel Money is displayed, do not select **Change**.',
					expected: '**Airtel Money · Kenya** appears with a **Change** option. The button reads **Confirm — pay** and shows the amount. No payment request has been sent to the phone yet.',
					extras: [
						{ kind: 'troubleshooting', text: 'If a payment request is sent at this step, stop, mark the step Blocked and ask the coordinator to confirm that the number was fresh.' },
					],
				},
				{
					id: 'J05-07',
					title: 'Confirm the payment',
					featureId: 'F-01',
					instruction: 'Select **Confirm — pay**.',
					expected: 'GoPaperless waits for the payment result, and an Airtel Money request arrives on the phone.',
					extras: [
						{ kind: 'warning', text: 'If **Still waiting for payment confirmation** appears, select **Retry payment** to check the status. Do not start another payment. If it remains unresolved, mark the step Blocked. If the payment fails, is cancelled or is left unapproved, stop and tell the coordinator. They must retire the number; do not try it again.' },
					],
				},
				{
					id: 'J05-08',
					title: 'Approve the payment',
					featureId: 'F-01',
					instruction: 'Check the amount, approve the payment on your phone and wait.',
					expected: 'The amount is correct, and **Payment confirmed** appears in GoPaperless.',
					extras: [
						{ kind: 'warning', text: 'If **Still waiting for payment confirmation** appears, select **Retry payment** to check the status. Do not start another payment. If it remains unresolved, mark the step Blocked. If the payment fails, is cancelled or is left unapproved, stop and tell the coordinator. They must retire the number; do not try it again.' },
					],
				},
			],
		},
		{
			id: 'airtel-repeat',
			name: 'S03: Repeat Airtel payment',
			summary: 'Confirm that provider confirmation is skipped after a successful payment. Run only after S02 passes.',
			steps: [
				{
					id: 'J05-09',
					title: 'Enter the same number again',
					featureId: 'F-03',
					instruction: 'Open Top up and enter `<AIR-A>` again.',
					expected: 'The number is accepted, and **Continue** is available.',
					extras: [
						{ kind: 'checkpoint', text: 'Before starting, the payment setup requirements apply. S02 must have passed in this test cycle, with no unsuccessful attempt since, and the earlier payment window must have closed. Reuse <AIR-A> from S02.' },
					],
				},
				{
					id: 'J05-10',
					title: 'Skip provider confirmation',
					featureId: 'F-03',
					instruction: 'Select **Continue** once. Do not select anything else.',
					expected: 'GoPaperless skips the provider choice and **Confirm — pay** steps, waits for the payment result, and sends one Airtel Money request to the phone.',
					extras: [
						{ kind: 'warning', text: 'If **Still waiting for payment confirmation** appears, select **Retry payment** to check the status. Do not start another payment. If it remains unresolved, mark the step Blocked. If the payment fails, is cancelled or is left unapproved, stop and tell the coordinator. They must retire the number; do not try it again.' },
					],
				},
				{
					id: 'J05-11',
					title: 'Approve the payment',
					featureId: 'F-01',
					instruction: 'Approve the payment on your phone and wait.',
					expected: '**Payment confirmed** appears in GoPaperless.',
					extras: [
						{ kind: 'warning', text: 'If **Still waiting for payment confirmation** appears, select **Retry payment** to check the status. Do not start another payment. If it remains unresolved, mark the step Blocked. If the payment fails, is cancelled or is left unapproved, stop and tell the coordinator. They must retire the number; do not try it again.' },
					],
				},
			],
		},
		{
			id: 'second-number',
			name: 'S04: Another number needs its own confirmation',
			summary: 'Confirm that a different number still requires provider confirmation. No payment is made.',
			steps: [
				{
					id: 'J05-12',
					title: 'Check the second number',
					featureId: 'F-03',
					instruction: 'Open Top up, enter `<AIR-B>` and select **Continue**.',
					expected: '**Airtel Money** and **Confirm — pay** appear. No payment request is sent automatically.',
					extras: [
						{ kind: 'checkpoint', text: 'Before starting, the payment setup requirements apply and S03 must have passed. Use the same GoPaperless account. You need <AIR-B>: a different fresh Airtel number controlled by the team, with a phone available to check for payment requests.' },
						{ kind: 'troubleshooting', text: 'If a payment request is sent without confirmation, ask the coordinator to check that the number was fresh before reporting the result.' },
					],
				},
				{
					id: 'J05-13',
					title: 'Leave the payment unconfirmed',
					featureId: 'F-03',
					instruction: 'Do not select **Confirm — pay**. Close the window and check the phone.',
					expected: 'The window closes, no payment request arrives, and no payment is confirmed.',
				},
			],
		},
		{
			id: 'invalid-numbers',
			name: 'S05: Invalid and unsupported numbers',
			summary: 'Confirm that incomplete and unsupported numbers cannot be used to start a payment.',
			steps: [
				{
					id: 'J05-14',
					title: 'Enter an incomplete number',
					featureId: 'F-03',
					instruction: 'Open Top up and enter `<INCOMPLETE>`.',
					expected: '**Continue** is disabled, and no provider is shown.',
					extras: [
						{ kind: 'checkpoint', text: 'Before starting, make sure you are signed in and can open Top up. You need <INCOMPLETE>, such as +254 12, and <UNSUPPORTED>, a validly formatted UK number supplied by the coordinator.' },
					],
				},
				{
					id: 'J05-15',
					title: 'Enter an unsupported number',
					featureId: 'F-03',
					instruction: 'Replace the number with `<UNSUPPORTED>`.',
					expected: '**Continue** remains disabled, and no payment starts.',
				},
			],
		},
		{
			id: 'unrecognised-network',
			name: 'S06: Unrecognised network (conditional)',
			summary: 'Confirm that an unrecognised network requires a provider choice. No payment is made.',
			steps: [
				{
					id: 'J05-16',
					title: 'Check that a provider must be selected',
					featureId: 'F-03',
					instruction: 'Open Top up, enter `<UNRECOGNISED>` and select **Continue**.',
					expected: '**Choose your mobile money provider** appears with provider options. **Select a provider to continue** is disabled.',
					extras: [
						{ kind: 'checkpoint', text: 'This scenario is conditional. Before starting, the payment setup requirements apply, and the coordinator must confirm that Airtel Money setup can display a provider list for this number. Use <UNRECOGNISED>: a fresh, team-controlled Telkom Kenya number beginning 077.' },
						{ kind: 'troubleshooting', text: 'Mark the step Blocked if the coordinator has not confirmed the setup, no suitable number is available, or an error prevents the provider list from appearing. Report any error.' },
					],
				},
				{
					id: 'J05-17',
					title: 'Leave the payment unpaid',
					featureId: 'F-03',
					instruction: 'Do not select a provider or proceed with payment. Close the window.',
					expected: 'No payment request is sent, and no payment is confirmed.',
				},
			],
		},
		{
			id: 'exception-form',
			name: 'S07: Administrator only: phone exceptions',
			summary: 'Add, reject, deactivate and delete phone exceptions. This checks the administrator form only; it is not setup for S08 or S09.',
			steps: [
				{
					id: 'J05-18',
					title: 'Try an incomplete number',
					featureId: 'F-03',
					instruction: 'Select **Add Phone exception** and enter only `+2547`.',
					expected: 'A hint asks you to enter a valid international number, and the submit button remains disabled.',
					extras: [
						{ kind: 'checkpoint', text: 'Administrator only. Operator: Bruno. This scenario makes no payment and does not set up S08 or S09. You need administrator access, and phone routing must be enabled; do not turn it off. Use <ADMIN-CHECK>: a number reserved for this check, with no exception. Open GoPaperless administration settings → Phone Number Exceptions → Manage phone exceptions.' },
					],
				},
				{
					id: 'J05-19',
					title: 'Try an invalid provider combination',
					featureId: 'F-03',
					instruction: 'Enter `<ADMIN-CHECK>` in full. Select **Airtel** and **Daraja**, then submit.',
					expected: '**Invalid phone number, mobile network, or provider.** appears, and no exception is added.',
				},
				{
					id: 'J05-20',
					title: 'Add the exception',
					featureId: 'F-03',
					instruction: 'Change the payment provider to **DPO** and submit.',
					expected: '**Phone exception added** appears. The entry shows **airtel · DPO** and **Active**.',
				},
				{
					id: 'J05-21',
					title: 'Check duplicate handling',
					featureId: 'F-03',
					instruction: 'Try to add the same number again. After checking the result, cancel the form.',
					expected: '**This phone number already has an exception configured.** appears, and the list contains only one entry for that number.',
				},
				{
					id: 'J05-22',
					title: 'Deactivate the exception',
					featureId: 'F-03',
					instruction: 'Switch the entry off.',
					expected: 'The entry shows **Inactive**, and a deactivation message appears.',
				},
				{
					id: 'J05-23',
					title: 'Delete the exception',
					featureId: 'F-03',
					instruction: 'Select delete, then confirm by selecting **Delete**.',
					expected: '**Phone exception deleted** appears, and the entry is removed from the list.',
				},
			],
		},
		{
			id: 'ported-to-airtel',
			name: 'S08: Safaricom-range number now on Airtel (conditional)',
			summary: 'With administrator access, correct a number to Airtel, make a payment and repeat it.',
			steps: [
				{
					id: 'J05-24',
					title: 'Check the initial provider label',
					featureId: 'F-03',
					instruction: 'Tester: open Top up and enter the number. **Do not select Continue.** Show Bruno the label, then close the window.',
					expected: 'The screen shows **M-Pesa**. Nothing is sent. Bruno confirms that the number is now on Airtel.',
					extras: [
						{ kind: 'checkpoint', text: 'This scenario is conditional. Before starting, the payment setup requirements apply, Bruno has administrator access, and the coordinator has completed the Airtel repeat-payment setup check. Use <PORTED-TO-AIRTEL>: a fresh number with a Safaricom-style prefix, confirmed to be on Airtel now, with Airtel Money.' },
						{ kind: 'warning', text: 'The provider label shown before Continue is based on the number’s prefix; it does not show the final payment route. After Bruno corrects the number, check the actual route only after selecting Continue.' },
					],
				},
				{
					id: 'J05-25',
					title: 'Add the phone exception',
					featureId: 'F-03',
					instruction: 'Bruno: add a phone exception using **Airtel** and **DPO**.',
					expected: '**Phone exception added** appears, and the entry shows **airtel · DPO** and **Active**.',
				},
				{
					id: 'J05-26',
					title: 'Check the corrected route',
					featureId: 'F-03',
					instruction: 'Tester: reload GoPaperless, open Top up, enter the number and select **Continue**.',
					expected: '**Airtel Money** and **Confirm — pay** appear. No payment request has been sent yet.',
				},
				{
					id: 'J05-27',
					title: 'Confirm the payment',
					featureId: 'F-01',
					instruction: 'Tester: select **Confirm — pay**. Do not select **Change**.',
					expected: 'An Airtel Money request arrives on the phone, and GoPaperless waits for the payment result. If the screen mentions an M-Pesa PIN, note it and use the payment request on the phone to confirm the network.',
					extras: [
						{ kind: 'warning', text: 'If **Still waiting for payment confirmation** appears, select **Retry payment** to check the status. Do not start another payment. If it remains unresolved, mark the step Blocked. If the payment fails, is cancelled or is left unapproved, stop and tell the coordinator. They must retire the number; do not try it again.' },
					],
				},
				{
					id: 'J05-28',
					title: 'Approve the payment',
					featureId: 'F-01',
					instruction: 'Tester: approve the payment on your phone and wait.',
					expected: '**Payment confirmed** appears in GoPaperless.',
					extras: [
						{ kind: 'warning', text: 'If **Still waiting for payment confirmation** appears, select **Retry payment** to check the status. Do not start another payment. If it remains unresolved, mark the step Blocked. If the payment fails, is cancelled or is left unapproved, stop and tell the coordinator. They must retire the number; do not try it again.' },
					],
				},
				{
					id: 'J05-29',
					title: 'Repeat the payment',
					featureId: 'F-03',
					instruction: 'Tester: close the window, open Top up, enter the same number and select **Continue** once.',
					expected: 'An Airtel Money request is sent without another **Confirm — pay** step. The earlier provider label or waiting text may still refer to M-Pesa.',
					extras: [
						{ kind: 'warning', text: 'If **Still waiting for payment confirmation** appears, select **Retry payment** to check the status. Do not start another payment. If it remains unresolved, mark the step Blocked. If the payment fails, is cancelled or is left unapproved, stop and tell the coordinator. They must retire the number; do not try it again.' },
					],
				},
				{
					id: 'J05-30',
					title: 'Approve the repeat payment',
					featureId: 'F-01',
					instruction: 'Tester: approve the payment on your phone and wait.',
					expected: '**Payment confirmed** appears in GoPaperless.',
					extras: [
						{ kind: 'warning', text: 'If **Still waiting for payment confirmation** appears, select **Retry payment** to check the status. Do not start another payment. If it remains unresolved, mark the step Blocked. If the payment fails, is cancelled or is left unapproved, stop and tell the coordinator. They must retire the number; do not try it again.' },
						{ kind: 'checkpoint', text: 'After completing the test, tell the coordinator that the number has been used.' },
					],
				},
			],
		},
		{
			id: 'ported-to-safaricom',
			name: 'S09: Airtel-range number now on Safaricom (conditional)',
			summary: 'With administrator access, correct a number to M-Pesa and complete a payment.',
			steps: [
				{
					id: 'J05-31',
					title: 'Check the initial provider route',
					featureId: 'F-03',
					instruction: 'Tester: open Top up, enter the number and select **Continue**. **Do not confirm the payment.** Show Bruno the result, then close the window.',
					expected: '**Airtel Money** and **Confirm — pay** appear. No payment request is sent. Bruno confirms that the number is now on Safaricom.',
					extras: [
						{ kind: 'checkpoint', text: 'This scenario is conditional. Before starting, the payment setup requirements apply and Bruno must have administrator access. Use <PORTED-TO-SAFARICOM>: a fresh number with an Airtel-style prefix, confirmed to be on Safaricom now, with M-Pesa.' },
					],
				},
				{
					id: 'J05-32',
					title: 'Add the phone exception',
					featureId: 'F-03',
					instruction: 'Bruno: add a phone exception using **Mpesa** and **Daraja**.',
					expected: '**Phone exception added** appears, and the entry shows **mpesa · Daraja** and **Active**.',
				},
				{
					id: 'J05-33',
					title: 'Check the corrected route',
					featureId: 'F-03',
					instruction: 'Tester: reload GoPaperless and open Top up. If **Resume payment** appears, select **Start over**. Enter the number and select **Continue**.',
					expected: 'An M-Pesa payment request is sent without a confirmation step. GoPaperless waits for the payment result.',
					extras: [
						{ kind: 'warning', text: 'If **Still waiting for payment confirmation** appears, select **Retry payment** to check the status. Do not start another payment. If it remains unresolved, mark the step Blocked. If the payment fails, is cancelled or is left unapproved, stop and tell the coordinator. They must retire the number; do not try it again.' },
					],
				},
				{
					id: 'J05-34',
					title: 'Approve the payment',
					featureId: 'F-01',
					instruction: 'Tester: check the amount, approve the payment on your phone and wait.',
					expected: 'The amount is correct, and **Payment confirmed** appears in GoPaperless.',
					extras: [
						{ kind: 'warning', text: 'If **Still waiting for payment confirmation** appears, select **Retry payment** to check the status. Do not start another payment. If it remains unresolved, mark the step Blocked. If the payment fails, is cancelled or is left unapproved, stop and tell the coordinator. They must retire the number; do not try it again.' },
						{ kind: 'checkpoint', text: 'After completing the test, tell the coordinator that the number has been used.' },
					],
				},
			],
		},
	],
	featureIds: ['F-03'],
}
