/**
 * SPDX-FileCopyrightText: 2026 LibreCode coop and LibreCode contributors
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

import type { Journey } from '../../types'

// Canonical J-23 — Draft. The GoPaperless side of the MIMI organisation
// integration: a person whose organisation gave them a work address on MIMI
// signs in, passes SecurySign's identity check, switches to the work profile,
// and sends and signs as that address. Creating the organisation, inviting
// people and accepting the invitation happen on MIMI and are not tested here.
export const j23: Journey = {
	id: 'J-23',
	slug: 'work-in-your-organisation-profile',
	name: 'Work in your organisation profile',
	category: 'Accounts & Access',
	status: 'draft',
	difficulty: 'advanced',
	duration: '~15 mins',
	readinessNote:
		'Draft until the work profile and the SecurySign identity check are deployed to the environment under test and one full pass has confirmed the steps. Owner: Nelson.',
	purpose:
		'Confirm that someone with a work address from their organisation can sign in to GoPaperless, confirm their identity with SecurySign, switch between their personal and work profiles, and send and sign documents as the profile they chose.',
	scope:
		'The SecurySign identity check after sign-in; the profile switcher; sending a signature request as the work address; what the signer sees; signing in the personal profile and in the work profile; and what happens when the work address is taken away.',
	exclusions:
		'Creating an organisation, proving its domain, inviting people and accepting an invitation, all of which happen on MIMI. First-time MIMI sign-up (J-21), general sign-in (J-11), buying credits (J-08) and document validation (J-12) are covered separately.',
	prerequisites: [
		'A MIMI account with an issued certificate and a visible signature',
		'A work address on that account, given by an organisation on MIMI whose invitation you have already accepted',
		'A second account you can sign in to, to act as the signer',
		'At least one signing credit on the personal profile',
	],
	preparation: [
		'Start signed out of GoPaperless.',
		'Write down your personal address, your work address and your personal credit balance before you begin.',
		'Have the passkey or PIN you use with SecurySign to hand. You will be asked for it more than once.',
		'Use test documents because signing cannot be undone.',
	],
	testData: [
		'Your personal address and your work address',
		'Your personal credit balance at the start',
		'A test PDF for each request you send',
		'The signer’s address',
	],
	scenarios: [
		{
			id: 'sign-in-check',
			name: 'Scenario 1 — Sign in and confirm your identity',
			summary:
				'Sign in and confirm that the identity check after sign-in is SecurySign’s, and that it does not send you to MIMI.',
			steps: [
				{
					id: 'J23-01',
					title: 'Sign in and pass the identity check',
					featureId: 'F-11',
					instruction:
						'Sign in to GoPaperless with the Google account your MIMI account uses. When “Secure Identity Verification” appears, approve it with your passkey or PIN.',
					expected:
						'The check completes and you land in GoPaperless on your personal profile. At no point does the browser go to mimi.ke.',
					extras: [
						{
							kind: 'troubleshooting',
							text:
								'If you are sent to MIMI and back more than once, stop and record the addresses you passed through. That loop is the fault this check replaced.',
						},
					],
				},
			],
		},
		{
			id: 'switch-profile',
			name: 'Scenario 2 — Switch to your work profile',
			summary:
				'Open the profile switcher, choose the work address, and confirm that GoPaperless only switches after a second identity check.',
			steps: [
				{
					id: 'J23-02',
					title: 'Open the profile switcher',
					featureId: 'F-23',
					instruction:
						'Select the profile control in the credits card to open “Profiles”.',
					expected:
						'The list shows your personal address and your work address, each with its own picture. The personal one is marked “Active”.',
				},
				{
					id: 'J23-03',
					title: 'Choose the work profile',
					featureId: 'F-23',
					instruction:
						'Choose your work address. When “Secure Identity Verification” appears, approve it with your passkey or PIN.',
					expected:
						'The work profile becomes “Active”. The credits card shows the work address and “Credits managed by org admin” in place of your personal balance.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Close the identity check without approving it and try again. The profile must stay personal until the check succeeds.',
						},
					],
				},
				{
					id: 'J23-04',
					title: 'Switch back to personal',
					featureId: 'F-23',
					instruction:
						'Open “Profiles” again and choose your personal address.',
					expected:
						'The personal profile becomes “Active” and your personal credit balance returns, unchanged from the figure you wrote down.',
				},
			],
		},
		{
			id: 'send-as-work',
			name: 'Scenario 3 — Send a request as your work address',
			summary:
				'Send a document for signature from the work profile and confirm that both sides see the work address as the sender.',
			steps: [
				{
					id: 'J23-05',
					title: 'Send a request in the work profile',
					featureId: 'F-07',
					instruction:
						'Switch to the work profile, upload a test PDF, add the signer, and look at the “Sending as” line before you send.',
					expected:
						'“Sending as” shows your work address, with “Switch” beside it. The request sends.',
				},
				{
					id: 'J23-06',
					title: 'Filter your documents by profile',
					featureId: 'F-16',
					instruction:
						'Open your documents and try each of “All profiles”, “Personal” and “Work”.',
					expected:
						'The request you just sent appears under “Work” and “All profiles”, and not under “Personal”. Documents you sent before today appear under “Personal”.',
				},
				{
					id: 'J23-07',
					title: 'Check what the signer sees',
					featureId: 'F-23',
					instruction:
						'Sign in as the signer in another browser and open the request.',
					expected:
						'The document reads “Requested by” your name and your work address. Your personal address appears nowhere on it.',
				},
			],
		},
		{
			id: 'sign-each-profile',
			name: 'Scenario 4 — Sign in each profile',
			summary:
				'Sign one document in the personal profile and one in the work profile, and compare what each costs.',
			steps: [
				{
					id: 'J23-08',
					title: 'Sign in the personal profile',
					featureId: 'F-08',
					instruction:
						'In the personal profile, upload a test PDF, sign it yourself, and note your credit balance before and after.',
					expected:
						'Signing completes and your personal balance falls by one credit.',
					extras: [
						{
							kind: 'warning',
							text:
								'Signing cannot be undone. Use only a test document with no real personal information.',
						},
					],
				},
				{
					id: 'J23-09',
					title: 'Sign in the work profile',
					featureId: 'F-08',
					instruction:
						'Switch to the work profile, upload another test PDF and sign it yourself. Then switch back and read your personal balance.',
					expected:
						'Signing completes without asking for payment. Your personal balance is the same as after the previous step.',
					extras: [
						{
							kind: 'checkpoint',
							text:
								'Download the signed PDF and open its signature details. Record which addresses the certificate names. One certificate carries all of your addresses, so both should be there.',
						},
					],
				},
			],
		},
		{
			id: 'work-address-removed',
			name: 'Scenario 5 — Lose the work address',
			summary:
				'Confirm that the work profile goes away when the organisation removes the address, and that personal work carries on.',
			steps: [
				{
					id: 'J23-10',
					title: 'Sign in after the address is removed',
					featureId: 'F-23',
					instruction:
						'Have the organisation’s admin remove you on MIMI. Sign out of GoPaperless, sign in again and open “Profiles”.',
					expected:
						'Only your personal profile is offered and it is “Active”. You cannot send or sign as the work address.',
					extras: [
						{
							kind: 'tip',
							text:
								'GoPaperless reads your addresses from SecurySign when you sign in, so a change on MIMI shows after the next sign-in.',
						},
					],
				},
				{
					id: 'J23-11',
					title: 'Confirm earlier work documents and personal signing',
					featureId: 'F-16',
					instruction:
						'Open your documents, find the request you sent as the work address, then sign a new test PDF in the personal profile.',
					expected:
						'The earlier request is still listed and still shows the work address as its sender. Personal signing works as before and takes one credit.',
				},
			],
		},
	],
	featureIds: ['F-23', 'F-11', 'F-07', 'F-08', 'F-16'],
}
