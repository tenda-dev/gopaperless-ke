
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Core journey: Log in to GoPaperless.
// Covers returning-user authentication and successful or unsuccessful login.
export const j11: Journey = {
	id: 'J-11',
	slug: 'log-in-to-gopaperless',
	name: 'Log in to GoPaperless',
	category: 'Accounts & Access',
	status: 'ready',
	tier: 'core',
	coreOrder: 1,
	difficulty: 'easy',
	duration: '~3 min',
	purpose: 'Confirm that a returning customer can log in to GoPaperless using their Google account and return to the app as the correct authenticated user.',
	scope: 'Covers the login entry point, starting the login process, signing in through Google, and returning to GoPaperless with access to the app. It also covers cancelling or failing to complete login.',
	exclusions: 'First-time registration and certificate issuance (J-08); wrong-account recovery (J-09); resuming signing after onboarding (J-10).',
	prerequisites: [
		'An existing GoPaperless account',
		'Access to the Google account linked to that GoPaperless account',
		'A browser without an active GoPaperless session (log out first if necessary)',
	],
	preparation: [
		'Open GoPaperless while signed out.',
	],
	testData: [
		'The Google account linked to your GoPaperless account',
	],
	scenarios: [
		{
			id: 'log-in',
			name: 'Scenario 1 — Log in successfully',
			summary: 'Sign in with Google and return to GoPaperless as the correct account.',
			steps: [
				{
					id: 'J11-01',
					title: 'Open the login screen',
					featureId: 'F-11',
					instruction: 'Open GoPaperless and choose **Log in**.',
					expected: 'The login screen is displayed, with Google sign-in as the available login option and no password field.',
				},
				{
					id: 'J11-02',
					title: 'Start the login process',
					featureId: 'F-11',
					instruction: 'Choose **Log in** to continue.',
					expected: 'You are redirected to the Google sign-in flow.',
				},
				{
					id: 'J11-03',
					title: 'Sign in with your Google account',
					featureId: 'F-11',
					instruction: 'Select the Google account linked to your GoPaperless account and complete the sign-in process.',
					expected: 'Google completes authentication and redirects you back toward GoPaperless.',
				},
				{
					id: 'J11-04',
					title: 'Confirm you are logged in',
					featureId: 'F-11',
					instruction: 'Allow the login flow to finish and return you to GoPaperless.',
					expected: 'You arrive in GoPaperless signed in as the correct account and can access your documents and available actions.',
					extras: [
						{
							kind: 'checkpoint',
							text: 'Confirm that the account displayed in GoPaperless matches the Google account you signed in with.',
						},
					],
				},
			],
		},
		{
			id: 'cancel-or-fail',
			name: 'Scenario 2 — Cancel or fail to log in',
			summary: 'Cancelling or failing to complete login leaves you signed out.',
			steps: [
				{
					id: 'J11-05',
					title: 'Cancel the Google sign-in',
					featureId: 'F-11',
					instruction: 'Start the login process, then cancel or close the Google sign-in before completing it.',
					expected: 'You return to GoPaperless without being signed in. You cannot access the app, and cancelling the process does not leave you partially authenticated.',
				},
				{
					id: 'J11-06',
					title: 'Check what happens when login fails',
					featureId: 'F-11',
					instruction: 'If the login process fails or does not return you to GoPaperless, observe what happens.',
					expected: 'You remain signed out, cannot access the app, and can try logging in again.',
					extras: [
						{
							kind: 'troubleshooting',
							text: 'If you are signed in as the wrong account, use the wrong-account recovery journey (J-09).',
						},
					],
				},
			],
		},
	],
	featureIds: ['F-11'],
}
