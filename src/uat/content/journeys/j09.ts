
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Core journey: Recover the correct signer account.
// Covers wrong-account detection, authentication, identity validation, and resuming signing.
export const j09: Journey = {
	id: 'J-09',
	slug: 'recover-the-correct-signer-account',
	name: 'Recover the correct signer account',
	category: 'Security & Recovery',
	status: 'ready',
	difficulty: 'medium',
	duration: '~7 min',
	purpose: 'Confirm a signer who opens a request while logged into the wrong account can switch to the intended account and resume, without bypassing authentication, identity validation, or signing authorization.',
	scope: 'Open a signing request while in the wrong account, detect the mismatch, see the intended account in masked form, switch identity, authenticate normally as the intended account, have the resulting identity validated, and resume the original request. Recovery never authorizes signing on its own and never lets a different user sign.',
	exclusions: 'Onboarding resume for unregistered signers (J-10); normal registration (J-08).',
	prerequisites: [
		'Wrong-account recovery is enabled on the test environment (account_recovery_enabled)',
		'Two GoPaperless accounts you can authenticate as: the intended signer, and a different "wrong" account',
		'A signing request addressed to the intended signer, with its signing link',
	],
	preparation: [
		'Log in to GoPaperless using the wrong account (not the intended signer).',
		'Have the signing link for the request addressed to the intended signer ready.',
	],
	testData: [
		'The intended signer account (the request is addressed to this account)',
		'A different account to use as the wrong account',
	],
	scenarios: [
		{
			id: 'recover-and-resume',
			name: 'Scenario 1 — Recover the correct account and resume',
			summary: 'Open a request in the wrong account, switch to the intended account, and resume signing.',
			steps: [
				{
					id: 'J09-01',
					title: 'Open the signing link in the wrong account',
					featureId: 'F-11',
					instruction: 'While logged in as the wrong account, open the signing link for the request addressed to the intended signer.',
					expected: 'GoPaperless detects that you are logged in as the wrong account and does not simply open the document.',
				},
				{
					id: 'J09-02',
					title: 'Review the account recovery prompt',
					featureId: 'F-11',
					instruction: 'Read the recovery prompt.',
					expected: 'You are told the request is for someone else and offered a way to switch to the correct account.',
					extras: [
						{
							kind: 'checkpoint',
							text: 'The intended signer is shown in masked form (for example, a partially hidden email address). Their full identity is not revealed.',
						},
					],
				},
				{
					id: 'J09-03',
					title: 'Start account recovery',
					featureId: 'F-11',
					instruction: 'Choose the option to switch to or recover the correct account.',
					expected: 'You are taken to the normal authentication flow. Recovery does not log you in by itself.',
				},
				{
					id: 'J09-04',
					title: 'Authenticate as the intended signer',
					featureId: 'F-11',
					instruction: 'Complete the normal authentication process using the intended signer account.',
					expected: 'You sign in as the intended account through the usual login flow, with no authentication shortcut.',
				},
				{
					id: 'J09-05',
					title: 'Confirm your identity and return to the request',
					featureId: 'F-11',
					instruction: 'Allow the flow to return you to GoPaperless.',
					expected: 'GoPaperless verifies that the account you authenticated with is the intended signer and returns you to the original signing request.',
					extras: [
						{
							kind: 'checkpoint',
							text: 'You return to the same request you originally opened. The signing context is preserved across the account switch.',
						},
					],
				},
				{
					id: 'J09-06',
					title: 'Sign as the intended account',
					featureId: 'F-11',
					instruction: 'Proceed with signing as the intended signer.',
					expected: 'Signing continues under the correct account through the normal signing authorization flow. Recovery has not signed anything on your behalf.',
				},
			],
		},
		{
			id: 'wrong-identity-refused',
			name: 'Scenario 2 — The wrong identity cannot resume',
			summary: 'Confirm that authenticating as a different account during recovery is refused.',
			steps: [
				{
					id: 'J09-07',
					title: 'Start recovery from the wrong account',
					featureId: 'F-11',
					instruction: 'Open the intended signer’s link while logged in as the wrong account, and start recovery as in Scenario 1.',
					expected: 'The account recovery prompt appears.',
				},
				{
					id: 'J09-08',
					title: 'Authenticate as another incorrect account',
					featureId: 'F-11',
					instruction: 'During authentication, sign in using an account that is not the intended signer.',
					expected: 'GoPaperless checks the authenticated identity, finds that it is not the intended signer, and refuses to resume the request. The document is not opened for signing under the wrong account.',
				},
				{
					id: 'J09-09',
					title: 'Confirm the recovery attempt was refused',
					featureId: 'F-11',
					instruction: 'Observe what happens after the recovery attempt is rejected.',
					expected: 'You cannot access the signing request as the wrong account, and the recovery attempt is cleared rather than left in a partially recovered state.',
				},
			],
		},
		{
			id: 'provider-fallback',
			name: 'Scenario 3 — Recovery when the intended provider is not directly available',
			summary: 'Confirm that recovery falls back to generic login without bypassing authentication.',
			steps: [
				{
					id: 'J09-10',
					title: 'Start recovery without a direct provider option',
					featureId: 'F-11',
					instruction: 'Begin recovery in an environment configured so the intended account’s specific provider is not directly available.',
					expected: 'Recovery offers a generic login fallback instead of leaving you unable to continue.',
					extras: [
						{
							kind: 'troubleshooting',
							text: 'This requires an administrator-controlled provider configuration. If the intended provider is available directly, record the limitation and skip this scenario.',
						},
					],
				},
				{
					id: 'J09-11',
					title: 'Authenticate through the fallback',
					featureId: 'F-11',
					instruction: 'Use the generic login option to authenticate as the intended signer.',
					expected: 'You can authenticate normally as the intended account.',
				},
				{
					id: 'J09-12',
					title: 'Resume the original request',
					featureId: 'F-11',
					instruction: 'Allow the flow to return to GoPaperless.',
					expected: 'Your identity is validated, and the original request resumes. The fallback changes the login route, not the security checks.',
				},
			],
		},
	],
	featureIds: ['F-10', 'F-11'],
}
