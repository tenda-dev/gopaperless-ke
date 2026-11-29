/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Supporting journey: Qualify signer discovery and identity reconciliation.
// Covers discovery permissions, identity classification, privacy, and result reconciliation.
export const j19: Journey = {
	id: 'J-19',
	slug: 'qualify-signer-discovery-and-identity-reconciliation',
	name: 'Qualify signer discovery & identity reconciliation',
	category: 'Accounts & Access',
	status: 'ready',
	difficulty: 'advanced',
	duration: '~20–25 min (execution; setup may take longer)',
	purpose: 'Verify that requesters can find and add the correct signers when preparing signature requests, including previous signers, existing GoPaperless accounts, and people invited by email, while ensuring that only identities permitted by the discovery policy are exposed.',
	scope: 'Qualifies signer discovery when adding people to a signature request: finding previous signers, discovering existing GoPaperless accounts according to configured policies, adding external email addresses, preventing invitations to emails associated with undiscoverable accounts, and confirming that search results are correctly identified, reconciled, de-duplicated, and ordered. Includes a separate, deferred technical qualification of failure handling and response safety.',
	exclusions: 'The ordinary document and signature-request creation flow (J-01); sending documents through WhatsApp (J-14). This journey qualifies signer discovery and identity handling rather than repeating the full request-creation workflow.',
	prerequisites: [
		'A requester account that you can sign in to and use to prepare a signature request',
		'Administrator access to Nextcloud sharing and account-discovery settings for the policy tests in Scenario 4',
		'Prepared and documented test accounts and identities: A discoverable account; B existing but undiscoverable account; C account sharing a group with the requester; D account sharing no group; E account in an excluded group; F disabled account; G account whose user ID is an email address but whose email field is empty; H historical signer from this requester; I signer found only in another requester’s history; J valid external email with no GoPaperless account',
	],
	preparation: [
		'Sign in as the requester and open a signature request so the Add signer field is available.',
		'Have an administrator available to change the discovery settings required for Scenario 4.',
		'Record each test identity’s name, email, user ID, account status, group membership, and expected discovery outcome. Reuse the same fixtures throughout this journey.',
		'Record the current discovery-policy settings before making any changes. After each policy test, restore the original settings and confirm they have been restored.',
	],
	testData: [
		'Fixture A: discoverable account; fixture B: existing but undiscoverable account; fixture C: account sharing a group with the requester; fixture D: account sharing no group; fixture E: account in an excluded group; fixture F: disabled account; fixture G: email-shaped user ID with an empty email field',
		'Fixture H: historical signer in the current requester’s signing history; fixture I: signer appearing only in a second requester’s history',
		'Fixture J: valid external email address with no GoPaperless account',
	],
	scenarios: [
		{
			id: 'historical-discovery',
			name: 'Scenario 1 — Find previous signers',
			summary: 'People you have signed with before appear when you search for them.',
			steps: [
				{
					id: 'J19-01',
					title: 'Search for a previous signer',
					featureId: 'F-22',
					instruction: 'In **Add signer**, search for someone you have sent a signature request to before using part of their name or email address.',
					expected: 'The person appears in the suggestions from your own signing history, even when you search using only part of their name or email.',
				},
				{
					id: 'J19-02',
					title: 'Select the previous signer',
					featureId: 'F-22',
					instruction: 'Select the person from the search suggestions.',
					expected: 'The correct identity is selected and added to the signature request.',
				},
			],
		},
		{
			id: 'ownership-isolation',
			name: 'Scenario 2 — Keep other requesters’ signing history private',
			summary: 'You cannot discover signers from another requester’s history.',
			steps: [
				{
					id: 'J19-03',
					title: 'Search for another requester’s signer',
					featureId: 'F-22',
					instruction: 'While signed in as the first requester, search for someone who appears only in the second requester’s signing history. Confirm that this person has no signing history with the first requester and is not an existing discoverable GoPaperless account.',
					expected: 'The person does not appear in the search results. Signers from another requester’s history are not exposed.',
				},
				{
					id: 'J19-04',
					title: 'Repeat using a partial search',
					featureId: 'F-22',
					instruction: 'Repeat the search using a shorter, partial name or identifier that would match that person.',
					expected: 'The person remains hidden. A partial search does not reveal signers from another requester’s history.',
					extras: [
						{
							kind: 'checkpoint',
							text: 'Historical signer discovery is limited to documents belonging to the current requester. This is the ownership and privacy boundary introduced by PR #64.',
						},
					],
				},
			],
		},
		{
			id: 'account-discovery',
			name: 'Scenario 3 — Find an existing account you are allowed to discover',
			summary: 'An existing discoverable GoPaperless account appears as an account identity.',
			steps: [
				{
					id: 'J19-05',
					title: 'Search for a discoverable account',
					featureId: 'F-22',
					instruction: 'Using the default discovery settings, search for fixture A by its name, email, or user ID.',
					expected: 'The account appears in the suggestions and is clearly identified as an existing GoPaperless account rather than an external email address.',
				},
				{
					id: 'J19-06',
					title: 'Select the account',
					featureId: 'F-22',
					instruction: 'Select the account and check how it is added to the request.',
					expected: 'The correct GoPaperless account identity is added as the signer.',
				},
			],
		},
		{
			id: 'discovery-policies',
			name: 'Scenario 4 — Check account-discovery policies',
			summary: 'Test each discovery restriction independently using the prepared accounts, restoring the original settings after every test.',
			steps: [
				{
					id: 'J19-07',
					title: 'Check the global full-match restriction',
					featureId: 'F-22',
					instruction: 'Record the original policy settings. As an administrator, enable the global full-match restriction. Search for fixture A using a partial identifier, then using its exact email address or user ID. Restore the original settings and confirm they are back in place.',
					expected: 'The partial search does not return the account, but the exact-match search does.',
				},
				{
					id: 'J19-08',
					title: 'Check the email-only full-match restriction',
					featureId: 'F-22',
					instruction: 'As an administrator, enable full-match restriction for email searches only, leaving the user-ID search unrestricted. Search fixture A using a partial email, then the exact email. Also test the user-ID search while the email restriction is enabled. Restore the original settings afterward.',
					expected: 'A partial email search does not return the account, but the exact email does. The user-ID search remains unaffected by the email restriction.',
				},
				{
					id: 'J19-09',
					title: 'Check the user-ID-only full-match restriction',
					featureId: 'F-22',
					instruction: 'As an administrator, enable full-match restriction for user-ID searches only, leaving email searches unrestricted. Search fixture A using a partial user ID, then the exact user ID. Also test the email search while the user-ID restriction is enabled. Restore the original settings afterward.',
					expected: 'A partial user-ID search does not return the account, but the exact user ID does. The email search remains unaffected by the user-ID restriction.',
				},
				{
					id: 'J19-10',
					title: 'Confirm the email and user-ID paths are independent',
					featureId: 'F-22',
					instruction: 'Using the email-only or user-ID-only restriction, search fixture A through the unrestricted identifier and then through the restricted identifier. Record which setting and search path you used, then restore the original settings.',
					expected: 'The unrestricted search path continues to find the account, while the restricted path follows its own full-match setting. The two paths operate independently.',
				},
				{
					id: 'J19-11',
					title: 'Check the group-only restriction',
					featureId: 'F-22',
					instruction: 'As an administrator, enable the hard group-only restriction. Search for fixture C, which shares a group with the requester, then fixture D, which shares no group. Record the results and restore the original settings.',
					expected: 'The account sharing a group with the requester is discoverable. The account with no shared group is not.',
					extras: [
						{
							kind: 'warning',
							text: 'The hard group-only restriction is different from the general sharing setting for excluded groups. Make sure you configure the correct policy.',
						},
					],
				},
				{
					id: 'J19-12',
					title: 'Check excluded groups under the group-only restriction',
					featureId: 'F-22',
					instruction: 'With the relevant group-only policy active, place fixture E in an excluded group. Search for fixture E, record the result, then restore the original policy and group membership.',
					expected: 'The account in the excluded group is not discoverable, even while the group-only restriction is active.',
				},
				{
					id: 'J19-13',
					title: 'Check that disabled accounts cannot be discovered',
					featureId: 'F-22',
					instruction: 'As an administrator, disable fixture F. Search for the account using its exact email and exact user ID. Re-enable it afterward and confirm its original state has been restored.',
					expected: 'The disabled account does not appear through either search path.',
					extras: [
						{
							kind: 'checkpoint',
							text: 'Restore the original settings and account state before moving on. One policy variant must not affect the results of the next test.',
						},
					],
				},
			],
		},
		{
			id: 'external-identity',
			name: 'Scenario 5 — Add someone who does not have an account',
			summary: 'A valid email address that is not associated with a GoPaperless account can be added as an external signer.',
			steps: [
				{
					id: 'J19-14',
					title: 'Enter an email address without an account',
					featureId: 'F-22',
					instruction: 'Enter a complete, valid email address that does not belong to any GoPaperless account.',
					expected: 'The email is offered as an external signer identity.',
				},
				{
					id: 'J19-15',
					title: 'Add the external signer',
					featureId: 'F-22',
					instruction: 'Select the email address and confirm adding it.',
					expected: 'The external email address is added to the request as a signer.',
					extras: [
						{
							kind: 'troubleshooting',
							text: 'Use an email address that genuinely has no GoPaperless account. An email belonging to an existing but undiscoverable account is covered by Scenario 6 and must not be offered as an external signer.',
						},
					],
				},
			],
		},
		{
			id: 'no-leak',
			name: 'Scenario 6 — Prevent hidden accounts from being exposed as external emails',
			summary: 'An email address belonging to an undiscoverable account cannot be added through the external-email path.',
			steps: [
				{
					id: 'J19-16',
					title: 'Prepare an undiscoverable account',
					featureId: 'F-22',
					instruction: 'As an administrator, prepare an existing account with a known email address that cannot be discovered under the current policy, for example because of a group-only or full-match restriction. Record the email and the policy that makes it undiscoverable.',
					expected: 'The test account exists, and the current discovery policy prevents it from being discovered.',
				},
				{
					id: 'J19-17',
					title: 'Search using the account’s email',
					featureId: 'F-22',
					instruction: 'Search for the account using its exact email address.',
					expected: 'The account is not revealed, and the email is not offered as an external signer either. An existing but undiscoverable account cannot be exposed through the external-email suggestion path.',
					extras: [
						{
							kind: 'checkpoint',
							text: 'Account existence determines whether the email can be treated as external; discovery policy determines whether an existing account can be represented in the results. This is a privacy requirement, not simply an expected missing search result.',
						},
					],
				},
			],
		},
		{
			id: 'reconcile-and-rank',
			name: 'Scenario 7 — Show each identity only once and correctly',
			summary: 'Prepared collision cases verify identity reconciliation, classification, de-duplication, and ordering. If a fixture is unavailable, record the test as blocked rather than improvising.',
			steps: [
				{
					id: 'J19-18',
					title: 'Search for an account found through multiple sources',
					featureId: 'F-22',
					instruction: 'Use a prepared fixture where the email and user ID resolve to the same discoverable account. Where historical signer data exists, include that source as well. Search using the email and then the user ID.',
					expected: 'The same account appears only once and is classified as an account, rather than appearing as duplicate results from multiple sources.',
				},
				{
					id: 'J19-19',
					title: 'Search for an email-shaped user ID',
					featureId: 'F-22',
					instruction: 'Search for fixture G, whose user ID is an email address but whose email field is empty. Use the exact email-shaped user ID, then try a partial identifier if the current policy allows it.',
					expected: 'The account is found through the user-ID search path, correctly classified, and not duplicated.',
				},
				{
					id: 'J19-20',
					title: 'Check when email and user ID point to different accounts',
					featureId: 'F-22',
					instruction: 'Use a prepared search where the email matches account A but the user ID matches a different account B. Confirm that both accounts exist and are independently discoverable before running the search.',
					expected: 'Both accounts appear separately and are identified correctly. They are not incorrectly merged into a single identity.',
				},
				{
					id: 'J19-21',
					title: 'Check search result ordering',
					featureId: 'F-22',
					instruction: 'Use a prepared search that returns fixture A as an account, fixture H as a historical signer, and fixture J as an external email. Confirm that all three result types are expected to appear before running the search.',
					expected: 'Results are ordered by identity type: accounts first, historical signers next, external email suggestions after that, and phone results last.',
					extras: [
						{
							kind: 'checkpoint',
							text: 'Result ordering affects presentation only. It must not change which identities are discoverable or how they are classified.',
						},
					],
				},
			],
		},
	],
	featureIds: ['F-22'],
}
