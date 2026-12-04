
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Core journey: Visit the GoPaperless public landing page.
// Covers anonymous entry, authenticated routing, and the landing-page fallback.
export const j12: Journey = {
	id: 'J-12',
	slug: 'visit-the-gopaperless-public-landing-page',
	name: 'Visit the GoPaperless public landing page',
	category: 'Public',
	status: 'ready',
	difficulty: 'easy',
	duration: '~5 min',
	purpose: 'Confirm that visitors can reach the public landing page when it is enabled, that its entry points are available, and that signed-in users and disabled landing-page scenarios are handled correctly.',
	scope: 'Covers the public landing page controlled by anonymous visitors reaching the site root are directed to the landing page, its entry points are displayed, signed-in users bypass the landing page, and visitors are directed to login when the landing page is disabled.',
	exclusions: 'Completing the guest upload workflow (J-13);',
	prerequisites: [
		'The public landing page is enabled on the test environment',
		'A private browser window with no active GoPaperless session',
		'A separate GoPaperless account to test the signed-in experience',
	],
	preparation: [
		'Open a private browser window with no active GoPaperless session.',
		'Have the test environment URL ready.',
	],
	testData: [
		'The test environment URL',
		'The public upload landing page path (/p/upload)',
	],
	scenarios: [
		{
			id: 'anonymous-landing',
			name: 'Scenario 1 — Visit the public landing page',
			summary: 'An anonymous visitor reaches the landing page and can see its available entry points.',
			steps: [
				{
					id: 'J12-01',
					title: 'Open GoPaperless while signed out',
					featureId: 'F-09',
					instruction: 'In the private browser window, open the GoPaperless site URL.',
					expected: 'You are taken to the public landing page (/p/upload) without being asked to log in.',
				},
				{
					id: 'J12-02',
					title: 'Check the landing page',
					featureId: 'F-09',
					instruction: 'Look over the landing page and its available options.',
					expected: 'The landing page is displayed with options to start a public upload, register, or log in.',
				},
				{
					id: 'J12-03',
					title: 'Choose to start a public upload',
					featureId: 'F-09',
					instruction: 'Choose the option to start a public upload.',
					expected: 'You are taken to the guest upload experience.',
					extras: [
						{
							kind: 'troubleshooting',
							text: 'The guest upload experience is controlled separately by public_workflow_enabled. If it is disabled, the landing page can still be available but the upload flow may not proceed. Note the result and stop this scenario here; completing the upload is covered by J-13.',
						},
					],
				},
			],
		},
		{
			id: 'authenticated-bypass',
			name: 'Scenario 2 — Signed-in users go straight to the app',
			summary: 'A signed-in user reaches the authenticated app instead of the public landing page.',
			steps: [
				{
					id: 'J12-04',
					title: 'Open the site while signed in',
					featureId: 'F-09',
					instruction: 'In a normal browser window where you are signed in to GoPaperless, open the site URL.',
					expected: 'You are taken to the authenticated app rather than the public landing page.',
				},
				{
					id: 'J12-05',
					title: 'Open the landing page directly',
					featureId: 'F-09',
					instruction: 'While still signed in, open the /p/upload path directly.',
					expected: 'You are redirected to the authenticated request-signature view instead of seeing the public landing page.',
				},
			],
		},
		{
			id: 'disabled-fallback',
			name: 'Scenario 3 — Landing page disabled',
			summary: 'When the public landing page is disabled, signed-out visitors are directed to login while signed-in users can still access the app.',
			steps: [
				{
					id: 'J12-06',
					title: 'Open the site with the landing page disabled',
					featureId: 'F-09',
					instruction: 'With public_upload_landing_enabled turned off by an administrator, open the site URL in a private browser window while signed out.',
					expected: 'You are directed to the normal login page instead of the public landing page.',
					extras: [
						{
							kind: 'troubleshooting',
							text: 'Disabling the landing page requires an administrator. If you cannot change the setting, note that this scenario could not be exercised.',
						},
					],
				},
				{
					id: 'J12-07',
					title: 'Confirm signed-in access still works',
					featureId: 'F-09',
					instruction: 'Sign in to GoPaperless and open the site URL again.',
					expected: 'You reach the authenticated app normally. Disabling the public landing page does not prevent signed-in users from accessing GoPaperless.',
				},
			],
		},
	],
	featureIds: ['F-09'],
}
