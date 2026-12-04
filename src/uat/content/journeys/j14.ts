
/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Core journey: Use the Operations Dashboard.
// Covers authorized access, reporting periods, and server-side access restrictions.
export const j14: Journey = {
	id: 'J-14',
	slug: 'use-the-operations-dashboard',
	name: 'Use the Operations Dashboard',
	category: 'Accounts & Access',
	status: 'ready',
	difficulty: 'medium',
	duration: '~10 min',
	purpose: 'Confirm that authorized operations users can access the dashboard, review operational information, and change reporting periods, while ordinary users are prevented from accessing that information.',
	scope: 'Covers access for administrators and members of the configured operations group, dashboard loading and its reporting panels, the default reporting period, preset and custom date ranges, and server-side access restrictions for unauthorized users. The dashboard is read-only.',
	exclusions: 'Changing operational data or settings; verifying exact metric values or definitions.',
	prerequisites: [
		'The Operations Dashboard is available on the test environment',
		'An authorized account (admin or member of the configured operations group)',
		'A separate ordinary account that is neither an admin nor a member of an operations group',
	],
	preparation: [
		'Have both the authorized and ordinary accounts ready.',
		'Know the Operations Dashboard URL for the test environment.',
	],
	testData: [
		'An authorized administrator or operations-group account',
		'An ordinary account without operations access',
		'A valid custom date range and an invalid range to test',
	],
	scenarios: [
		{
			id: 'authorized-access',
			name: 'Scenario 1 — Open the dashboard with an authorized account',
			summary: 'An authorized user opens the dashboard and sees its operational panels.',
			steps: [
				{
					id: 'J14-01',
					title: 'Open the Operations Dashboard',
					featureId: 'F-17',
					instruction: 'Sign in as an administrator or a member of a configured operations group and open the Operations Dashboard.',
					expected: 'The dashboard opens and its panels begin loading.',
				},
				{
					id: 'J14-02',
					title: 'Review the dashboard panels',
					featureId: 'F-17',
					instruction: 'Look through the panels once they have loaded.',
					expected: 'Operational information is displayed across the available panels, including areas such as overview, workflows, credits and entitlements, and payments. Use the figures displayed in the UI; this journey does not check specific values.',
				},
				{
					id: 'J14-03',
					title: 'Confirm the default reporting period',
					featureId: 'F-17',
					instruction: 'Check the reporting period selected when the dashboard first loads.',
					expected: 'The dashboard defaults to the last 30 days.',
				},
			],
		},
		{
			id: 'reporting-periods',
			name: 'Scenario 2 — Change the reporting period',
			summary: 'Changing the reporting period refreshes the dashboard, while invalid custom ranges are rejected.',
			steps: [
				{
					id: 'J14-04',
					title: 'Switch between 60 and 90 days',
					featureId: 'F-17',
					instruction: 'Select the 60-day period, then switch to the 90-day period.',
					expected: 'The dashboard refreshes its panels for each selected reporting period.',
				},
				{
					id: 'J14-05',
					title: 'Apply a valid custom date range',
					featureId: 'F-17',
					instruction: 'Select the custom date range option and choose a valid start and end date, with the start on or before the end and the range within approximately one year.',
					expected: 'The dashboard refreshes to show information for the selected custom date range.',
				},
				{
					id: 'J14-06',
					title: 'Try an invalid custom date range',
					featureId: 'F-17',
					instruction: 'Choose a custom range with the end date before the start date, or a range longer than 366 days.',
					expected: 'The invalid range is rejected. An error is shown, the range is not applied, and the dashboard retains the previous valid data.',
				},
				{
					id: 'J14-07',
					title: 'Check a period with no activity',
					featureId: 'F-17',
					instruction: 'If you find a reporting period with no activity, check how the dashboard displays it.',
					expected: 'The dashboard indicates that there is no activity for the selected period rather than treating it as an error.',
					extras: [
						{
							kind: 'troubleshooting',
							text: 'This depends on the available test data. If every period contains activity, note that this scenario could not be exercised.',
						},
					],
				},
			],
		},
		{
			id: 'unauthorized-blocked',
			name: 'Scenario 3 — Confirm unauthorized access is blocked',
			summary: 'An ordinary user cannot access operational data, even by opening the dashboard URL directly.',
			steps: [
				{
					id: 'J14-08',
					title: 'Sign in as an ordinary user',
					featureId: 'F-17',
					instruction: 'Sign in using an account that is neither an administrator nor a member of a configured operations group.',
					expected: 'You are signed in as an ordinary GoPaperless user.',
				},
				{
					id: 'J14-09',
					title: 'Check whether the dashboard appears in navigation',
					featureId: 'F-17',
					instruction: 'Look through the navigation for the Operations Dashboard.',
					expected: 'The Operations Dashboard is not available in your navigation.',
				},
				{
					id: 'J14-10',
					title: 'Open the dashboard URL directly',
					featureId: 'F-17',
					instruction: 'Enter the Operations Dashboard URL directly in your browser.',
					expected: 'The dashboard does not load operational data. The server rejects the requests with a Forbidden response, even when the dashboard URL is accessed directly.',
					extras: [
						{
							kind: 'checkpoint',
							text: 'Hiding the dashboard from navigation is not sufficient. Confirm that direct access is also blocked by the server and that no operational data is returned.',
						},
					],
				},
			],
		},
	],
	featureIds: ['F-17'],
}
